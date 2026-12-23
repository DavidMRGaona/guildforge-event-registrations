<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Exceptions\AccountUnavailableException;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A sign-up that reaches the server while its account is being erased (event-registrations#159):
 * once the account is anonymized or deactivated, nothing a person typed is written for it.
 */
final class SigningUpWhileLeavingTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    private UserModel $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
        ]);
        EventRegistrationConfigModel::query()->create(['event_id' => $this->event->id, 'registration_enabled' => true, 'max_participants' => 5]);
        $this->user = UserModel::factory()->create();
    }

    public function test_an_anonymized_account_cannot_sign_up(): void
    {
        $this->anonymize();

        $this->assertRefused(fn () => $this->signUp());

        $this->assertSame(0, EventRegistrationModel::query()->count());
    }

    public function test_a_deactivated_account_cannot_sign_up(): void
    {
        $this->user->delete();

        $this->assertRefused(fn () => $this->signUp());

        $this->assertSame(0, EventRegistrationModel::query()->count());
    }

    public function test_an_anonymized_account_cannot_sign_up_again(): void
    {
        $this->cancelledRegistration();
        $this->anonymize();

        $this->assertRefused(fn () => $this->signUp());

        $this->assertStillCancelledAndEmpty();
    }

    public function test_an_anonymized_account_cannot_join_the_waiting_list(): void
    {
        $this->anonymize();

        $this->assertRefused(fn () => $this->app->make(WaitingListServiceInterface::class)
            ->addToWaitingList($this->event->id, $this->user->id, ['diet' => 'Sin gluten']));

        $this->assertSame(0, EventRegistrationModel::query()->count());
    }

    public function test_an_anonymized_account_cannot_join_the_waiting_list_again(): void
    {
        $registration = $this->cancelledRegistration();
        $existing = $this->app->make(EventRegistrationRepositoryInterface::class)->findByUserAndEvent($this->user->id, $this->event->id);
        $this->anonymize();

        $this->assertRefused(fn () => $this->app->make(WaitingListServiceInterface::class)
            ->addToWaitingList($this->event->id, $this->user->id, ['diet' => 'Sin gluten'], $existing));

        $this->assertStillCancelledAndEmpty();
    }

    public function test_the_web_answers_that_the_account_is_no_longer_active(): void
    {
        // Signed in before the account was anonymized
        $this->actingAs($this->user);
        $this->anonymize();

        $this->postJson("/eventos/{$this->event->id}/inscripcion", ['notes' => 'Llego tarde'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Tu cuenta ya no está activa.');
    }

    private function signUp(): void
    {
        $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO(
            eventId: $this->event->id,
            userId: $this->user->id,
            notes: 'Llego tarde',
        ));
    }

    private function cancelledRegistration(): EventRegistrationModel
    {
        return EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => $this->user->id,
            'state' => RegistrationState::Cancelled,
            'notes' => 'Antigua',
        ]);
    }

    private function anonymize(): void
    {
        $this->app->make(UserServiceInterface::class)->anonymize($this->user->id);
    }

    private function assertRefused(Closure $attempt): void
    {
        try {
            $attempt();
            $this->fail('Signing up should have been refused');
        } catch (AccountUnavailableException) {
            $this->addToAssertionCount(1);
        }
    }

    private function assertStillCancelledAndEmpty(): void
    {
        $row = EventRegistrationModel::query()->sole();
        $this->assertSame(RegistrationState::Cancelled, $row->state);
        $this->assertNull($row->notes);
        $this->assertNull($row->form_data);
    }
}
