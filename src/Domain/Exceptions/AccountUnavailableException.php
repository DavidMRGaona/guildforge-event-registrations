<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Exceptions;

use RuntimeException;

/**
 * The account was deactivated or anonymized: nothing more is written for it.
 */
final class AccountUnavailableException extends RuntimeException
{
    public static function cannotRegister(string $userId): self
    {
        return new self("Account {$userId} is no longer active.");
    }
}
