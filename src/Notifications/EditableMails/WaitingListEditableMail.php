<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;

/**
 * The registration that went to the waiting list, as an editable mail; it also names the position.
 */
final readonly class WaitingListEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.waiting_list';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return UserRegisteredNotification::preview(RegistrationState::WaitingList, $document)->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'waiting_list_subject';
    }

    protected function generalLine(): ?string
    {
        return 'waiting_list_info';
    }

    protected function extraPlaceholders(): array
    {
        return [$this->placeholder('position')];
    }
}
