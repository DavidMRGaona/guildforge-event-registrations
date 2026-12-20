<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\Concerns;

use App\Notifications\Support\ParticipantInformationMail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The event's «Información para los inscritos» in the mails to participants, drawn by the core's
 * common block (core#1006): paragraphs and http/https links, everything else as written. Nothing
 * when the event has none. It goes right before the association's text.
 */
trait AddsOrganiserMessage
{
    private function addOrganiserMessage(MailMessage $message, ?string $organiserMessage): MailMessage
    {
        return ParticipantInformationMail::addTo($message, $organiserMessage);
    }
}
