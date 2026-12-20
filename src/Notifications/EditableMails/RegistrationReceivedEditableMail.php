<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;

/**
 * The registration received and waiting for the organisers' confirmation, as an editable mail.
 */
final readonly class RegistrationReceivedEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.registration_received';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return UserRegisteredNotification::preview(RegistrationState::Pending, $document)->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'registered_subject';
    }

    protected function generalLine(): ?string
    {
        return 'registered_pending';
    }
}
