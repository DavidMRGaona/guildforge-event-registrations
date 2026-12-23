<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;

final class RegisterToEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<string>>
     */
    public function rules(): array
    {
        return [
            // More than any form asks: what is not one of its fields is left out anyway
            'form_data' => ['sometimes', 'array', 'max:100'],
            'form_data.*' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * The answers to the fields of the event's form. Anything else sent with them is not kept.
     *
     * @return array<string, string|null>
     */
    public function formAnswers(): array
    {
        $config = app(EventRegistrationConfigRepositoryInterface::class)->findByEvent((string) $this->route('eventId'));

        return array_intersect_key($this->validated('form_data', []), $config?->askedQuestions() ?? []);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'form_data.array' => __('event-registrations::messages.validation.form_data_array'),
            'form_data.max' => __('event-registrations::messages.validation.form_data_array'),
            'notes.max' => __('event-registrations::messages.validation.notes_max'),
        ];
    }
}
