<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * How whoever is outside the team reads the name of somebody signed up: the public name, or that they
 * have none (event-registrations#192). The account name (`users.name`), usually the person's own full
 * name, is only for the panel and the notices to whoever manages registrations there.
 */
final class RegistrantName
{
    public static function of(UserModel $account): string
    {
        // An anonymized account goes by the name the site gave it, which is nobody's
        if ($account->anonymized_at !== null) {
            return $account->name;
        }

        $publicName = $account->display_name;

        return $publicName === null || PublicName::isMissing($publicName)
            ? (string) __('event-registrations::messages.no_public_name')
            : trim($publicName);
    }
}
