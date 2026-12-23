<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Entities;

use App\Domain\Text\ParticipantInformation;
use DateTimeImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\EventRegistrations\Domain\Enums\AnswerProblem;
use Modules\EventRegistrations\Domain\Enums\CancellationClosedReason;

final class EventRegistrationConfig
{
    /** What the page sends for a ticked box */
    private const string TICKED = '1';

    private bool $notificationEmailWritten = false;

    /**
     * @param  array<array{name: string, label: string, type: string, required: bool, options?: array<string>}>  $customFields
     */
    public function __construct(
        private readonly string $eventId,
        private bool $registrationEnabled = true,
        private ?int $maxParticipants = null,
        private bool $waitingListEnabled = true,
        private ?int $maxWaitingList = null,
        private ?DateTimeImmutable $registrationOpensAt = null,
        private ?DateTimeImmutable $registrationClosesAt = null,
        private ?DateTimeImmutable $cancellationDeadline = null,
        private bool $requiresConfirmation = false,
        private bool $requiresPayment = false,
        private bool $membersOnly = false,
        private array $customFields = [],
        private ?string $confirmationMessage = null,
        private ?string $notificationEmail = null,
        private readonly ?DateTimeImmutable $createdAt = null,
        private readonly ?DateTimeImmutable $updatedAt = null,
        private readonly ?DateTimeImmutable $eventStartsAt = null,
        private readonly ?DateTimeImmutable $eventEndsAt = null,
    ) {}

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function isRegistrationEnabled(): bool
    {
        return $this->registrationEnabled;
    }

    public function maxParticipants(): ?int
    {
        return $this->maxParticipants;
    }

    public function isWaitingListEnabled(): bool
    {
        return $this->waitingListEnabled;
    }

    public function maxWaitingList(): ?int
    {
        return $this->maxWaitingList;
    }

    public function registrationOpensAt(): ?DateTimeImmutable
    {
        return $this->registrationOpensAt;
    }

    public function registrationClosesAt(): ?DateTimeImmutable
    {
        return $this->registrationClosesAt;
    }

    public function cancellationDeadline(): ?DateTimeImmutable
    {
        return $this->cancellationDeadline;
    }

    public function requiresConfirmation(): bool
    {
        return $this->requiresConfirmation;
    }

    public function requiresPayment(): bool
    {
        return $this->requiresPayment;
    }

    public function isMembersOnly(): bool
    {
        return $this->membersOnly;
    }

    /**
     * @return array<array{name: string, label: string, type: string, required: bool, options?: array<string>}>
     */
    public function customFields(): array
    {
        return $this->customFields;
    }

    public function confirmationMessage(): ?string
    {
        return $this->confirmationMessage;
    }

    public function notificationEmail(): ?string
    {
        return $this->notificationEmail;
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
     * Start of the event, read from the core event; not persisted with the config. Null when
     * the event does not exist.
     */
    public function eventStartsAt(): ?DateTimeImmutable
    {
        return $this->eventStartsAt;
    }

    /**
     * Whether the event has started (from its start time on). An event whose start is unknown
     * counts as started, so nothing is accepted for it.
     */
    public function hasEventStarted(?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable;

        return ! $this->eventStartsAt instanceof DateTimeImmutable || $now >= $this->eventStartsAt;
    }

    /**
     * Whether the event has ended. An unknown end never counts as ended: the start already
     * closes everything, the end only changes why.
     */
    public function hasEventEnded(?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable;

        return $this->eventEndsAt instanceof DateTimeImmutable && $now >= $this->eventEndsAt;
    }

    /**
     * Check if registration is currently open: enabled, within the configured dates and before
     * the event starts (the start closes it whatever the close date says).
     */
    public function isOpen(?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable;

        if (! $this->registrationEnabled) {
            return false;
        }

        if ($this->hasEventStarted($now)) {
            return false;
        }

        if ($this->registrationOpensAt instanceof DateTimeImmutable && $now < $this->registrationOpensAt) {
            return false;
        }

        return ! $this->registrationClosesAt instanceof DateTimeImmutable || $now <= $this->registrationClosesAt;
    }

    /**
     * Check if the event has a participant limit. An empty maximum and a maximum of 0 both
     * mean no limit.
     */
    public function hasParticipantLimit(): bool
    {
        return $this->maxParticipants !== null && $this->maxParticipants > 0;
    }

    /**
     * The participant limit, or null when the event has none (empty or 0). Capacity checks use
     * this, never maxParticipants(), so 0 is read the same way everywhere.
     */
    public function participantLimit(): ?int
    {
        return $this->hasParticipantLimit() ? $this->maxParticipants : null;
    }

    /**
     * Check if the event has a waiting list limit.
     */
    public function hasWaitingListLimit(): bool
    {
        return $this->maxWaitingList !== null && $this->maxWaitingList > 0;
    }

    /**
     * Check if the user may still cancel: before the deadline, if any, and before the event
     * starts (without a deadline the start is the cut).
     */
    public function canCancelNow(?DateTimeImmutable $now = null): bool
    {
        return ! $this->cancellationClosedReason($now) instanceof CancellationClosedReason;
    }

    /**
     * Why the user can no longer cancel, or null while they can. The end of the event wins over
     * its start, and the start over a deadline that has also passed.
     */
    public function cancellationClosedReason(?DateTimeImmutable $now = null): ?CancellationClosedReason
    {
        $now ??= new DateTimeImmutable;

        if ($this->hasEventEnded($now)) {
            return CancellationClosedReason::EventEnded;
        }

        if ($this->hasEventStarted($now)) {
            return CancellationClosedReason::EventStarted;
        }

        if ($this->cancellationDeadline instanceof DateTimeImmutable && $now > $this->cancellationDeadline) {
            return CancellationClosedReason::DeadlinePassed;
        }

        return null;
    }

    /**
     * Update registration enabled state.
     */
    public function setRegistrationEnabled(bool $enabled): void
    {
        $this->registrationEnabled = $enabled;
    }

    /**
     * Update max participants limit.
     */
    public function setMaxParticipants(?int $max): void
    {
        $this->maxParticipants = $max;
    }

    /**
     * Update waiting list enabled state.
     */
    public function setWaitingListEnabled(bool $enabled): void
    {
        $this->waitingListEnabled = $enabled;
    }

    /**
     * Update max waiting list limit.
     */
    public function setMaxWaitingList(?int $max): void
    {
        $this->maxWaitingList = $max;
    }

    /**
     * Update registration open date.
     */
    public function setRegistrationOpensAt(?DateTimeImmutable $date): void
    {
        $this->registrationOpensAt = $date;
    }

    /**
     * Update registration close date.
     */
    public function setRegistrationClosesAt(?DateTimeImmutable $date): void
    {
        $this->registrationClosesAt = $date;
    }

    /**
     * Update cancellation deadline.
     */
    public function setCancellationDeadline(?DateTimeImmutable $date): void
    {
        $this->cancellationDeadline = $date;
    }

    /**
     * Update requires confirmation state.
     */
    public function setRequiresConfirmation(bool $requires): void
    {
        $this->requiresConfirmation = $requires;
    }

    /**
     * Update requires payment state.
     */
    public function setRequiresPayment(bool $requires): void
    {
        $this->requiresPayment = $requires;
    }

    /**
     * Update members only state.
     */
    public function setMembersOnly(bool $membersOnly): void
    {
        $this->membersOnly = $membersOnly;
    }

    /**
     * The questions as whoever registers reads them now, to be kept with their answers.
     *
     * @return array<string, array{label: string, type: string}>
     */
    public function askedQuestions(): array
    {
        return self::questionsIn($this->customFields);
    }

    /**
     * Each field name with its label and type. The column is written by hand today (the panel
     * cannot define fields), so an entry with pieces missing is read as far as it goes.
     *
     * @param  array<mixed>  $fields
     * @return array<string, array{label: string, type: string}>
     */
    public static function questionsIn(array $fields): array
    {
        $questions = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null)) {
                continue;
            }

