<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Log;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Throwable;

/**
 * Who sees and who edits an event's «Información para los inscritos» on the event page
 * (event-registrations#151). It may carry contact or access details, so only the people
 * registered (confirmed or on the waiting list) and the event's organisers see it: whoever
 * proposed it and whoever manages registrations in the panel. From the site only whoever proposed
 * it edits it, at any time; the panel has its own form. Fails closed: any failure sees nothing.
 */
final readonly class ParticipantInformationAccess
{
    private const array SEEING_STATES = [RegistrationState::Confirmed, RegistrationState::WaitingList];

    public function __construct(
        private EventRegistrationRepositoryInterface $registrations,
        private EventRegistrationConfigRepositoryInterface $configs,
    ) {}

    public function sees(string $eventId, ?UserModel $viewer): bool
    {
        if (! $viewer instanceof UserModel) {
            return false;
        }

        try {
            if ($this->proposed($eventId, $viewer)) {
                return true;
            }

            $registration = $this->registrations->findByUserAndEvent((string) $viewer->id, $eventId);

            if ($registration instanceof EventRegistration && in_array($registration->state(), self::SEEING_STATES, true)) {
                return true;
            }

            return $viewer->can('manageConfig', EventRegistrationModel::class);
        } catch (Throwable $exception) {
            Log::warning('Could not decide who sees the event participant information', [
                'event_id' => $eventId,
                'user_id' => (string) $viewer->id,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }

    /**
     * Whoever proposed the event, while it takes registrations.
     */
    public function mayEdit(string $eventId, ?UserModel $user): bool
    {
        if (! $user instanceof UserModel) {
            return false;
        }

        try {
            $config = $this->configs->findByEvent($eventId);

            return $config instanceof EventRegistrationConfig
                && $config->isRegistrationEnabled()
                && $this->proposed($eventId, $user);
        } catch (Throwable $exception) {
            Log::warning('Could not decide who edits the event participant information', [
                'event_id' => $eventId,
                'user_id' => (string) $user->id,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }

    private function proposed(string $eventId, UserModel $user): bool
    {
        $proposer = EventModel::query()->whereKey($eventId)->value('proposed_by');

        return is_string($proposer) && strtolower($proposer) === strtolower((string) $user->id);
    }
}
