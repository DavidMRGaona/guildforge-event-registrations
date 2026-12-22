<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Domain\Mail\Content\MailContentDocument;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Notifications\Support\EditableMailMessage;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\EventRegistrationsServiceProvider;
use Modules\EventRegistrations\Notifications\Concerns\AddsOrganiserMessage;
use Modules\EventRegistrations\Notifications\Concerns\BuildsEditableRegistrationMail;
use Modules\EventRegistrations\Notifications\Concerns\DeliversSiteNotice;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationConfirmedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationMailSample;

/**
 * The organisers confirmed the registration: the «Inscripción confirmada» editable mail
 * (event-registrations#151), the same one a spot confirmed at sign-up is.
 */
final class RegistrationConfirmedNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use AddsOrganiserMessage;
    use BuildsEditableRegistrationMail;
    use DeliversSiteNotice;
    use Queueable;

    public function __construct(
        private readonly EventModel $event,
        private readonly EventRegistration $registration,
    ) {}

    public function mailCategory(): string
    {
        return EventRegistrationsServiceProvider::MAIL_REGISTRATIONS;
    }

    /**
     * @return array<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->recipientName($notifiable);
        $content = $this->editableContent(RegistrationConfirmedEditableMail::KEY, $this->registrationValues($name));

        $message = EditableMailMessage::subject(new MailMessage, $content, __('event-registrations::messages.emails.confirmed_subject', [
            'event' => $this->event->title,
        ]));
        LiteralMailLine::greeting($message, 'event-registrations::messages.emails.greeting', ['name' => $name])
            ->line(LiteralMailLine::translated('event-registrations::messages.emails.confirmed_body', [
                'event' => $this->event->title,
            ]));

        $this->addOrganiserMessage($message, $this->participantInformation());
        // No general line of its own: the association's text only adds
        EditableMailMessage::body($message, $content, static fn (MailMessage $mail): MailMessage => $mail);

        $this->addEventDetails($message)
            ->action(__('event-registrations::messages.emails.view_event'), $this->eventUrl());
        EditableMailMessage::extraButtons($message, $content);

        return EditableMailMessage::signOff($message, $content, static fn (MailMessage $mail): MailMessage => $mail);
    }

    /**
     * The mail as the panel's preview shows it: a sample event and registration and this unsaved content.
     */
    public static function preview(?MailContentDocument $document): self
    {
        $sample = RegistrationMailSample::make();

        return (new self($sample->event, $sample->registration(RegistrationState::Confirmed)))->previewing($document, $sample);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'event_title' => $this->event->title,
            'registration_id' => $this->registration->id()->value,
            'type' => 'registration_confirmed',
        ];
    }

    private function siteNoticeTitle(): string
    {
        return __('event-registrations::messages.notices.confirmed', ['event' => $this->event->title]);
    }

    private function siteNoticeIcon(): string
    {
        return 'calendar-check';
    }
}
