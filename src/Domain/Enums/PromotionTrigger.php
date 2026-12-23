<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Enums;

/**
 * What freed the spot that moved somebody up from the waiting list.
 */
enum PromotionTrigger: string
{
    /** A confirmed person cancelled their registration. */
    case Cancellation = 'cancellation';

    /** The staff rejected a registration. */
    case Rejection = 'rejection';

    /** The account of a confirmed person was deactivated or anonymized. */
    case AccountGone = 'account_gone';

    /** Any other change by the staff (a registration moved to the waiting list, edited or deleted). */
    case StaffChange = 'staff_change';
}
