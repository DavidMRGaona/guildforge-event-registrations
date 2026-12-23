<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Listeners;

use App\Domain\Events\UserAnonymized;
use App\Domain\Events\UserDeactivated;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\EventRegistrations\Infrastructure\Services\GoneAccountRegistrations;

final readonly class ReleaseSpotsOfGoneAccount implements ShouldQueueAfterCommit
{
    public function __construct(private GoneAccountRegistrations $registrations) {}

    public function handle(UserDeactivated|UserAnonymized $event): void
    {
        $this->registrations->release($event->userId);
    }

    public function tries(): int
    {
        return 3;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }
}
