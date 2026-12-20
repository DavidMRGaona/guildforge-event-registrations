<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\EventParticipants;

use App\Application\EventParticipants\Contracts\EventParticipantSourceInterface;
use App\Application\EventParticipants\DTOs\EventParticipantsDTO;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;

/**
 * Who took part in an event through its registrations (core contract, core#1004): the confirmed
 * ones, in the order they registered, whether registrations are still on or not. Registrations
 * are always made with an account, so there are no guests. Anonymized and deactivated accounts
 * are left out by the core reader, which joins every source.
 */
final readonly class RegistrationEventParticipantSource implements EventParticipantSourceInterface
{
    public function participantsOf(string $eventId): EventParticipantsDTO
    {
        return new EventParticipantsDTO(array_values(EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', RegistrationState::Confirmed->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('user_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all()));
    }
}
