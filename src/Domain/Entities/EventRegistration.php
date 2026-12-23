<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Entities;

use DateTimeImmutable;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Exceptions\CannotCancelRegistrationException;
use Modules\EventRegistrations\Domain\Exceptions\InvalidRegistrationTransitionException;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;

final class EventRegistration
{
    // What this operation wrote: only that is stored over an existing registration, so one read
    // before an erasure never brings back what was erased
    private bool $answersWritten = false;

    private bool $notesWritten = false;

    private bool $adminNotesWritten = false;

    /**
     * @param  array<string, mixed>  $formData
     * @param  array<string, array{label: string, type: string}>  $formQuestions  as read when answering
     */
    public function __construct(
        private readonly EventRegistrationId $id,
        private readonly string $eventId,
        private readonly string $userId,
        private RegistrationState $state = RegistrationState::Pending,
        private ?int $position = null,
        private array $formData = [],
        private ?string $notes = null,
        private ?string $adminNotes = null,
        private ?DateTimeImmutable $confirmedAt = null,
        private ?DateTimeImmutable $cancelledAt = null,
        private readonly ?DateTimeImmutable $createdAt = null,
        private readonly ?DateTimeImmutable $updatedAt = null,
        private array $formQuestions = [],
    ) {}

    public function id(): EventRegistrationId
    {
        return $this->id;
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function userId(): string
    {
        return $this->userId;
    }

    public function state(): RegistrationState
    {
        return $this->state;
    }

    public function position(): ?int
    {
        return $this->position;
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(): array
    {
        return $this->formData;
    }

    /**
     * @return array<string, array{label: string, type: string}>
     */
    public function formQuestions(): array
    {
        return $this->formQuestions;
    }

    public function hasNewAnswers(): bool
    {
        return $this->answersWritten;
    }

    public function hasNewNotes(): bool
    {
        return $this->notesWritten;
    }

    public function hasNewAdminNotes(): bool
    {
        return $this->adminNotesWritten;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function adminNotes(): ?string
    {
        return $this->adminNotes;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function createdAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Confirm the registration: only a pending one or one on the waiting list.
     *
     * @throws InvalidRegistrationTransitionException
     */
    public function confirm(): void
    {
        if (! $this->state->canBeConfirmed()) {
            throw InvalidRegistrationTransitionException::cannotConfirm($this->id->value, $this->state);
        }

        $this->state = RegistrationState::Confirmed;
        $this->confirmedAt = new DateTimeImmutable;
        $this->position = null; // Clear position when confirmed
    }

    /**
     * Move to waiting list with a given position: only a pending or confirmed registration.
     *
     * @throws InvalidRegistrationTransitionException
     */
    public function moveToWaitingList(int $position): void
    {
        if (! $this->state->canMoveToWaitingList()) {
            throw InvalidRegistrationTransitionException::cannotMoveToWaitingList($this->id->value, $this->state);
        }

        $this->state = RegistrationState::WaitingList;
        $this->position = $position;
        $this->confirmedAt = null;
    }

    /**
     * Cancel the registration.
     *
     * @throws CannotCancelRegistrationException
     */
    public function cancel(): void
    {
        if ($this->state === RegistrationState::Cancelled) {
            throw CannotCancelRegistrationException::alreadyCancelled($this->id->value);
        }

        if ($this->state === RegistrationState::Rejected) {
            throw CannotCancelRegistrationException::registrationRejected($this->id->value);
        }

        $this->state = RegistrationState::Cancelled;
        $this->cancelledAt = new DateTimeImmutable;
    }

    /**
     * Reject the registration: anything but a cancelled or already rejected one.
     *
     * @throws InvalidRegistrationTransitionException
     */
    public function reject(): void
    {
        if (! $this->state->canBeRejected()) {
            throw InvalidRegistrationTransitionException::cannotReject($this->id->value, $this->state);
        }

        $this->state = RegistrationState::Rejected;
        $this->position = null;
        $this->confirmedAt = null;
    }

    /**
     * What the staff sets by hand, from any state to any other: also what no transition allows, such
     * as bringing back a cancelled one. It starts again as a pending one and goes through the usual
     * transition, so the place in the line and the dates end as with the panel's actions.
     *
     * @param  int  $endOfTheLine  the place it takes if it goes to the waiting list
     */
    public function setStateByHand(RegistrationState $state, int $endOfTheLine): void
    {
        if ($state === $this->state) {
            return;
        }

        $this->state = RegistrationState::Pending;
        $this->position = null;
        $this->confirmedAt = null;
        $this->cancelledAt = null;

        match ($state) {
            RegistrationState::Pending => null,
            RegistrationState::Confirmed => $this->confirm(),
            RegistrationState::WaitingList => $this->moveToWaitingList($endOfTheLine),
            RegistrationState::Cancelled => $this->cancel(),
            RegistrationState::Rejected => $this->reject(),
        };
    }

    /**
     * Promote from waiting list to confirmed.
     */
    public function promoteFromWaitingList(): void
    {
        if ($this->state !== RegistrationState::WaitingList) {
            return;
        }

        $this->confirm();
    }

    /**
     * Update position in waiting list.
     */
    public function updatePosition(int $position): void
    {
        $this->position = $position;
    }

    /**
     * Update user notes.
     */
    public function updateNotes(?string $notes): void
    {
        $this->notes = $notes;
        $this->notesWritten = true;
    }

    /**
     * Update admin notes.
     */
    public function updateAdminNotes(?string $adminNotes): void
    {
        $this->adminNotes = $adminNotes;
        $this->adminNotesWritten = true;
    }

    /**
     * Update form data.
     *
     * @param  array<string, mixed>  $formData
     */
    public function updateFormData(array $formData): void
    {
        $this->formData = $formData;
        $this->answersWritten = true;
    }

    /**
     * Check if registration is active (confirmed).
     */
    public function isActive(): bool
    {
        return $this->state->isActive();
    }

    /**
     * Check if registration is on waiting list.
     */
    public function isOnWaitingList(): bool
    {
        return $this->state === RegistrationState::WaitingList;
    }

    /**
     * Check if registration can be cancelled.
     */
    public function canBeCancelled(): bool
    {
        return $this->state->canBeCancelled();
    }

    /**
     * Check if registration can be promoted from waiting list.
     */
    public function canBePromoted(): bool
    {
        return $this->state->canBePromoted();
    }

    /**
     * Reactivate a cancelled or rejected registration.
     *
     * @param  array<string, mixed>  $formData
     * @param  array<string, array{label: string, type: string}>  $formQuestions
     */
    public function reactivate(RegistrationState $newState, array $formData = [], ?string $notes = null, array $formQuestions = []): void
    {
        $this->state = $newState;
        $this->formData = $formData;
        $this->formQuestions = $formQuestions;
        $this->notes = $notes;
        $this->answersWritten = true;
        $this->notesWritten = true;
        $this->position = null;
        $this->confirmedAt = null;
        $this->cancelledAt = null;
    }
}
