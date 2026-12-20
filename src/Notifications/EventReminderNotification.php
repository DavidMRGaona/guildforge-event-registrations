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
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\EventRegistrations\EventRegistrationsServiceProvider;
use Modules\EventRegistrations\Notifications\Concerns\AddsOrganiserMessage;
use Modules\EventRegistrations\Notifications\Concerns\BuildsEditableRegistrationMail;
use Modules\EventRegistrations\Notifications\Concerns\DeliversSiteNotice;
use Modules\EventRegistrations\Notifications\EditableMails\EventReminderEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationMailSample;

/**
 * The reminder before the event: the «Recordatorio» editable mail (event-registrations#151).
 */
final class EventReminderNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    use AddsOrganiserMessage;
    use BuildsEditableRegistrationMail;
    use DeliversSiteNotice;
    use Queueable;

    public function mailCategory(): string
    {
        return EventRegistrationsServiceProvider::MAIL_REMINDERS;
    }

    public function __construct(
        private readonly EventModel $event,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->recipientName($notifiable);
        $date = $this->eventDate();
        $content = $this->editableContent(EventReminderEditableMail::KEY, $this->registrationValues($name));

        $message = EditableMailMessage::subject(new MailMessage, $content, __('event-registrations::messages.emails.reminder_subject', [
            'event' => $this->event->title,
            'date' => $date,
        ]));
        LiteralMailLine::greeting($message, 'event-registrations::messages.emails.greeting', ['name' => $name])
            ->line(LiteralMailLine::translated('event-registrations::messages.emails.reminder_body', [
                'event' => $this->event->title,
                'date' => $date,
            ]))
            ->when($this->event->location, fn (MailMessage $mail): MailMessage => $mail->line(LiteralMailLine::labelled(__('event-registrations::messages.emails.location'), (string) $this->event->location)));

        $this->addOrganiserMessage($message, $this->participantInformation());
        EditableMailMessage::body($message, $content, static fn (MailMessage $mail): MailMessage => $mail
            ->line(__('event-registrations::messages.emails.reminder_cancel')));

        $message->action(__('event-registrations::messages.emails.view_event'), $this->eventUrl());
        EditableMailMessage::extraButtons($message, $content);

        return EditableMailMessage::signOff($message, $content, static fn (MailMessage $mail): MailMessage => $mail);
    }

    /**
     * The mail as the panel's preview shows it: a sample event and this unsaved content.
     */
    public static function preview(?MailContentDocument $document): self
    {
        $sample = RegistrationMailSample::make();

        return (new self($sample->event))->previewing($document, $sample);
    }

    private function siteNoticeTitle(): string
    {
        return __('event-registrations::messages.notices.reminder', ['event' => $this->event->title]);
    }

    private function siteNoticeIcon(): string
    {
        return 'bell';
    }
}
