<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Integration\Analytics;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Notification;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\MembershipCheckerInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\EventRegistrationsServiceProvider;
use Tests\Support\Analytics\FakeUsagePublisher;
use Tests\Support\Analytics\InteractsWithUsageEvents;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the module tells the usage analytics: only what people do on the web, plus the promotion
 * from the waiting list. What the staff does from the panel is counted by the panel's own events.
 */
final class UsageEventsTest extends ModuleTestCase
{
    use InteractsWithUsageEvents;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private FakeUsagePublisher $usage;

    private EventRegistrationServiceInterface $service;

    private EventRegistrationRepositoryInterface $registrations;

    private EventRegistrationConfigRepositoryInterface $configs;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->usage = $this->fakeUsageEvents();
        $this->service = $this->app->make(EventRegistrationServiceInterface::class);
        $this->registrations = $this->app->make(EventRegistrationRepositoryInterface::class);
        $this->configs = $this->app->make(EventRegistrationConfigRepositoryInterface::class);
    }

    public function test_the_declarations_are_valid(): void
    {
        $this->assertUsageEventsAreValid(new EventRegistrationsServiceProvider($this->app));
    }

    public function test_an_automatic_registration_counts_a_confirmation_from_the_web(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 10);

        $this->service->register(new RegisterToEventDTO(eventId: $eventId, userId: $this->newUser()));

        $this->usage->assertRecorded('event-registrations.registration.confirmed', [
            'source' => 'registration',
            'members_only' => false,
            'requires_confirmation' => false,
            'requires_payment' => false,
            'capacity_bucket' => '6-20',
            'limited' => true,
        ]);
        $this->usage->assertNotRecorded('event-registrations.registration.requested');
        $this->usage->assertNotRecorded('event-registrations.registration.waitlisted');
        $this->usage->assertNothingUndeclared();
    }

    public function test_an_event_without_limit_omits_the_capacity_bucket(): void
    {
        $eventId = $this->eventWithConfig(requiresPayment: true, membersOnly: false);

        $this->service->register(new RegisterToEventDTO(eventId: $eventId, userId: $this->newUser()));

        $this->usage->assertRecorded('event-registrations.registration.confirmed', [
            'source' => 'registration',
            'members_only' => false,
            'requires_confirmation' => false,
            'requires_payment' => true,
            'limited' => false,
        ]);
        $this->usage->assertNothingUndeclared();
    }

    public function test_a_registration_that_needs_confirmation_counts_a_request_not_a_confirmation(): void
    {
        $eventId = $this->eventWithConfig(requiresConfirmation: true);

        $this->service->register(new RegisterToEventDTO(eventId: $eventId, userId: $this->newUser()));

        $this->usage->assertRecorded('event-registrations.registration.requested', [
            'members_only' => false,
            'requires_confirmation' => true,
            'requires_payment' => false,
            'limited' => false,
        ]);
        $this->usage->assertNotRecorded('event-registrations.registration.confirmed');
        $this->usage->assertNothingUndeclared();
    }

    public function test_joining_the_waiting_list_counts_a_waitlist_entry(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $this->save($eventId, RegistrationState::Confirmed);

        $this->service->register(new RegisterToEventDTO(eventId: $eventId, userId: $this->newUser()));

        $this->usage->assertRecorded('event-registrations.registration.waitlisted', [
            'capacity_bucket' => '1',
            'limited' => true,
        ]);
        $this->usage->assertNotRecorded('event-registrations.registration.confirmed');
        $this->usage->assertNotRecorded('event-registrations.registration.requested');
        $this->usage->assertNothingUndeclared();
    }

    public function test_cancelling_counts_the_state_it_was_in(): void
    {
        $eventId = $this->eventWithConfig();
        $userId = $this->save($eventId, RegistrationState::Pending)->userId();

        $this->service->cancel($eventId, $userId);

        $this->usage->assertRecorded('event-registrations.registration.cancelled', ['previous_state' => 'pending']);
        $this->usage->assertNotRecorded('event-registrations.registration.promoted');
        $this->usage->assertNothingUndeclared();
    }

    public function test_a_cancellation_that_frees_a_spot_counts_the_promotion_and_its_confirmation(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $confirmed = $this->save($eventId, RegistrationState::Confirmed);
        $this->save($eventId, RegistrationState::WaitingList, position: 1);

        $this->service->cancel($eventId, $confirmed->userId());

        $this->usage->assertRecorded('event-registrations.registration.cancelled', ['previous_state' => 'confirmed']);
        $this->usage->assertRecorded('event-registrations.registration.promoted', ['trigger' => 'cancellation']);
        $this->usage->assertRecorded('event-registrations.registration.confirmed', [
            'source' => 'waiting_list_promotion',
            'members_only' => false,
            'requires_confirmation' => false,
            'requires_payment' => false,
            'capacity_bucket' => '1',
            'limited' => true,
        ]);
        $this->usage->assertNothingUndeclared();
    }

    public function test_a_rejection_that_frees_a_spot_counts_a_promotion_by_rejection_only(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $confirmed = $this->save($eventId, RegistrationState::Confirmed);
        $this->save($eventId, RegistrationState::WaitingList, position: 1);

        $this->service->reject($confirmed->id()->value);

        $this->usage->assertRecorded('event-registrations.registration.promoted', ['trigger' => 'rejection']);
        $this->usage->assertRecorded('event-registrations.registration.confirmed');
        $this->usage->assertNotRecorded('event-registrations.registration.cancelled');
        $this->usage->assertNothingUndeclared();
    }

    public function test_a_bulk_rejection_counts_a_promotion_by_rejection(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $confirmed = $this->save($eventId, RegistrationState::Confirmed);
        $this->save($eventId, RegistrationState::WaitingList, position: 1);

        $this->service->rejectMany([$confirmed->id()->value]);

        $this->usage->assertRecorded('event-registrations.registration.promoted', ['trigger' => 'rejection']);
        $this->usage->assertNothingUndeclared();
    }

    public function test_moving_a_registration_to_the_waiting_list_counts_a_staff_promotion_only(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $confirmed = $this->save($eventId, RegistrationState::Confirmed);
        $this->save($eventId, RegistrationState::WaitingList, position: 1);

        $this->service->moveToWaitingList($confirmed->id()->value);

        $this->usage->assertRecorded('event-registrations.registration.promoted', ['trigger' => 'staff_change']);
        $this->usage->assertNotRecorded('event-registrations.registration.waitlisted');
        $this->usage->assertNotRecorded('event-registrations.registration.cancelled');
        $this->usage->assertNothingUndeclared();
    }

    public function test_the_staff_confirming_or_rejecting_counts_nothing_by_itself(): void
    {
        $eventId = $this->eventWithConfig(requiresConfirmation: true);
        $first = $this->save($eventId, RegistrationState::Pending);
        $second = $this->save($eventId, RegistrationState::Pending);
        $third = $this->save($eventId, RegistrationState::Pending);

        $this->service->confirm($first->id()->value);
        $this->service->confirmMany([$second->id()->value]);
        $this->service->reject($third->id()->value);

        $this->usage->assertNothingRecorded();
    }

    public function test_a_members_only_event_reports_it(): void
    {
        $eventId = $this->eventWithConfig(membersOnly: true);
        $this->app->instance(MembershipCheckerInterface::class, new class implements MembershipCheckerInterface
        {
            public function isMember(string $userId): bool
            {
                return true;
            }
        });

        $this->app->make(EventRegistrationServiceInterface::class)
            ->register(new RegisterToEventDTO(eventId: $eventId, userId: $this->newUser()));

        $this->usage->assertRecorded('event-registrations.registration.confirmed', [
            'source' => 'registration',
            'members_only' => true,
            'requires_confirmation' => false,
            'requires_payment' => false,
            'limited' => false,
        ]);
    }

    public function test_leaving_the_waiting_list_counts_a_cancellation_and_no_promotion(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $this->save($eventId, RegistrationState::Confirmed);
        $waiting = $this->save($eventId, RegistrationState::WaitingList, position: 1);

        $this->service->cancel($eventId, $waiting->userId());

        $this->usage->assertRecorded('event-registrations.registration.cancelled', ['previous_state' => 'waiting_list']);
        $this->usage->assertNotRecorded('event-registrations.registration.promoted');
        $this->usage->assertNothingUndeclared();
    }

    public function test_the_panels_changes_promote_as_staff_changes_and_record_nothing_web_only(): void
    {
        $eventId = $this->eventWithConfig(maxParticipants: 1);
        $this->save($eventId, RegistrationState::WaitingList, position: 1);

        // What the registrations list calls after editing or deleting a row (single or bulk)
        $this->app->make(WaitingListServiceInterface::class)->fillFreeSpots($eventId);

        $this->usage->assertRecorded('event-registrations.registration.promoted', ['trigger' => 'staff_change']);
        $this->usage->assertNotRecorded('event-registrations.registration.requested');
        $this->usage->assertNotRecorded('event-registrations.registration.waitlisted');
        $this->usage->assertNotRecorded('event-registrations.registration.cancelled');
        $this->usage->assertNothingUndeclared();
    }

    private function newUser(): string
    {
        return UserModel::factory()->create()->id;
    }

    private function eventWithConfig(
        ?int $maxParticipants = null,
        bool $requiresConfirmation = false,
        bool $requiresPayment = false,
        bool $membersOnly = false,
    ): string {
        $eventId = (string) EventModel::factory()->published()->create([
            'start_date' => now()->addDays(10),
            'end_date' => now()->addDays(10)->addHours(4),
        ])->id;

        $this->configs->save(new EventRegistrationConfig(
            eventId: $eventId,
            maxParticipants: $maxParticipants,
            waitingListEnabled: true,
            requiresConfirmation: $requiresConfirmation,
            requiresPayment: $requiresPayment,
            membersOnly: $membersOnly,
        ));

        return $eventId;
    }

    private function save(string $eventId, RegistrationState $state, ?int $position = null): EventRegistration
    {
        $registration = new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: $eventId,
            userId: $this->newUser(),
            state: $state,
            position: $position,
        );
        $this->registrations->save($registration);

        return $registration;
    }
}
