<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Http\Requests;

use App\Http\Rules\ParticipantInformationLength;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The event's «Información para los inscritos» written from the event page by whoever proposed
 * it (event-registrations#151): the core's common rule, a line break counting once. Who may send
 * it is decided by the controller, after the event is known to be published.
 */
final class UpdateParticipantInformationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Always sent, empty to remove it: a request without the field never blanks it
            'participant_information' => ['present', ...ParticipantInformationLength::rules()],
        ];
    }

    public function participantInformation(): ?string
    {
        $text = $this->validated('participant_information');

        return is_string($text) ? $text : null;
    }
}
