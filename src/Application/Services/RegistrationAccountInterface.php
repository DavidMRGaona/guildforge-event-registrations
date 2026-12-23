<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Application\Services;

use DateTimeImmutable;
use Modules\EventRegistrations\Domain\Exceptions\AccountUnavailableException;

interface RegistrationAccountInterface
{
    /**
     * Holds the account until the transaction ends, before anything a person typed is written for
     * it. Call it inside a transaction.
     *
     * @throws AccountUnavailableException when the account was deactivated or anonymized
     */
    public function hold(string $userId): void;

    /**
     * Holds the account like hold(), and says since when it has been deactivated or anonymized (the
     * last of the two). Null while it is active, or once it is deleted for good.
     */
    public function holdGone(string $userId): ?DateTimeImmutable;
}
