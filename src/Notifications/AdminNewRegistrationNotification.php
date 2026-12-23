<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;

/**
 * The notice to the address typed in the event's «Email de notificación». That address may belong to
 * anybody, often an organiser without panel access, so the email carries no link to the panel
 * (event-registrations#140): whoever manages registrations there gets the bell notice with its link.
 */
final class AdminNewRegistrationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly EventModel $event,
        private readonly EventRegistration $registration,
        private readonly UserModel $user,
    ) {}

    /**
     * @return array<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('event-registrations::messages.emails.admin_new_registration_subject', [
                'event' => $this->event->title,
            ]))
            ->greeting(__('event-registrations::messages.emails.admin_greeting'))
            ->line(LiteralMailLine::translated('event-registrations::messages.emails.admin_new_registration_body', [
                'user' => $this->registrantName(),
                'email' => $this->user->email,
                'event' => $this->event->title,
            ]));

        // Add state information
        $state = $this->registration->state();
        $stateLabel = $state->label();

        $mail->line(__('event-registrations::messages.emails.admin_registration_state', [
            'state' => $stateLabel,
        ]));

        if ($state === RegistrationState::WaitingList) {
            $mail->line(__('event-registrations::messages.emails.admin_waiting_list_position', [
                'position' => $this->registration->position() ?? '-',
            ]));
        }

        if ($state === RegistrationState::Pending) {
            $mail->line(__('event-registrations::messages.emails.admin_requires_confirmation'));
        }

        return $mail;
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
            'user_id' => $this->user->id,
            'user_name' => $this->registrantName(),
            'type' => 'admin_new_registration',
        ];
    }

    /**
     * The public name, as the bell notice names the registrant; the account name only stands in
     * when there is none.
     */
    private function registrantName(): string
    {
        return PublicName::isMissing($this->user->display_name) ? $this->user->name : (string) $this->user->display_name;
    }
}
