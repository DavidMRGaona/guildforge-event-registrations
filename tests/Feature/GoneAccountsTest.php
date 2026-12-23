<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature;

use App\Application\Services\UserServiceInterface;
use App\Domain\Events\UserDeactivated;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\PublishedEventCheckerInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationEditor;
use Modules\EventRegistrations\Jobs\HandOutFreedSpots;
use Modules\EventRegistrations\Listeners\ReleaseSpotsOfGoneAccount;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An account that is deactivated or anonymized leaves the events still to come: its spot goes to
 * the next person waiting, and the waiting list never gives a spot to an account that is gone
 * (event-registrations#163).
 */
final class GoneAccountsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->event = $this->eventStarting('+1 week');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function waysOfLeaving(): array
    {
        return ['deactivated' => ['deactivate'], 'anonymized' => ['anonymize'], 'both, one after the other' => ['both']];
    }

    #[DataProvider('waysOfLeaving')]
    public function test_the_spot_of_an_account_that_goes_is_for_the_next_person(string $way): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $next = $this->registration(RegistrationState::WaitingList, 1);
        $last = $this->registration(RegistrationState::WaitingList, 2);

        $this->leave($gone, $way);

        $this->assertState(RegistrationState::Cancelled, $gone);
        $this->assertNotNull($gone->refresh()->cancelled_at);
        $this->assertState(RegistrationState::Confirmed, $next);
        $this->assertState(RegistrationState::WaitingList, $last);
        $this->assertSame(1, $last->refresh()->position);
    }

    #[DataProvider('waysOfLeaving')]
    public function test_only_whoever_gets_the_spot_is_told(string $way): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $next = $this->registration(RegistrationState::WaitingList, 1);
        $this->registration(RegistrationState::WaitingList, 2);

        $this->leave($gone, $way);

        Notification::assertSentToTimes($this->account($next), WaitingListPromotedNotification::class, 1);
        Notification::assertCount(1);
    }

    #[DataProvider('waysOfLeaving')]
    public function test_whoever_was_waiting_or_pending_leaves_too(string $way): void
    {
        $this->registration(RegistrationState::Confirmed);
        $waiting = $this->registration(RegistrationState::WaitingList, 1);
        $behind = $this->registration(RegistrationState::WaitingList, 2);
        $pending = $this->registration(RegistrationState::Pending);

        $this->leave($waiting, $way);
        $this->leave($pending, $way);

        $this->assertState(RegistrationState::Cancelled, $waiting);
        $this->assertState(RegistrationState::Cancelled, $pending);
        $this->assertState(RegistrationState::WaitingList, $behind);
        $this->assertSame(1, $behind->refresh()->position);
        Notification::assertNothingSent();
    }

    #[DataProvider('waysOfLeaving')]
    public function test_events_that_have_started_do_not_change(string $way): void
    {
        $this->event = $this->eventStarting('-1 hour');
        $attended = $this->registration(RegistrationState::Confirmed);
        $waiting = $this->registration(RegistrationState::WaitingList, 1);

        $this->leave($attended, $way);
        $this->leave($waiting, $way);

        $this->assertState(RegistrationState::Confirmed, $attended);
        $this->assertState(RegistrationState::WaitingList, $waiting);
    }

    public function test_every_event_to_come_is_released_at_once(): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $first = $this->registration(RegistrationState::WaitingList, 1);
        $this->event = $this->eventStarting('+2 weeks');
        $other = $this->registration(RegistrationState::Confirmed, user: $this->account($gone));
        $second = $this->registration(RegistrationState::WaitingList, 1);

        $this->leave($gone, 'deactivate');

        $this->assertState(RegistrationState::Cancelled, $other);
        $this->assertState(RegistrationState::Confirmed, $first);
        $this->assertState(RegistrationState::Confirmed, $second);
    }

    public function test_deactivating_erases_nothing_the_person_wrote(): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $written = ['notes' => 'Llego tarde', 'admin_notes' => 'Trae mesa', 'form_data' => ['diet' => 'Sin gluten'], 'form_questions' => ['diet' => ['label' => 'Alergias', 'type' => 'text']]];
        $gone->update($written);

        $this->leave($gone, 'deactivate');

        $this->assertState(RegistrationState::Cancelled, $gone);
        $this->assertSame($written, $gone->refresh()->only(array_keys($written)));
    }

    public function test_whoever_comes_back_signs_up_again(): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $this->leave($gone, 'deactivate');

        $this->account($gone)->restore();
        $this->assertState(RegistrationState::Cancelled, $gone);

        $this->actingAs($this->account($gone))->postJson("/eventos/{$this->event->id}/inscripcion")->assertCreated();
        $this->assertState(RegistrationState::Confirmed, $gone);

        // The same job once more, late: the account is there again, so its new spot stays
        $this->releaseAgain($gone);
        $this->assertState(RegistrationState::Confirmed, $gone);
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $this->registration(RegistrationState::WaitingList, 1);
        $this->registration(RegistrationState::WaitingList, 2);
        $this->leave($gone, 'deactivate');
        $before = EventRegistrationModel::query()->orderBy('id')->get()->toArray();

        $this->travel(5)->minutes();
        $this->releaseAgain($gone);

        $this->assertSame($before, EventRegistrationModel::query()->orderBy('id')->get()->toArray());
        Notification::assertCount(1);
    }

    public function test_a_retry_hands_out_the_spot_a_failed_run_had_freed(): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $next = $this->registration(RegistrationState::WaitingList, 1);
        // The first run released the spot and failed before anybody was moved up
        $this->leaveSilently($gone);
        $gone->update(['state' => RegistrationState::Cancelled, 'cancelled_at' => now(), 'spot_to_hand_out' => true]);

        $this->releaseAgain($gone);

        $this->assertState(RegistrationState::Confirmed, $next);
        $this->assertFalse($gone->refresh()->spot_to_hand_out);
    }

    public function test_each_event_hands_out_its_spots_in_a_job_of_its_own(): void
    {
        Queue::fake([HandOutFreedSpots::class]);
        $gone = $this->registration(RegistrationState::Confirmed);
        $events = [$this->event->id, $this->eventStarting('+2 weeks')->id];
        EventRegistrationModel::query()->create(['event_id' => $events[1], 'user_id' => $gone->user_id, 'state' => RegistrationState::Confirmed]);

        $this->leave($gone, 'deactivate');

        $this->assertEqualsCanonicalizing($events, Queue::pushed(HandOutFreedSpots::class)->pluck('eventId')->all());
        $job = new HandOutFreedSpots($this->event->id);
        $this->assertSame([3, [30, 120]], [$job->tries, $job->backoff]);
        $listener = $this->app->make(ReleaseSpotsOfGoneAccount::class);
        $this->assertSame([3, [30, 120]], [$listener->tries(), $listener->backoff()]);
    }

    public function test_a_spot_that_could_not_be_handed_out_waits_for_the_retry(): void
    {
        Queue::fake([HandOutFreedSpots::class]);
        $gone = $this->registration(RegistrationState::Confirmed);
        $next = $this->registration(RegistrationState::WaitingList, 1);
        $this->leave($gone, 'deactivate');
        $job = new HandOutFreedSpots($this->event->id);
        $broken = $this->createStub(WaitingListServiceInterface::class);
        $broken->method('fillFreeSpots')->willThrowException(new RuntimeException('The database went away'));

        try {
            $job->handle($this->app->make(EventRegistrationRepositoryInterface::class), $broken, $this->app->make(PublishedEventCheckerInterface::class));
            $this->fail('The job should have failed');
        } catch (RuntimeException $exception) {
            $this->assertSame('The database went away', $exception->getMessage());
        }

        $this->assertTrue($gone->refresh()->spot_to_hand_out);

        // Even if the person came back meanwhile: the spot is no longer theirs
        $this->account($gone)->restore();
        $this->app->call($job->handle(...));

        $this->assertState(RegistrationState::Confirmed, $next);
        $this->assertFalse($gone->refresh()->spot_to_hand_out);
    }

    public function test_a_spot_given_from_the_edit_dialog_counts_as_one(): void
    {
        $gone = $this->registration(RegistrationState::WaitingList, 1);
        $next = $this->registration(RegistrationState::WaitingList, 2);
        // The dialog changes the state alone: no confirmation date, and the old place stays
        $this->app->make(RegistrationEditor::class)->save($gone, ['state' => RegistrationState::Confirmed]);

        $this->leave($gone, 'deactivate');

        $this->assertState(RegistrationState::Confirmed, $next);
    }

    public function test_an_unpublished_event_frees_the_spot_and_gives_it_to_nobody_until_it_is_published_again(): void
    {
        $gone = $this->registration(RegistrationState::Confirmed);
        $waitingToo = $this->registration(RegistrationState::WaitingList, 1);
        $next = $this->registration(RegistrationState::WaitingList, 2);
        $this->event->update(['is_published' => false]);

        $this->leave($gone, 'deactivate');
        $this->leave($waitingToo, 'deactivate');

        $this->assertState(RegistrationState::Cancelled, $gone);
        $this->assertState(RegistrationState::WaitingList, $next);
        $this->assertSame(1, $next->refresh()->position);
        Notification::assertNothingSent();

        $this->event->update(['is_published' => true]);

        $this->assertState(RegistrationState::Confirmed, $next);
        Notification::assertSentToTimes($this->account($next), WaitingListPromotedNotification::class, 1);
        $this->assertFalse($gone->refresh()->spot_to_hand_out);
    }

    public function test_a_spot_already_dealt_with_is_not_handed_out_when_the_event_is_published(): void
    {
        EventRegistrationConfigModel::query()->findOrFail($this->event->id)->update(['max_participants' => 2]);
        $gone = $this->registration(RegistrationState::Confirmed);
        $moved = $this->registration(RegistrationState::Confirmed);
        $waiting = $this->registration(RegistrationState::WaitingList, 1);
        $this->event->update(['is_published' => false]);
        $this->leave($gone, 'deactivate');
        $this->assertTrue($gone->refresh()->spot_to_hand_out);

        // The staff gives the freed spot by hand, and later leaves another one free on purpose
        $staff = $this->app->make(EventRegistrationServiceInterface::class);
        $staff->confirm($waiting->id);
        $staff->moveToWaitingList($moved->id);
        $this->event->update(['is_published' => true]);

        $this->assertState(RegistrationState::Confirmed, $waiting);
        $this->assertState(RegistrationState::WaitingList, $moved);
        $this->assertFalse($gone->refresh()->spot_to_hand_out);
    }

    public function test_publishing_moves_nobody_up_when_no_spot_is_waiting(): void
    {
        $this->event->update(['is_published' => false]);
        // Put there by the staff, who left the spot free on purpose
        $moved = $this->registration(RegistrationState::WaitingList, 1);

        $this->event->update(['is_published' => true]);

        $this->assertState(RegistrationState::WaitingList, $moved);
        Notification::assertNothingSent();
    }

    /**
     * Whether there is a spot to give is asked by the job, once the event is published for
     * everybody: an account that goes meanwhile still finds it unpublished and leaves its spot marked.
     */
    public function test_publishing_always_leaves_it_to_the_job(): void
    {
        $this->event->update(['is_published' => false]);
        Queue::fake();

        $this->event->update(['title' => 'Otro título']);
        Queue::assertNotPushed(HandOutFreedSpots::class);

        $this->event->update(['is_published' => true]);
        Queue::assertPushed(HandOutFreedSpots::class, fn (HandOutFreedSpots $job): bool => $job->eventId === $this->event->id && $job->afterCommit === true);
    }

    /**
     * @return array<string, array{RegistrationState, int|null}>
     */
    public static function registrationsWithoutASpot(): array
    {
        return ['waiting' => [RegistrationState::WaitingList, 1], 'pending' => [RegistrationState::Pending, null]];
    }

    #[DataProvider('registrationsWithoutASpot')]
    public function test_whoever_had_no_spot_frees_none(RegistrationState $state, ?int $position): void
    {
        $gone = $this->registration($state, $position);
        // Put there by the staff, who left the spot free on purpose
        $moved = $this->registration(RegistrationState::WaitingList, ($position ?? 0) + 1);

        $this->leave($gone, 'deactivate');

        $this->assertState(RegistrationState::Cancelled, $gone);
        $this->assertState(RegistrationState::WaitingList, $moved);
        $this->assertSame(1, $moved->refresh()->position);

        // Nor does a second run take it for one that had a spot
        $this->releaseAgain($gone);

        $this->assertState(RegistrationState::WaitingList, $moved);
    }

    public function test_an_event_left_before_is_not_touched(): void
    {
        $gone = $this->registration(RegistrationState::Cancelled);
        $gone->update(['cancelled_at' => now()->subDay()]);
        // Put there by the staff, who left the spot free on purpose
        $moved = $this->registration(RegistrationState::WaitingList, 1);

        $this->leave($gone, 'deactivate');

        $this->assertState(RegistrationState::WaitingList, $moved);
    }

    public function test_the_waiting_list_passes_over_accounts_that_were_already_gone(): void
    {
        EventRegistrationConfigModel::query()->findOrFail($this->event->id)->update(['max_participants' => 3]);
        $deactivated = $this->registration(RegistrationState::WaitingList, 1);
        $first = $this->registration(RegistrationState::WaitingList, 2);
        $anonymized = $this->registration(RegistrationState::WaitingList, 3);
        $second = $this->registration(RegistrationState::WaitingList, 4);
        $third = $this->registration(RegistrationState::WaitingList, 5);
        $this->leaveSilently($deactivated);
        UserModel::query()->whereKey($anonymized->user_id)->update(['anonymized_at' => now()]);

        $promoted = $this->app->make(WaitingListServiceInterface::class)->fillFreeSpots($this->event->id);

        $this->assertSame(3, $promoted);
        foreach ([$first, $second, $third] as $registration) {
            $this->assertState(RegistrationState::Confirmed, $registration);
        }
        $this->assertState(RegistrationState::WaitingList, $deactivated);
        $this->assertState(RegistrationState::WaitingList, $anonymized);
    }

    public function test_a_list_with_nobody_left_gives_no_spot(): void
    {
        $gone = $this->registration(RegistrationState::WaitingList, 1);
        $this->leaveSilently($gone);
        $waitingList = $this->app->make(WaitingListServiceInterface::class);

        $this->assertSame(0, $waitingList->fillFreeSpots($this->event->id));
        $this->assertNull($waitingList->promoteNext($this->event->id));
        $this->assertState(RegistrationState::WaitingList, $gone);
    }

    public function test_a_person_cancelling_gives_the_spot_to_somebody_who_is_still_there(): void
    {
        $leaving = $this->registration(RegistrationState::Confirmed);
        $gone = $this->registration(RegistrationState::WaitingList, 1);
        $next = $this->registration(RegistrationState::WaitingList, 2);
        $this->leaveSilently($gone);

        $this->app->make(EventRegistrationServiceInterface::class)->cancel($this->event->id, $leaving->user_id);

        $this->assertState(RegistrationState::Confirmed, $next);
    }

    public function test_the_release_is_queued_after_the_commit(): void
    {
        Queue::fake();
        $gone = $this->registration(RegistrationState::Confirmed);

        $this->account($gone)->delete();

        Queue::assertPushed(CallQueuedListener::class, static fn (CallQueuedListener $job): bool => $job->class === ReleaseSpotsOfGoneAccount::class && $job->afterCommit === true);
        $this->assertState(RegistrationState::Confirmed, $gone);
    }

    private function eventStarting(string $when): EventModel
    {
        $event = EventModel::factory()->published()->create([
            'start_date' => now()->modify($when),
            'end_date' => now()->modify($when)->addHours(4),
        ]);
        EventRegistrationConfigModel::query()->create([
            'event_id' => $event->id,
            'registration_enabled' => true,
            'max_participants' => 1,
            'waiting_list_enabled' => true,
        ]);

        return $event;
    }

    private function registration(RegistrationState $state, ?int $position = null, ?UserModel $user = null): EventRegistrationModel
    {
        return EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => ($user ?? UserModel::factory()->create())->id,
            'state' => $state,
            'position' => $position,
            'confirmed_at' => $state === RegistrationState::Confirmed ? now() : null,
        ]);
    }

    private function account(EventRegistrationModel $registration): UserModel
    {
        return UserModel::query()->withTrashed()->findOrFail($registration->user_id);
    }

    private function leave(EventRegistrationModel $registration, string $way): void
    {
        if ($way !== 'anonymize') {
            $this->account($registration)->delete();
        }

        if ($way !== 'deactivate') {
            $this->app->make(UserServiceInterface::class)->anonymize($registration->user_id);
        }
    }

    /** As accounts that went before the module listened: no event */
    private function leaveSilently(EventRegistrationModel $registration): void
    {
        UserModel::query()->whereKey($registration->user_id)->update(['deleted_at' => now()]);
    }

    private function releaseAgain(EventRegistrationModel $registration): void
    {
        $this->app->make(ReleaseSpotsOfGoneAccount::class)->handle(new UserDeactivated($registration->user_id));
    }

    private function assertState(RegistrationState $state, EventRegistrationModel $registration): void
    {
        $this->assertSame($state, $registration->refresh()->state);
    }
}
