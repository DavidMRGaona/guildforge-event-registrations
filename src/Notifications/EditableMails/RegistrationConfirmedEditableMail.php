<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Notifications\RegistrationConfirmedNotification;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;

/**
 * The confirmed registration, as an editable mail. Two notifications send it, and a person reads
 * both as «Inscripción confirmada»: the organisers' confirmation and the sign-up whose spot is
 * confirmed at once. One customization applies to both; the preview draws each.
 */
final readonly class RegistrationConfirmedEditableMail extends RegistrationEditableMail
{
    public const string KEY = 'event-registrations.registration_confirmed';

    public const string VARIANT_BY_ORGANISERS = 'by_organisers';

    public const string VARIANT_ON_SIGN_UP = 'on_sign_up';

    public function key(): string
    {
        return self::KEY;
    }

    public function variants(): array
    {
        return [
            self::VARIANT_BY_ORGANISERS => __('event-registrations::messages.emails.editable.variants.by_organisers'),
            self::VARIANT_ON_SIGN_UP => __('event-registrations::messages.emails.editable.variants.on_sign_up'),
        ];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        $notification = $variant === self::VARIANT_ON_SIGN_UP
            ? UserRegisteredNotification::preview(RegistrationState::Confirmed, $document)
            : RegistrationConfirmedNotification::preview($document);

        return $notification->toMail(new AnonymousNotifiable);
    }

    protected function subjectLine(): string
    {
        return 'confirmed_subject';
    }

    protected function generalLine(): ?string
    {
        return null;
    }
}
