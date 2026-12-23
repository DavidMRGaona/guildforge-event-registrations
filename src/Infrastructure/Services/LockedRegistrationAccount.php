<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\EventRegistrations\Application\Services\RegistrationAccountInterface;
use Modules\EventRegistrations\Domain\Exceptions\AccountUnavailableException;

/**
 * The account's row, taken first as an erasure takes it (event-registrations#159): whichever comes
 * second waits, so either the erasure finds the new registration or the sign-up finds the account
 * gone. `FOR NO KEY UPDATE`, as the core holds it; SQLite has no row locks.
 */
final readonly class LockedRegistrationAccount implements RegistrationAccountInterface
{
    public function hold(string $userId): void
    {
        if ($this->holdGone($userId)) {
            throw AccountUnavailableException::cannotRegister($userId);
        }
    }

    public function holdGone(string $userId): bool
    {
        $account = UserModel::query()
            ->withTrashed()
            ->whereKey($userId)
            ->lock('for no key update')
            ->first(['id', 'anonymized_at', 'deleted_at']);

        return $account === null || $account->anonymized_at !== null || $account->deleted_at !== null;
    }
}