            $questions[$field['name']] = [
                'label' => is_string($field['label'] ?? null) ? $field['label'] : '',
                'type' => is_string($field['type'] ?? null) ? $field['type'] : '',
            ];
        }

        return $questions;
    }

    /**
     * What is wrong with the answers to the event's form, by field name: see problemsIn().
     *
     * @param  array<mixed>  $answers
     * @return array<int|string, AnswerProblem>
     */
    public function answerProblems(array $answers): array
    {
        return self::problemsIn($this->customFields, $answers);
    }

    /**
     * A required question left unanswered, or an answer a list does not offer. Empty when the
     * answers are fine. Read as tolerantly as questionsIn(), and with the page's own rules
     * (RegistrationForm.vue).
     *
     * @param  array<mixed>  $fields
     * @param  array<mixed>  $answers
     * @return array<int|string, AnswerProblem>
     */
    public static function problemsIn(array $fields, array $answers): array
    {
        $problems = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null)) {
                continue;
            }

            $name = $field['name'];
            $type = $field['type'] ?? null;
            $answer = $answers[$name] ?? null;
            $answered = $type === 'checkbox' ? $answer === self::TICKED : ! in_array($answer, [null, ''], true);

            if (! $answered) {
                if ((bool) ($field['required'] ?? false)) {
                    $problems[$name] = AnswerProblem::Missing;
                }
            } elseif ($type === 'select' && ! in_array($answer, self::optionsOf($field), true)) {
                $problems[$name] = AnswerProblem::NotOffered;
            }
        }

        return $problems;
    }

    /**
     * The options of a list as they arrive here: text, trimmed with what trims the answers on their
     * way (TrimStrings), invisible characters included.
     *
     * @param  array<mixed>  $field
     * @return list<string>
     */
    private static function optionsOf(array $field): array
    {
        $options = is_array($field['options'] ?? null) ? $field['options'] : [];

        return array_values(array_map(
            static fn (bool|float|int|string $option): string => Str::trim((string) $option),
            array_filter($options, is_scalar(...)),
        ));
    }

    /**
     * Update custom fields.
     *
     * @param  array<array{name: string, label: string, type: string, required: bool, options?: array<string>}>  $fields
     */
    public function setCustomFields(array $fields): void
    {
        $this->customFields = $fields;
    }

    /**
     * The event's «Información para los inscritos» (stored as the confirmation message since it
     * generalized it, event-registrations#151): plain text with links, up to the common length
     * of the core, a line break counting once. Blank text (Unicode spaces and invisible characters
     * included) is no text.
     */
    public function setConfirmationMessage(?string $message): void
    {
        $message = $message === null ? null : trim($message);

        if ($message === '' || ParticipantInformation::isEmpty($message)) {
            $message = null;
        }

        if ($message !== null && ParticipantInformation::length($message) > ParticipantInformation::MAX_LENGTH) {
            throw new InvalidArgumentException(
                'The participant information cannot exceed '.ParticipantInformation::MAX_LENGTH.' characters.',
            );
        }

        $this->confirmationMessage = $message;
    }

    /**
     * Whether this operation set the address: only then is it stored over an existing
     * configuration, so one read before an erasure never brings it back.
     */
    public function hasNewNotificationEmail(): bool
    {
        return $this->notificationEmailWritten;
    }

    /**
     * Update notification email.
     */
    public function setNotificationEmail(?string $email): void
    {
        $this->notificationEmail = $email;
        $this->notificationEmailWritten = true;
    }
}
