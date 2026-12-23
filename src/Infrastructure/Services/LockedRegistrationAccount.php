<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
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
        $account = $this->locked($userId);

        if (! $account instanceof UserModel || $this->goneSince($account) instanceof DateTimeImmutable) {
            throw AccountUnavailableException::cannotRegister($userId);
        }
    }

    public function holdGone(string $userId): ?DateTimeImmutable
    {
        $account = $this->locked($userId);

        return $account instanceof UserModel ? $this->goneSince($account) : null;
    }

    private function locked(string $userId): ?UserModel
    {
        return UserModel::query()
            ->withTrashed()
            ->whereKey($userId)
            ->lock('for no key update')
            ->first(['id', 'anonymized_at', 'deleted_at']);
    }

    private function goneSince(UserModel $account): ?DateTimeImmutable
    {
        $moments = array_filter([$account->deleted_at, $account->anonymized_at]);

        return $moments === [] ? null : max($moments)->toDateTimeImmutable();
    }
}
