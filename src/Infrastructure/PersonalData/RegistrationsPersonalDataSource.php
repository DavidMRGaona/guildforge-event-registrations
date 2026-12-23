<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;

/**
 * The registrations of an account (event-registrations#159): the registration itself, what the
 * person wrote when signing up and the organisers' notes about them. Registrations are always made
 * with an account, so an address with no account has none.
 *
 * Erasing empties what was written and keeps the registration, its state and its place. Leaving the
 * events still to come is not part of it: GoneAccountRegistrations does that once the account is
 * gone. The account id stays: once the account is anonymized it names nobody.
 */
final readonly class RegistrationsPersonalDataSource implements PersonalDataSourceInterface
{
    public const string KEY = 'event-registrations.registrations';

    private const array WRITTEN = ['form_data', 'form_questions', 'notes', 'admin_notes'];

    private const string PREFIX = 'event-registrations::personal_data.registrations.';

    public function __construct(private TimezoneServiceInterface $timezone) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __(self::PREFIX.'label');
    }

    public function describe(): array
    {
        return array_map(static fn (string $category): PersonalDataCategoryDTO => new PersonalDataCategoryDTO(
            __(self::PREFIX."categories.{$category}.label"),
            __(self::PREFIX."categories.{$category}.purpose"),
            PersonalDataLegalBasis::Contract,
        ), ['registration', 'answers', 'organisation_notes']);
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        if (! $subject->isAccount()) {
            return PersonalDataExportDTO::nothing();
        }

        $registrations = EventRegistrationModel::query()
            ->with('event')
            ->where('user_id', $subject->userId())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($registrations->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        // Only for registrations older than the copy of their questions
        $configs = EventRegistrationConfigModel::query()->findMany($registrations->pluck('event_id'))->keyBy('event_id');

        $data = [];
        $records = [];

        foreach ($registrations as $registration) {
            $answers = $this->answers($registration, $configs->get($registration->event_id));
            $data[] = $this->row($registration, $answers);
            $records[] = $this->record($registration, $answers);
        }

        return new PersonalDataExportDTO(['registrations' => $data], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        if (! $subject->isAccount()) {
            return PersonalDataErasureDTO::erased();
        }

        return DB::transaction(function () use ($subject): PersonalDataErasureDTO {
            // Locked in id order: whoever is saving one of them waits, and then reads it emptied
            $ids = EventRegistrationModel::query()
                ->where('user_id', $subject->userId())
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return PersonalDataErasureDTO::erased();
            }

            // Only rows that still hold something, so a second run changes nothing
            EventRegistrationModel::query()
                ->whereKey($ids)
                ->where(function (Builder $query): void {
                    foreach (self::WRITTEN as $column) {
                        $query->orWhereNotNull($column);
                    }
                })
                ->update(array_fill_keys(self::WRITTEN, null));

            return PersonalDataErasureDTO::anonymized();
        });
    }

    /**
     * What the person answered, each with its question as they read it. A registration saved before
     * the questions were kept takes today's, and a question that is gone is said to be so: the field
     * names are never shown.
     *
     * @return list<array{question: string, answer: string|bool}>
     */
    private function answers(EventRegistrationModel $registration, ?EventRegistrationConfigModel $config): array
    {
        $given = $registration->form_data ?? [];
        $questions = $registration->form_questions ?: EventRegistrationConfig::questionsIn($config->custom_fields ?? []);
        $answers = [];

        // In the order of the form, then whatever answers no question of it
        foreach (array_keys(array_intersect_key($questions, $given) + $given) as $name) {
            $value = $given[$name];

            if (($questions[$name]['type'] ?? null) === 'checkbox') {
                // Unticked arrives empty
                $value = in_array($value, ['1', 1, true], true);
            } else {
                $value = $this->textOf($value);

                if ($value === '') {
                    continue;
                }
            }

            $question = trim((string) ($questions[$name]['label'] ?? ''));

            $answers[] = [
                'question' => $question === '' ? __(self::PREFIX.'unknown_question') : $question,
                'answer' => $value,
            ];
        }

        return $answers;
    }

    /**
     * An answer in words: several values as a list, never as JSON.
     */
    private function textOf(mixed $value): string
    {
        if (is_bool($value)) {
            return __(self::PREFIX.($value ? 'yes' : 'no'));
        }

        if (is_array($value)) {
            return implode(', ', array_filter(array_map($this->textOf(...), $value), static fn (string $text): bool => $text !== ''));
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Null for a proposal its author took back, hidden from every query: nothing of it is read.
     */
    private function eventOf(EventRegistrationModel $registration): ?EventModel
    {
        $event = $registration->getRelationValue('event');

        return $event instanceof EventModel ? $event : null;
    }

    private function titleOf(?EventModel $event): string
    {
        return $event instanceof EventModel ? $event->title : __('event-registrations::personal_data.unpublished_event');
    }

    /**
     * @param  list<array{question: string, answer: string|bool}>  $answers
     * @return array<string, mixed>
     */
    private function row(EventRegistrationModel $registration, array $answers): array
    {
        $event = $this->eventOf($registration);

        return [
            'id' => $registration->id,
            'event_id' => $registration->event_id,
            'event_title' => $this->titleOf($event),
            'event_starts_at' => $this->timezone->iso($event?->start_date),
            'state' => $registration->state->value,
            'waiting_list_position' => $registration->position,
            'registered_at' => $this->timezone->iso($registration->created_at),
            'confirmed_at' => $this->timezone->iso($registration->confirmed_at),
            'cancelled_at' => $this->timezone->iso($registration->cancelled_at),
            'reminder_sent_at' => $this->timezone->iso($registration->reminder_sent_at),
            'notes' => $registration->notes,
            'organisation_notes' => $registration->admin_notes,
            'answers' => $answers,
        ];
    }

    /**
     * @param  list<array{question: string, answer: string|bool}>  $answers
     */
    private function record(EventRegistrationModel $registration, array $answers): PersonalDataRecordDTO
    {
        $event = $this->eventOf($registration);
        $instants = [
            'event_date' => $event?->start_date,
            'registered_at' => $registration->created_at,
            'confirmed_at' => $registration->confirmed_at,
            'cancelled_at' => $registration->cancelled_at,
            'reminder_sent_at' => $registration->reminder_sent_at,
        ];

        $fields = [__(self::PREFIX.'fields.state') => $registration->state->label()];

        if ($registration->position !== null) {
            $fields[__(self::PREFIX.'fields.position')] = (string) $registration->position;
        }

        foreach ($instants as $field => $instant) {
            if ($instant !== null) {
                $fields[__(self::PREFIX."fields.{$field}")] = $this->timezone->format($instant);
            }
        }

        foreach (['notes' => $registration->notes, 'organisation_notes' => $registration->admin_notes] as $field => $text) {
            if ($text !== null && $text !== '') {
                $fields[__(self::PREFIX."fields.{$field}")] = $text;
            }
        }

        $copies = [];

        foreach ($answers as $answer) {
            $value = is_bool($answer['answer'])
                ? __(self::PREFIX.($answer['answer'] ? 'yes' : 'no'))
                : $answer['answer'];

            $fields[$this->freeLabel($fields, $answer['question'], $copies)] = $value;
        }

        return new PersonalDataRecordDTO($this->titleOf($event), $fields);
    }

    /**
     * A label no other field has, and never a number alone: questions are free text, two may read
     * the same or like one of the fields above, and a record refuses a label PHP reads as a number.
     *
     * @param  array<array-key, string>  $fields
     * @param  array<string, int>  $copies  the next number to try for each repeated question
     */
    private function freeLabel(array $fields, string $question, array &$copies): string
    {
        if ((string) (int) $question === $question) {
            $question = __(self::PREFIX.'numbered_question', ['question' => $question]);
        }

        if (! array_key_exists($question, $fields)) {
            return $question;
        }

        // From where the last one left off: any number of them stays linear
        $copy = $copies[$question] ?? 2;

        while (array_key_exists("{$question} ({$copy})", $fields)) {
            $copy++;
        }

        $copies[$question] = $copy + 1;

        return "{$question} ({$copy})";
    }
}
