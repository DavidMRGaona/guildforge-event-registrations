<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\Concerns;

use App\Application\Mail\Content\DTOs\ResolvedMailContentDTO;
use App\Application\Mail\Content\Services\EditableMailContentInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Mail\Content\MailContentDocument;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationMailSample;
use Modules\EventRegistrations\Notifications\Support\LiteralLine;

/**
 * The parts every registration mail shares since they are editable (event-registrations#151):
 * the content the association wrote in the panel, read when the mail is built in the queue
 * worker, the values of its placeholders, the event's information for participants (read then
 * too, never when queued) and the panel's preview, which shows a sample and unsaved content.
 * Reads `$this->event` (EventModel) of the notification.
 */
trait BuildsEditableRegistrationMail
{
    /** The panel's preview: this unsaved content (null: the original text) instead of the stored one */
    private bool $previewing = false;

    private ?MailContentDocument $previewDocument = null;

    private ?RegistrationMailSample $previewSample = null;

    private function previewing(?MailContentDocument $document, RegistrationMailSample $sample): static
    {
        $this->previewing = true;
        $this->previewDocument = $document;
        $this->previewSample = $sample;

        return $this;
    }

    /**
     * Whom the mail greets: the account's name, as it always did; the sample person in the preview.
     */
    private function recipientName(object $notifiable): string
    {
        if ($this->previewSample instanceof RegistrationMailSample) {
            return $this->previewSample->name;
        }

        return $notifiable instanceof UserModel ? (string) $notifiable->name : '';
    }

    /**
     * What every registration mail may name: values are plain text, the core escapes them.
     *
     * @param  array<string, string>  $more  placeholders only this mail offers
     * @return array<string, string>
     */
    private function registrationValues(string $name, array $more = []): array
    {
        return [
            'name' => $name,
            'site' => app(SiteBrandingServiceInterface::class)->siteName(),
            'event' => $this->event->title,
            'date' => $this->eventDate(),
            'location' => (string) $this->event->location,
            'event_url' => $this->eventUrl(),
            ...$more,
        ];
    }

    /**
     * @param  array<string, string>  $values
     */
    private function editableContent(string $key, array $values): ResolvedMailContentDTO
    {
        $editable = app(EditableMailContentInterface::class);

        if (! $this->previewing) {
            return $editable->for($key, $values);
        }

        return $this->previewDocument instanceof MailContentDocument
            ? $editable->resolve($key, $this->previewDocument, $values)
            : ResolvedMailContentDTO::original();
    }

    /**
     * The event's «Información para los inscritos», as it is now: read when the mail is built,
     * so a mail sent days after it was queued carries the text in force. A sample in the preview.
     */
    private function participantInformation(): ?string
    {
        if ($this->previewSample instanceof RegistrationMailSample) {
            return $this->previewSample->participantInformation;
        }

        // An event never stored has no information (and an empty id is no UUID to PostgreSQL)
        $eventId = (string) $this->event->id;

        if ($eventId === '') {
            return null;
        }

        $config = app(EventRegistrationConfigRepositoryInterface::class)->findByEvent($eventId);

        return $config instanceof EventRegistrationConfig ? $config->confirmationMessage() : null;
    }

    /**
     * «Detalles del evento» with the date and, when it has one, the place.
     */
    private function addEventDetails(MailMessage $mail): MailMessage
    {
        return $mail
            ->line(__('event-registrations::messages.emails.event_details'))
            ->line('**'.__('event-registrations::messages.emails.date').':** '.$this->eventDate())
            ->when($this->event->location, fn (MailMessage $mail): MailMessage => $mail->line(LiteralLine::labelled(__('event-registrations::messages.emails.location'), (string) $this->event->location)));
    }

    private function eventDate(): string
    {
        return app(TimezoneServiceInterface::class)->format($this->event->start_date);
    }

    private function eventUrl(): string
    {
        return url('/eventos/'.$this->event->slug);
    }
}
