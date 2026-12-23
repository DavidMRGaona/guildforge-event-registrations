<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Unit\Domain\Entities;

use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Exceptions\CannotCancelRegistrationException;
use Modules\EventRegistrations\Domain\Exceptions\InvalidRegistrationTransitionException;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventRegistrationTest extends TestCase
{
    private function createRegistration(RegistrationState $state = RegistrationState::Pending): EventRegistration
    {
        return new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: 'event-123',
            userId: 'user-456',
            state: $state,
        );
    }

    public function test_it_creates_registration_with_required_data(): void
    {
        $id = EventRegistrationId::generate();
        $registration = new EventRegistration(
            id: $id,
            eventId: 'event-123',
            userId: 'user-456',
        );

        $this->assertEquals($id, $registration->id());
        $this->assertEquals('event-123', $registration->eventId());
        $this->assertEquals('user-456', $registration->userId());
        $this->assertEquals(RegistrationState::Pending, $registration->state());
        $this->assertNull($registration->position());
        $this->assertEmpty($registration->formData());
    }

    public function test_it_confirms_registration(): void
    {
        $registration = $this->createRegistration();

        $registration->confirm();

        $this->assertEquals(RegistrationState::Confirmed, $registration->state());
        $this->assertNotNull($registration->confirmedAt());
        $this->assertNull($registration->position());
    }

    public function test_it_moves_to_waiting_list(): void
    {
        $registration = $this->createRegistration();

        $registration->moveToWaitingList(5);

        $this->assertEquals(RegistrationState::WaitingList, $registration->state());
        $this->assertEquals(5, $registration->position());
    }

    public function test_it_cancels_registration(): void
    {
        $registration = $this->createRegistration(RegistrationState::Confirmed);

        $registration->cancel();

        $this->assertEquals(RegistrationState::Cancelled, $registration->state());
        $this->assertNotNull($registration->cancelledAt());
    }

    public function test_it_throws_when_cancelling_already_cancelled(): void
    {
        $registration = $this->createRegistration(RegistrationState::Cancelled);

        $this->expectException(CannotCancelRegistrationException::class);
        $registration->cancel();
    }

    public function test_it_throws_when_cancelling_rejected(): void
    {
        $registration = $this->createRegistration(RegistrationState::Rejected);

        $this->expectException(CannotCancelRegistrationException::class);
        $registration->cancel();
    }

    public function test_it_rejects_registration(): void
    {
        $registration = $this->createRegistration();

        $registration->reject();

        $this->assertEquals(RegistrationState::Rejected, $registration->state());
    }

    public function test_it_promotes_from_waiting_list(): void
    {
        $registration = $this->createRegistration();
        $registration->moveToWaitingList(3);

        $registration->promoteFromWaitingList();

        $this->assertEquals(RegistrationState::Confirmed, $registration->state());
        $this->assertNull($registration->position());
        $this->assertNotNull($registration->confirmedAt());
    }

    public function test_promote_does_nothing_if_not_on_waiting_list(): void
    {
        $registration = $this->createRegistration(RegistrationState::Confirmed);

        $registration->promoteFromWaitingList();

        $this->assertEquals(RegistrationState::Confirmed, $registration->state());
    }

    public function test_it_updates_position(): void
    {
        $registration = $this->createRegistration();
        $registration->moveToWaitingList(5);

        $registration->updatePosition(3);

        $this->assertEquals(3, $registration->position());
    }

    public function test_it_updates_notes(): void
    {
        $registration = $this->createRegistration();

        $registration->updateNotes('My notes');

        $this->assertEquals('My notes', $registration->notes());
    }

    public function test_it_updates_admin_notes(): void
    {
        $registration = $this->createRegistration();

        $registration->updateAdminNotes('Admin notes');

        $this->assertEquals('Admin notes', $registration->adminNotes());
    }

    public function test_it_updates_form_data(): void
    {
        $registration = $this->createRegistration();

        $registration->updateFormData(['field1' => 'value1']);

        $this->assertEquals(['field1' => 'value1'], $registration->formData());
    }

    public function test_is_active_returns_true_only_for_confirmed(): void
    {
        $confirmed = $this->createRegistration(RegistrationState::Confirmed);
        $pending = $this->createRegistration(RegistrationState::Pending);

        $this->assertTrue($confirmed->isActive());
        $this->assertFalse($pending->isActive());
    }

    public function test_is_on_waiting_list_returns_true_only_for_waiting_list(): void
    {
        $waiting = $this->createRegistration(RegistrationState::WaitingList);
        $confirmed = $this->createRegistration(RegistrationState::Confirmed);

        $this->assertTrue($waiting->isOnWaitingList());
        $this->assertFalse($confirmed->isOnWaitingList());
    }

    public function test_can_be_cancelled_returns_false_for_final_states(): void
    {
        $pending = $this->createRegistration(RegistrationState::Pending);
        $cancelled = $this->createRegistration(RegistrationState::Cancelled);

        $this->assertTrue($pending->canBeCancelled());
        $this->assertFalse($cancelled->canBeCancelled());
    }

    public function test_can_be_promoted_returns_true_only_for_waiting_list(): void
    {
        $waiting = $this->createRegistration(RegistrationState::WaitingList);
        $confirmed = $this->createRegistration(RegistrationState::Confirmed);

        $this->assertTrue($waiting->canBePromoted());
        $this->assertFalse($confirmed->canBePromoted());
    }

    /**
     * @return array<string, array{RegistrationState}>
     */
    public static function statesThatCannotBeConfirmed(): array
    {
        return [
            'confirmed' => [RegistrationState::Confirmed],
            'cancelled' => [RegistrationState::Cancelled],
            'rejected' => [RegistrationState::Rejected],
        ];
    }

    #[DataProvider('statesThatCannotBeConfirmed')]
    public function test_it_refuses_to_confirm_from_a_state_that_cannot_be_confirmed(RegistrationState $state): void
    {
        $registration = $this->createRegistration($state);

        $this->expectException(InvalidRegistrationTransitionException::class);

        $registration->confirm();
    }

    public function test_it_confirms_from_the_waiting_list(): void
    {
        $registration = $this->createRegistration(RegistrationState::WaitingList);

        $registration->confirm();

        $this->assertSame(RegistrationState::Confirmed, $registration->state());
    }

    /**
     * @return array<string, array{RegistrationState}>
     */
    public static function statesThatCannotBeRejected(): array
    {
        return [
            'cancelled' => [RegistrationState::Cancelled],
            'rejected' => [RegistrationState::Rejected],
        ];
    }

    #[DataProvider('statesThatCannotBeRejected')]
    public function test_it_refuses_to_reject_from_a_state_that_cannot_be_rejected(RegistrationState $state): void
    {
        $registration = $this->createRegistration($state);

        $this->expectException(InvalidRegistrationTransitionException::class);

        $registration->reject();
    }

    /**
     * @return array<string, array{RegistrationState}>
     */
    public static function statesThatCannotMoveToTheWaitingList(): array
    {
        return [
            'waiting list' => [RegistrationState::WaitingList],
            'cancelled' => [RegistrationState::Cancelled],
            'rejected' => [RegistrationState::Rejected],
        ];
    }

    #[DataProvider('statesThatCannotMoveToTheWaitingList')]
    public function test_it_refuses_to_move_to_the_waiting_list_from_a_state_that_cannot(RegistrationState $state): void
    {
        $registration = $this->createRegistration($state);

        $this->expectException(InvalidRegistrationTransitionException::class);

        $registration->moveToWaitingList(1);
    }

    public function test_it_moves_a_confirmed_registration_to_the_waiting_list(): void
    {
        $registration = $this->createRegistration(RegistrationState::Confirmed);

        $registration->moveToWaitingList(3);

        $this->assertSame(RegistrationState::WaitingList, $registration->state());
        $this->assertSame(3, $registration->position());
    }

    public function test_one_moved_to_the_waiting_list_loses_the_date_it_was_confirmed(): void
    {
        $registration = $this->createRegistration();
        $registration->confirm();

        $registration->moveToWaitingList(3);

        $this->assertNull($registration->confirmedAt());
    }

    public function test_a_rejected_one_keeps_neither_its_place_nor_the_date_it_was_confirmed(): void
    {
        $confirmed = $this->createRegistration();
        $confirmed->confirm();
        $confirmed->reject();
        $waiting = $this->createRegistration();
        $waiting->moveToWaitingList(3);
        $waiting->reject();

        $this->assertNull($confirmed->confirmedAt());
        $this->assertNull($waiting->position());
    }

    public function test_every_state_can_be_set_by_hand_from_any_other(): void
    {
        foreach (RegistrationState::cases() as $from) {
            foreach (RegistrationState::cases() as $to) {
                $registration = $this->createRegistration($from);

                $registration->setStateByHand($to, 7);

                $this->assertSame($to, $registration->state());

                if ($from !== $to) {
                    $this->assertSame($to === RegistrationState::WaitingList ? 7 : null, $registration->position());
                    $this->assertSame($to === RegistrationState::Confirmed, $registration->confirmedAt() instanceof \DateTimeImmutable);
                    $this->assertSame($to === RegistrationState::Cancelled, $registration->cancelledAt() instanceof \DateTimeImmutable);
                }
            }
        }
    }

    public function test_setting_by_hand_the_state_it_has_changes_nothing(): void
    {
        $registration = $this->createRegistration();
        $registration->confirm();
        $confirmedAt = $registration->confirmedAt();

        $registration->setStateByHand(RegistrationState::Confirmed, 7);

        $this->assertSame($confirmedAt, $registration->confirmedAt());
    }
}
