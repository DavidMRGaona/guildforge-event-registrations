<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Http;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Notification;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The notes of whoever goes straight to the waiting list are kept like any other registration's,
 * and stay there once the person gets a spot (event-registrations#165).
 */
final class WaitingListNotesTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    private UserModel $attendee;

    private UserModel $user;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
        ]);
        EventRegistrationConfigModel::query()->create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'max_participants' => 1,
            'waiting_list_enabled' => true,
        ]);
        $this->attendee = UserModel::factory()->create();
        EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => $this->attendee->id,
            'state' => RegistrationState::Confirmed,
            'confirmed_at' => now(),
        ]);
        $this->user = UserModel::factory()->create();
    }

    public function test_going_straight_to_the_waiting_list_keeps_the_notes(): void
    {
        $this->joinWaitingList('Llego a las siete');

        $this->assertSame('Llego a las siete', $this->registration()->notes);
    }

    public function test_joining_again_after_cancelling_keeps_the_new_notes(): void
    {
        EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => $this->user->id,
            'state' => RegistrationState::Cancelled,
            'cancelled_at' => now(),
            'notes' => 'Las de antes',
        ]);

        $this->joinWaitingList('Llego a las siete');

        $this->assertSame('Llego a las siete', $this->registration()->notes);
    }

    public function test_the_notes_are_still_there_once_the_person_gets_a_spot(): void
    {
        $this->joinWaitingList('Llego a las siete');

        $this->actingAs($this->attendee)
            ->deleteJson("/eventos/{$this->event->id}/inscripcion")
            ->assertOk();

        $registration = $this->registration();
        $this->assertSame(RegistrationState::Confirmed, $registration->state);
        $this->assertSame('Llego a las siete', $registration->notes);
    }

    private function joinWaitingList(string $notes): void
    {
        $this->actingAs($this->user)
            ->postJson("/eventos/{$this->event->id}/inscripcion", ['notes' => $notes])
            ->assertCreated()
            ->assertJsonPath('data.state', RegistrationState::WaitingList->value);
    }

    private function registration(): EventRegistrationModel
    {
        return EventRegistrationModel::query()->where('user_id', $this->user->id)->sole();
    }
}
