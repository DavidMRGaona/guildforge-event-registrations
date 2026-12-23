<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Listeners;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Jobs\HandOutFreedSpots;

/**
 * An event published again gives the spots freed while it was not. Events are core records, so
 * this listens to the model (`saved`, once its changes are known).
 */
final readonly class HandOutFreedSpotsOnPublication
{
    public function __construct(private EventRegistrationRepositoryInterface $registrations) {}

    public function handle(EventModel $event): void
    {
        if (! $event->is_published || ! $event->wasChanged('is_published')) {
            return;
        }

        if ($this->registrations->spotsToHandOut($event->id) !== []) {
            HandOutFreedSpots::dispatch($event->id)->afterCommit();
        }
    }
}
