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
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationReceivedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\WaitingListEditableMail;

/**
 * The mail sent on sign-up, which says the resulting state. Each state is its own editable mail
 * (event-registrations#151): «Inscripción recibida» while pending, «Lista de espera» and, when the
 * spot is confirmed at once, the same «Inscripción confirmada» the organisers' confirmation is.
 */
final class UserRegisteredNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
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
        $state = $this->registration->state();
        $more = $state === RegistrationState::WaitingList ? ['position' => (string) $this->registration->position()] : [];
        $content = $this->editableContent($this->editableKey(), $this->registrationValues($name, $more));

        $message = EditableMailMessage::subject(new MailMessage, $content, __($this->subjectKey(), [
            'event' => $this->event->title,
        ]));
        LiteralMailLine::greeting($message, 'event-registrations::messages.emails.greeting', ['name' => $name])
            ->line(LiteralMailLine::translated($this->bodyKey(), [
                'event' => $this->event->title,
            ]));

        if ($state === RegistrationState::WaitingList) {
            $message->line(__('event-registrations::messages.emails.your_position', [
                'position' => $this->registration->position(),
            ]));
        }

        $this->addOrganiserMessage($message, $this->participantInformation());

        EditableMailMessage::body($message, $content, fn (MailMessage $mail): MailMessage => match ($state) {
            RegistrationState::WaitingList => $mail->line(__('event-registrations::messages.emails.waiting_list_info')),
            RegistrationState::Pending => $mail->line(__('event-registrations::messages.emails.registered_pending')),
            default => $mail,
        });

        $this->addEventDetails($message)
            ->action(__('event-registrations::messages.emails.view_event'), $this->eventUrl());
        EditableMailMessage::extraButtons($message, $content);

        return EditableMailMessage::signOff($message, $content, static fn (MailMessage $mail): MailMessage => $mail);
    }

    /**
     * The mail as the panel's preview shows it: a sample event and registration in this state and
     * this unsaved content.
     */
    public static function preview(RegistrationState $state, ?MailContentDocument $document): self
    {
        $sample = RegistrationMailSample::make();

        return (new self($sample->event, $sample->registration($state)))->previewing($document, $sample);
    }

    /**
     * The editable mail this state of the registration is.
     */
    private function editableKey(): string
    {
        return match ($this->registration->state()) {
            RegistrationState::Confirmed => RegistrationConfirmedEditableMail::KEY,
            RegistrationState::WaitingList => WaitingListEditableMail::KEY,
            default => RegistrationReceivedEditableMail::KEY,
        };
    }

    /**
     * Like the subject, the opening line matches the resulting state.
     */
    private function bodyKey(): string
    {
        return match ($this->registration->state()) {
            RegistrationState::Confirmed => 'event-registrations::messages.emails.registered_confirmed_body',
            RegistrationState::WaitingList => 'event-registrations::messages.emails.registered_waiting_list_body',
            default => 'event-registrations::messages.emails.registered_body',
        };
    }

    /**
     * The registration email is the only one sent on sign-up, so its subject
     * must reflect the resulting state instead of always saying "received".
     */
    private function subjectKey(): string
    {
        return match ($this->registration->state()) {
            RegistrationState::Confirmed => 'event-registrations::messages.emails.confirmed_subject',
            RegistrationState::WaitingList => 'event-registrations::messages.emails.waiting_list_subject',
            default => 'event-registrations::messages.emails.registered_subject',
        };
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
            'state' => $this->registration->state()->value,
            'position' => $this->registration->position(),
            'type' => 'user_registered',
        ];
    }

    private function siteNoticeTitle(): string
    {
        return __(match ($this->registration->state()) {
            RegistrationState::Confirmed => 'event-registrations::messages.notices.registered_confirmed',
            RegistrationState::WaitingList => 'event-registrations::messages.notices.registered_waiting_list',
            default => 'event-registrations::messages.notices.registered',
        }, ['event' => $this->event->title]);
    }

    private function siteNoticeIcon(): string
    {
        return 'calendar-check';
    }
}
