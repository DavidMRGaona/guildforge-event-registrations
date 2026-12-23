<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Filament;

use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationsRelationManager;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationEditor;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The state set with "Editar" leaves the place in the line and the dates as the action would
 * (event-registrations#175), and tells nobody.
 */
final class EditedStateTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        // Away from the nights the clocks change (RegistrationAcrossDaylightSavingTest)
        $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00:00'));
        $this->registerOnAdminPanel();
        $this->actingAsPanelAdmin();

        $this->event = EventModel::factory()->create(['start_date' => now()->addWeek(), 'end_date' => now()->addWeek()->addHours(4)]);
        EventRegistrationConfigModel::create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'max_participants' => 10,
            // Nobody goes up on their own: what is looked at here is the edited row
            'waiting_list_enabled' => false,
        ]);
    }

    /**
     * @return iterable<string, array{RegistrationState, string, RegistrationState}>
     */
    public static function actions(): iterable
    {
        yield 'confirm a pending one' => [RegistrationState::Pending, 'confirm', RegistrationState::Confirmed];
        yield 'confirm one waiting' => [RegistrationState::WaitingList, 'confirm', RegistrationState::Confirmed];
        yield 'reject a pending one' => [RegistrationState::Pending, 'reject', RegistrationState::Rejected];
        yield 'reject one waiting' => [RegistrationState::WaitingList, 'reject', RegistrationState::Rejected];
        yield 'reject a confirmed one' => [RegistrationState::Confirmed, 'reject', RegistrationState::Rejected];
        yield 'move a confirmed one to the list' => [RegistrationState::Confirmed, 'moveToWaitingList', RegistrationState::WaitingList];
    }

    #[DataProvider('actions')]
    public function test_editing_leaves_the_registration_as_the_action_does(RegistrationState $from, string $action, RegistrationState $to): void
    {
        $acted = $this->registration($from);
        $this->app->make(EventRegistrationServiceInterface::class)->{$action}((string) $acted->id);
        $expected = $this->whatIsLeft($acted);
        // The same event as the action found it
        $acted->delete();

        $edited = $this->registration($from);
        $this->edit($edited, $to);

        $this->assertSame($expected, $this->whatIsLeft($edited));
        $this->assertSame(
            [$to, $to === RegistrationState::WaitingList ? 1 : null, $to === RegistrationState::Confirmed],
            $this->whatIsLeft($edited),
        );
    }

    /** What no action does, and only the staff may: bring back one that was out */
    public function test_one_that_was_out_comes_back_without_what_it_had(): void
    {
        $cancelled = $this->registration(RegistrationState::Cancelled);
        $cancelled->update(['position' => 4, 'confirmed_at' => now()->subDay(), 'cancelled_at' => now()->subHour()]);

        $this->edit($cancelled, RegistrationState::Pending);

        $this->assertSame([RegistrationState::Pending, null, false], $this->whatIsLeft($cancelled));
        $this->assertNull($cancelled->refresh()->cancelled_at);

        $this->edit($cancelled, RegistrationState::Cancelled);

        $this->assertSame([RegistrationState::Cancelled, null, false], $this->whatIsLeft($cancelled));
        $this->assertNotNull($cancelled->refresh()->cancelled_at);
    }

    #[DataProvider('statesOutOfTheList')]
    public function test_whoever_was_behind_moves_up_when_someone_leaves_the_list(RegistrationState $to): void
    {
        $first = $this->registration(RegistrationState::WaitingList, 1);
        $second = $this->registration(RegistrationState::WaitingList, 2);
        $third = $this->registration(RegistrationState::WaitingList, 3);

        // The editor alone: the list is right as soon as it is saved, not once the panel is done
        $this->app->make(RegistrationEditor::class)->save($first, ['state' => $to->value]);

        $this->assertSame([1, 2], [$second->refresh()->position, $third->refresh()->position]);
        $this->assertNull($first->refresh()->position);
    }

    /**
     * @return iterable<string, array{RegistrationState}>
     */
    public static function statesOutOfTheList(): iterable
    {
        foreach (RegistrationState::cases() as $state) {
            if ($state !== RegistrationState::WaitingList) {
                yield $state->value => [$state];
            }
        }
    }

    public function test_editing_only_the_notes_leaves_the_place_and_the_dates_alone(): void
    {
        $confirmed = $this->registration(RegistrationState::Confirmed);
        $confirmed->update(['confirmed_at' => now()->subDays(3)]);
        $waiting = $this->registration(RegistrationState::WaitingList, 1);
        $this->registration(RegistrationState::WaitingList, 2);

        $this->edit($confirmed, RegistrationState::Confirmed, 'Trae mesa');
        $this->edit($waiting, RegistrationState::WaitingList, 'Llamar antes');

        $this->assertSame('Trae mesa', $confirmed->refresh()->admin_notes);
        $this->assertTrue($confirmed->confirmed_at?->equalTo(now()->subDays(3)));
        $this->assertSame('Llamar antes', $waiting->refresh()->admin_notes);
        $this->assertSame(1, $waiting->position);
    }

    public function test_the_spots_are_not_looked_at(): void
    {
        EventRegistrationConfigModel::query()->update(['max_participants' => 1]);
        $this->registration(RegistrationState::Confirmed);
        $waiting = $this->registration(RegistrationState::WaitingList, 1);

        $this->edit($waiting, RegistrationState::Confirmed);

        $this->assertSame([RegistrationState::Confirmed, null, true], $this->whatIsLeft($waiting));
    }

    #[DataProvider('actions')]
    public function test_editing_the_state_tells_nobody(RegistrationState $from, string $action, RegistrationState $to): void
    {
        $registration = $this->registration($from);

        $this->edit($registration, $to);

        Notification::assertNothingSent();
    }

    public function test_the_spot_left_by_an_edit_is_announced_once_and_only_to_whoever_gets_it(): void
    {
        EventRegistrationConfigModel::query()->update(['max_participants' => 1, 'waiting_list_enabled' => true]);
        $edited = $this->registration(RegistrationState::Confirmed);
        $next = $this->registration(RegistrationState::WaitingList, 1);
        $last = $this->registration(RegistrationState::WaitingList, 2);

        $this->edit($edited, RegistrationState::Rejected);

        $this->assertSame([RegistrationState::Confirmed, null, true], $this->whatIsLeft($next));
        $this->assertSame([RegistrationState::WaitingList, 1, false], $this->whatIsLeft($last));
        Notification::assertCount(1);
        Notification::assertSentTimes(WaitingListPromotedNotification::class, 1);
    }

    /**
     * @return array{RegistrationState, int|null, bool} the state, the place in the line and whether there is a date of confirmation
     */
    private function whatIsLeft(EventRegistrationModel $registration): array
    {
        $registration->refresh();

        return [$registration->state, $registration->position, $registration->confirmed_at !== null];
    }

    private function edit(EventRegistrationModel $registration, RegistrationState $state, ?string $notes = null): void
    {
        Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->callTableAction('edit', $registration, data: ['state' => $state->value, 'admin_notes' => $notes])
            ->assertHasNoErrors();
    }

    private function registration(RegistrationState $state, ?int $position = null): EventRegistrationModel
    {
        return EventRegistrationModel::create([
            'event_id' => $this->event->id,
            'user_id' => UserModel::factory()->create()->id,
            'state' => $state,
            'position' => $position ?? ($state === RegistrationState::WaitingList ? 1 : null),
            'confirmed_at' => $state === RegistrationState::Confirmed ? now() : null,
        ]);
    }
}
