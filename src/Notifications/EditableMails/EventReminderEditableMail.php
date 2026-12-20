<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Notifications\EventReminderNotification;

/**
 * The reminder before the event, as an editable mail.
 */
final readonly class EventReminderEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.event_reminder';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return EventReminderNotification::preview($document)->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'reminder_subject';
    }

    protected function generalLine(): ?string
    {
        return 'reminder_cancel';
    }
}
