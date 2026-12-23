<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Integration\Services;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\EventRegistrations\Application\DTOs\EventRegistrationResponseDTO;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Exceptions\EventFullException;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationEditor;
use Modules\EventRegistrations\Tests\Support\TwoConnections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Two changes of the same event at once (event-registrations#174), on two real connections: the
 * second one waits for the event before counting anything, and counts what the first one left.
 */
// Skipped before anything boots: with no wrapping transaction, booting on SQLite would leave the
// in-memory database marked as migrated for the next test classes
#[RequiresEnvironmentVariable('DB_CONNECTION', 'pgsql')]
final class CapacityRaceTest extends ModuleTestCase
{
    use RefreshDatabase;
    use TwoConnections;

    private const string EVENT_LOCK = 'from "events" where "id" in (?) order by "id" asc for no key update';

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
        ]);
        $this->configure(['max_participants' => 1, 'waiting_list_enabled' => true]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function waysToTakeASpot(): array
    {
        return [
            'signing up' => ['signUp'],
            'moving up from the waiting list' => ['fill'],
            'confirming in the panel' => ['confirm'],
            'confirming several in the panel' => ['confirmMany'],
            'editing the state in the panel' => ['edit'],
        ];
    }

    #[DataProvider('waysToTakeASpot')]
    public function test_whoever_signs_up_while_the_last_spot_is_taken_goes_to_the_waiting_list(string $way): void
    {
        $waiting = $way === 'signUp' ? null : $this->registration(RegistrationState::WaitingList, 1);
        $newcomer = UserModel::factory()->create();

        DB::beginTransaction();
        $this->take($way, $waiting);

        $this->assertWaitsFor(self::EVENT_LOCK, fn () => $this->signUp($newcomer));
        DB::commit();
        $registration = $this->onSecond(fn () => $this->signUp($newcomer));

        $this->assertSame(RegistrationState::WaitingList, $registration->state);
        $this->assertSame(1, $this->total(RegistrationState::Confirmed));
    }

    public function test_whoever_signs_up_while_the_last_spot_is_taken_is_told_it_is_full_without_a_waiting_list(): void
    {
        $this->configure(['waiting_list_enabled' => false]);
        $newcomer = UserModel::factory()->create();

        DB::beginTransaction();
        $this->signUp();
        $this->assertWaitsFor(self::EVENT_LOCK, fn () => $this->signUp($newcomer));
        DB::commit();

        $this->expectException(EventFullException::class);
        $this->onSecond(fn () => $this->signUp($newcomer));
    }

    #[DataProvider('waysToTakeASpot')]
    public function test_nobody_gets_the_spot_a_sign_up_was_taking(string $way): void
    {
        $waiting = $this->registration(RegistrationState::WaitingList, 1);
        $attempt = fn () => $this->take($way, $waiting);

        DB::beginTransaction();
        $this->signUp();
        $this->assertWaitsFor(self::EVENT_LOCK, $attempt);
        DB::commit();

        try {
            $this->onSecond($attempt);
        } catch (EventFullException) {
            $this->assertSame('confirm', $way);
        }

        // The edit dialog does not look at the spots, on purpose: the help guide says so
        $this->assertSame($way === 'edit' ? 2 : 1, $this->total(RegistrationState::Confirmed));
    }

    public function test_the_last_place_of_the_waiting_list_is_not_given_twice(): void
    {
        $this->configure(['max_waiting_list' => 1]);
        $this->registration(RegistrationState::Confirmed);
        $late = UserModel::factory()->create();

        DB::beginTransaction();
        $this->signUp();
        $this->assertWaitsFor(self::EVENT_LOCK, fn () => $this->signUp($late));
        DB::commit();

        try {
            $this->onSecond(fn () => $this->signUp($late));
            $this->fail('The waiting list was full');
        } catch (EventFullException) {
            $this->assertSame(1, $this->total(RegistrationState::WaitingList));
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function waysToTheEndOfTheList(): array
    {
        return ['signing up' => ['signUp'], 'moving there in the panel' => ['move'], 'editing the state in the panel' => ['editIntoTheList']];
    }

    #[DataProvider('waysToTheEndOfTheList')]
    public function test_two_people_never_get_the_same_place_in_the_waiting_list(string $way): void
    {
        // Over the limit, so moving one of them out frees no spot
        $this->registration(RegistrationState::Confirmed);
        $moved = $this->registration(RegistrationState::Confirmed);
        $this->registration(RegistrationState::WaitingList, 1);
        $last = UserModel::factory()->create();

        DB::beginTransaction();
        match ($way) {
            'signUp' => $this->signUp(),
            'move' => $this->service()->moveToWaitingList($moved->id),
            default => $this->app->make(RegistrationEditor::class)->save($moved, ['state' => RegistrationState::WaitingList]),
        };
        $this->assertWaitsFor(self::EVENT_LOCK, fn () => $this->signUp($last));
        DB::commit();
        $this->onSecond(fn () => $this->signUp($last));

        $this->assertSame([1, 2, 3], EventRegistrationModel::query()->where('state', RegistrationState::WaitingList)->orderBy('position')->pluck('position')->all());
        $this->assertSame(3, EventRegistrationModel::query()->where('user_id', $last->id)->sole()->position);
    }

    public function test_renumbering_the_list_waits_for_whoever_is_joining_it(): void
    {
        $this->registration(RegistrationState::Confirmed);
        $this->registration(RegistrationState::WaitingList, 3);
        $renumber = fn () => $this->app->make(WaitingListServiceInterface::class)->recalculatePositions($this->event->id);

        DB::beginTransaction();
        $this->signUp();
        $this->assertWaitsFor(self::EVENT_LOCK, $renumber);
        DB::commit();
        $this->onSecond($renumber);

        $this->assertSame([1, 2], EventRegistrationModel::query()->where('state', RegistrationState::WaitingList)->orderBy('position')->pluck('position')->all());
    }

    public function test_cancelling_while_moving_up_gives_the_spot_to_the_next_person(): void
    {
        $leaving = $this->registration(RegistrationState::WaitingList, 1);
        $next = $this->registration(RegistrationState::WaitingList, 2);
        $cancel = fn () => $this->service()->cancel($this->event->id, $leaving->user_id);

        DB::beginTransaction();
        $this->take('fill', $leaving);
        $this->assertWaitsFor(self::EVENT_LOCK, $cancel);
        DB::commit();
        $this->onSecond($cancel);

        $this->assertSame(RegistrationState::Cancelled, $leaving->refresh()->state);
        $this->assertSame(RegistrationState::Confirmed, $next->refresh()->state);
    }

    public function test_signing_up_takes_the_account_before_the_event(): void
    {
        $user = UserModel::factory()->create();
        DB::beginTransaction();
        DB::table('events')->where('id', $this->event->id)->lock('for no key update')->get();
        DB::table('users')->where('id', $user->id)->lock('for no key update')->get();

        // Both are held: it stops at the first one it asks for
        $this->assertWaitsFor('from "users"', fn () => $this->signUp($user));
    }

    public function test_another_event_does_not_wait(): void
    {
        $other = EventModel::factory()->published()->create(['start_date' => now()->addWeek(), 'end_date' => now()->addWeek()->addHours(4)]);
        EventRegistrationConfigModel::query()->create(['event_id' => $other->id, 'registration_enabled' => true, 'max_participants' => 1]);
        $user = UserModel::factory()->create();

        DB::beginTransaction();
        $this->signUp();
        $registration = $this->onSecond(fn () => $this->service()->register(new RegisterToEventDTO(eventId: $other->id, userId: $user->id)));

        $this->assertSame(RegistrationState::Confirmed, $registration->state);
    }

    private function take(string $way, ?EventRegistrationModel $waiting): mixed
    {
        return match ($way) {
            'signUp' => $this->signUp(),
            'fill' => $this->app->make(WaitingListServiceInterface::class)->fillFreeSpots($this->event->id),
            'confirm' => $this->service()->confirm((string) $waiting?->id),
            'confirmMany' => $this->service()->confirmMany([(string) $waiting?->id]),
            default => $this->app->make(RegistrationEditor::class)->save(EventRegistrationModel::query()->findOrFail($waiting?->id), ['state' => RegistrationState::Confirmed]),
        };
    }

    private function signUp(?UserModel $user = null): EventRegistrationResponseDTO
    {
        return $this->service()->register(new RegisterToEventDTO(
            eventId: $this->event->id,
            userId: ($user ?? UserModel::factory()->create())->id,
        ));
    }

    private function service(): EventRegistrationServiceInterface
    {
        return $this->app->make(EventRegistrationServiceInterface::class);
    }

    private function registration(RegistrationState $state, ?int $position = null): EventRegistrationModel
    {
        return EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => UserModel::factory()->create()->id,
            'state' => $state,
            'position' => $position,
        ]);
    }

    private function total(RegistrationState $state): int
    {
        return EventRegistrationModel::query()->where('event_id', $this->event->id)->where('state', $state)->count();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function configure(array $values): void
    {
        EventRegistrationConfigModel::query()->updateOrCreate(['event_id' => $this->event->id], ['registration_enabled' => true, ...$values]);
    }
}
