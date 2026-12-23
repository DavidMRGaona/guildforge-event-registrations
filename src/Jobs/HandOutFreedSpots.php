<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\EventRegistrations\Application\Services\PublishedEventCheckerInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Enums\PromotionTrigger;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;

/**
 * Gives the waiting list of one event the spots freed by accounts that are gone
 * (event-registrations#163). One job per event, so one that fails holds up no other. A spot stays
 * marked until it was handed out: a retry, or a second job, finds only what is still to do.
 *
 * Nobody is moved up in an event that is not published: they would be told about a page they
 * cannot open. The spots wait for it to be published again (HandOutFreedSpotsOnPublication).
 */
final class HandOutFreedSpots implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $eventId) {}

    public function handle(
        EventRegistrationRepositoryInterface $registrations,
        WaitingListServiceInterface $waitingList,
        PublishedEventCheckerInterface $publishedEvents,
    ): void {
        $freed = $registrations->spotsToHandOut($this->eventId);

        // As when a person cancels: whoever was only waiting frees no spot, but the people behind
        // move up
        if ($freed === [] || ! $publishedEvents->isPublished($this->eventId)) {
            $waitingList->recalculatePositions($this->eventId);

            return;
        }

        $waitingList->fillFreeSpots($this->eventId, trigger: PromotionTrigger::AccountGone);
        $registrations->markSpotsHandedOut($freed);
    }
}
