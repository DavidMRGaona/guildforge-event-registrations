<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Proposals\Enums\ProposalStatus;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\PersonalData\RegistrationsPersonalDataSource;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * The registrations as personal data (event-registrations#159): what the person wrote, what the
 * organisers wrote about them and the registration itself.
 */
final class RegistrationsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    private const string TABLE = 'event_registrations_registrations';

    protected ?string $moduleName = 'event-registrations';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(RegistrationsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        EventRegistrationModel::query()->create([
            'event_id' => $this->event()->id,
            'user_id' => $subject->userId(),
            'state' => RegistrationState::Confirmed,
            'form_data' => [
                'full_name' => $person->name(),
                'contact' => $person->email,
                'phone' => $person->phone,
            ],
            'form_questions' => ['full_name' => ['label' => 'Nombre', 'type' => 'text']],
            'notes' => "Llámame al {$person->phone}",
            'admin_notes' => "{$person->name()} paga en la puerta",
            'confirmed_at' => now(),
        ]);
    }

    protected function personalDataTables(): array
    {
        return [self::TABLE];
    }

    public function test_every_table_and_column_of_the_module_is_accounted_for(): void
    {
        $covered = [
            // This source: what was written and the registration itself, all handed over
            self::TABLE => [
                'id', 'event_id', 'user_id', 'state', 'position', 'form_data', 'form_questions', 'notes', 'admin_notes',
                'confirmed_at', 'cancelled_at', 'reminder_sent_at', 'created_at', 'updated_at',
                // Not handed over: whether the spot it freed was given to somebody, which says nothing of the person
                'spot_to_hand_out',
            ],
            // The notification address has its own source. The rest is the event's content
            'event_registrations_configs' => [
                'event_id', 'registration_enabled', 'max_participants', 'waiting_list_enabled', 'max_waiting_list',
                'registration_opens_at', 'registration_closes_at', 'cancellation_deadline', 'requires_confirmation',
                'requires_payment', 'members_only', 'custom_fields', 'confirmation_message', 'notification_email',
                'created_at', 'updated_at',
            ],
            // Ids of events and when
            'event_registrations_survey_ends' => ['event_id', 'announced_at'],
            'event_registrations_activity_ends' => ['event_id', 'ends_at', 'announced_at'],
        ];

        $tables = array_values(array_filter(
            array_map(static fn (array $table): string => $table['name'], DB::getSchemaBuilder()->getTables()),
            static fn (string $table): bool => str_starts_with($table, 'event_registrations_'),
        ));

        $this->assertEqualsCanonicalizing(array_keys($covered), $tables, 'A new table needs a source or a reason why it holds nothing about a person.');

        foreach ($covered as $table => $columns) {
            $this->assertEqualsCanonicalizing($columns, DB::getSchemaBuilder()->getColumnListing($table), "A new column of {$table} needs a source or a reason why it holds nothing about a person.");
        }
    }

    public function test_the_answers_carry_the_questions_as_they_were_read(): void
    {
        $event = $this->eventAsking([
            ['name' => 'experience', 'label' => 'Experiencia previa', 'type' => 'select', 'required' => true, 'options' => ['Ninguna', 'Mucha']],
            ['name' => 'car', 'label' => '¿Vienes en coche?', 'type' => 'checkbox', 'required' => false],
        ]);
        $user = UserModel::factory()->create();
        $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO(
            eventId: $event->id,
            userId: $user->id,
            formData: ['experience' => 'Mucha', 'car' => '1'],
        ));

        // The form changes afterwards: one question reworded, the other removed
        $this->ask($event, [['name' => 'experience', 'label' => 'Nivel', 'type' => 'text', 'required' => false]]);

        $export = $this->exportOf($user);

        $this->assertSame(
            [['question' => 'Experiencia previa', 'answer' => 'Mucha'], ['question' => '¿Vienes en coche?', 'answer' => true]],
            $export->data['registrations'][0]['answers'],
        );
        $fields = $export->records[0]->fields;
        $this->assertSame('Mucha', $fields['Experiencia previa']);
        $this->assertSame('Sí', $fields['¿Vienes en coche?']);
        $this->assertArrayNotHasKey('experience', $fields);
    }

    public function test_joining_the_waiting_list_keeps_the_questions_too(): void
    {
        $event = $this->eventAsking([['name' => 'diet', 'label' => 'Alergias', 'type' => 'text', 'required' => false]], maxParticipants: 1);
        $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO(eventId: $event->id, userId: UserModel::factory()->create()->id));
        $user = UserModel::factory()->create();
        $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO(eventId: $event->id, userId: $user->id, formData: ['diet' => 'Frutos secos']));
        $this->ask($event, []);

        $export = $this->exportOf($user);

        $this->assertSame(RegistrationState::WaitingList->value, $export->data['registrations'][0]['state']);
        $this->assertSame([['question' => 'Alergias', 'answer' => 'Frutos secos']], $export->data['registrations'][0]['answers']);
    }

    public function test_signing_up_again_keeps_the_questions_read_that_time(): void
    {
        $event = $this->eventAsking([['name' => 'diet', 'label' => 'Alergias', 'type' => 'text', 'required' => false]]);
        $user = UserModel::factory()->create();

        $this->assertSignsUpAgainWith($event, $user, RegistrationState::Confirmed);
    }

    public function test_joining_the_waiting_list_again_keeps_the_questions_read_that_time(): void
    {
        $event = $this->eventAsking([['name' => 'diet', 'label' => 'Alergias', 'type' => 'text', 'required' => false]], maxParticipants: 1);
        // Somebody holds the only spot
        $this->registrationOf(UserModel::factory()->create(), $event);
        $user = UserModel::factory()->create();

        $this->assertSignsUpAgainWith($event, $user, RegistrationState::WaitingList);
    }

    public function test_an_older_registration_takes_the_questions_of_today_and_never_shows_a_key(): void
    {
        $event = $this->eventAsking([
            ['name' => 'experience', 'label' => 'Experiencia previa', 'type' => 'text', 'required' => false],
            ['name' => 'car', 'label' => '¿Vienes en coche?', 'type' => 'checkbox', 'required' => false],
        ]);
        $user = UserModel::factory()->create();
        $this->registrationOf($user, $event, ['form_data' => ['experience' => 'Alguna', 'car' => '', 'tshirt_size' => 'XL']]);

        $export = $this->exportOf($user);

        $unknown = __('event-registrations::personal_data.registrations.unknown_question');
        $this->assertSame('Pregunta que ya no está en el formulario', $unknown);
        $this->assertSame(
            [['question' => 'Experiencia previa', 'answer' => 'Alguna'], ['question' => '¿Vienes en coche?', 'answer' => false], ['question' => $unknown, 'answer' => 'XL']],
            $export->data['registrations'][0]['answers'],
        );
        $this->assertStringNotContainsString('tshirt_size', (string) json_encode([$export->data, $export->records]));
    }

    public function test_a_form_written_by_hand_with_pieces_missing_breaks_neither_signing_up_nor_the_export(): void
    {
        $event = $this->event();
        // The panel cannot define questions yet: whatever is in the column was typed by hand
        EventRegistrationConfigModel::query()->create([
            'event_id' => $event->id,
            'registration_enabled' => true,
            'custom_fields' => [['name' => 'diet'], ['label' => 'Sin nombre', 'type' => 'text'], 'suelto', ['name' => 'car', 'label' => ['mal'], 'type' => 'checkbox']],
        ]);
        $user = UserModel::factory()->create();

        $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO(
            eventId: $event->id,
            userId: $user->id,
            formData: ['diet' => 'Sin gluten', 'car' => '1'],
        ));
        $older = UserModel::factory()->create();
        $this->registrationOf($older, $event, ['form_data' => ['diet' => 'Vegana']]);

        $unknown = __('event-registrations::personal_data.registrations.unknown_question');
        $this->assertSame(
            [['question' => $unknown, 'answer' => 'Sin gluten'], ['question' => $unknown, 'answer' => true]],
            $this->exportOf($user)->data['registrations'][0]['answers'],
        );
        $this->assertSame([['question' => $unknown, 'answer' => 'Vegana']], $this->exportOf($older)->data['registrations'][0]['answers']);
    }

    public function test_questions_that_read_alike_or_like_a_number_never_break_the_export(): void
    {
        $event = $this->event();
        $user = UserModel::factory()->create();
        $this->registrationOf($user, $event, [
            'form_data' => ['a' => 'uno', 'b' => 'dos', 'c' => 'tres', 'd' => 'cuatro'],
            'form_questions' => [
                'a' => ['label' => 'Notas', 'type' => 'text'],
                'b' => ['label' => 'Notas', 'type' => 'text'],
                'c' => ['label' => '2', 'type' => 'text'],
                'd' => ['label' => '  ', 'type' => 'text'],
            ],
            'notes' => 'mis notas',
        ]);

        $fields = $this->exportOf($user)->records[0]->fields;

        foreach (['mis notas', 'uno', 'dos', 'tres', 'cuatro'] as $value) {
            $this->assertContains($value, $fields);
        }
    }

    public function test_an_answer_with_several_values_reads_as_a_list_in_words(): void
    {
        $user = UserModel::factory()->create();
        $this->registrationOf($user, $this->event(), [
            'form_data' => ['games' => ['Ajedrez', 'Años 20'], 'flags' => [true, false], 'nested' => [['Uno', 'Dos'], 3], 'loose' => true, 'none' => []],
            'form_questions' => [
                'games' => ['label' => 'Juegos', 'type' => 'select'],
                'flags' => ['label' => 'Turnos', 'type' => 'select'],
                'nested' => ['label' => 'Mesas', 'type' => 'select'],
                'loose' => ['label' => 'Coche', 'type' => 'text'],
                'none' => ['label' => 'Vacía', 'type' => 'select'],
            ],
        ]);

        $export = $this->exportOf($user);

        $this->assertSame(['Ajedrez, Años 20', 'Sí, No', 'Uno, Dos, 3', 'Sí'], array_column($export->data['registrations'][0]['answers'], 'answer'));
        $this->assertSame('Ajedrez, Años 20', $export->records[0]->fields['Juegos']);
    }

    public function test_repeated_questions_are_numbered_past_one_that_already_reads_so(): void
    {
        $user = UserModel::factory()->create();
        $unknown = __('event-registrations::personal_data.registrations.unknown_question');
        $this->registrationOf($user, $this->event(), [
            'form_data' => ['a' => 'primera', 'b' => 'segunda', 'c' => 'tercera', 'd' => 'cuarta'],
            'form_questions' => ['a' => ['label' => "{$unknown} (2)", 'type' => 'text']],
        ]);

        $fields = $this->exportOf($user)->records[0]->fields;

        $this->assertSame('primera', $fields["{$unknown} (2)"]);
        $this->assertSame('segunda', $fields[$unknown]);
        $this->assertSame('tercera', $fields["{$unknown} (3)"]);
        $this->assertSame('cuarta', $fields["{$unknown} (4)"]);
    }

    public function test_the_export_holds_the_registration_and_both_kinds_of_notes(): void
    {
        $user = UserModel::factory()->create();
        $event = $this->event(['title' => 'Jornada de rol']);
        $this->registrationOf($user, $event, [
            'state' => RegistrationState::WaitingList,
            'position' => 3,
            'notes' => 'Llego tarde',
            'admin_notes' => 'Debe una cuota',
        ]);

        $export = $this->exportOf($user);

        $registration = $export->data['registrations'][0];
        $this->assertSame($event->id, $registration['event_id']);
        $this->assertSame('Jornada de rol', $registration['event_title']);
        $this->assertSame(3, $registration['waiting_list_position']);
        $this->assertSame('Llego tarde', $registration['notes']);
        $this->assertSame('Debe una cuota', $registration['organisation_notes']);
        $this->assertSame('Jornada de rol', $export->records[0]->title);
        $this->assertContains('Debe una cuota', $export->records[0]->fields);
    }

    public function test_an_event_whose_proposal_was_withdrawn_is_handed_over_without_its_title_or_date(): void
    {
        $user = UserModel::factory()->create();
        $event = $this->event(['title' => 'Borrador retirado']);
        $this->registrationOf($user, $event, ['notes' => 'Llego tarde']);
        $event->forceFill(['proposal_status' => ProposalStatus::Draft, 'submitted_at' => null])->save();

        $export = $this->exportOf($user);

        $registration = $export->data['registrations'][0];
        $this->assertSame($event->id, $registration['event_id']);
        $this->assertSame('Evento sin publicar', $registration['event_title']);
        $this->assertNull($registration['event_starts_at']);
        $this->assertSame('Evento sin publicar', $export->records[0]->title);
        $this->assertArrayNotHasKey('Fecha del evento', $export->records[0]->fields);
        $this->assertContains('Llego tarde', $export->records[0]->fields);
        $this->assertStringNotContainsString('Borrador retirado', (string) json_encode([$export->data, $export->records]));
    }

    public function test_erasing_empties_what_was_written_and_keeps_the_place(): void
    {
        $user = UserModel::factory()->create();
        $event = $this->event();
        $registration = $this->registrationOf($user, $event, [
            'state' => RegistrationState::WaitingList,
            'position' => 2,
            'form_data' => ['phone' => '600000000'],
            'form_questions' => ['phone' => ['label' => 'Teléfono', 'type' => 'text']],
            'notes' => 'Llego tarde',
            'admin_notes' => 'Debe una cuota',
        ]);

        $erasure = DB::transaction(fn () => $this->personalDataSource()->eraseFor(PersonalDataSubject::forAccount($user->id)));

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $erasure->outcome);
        $row = $registration->refresh();
        $this->assertNull($row->form_data);
        $this->assertNull($row->form_questions);
        $this->assertNull($row->notes);
        $this->assertNull($row->admin_notes);
        $this->assertSame(RegistrationState::WaitingList, $row->state);
        $this->assertSame(2, $row->position);
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame([], $this->exportOf($user)->data['registrations'][0]['answers']);
    }

    public function test_an_account_with_no_registrations_has_nothing(): void
    {
        $subject = PersonalDataSubject::forAccount(UserModel::factory()->create()->id);

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, DB::transaction(fn () => $this->personalDataSource()->eraseFor($subject))->outcome);
    }

    /**
     * Signs up, cancels and signs up again with the question reworded, then rewords it once more:
     * the copy shows the question as read the second time.
     */
    private function assertSignsUpAgainWith(EventModel $event, UserModel $user, RegistrationState $expected): void
    {
        $service = $this->app->make(EventRegistrationServiceInterface::class);
        $service->register(new RegisterToEventDTO(eventId: $event->id, userId: $user->id, formData: ['diet' => 'Ninguna']));
        $service->cancel($event->id, $user->id);
        $this->ask($event, [['name' => 'diet', 'label' => '¿Qué no puedes comer?', 'type' => 'text', 'required' => false]]);
        $service->register(new RegisterToEventDTO(eventId: $event->id, userId: $user->id, formData: ['diet' => 'Frutos secos']));
        $this->ask($event, [['name' => 'diet', 'label' => 'Dieta', 'type' => 'text', 'required' => false]]);

        $registration = $this->exportOf($user)->data['registrations'][0];

        $this->assertSame($expected->value, $registration['state']);
        $this->assertSame([['question' => '¿Qué no puedes comer?', 'answer' => 'Frutos secos']], $registration['answers']);
    }

    private function exportOf(UserModel $user): PersonalDataExportDTO
    {
        return $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($user->id));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes = []): EventModel
    {
        return EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
            ...$attributes,
        ]);
    }

    /**
     * @param  list<array{name: string, label: string, type: string, required: bool, options?: array<string>}>  $questions
     */
    private function eventAsking(array $questions, ?int $maxParticipants = null): EventModel
    {
        $event = $this->event();
        $this->ask($event, $questions, $maxParticipants);

        return $event;
    }

    /**
     * @param  list<array{name: string, label: string, type: string, required: bool, options?: array<string>}>  $questions
     */
    private function ask(EventModel $event, array $questions, ?int $maxParticipants = null): void
    {
        $config = EventRegistrationConfigModel::query()->firstOrNew(['event_id' => $event->id]);
        $config->fill(['registration_enabled' => true, 'custom_fields' => $questions]);

        if ($maxParticipants !== null) {
            $config->max_participants = $maxParticipants;
        }

        $config->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function registrationOf(UserModel $user, EventModel $event, array $attributes = []): EventRegistrationModel
    {
        return EventRegistrationModel::query()->create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'state' => RegistrationState::Confirmed,
            ...$attributes,
        ]);
    }
}
