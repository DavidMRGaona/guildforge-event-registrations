<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Notifications\RegistrationRejectedNotification;

/**
 * The rejected registration, as an editable mail, only text: its button stays the module's.
 */
final readonly class RegistrationRejectedEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.registration_rejected';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return RegistrationRejectedNotification::preview($document)->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'rejected_subject';
    }

    protected function generalLine(): ?string
    {
        return null;
    }

    protected function offersButtons(): bool
    {
        return false;
    }
}
