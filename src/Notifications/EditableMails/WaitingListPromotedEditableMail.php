<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;

/**
 * The spot that opened for a waiting registration («Plaza disponible»), as an editable mail.
 */
final readonly class WaitingListPromotedEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.waiting_list_promoted';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return WaitingListPromotedNotification::preview($document)->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'promoted_subject';
    }

    protected function generalLine(): ?string
    {
        return 'promoted_info';
    }
}
