<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Notifications\RegistrationCancelledNotification;

/**
 * The cancelled registration, as an editable mail, only text: its button stays the module's.
 */
final readonly class RegistrationCancelledEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.registration_cancelled';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return RegistrationCancelledNotification::preview($document)->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'cancelled_subject';
    }

    protected function generalLine(): ?string
    {
        return 'cancelled_info';
    }

    protected function offersButtons(): bool
    {
        return false;
    }
}
