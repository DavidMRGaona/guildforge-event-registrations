<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Filament;

use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Text\ParticipantInformation;
use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\EventRegistrations\Application\DTOs\UpdateRegistrationConfigDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\EventRegistrationsServiceProvider;
use Modules\EventRegistrations\Filament\Pages\RegistrationsSettings;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationConfigRelationManager;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationsRelationManager;
use Modules\EventRegistrations\Filament\Widgets\RegistrationStatsWidget;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

final class EventRegistrationsPanelTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel();
        $this->actingAsPanelAdmin();
        $this->event = EventModel::factory()->create();
    }

    public function test_config_relation_manager_renders(): void
    {
        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->assertOk();
    }

    public function test_config_relation_manager_saves_the_configuration(): void
    {
        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.max_participants', 12)
            ->call('save')
            ->assertHasNoErrors();

        $config = EventRegistrationConfigModel::query()->where('event_id', $this->event->id)->firstOrFail();
        $this->assertTrue($config->registration_enabled);
        $this->assertSame(12, $config->max_participants);
    }

    public function test_the_config_tab_shows_a_stored_maximum_of_zero_as_no_limit_and_saves_it(): void
    {
        EventRegistrationConfigModel::create(['event_id' => $this->event->id, 'registration_enabled' => true, 'max_participants' => 0]);

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->assertSet('configData.max_participants', null)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(EventRegistrationConfigModel::query()->findOrFail($this->event->id)->max_participants);
    }

    public function test_the_config_tab_saves_the_notification_email_and_shows_it_again(): void
    {
        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.notification_email', 'organisers@example.test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('organisers@example.test', EventRegistrationConfigModel::query()->findOrFail($this->event->id)->notification_email);

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->assertSet('configData.notification_email', 'organisers@example.test');
    }

    public function test_the_config_tab_clears_the_notification_email_when_emptied(): void
    {
        EventRegistrationConfigModel::create(['event_id' => $this->event->id, 'registration_enabled' => true, 'notification_email' => 'organisers@example.test']);

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.notification_email', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(EventRegistrationConfigModel::query()->findOrFail($this->event->id)->notification_email);
    }

    public function test_the_config_tab_saves_the_confirmation_message(): void
    {
        $component = Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.confirmation_message', 'Trae tu ejército pintado')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Trae tu ejército pintado', EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);

        $component->set('configData.confirmation_message', '   ')->call('save')->assertHasNoErrors();

        $this->assertNull(EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);
    }

    public function test_the_config_tab_rejects_participant_information_over_the_common_length(): void
    {
        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.confirmation_message', str_repeat('a', ParticipantInformation::MAX_LENGTH + 1))
            ->call('save')
            ->assertHasErrors(['configData.confirmation_message']);

        $this->assertNull(EventRegistrationConfigModel::query()->find($this->event->id));
    }

    public function test_the_config_tab_accepts_the_maximum_with_line_breaks_sent_as_crlf(): void
    {
        // 999 characters and a line break, as a browser sends a textarea: the break counts once
        $text = str_repeat('a', 500)."\r\n".str_repeat('b', ParticipantInformation::MAX_LENGTH - 501);

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.confirmation_message', $text)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertStringStartsWith(str_repeat('a', 500), (string) EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);
    }

    public function test_changing_the_participant_information_is_logged_without_the_text(): void
    {
        $admin = auth()->user();
        $logged = [];
        Log::listen(static function (MessageLogged $message) use (&$logged): void {
            $logged[] = $message;
        });

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.confirmation_message', 'Llama al timbre del 3.º')
            ->call('save')
            ->assertHasNoErrors();

        $entries = array_values(array_filter($logged, static fn (MessageLogged $entry): bool => $entry->message === 'Event participant information changed'));
        $this->assertCount(1, $entries);
        $this->assertSame('info', $entries[0]->level);
        $this->assertSame(['actor_id' => (string) $admin?->getAuthIdentifier(), 'event_id' => $this->event->id], $entries[0]->context);
        $this->assertStringNotContainsString('timbre', json_encode($logged, JSON_THROW_ON_ERROR));

        // Saving again without changing it logs nothing more
        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.max_participants', 12)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertCount(1, array_filter($logged, static fn (MessageLogged $entry): bool => $entry->message === 'Event participant information changed'));
    }

    public function test_the_participant_information_is_validated_on_the_server_when_saving_the_config(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(EventRegistrationServiceInterface::class)->updateConfig(UpdateRegistrationConfigDTO::fromArray([
            'event_id' => $this->event->id,
            'confirmation_message' => str_repeat('a', ParticipantInformation::MAX_LENGTH + 1),
        ]));
    }

    public function test_saving_the_config_tab_keeps_the_fields_it_does_not_show(): void
    {
        $customFields = [['name' => 'army', 'label' => 'Ejército', 'type' => 'text', 'required' => true]];
        EventRegistrationConfigModel::create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'requires_payment' => true,
            'confirmation_message' => 'Trae tus dados',
            'custom_fields' => $customFields,
        ]);

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.max_participants', 12)
            ->call('save')
            ->assertHasNoErrors();

        $config = EventRegistrationConfigModel::query()->findOrFail($this->event->id);
        $this->assertSame(12, $config->max_participants);
        $this->assertTrue($config->requires_payment);
        $this->assertSame('Trae tus dados', $config->confirmation_message);
        $this->assertSame($customFields, $config->custom_fields);
    }

    public function test_saving_the_config_tab_with_registration_disabled_keeps_the_hidden_fields(): void
    {
        EventRegistrationConfigModel::create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'max_participants' => 12,
            'waiting_list_enabled' => false,
            'requires_confirmation' => true,
            'members_only' => true,
            'notification_email' => 'organisers@example.test',
        ]);

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', false)
            ->call('save')
            ->assertHasNoErrors();

        $config = EventRegistrationConfigModel::query()->findOrFail($this->event->id);
        $this->assertFalse($config->registration_enabled);
        $this->assertSame(12, $config->max_participants);
        $this->assertFalse($config->waiting_list_enabled);
        $this->assertTrue($config->requires_confirmation);
        $this->assertTrue($config->members_only);
        $this->assertSame('organisers@example.test', $config->notification_email);
    }

    public function test_registrations_relation_manager_renders_when_registration_is_enabled(): void
    {
        EventRegistrationConfigModel::create(['event_id' => $this->event->id, 'registration_enabled' => true]);

        Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->assertOk();
    }

    #[DataProvider('datesCappedAtTheEventStart')]
    public function test_the_config_tab_refuses_a_date_after_the_event_start(string $field): void
    {
        $event = $this->eventStartingAt('2030-04-12 10:00:00');

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.registration_opens_at', '2030-04-01 10:00:00')
            ->set("configData.{$field}", '2030-04-12 10:01:00')
            ->call('save')
            ->assertHasErrors(["configData.{$field}" => 'before_or_equal'])
            ->assertSee('No puede ser posterior al inicio del evento (12/04/2030 10:00)');

        $this->assertFalse(EventRegistrationConfigModel::query()->where('event_id', $event->id)->exists());
    }

    #[DataProvider('datesCappedAtTheEventStart')]
    public function test_the_config_tab_accepts_a_date_equal_to_the_event_start(string $field): void
    {
        $event = $this->eventStartingAt('2030-04-12 10:00:00');

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.registration_opens_at', '2030-04-01 10:00:00')
            ->set("configData.{$field}", '2030-04-12 10:00:00')
            ->call('save')
            ->assertHasNoErrors();

        $config = EventRegistrationConfigModel::query()->where('event_id', $event->id)->firstOrFail();
        $this->assertSame('2030-04-12 10:00:00', $this->wallTime($config->{$field}));
    }

    public function test_the_config_tab_saves_with_its_untouched_defaults(): void
    {
        $event = $this->eventStartingAt('2030-04-12 10:00:00');

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(EventRegistrationConfigModel::query()->where('event_id', $event->id)->exists());
    }

    #[DataProvider('datesCappedAtTheEventStart')]
    public function test_the_config_tab_explains_the_cap_in_english(string $field): void
    {
        app()->setLocale('en');
        $event = $this->eventStartingAt('2030-04-12 10:00:00');

        Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->set('configData.registration_enabled', true)
            ->set('configData.registration_opens_at', '2030-04-01 10:00:00')
            ->set("configData.{$field}", '2030-04-12 10:01:00')
            ->call('save')
            ->assertSee('Cannot be later than the event start (12/04/2030 10:00)');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function datesCappedAtTheEventStart(): array
    {
        return [
            'registration close' => ['registration_closes_at'],
            'cancellation deadline' => ['cancellation_deadline'],
        ];
    }

    public function test_stats_widget_renders(): void
    {
        Livewire::test(RegistrationStatsWidget::class)->assertOk();
    }

    public function test_export_downloads_the_event_registrations_as_csv(): void
    {
        EventRegistrationConfigModel::create(['event_id' => $this->event->id, 'registration_enabled' => true]);
        $attendee = UserModel::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@example.com']);
        EventRegistrationModel::create([
            'event_id' => $this->event->id,
            'user_id' => $attendee->id,
            'state' => RegistrationState::Confirmed,
        ]);
        $otherEvent = EventModel::factory()->create();
        $outsider = UserModel::factory()->create(['email' => 'outsider@example.com']);
        EventRegistrationModel::create([
            'event_id' => $otherEvent->id,
            'user_id' => $outsider->id,
            'state' => RegistrationState::Confirmed,
        ]);

        $component = Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->callTableAction('export')
            ->assertFileDownloaded("inscripciones-{$this->event->slug}.csv");

        $csv = $this->downloadedContent($component);

        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $this->assertStringContainsString(__('event-registrations::messages.fields.email'), $csv);
        $this->assertStringContainsString('Ana Pérez', $csv);
        $this->assertStringContainsString('ana@example.com', $csv);
        $this->assertStringContainsString(RegistrationState::Confirmed->label(), $csv);
        $this->assertStringNotContainsString('outsider@example.com', $csv);
    }

    #[DataProvider('formulaValues')]
    public function test_export_neutralises_values_that_spreadsheets_would_run_as_formulas(string $name): void
    {
        $this->registerAttendee(UserModel::factory()->create(['name' => $name, 'email' => 'formula@example.com']));

        $rows = $this->exportedRows();

        $this->assertSame("'".$name, $rows[1][0]);
        $this->assertSame('formula@example.com', $rows[1][1]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function formulaValues(): array
    {
        return [
            'equals' => ['=HYPERLINK("http://x")'],
            'plus' => ['+1+1'],
            'minus' => ['-1+1'],
            'at' => ['@SUM(1;1)'],
            'tab' => ["\t=1+1"],
            'carriage return' => ["\r=1+1"],
        ];
    }

    /**
     * The file uses `;`, but whoever opens it may split it by another separator
     */
    #[DataProvider('namesThatSplitIntoFormulas')]
    public function test_no_cell_of_the_export_is_a_formula_however_it_is_split(string $name, string $guarded): void
    {
        $this->registerAttendee(UserModel::factory()->create(['name' => $name, 'email' => 'formula@example.com']));

        foreach ([';', ',', "\t"] as $separator) {
            foreach ($this->exportedRows($separator) as $row) {
                foreach ($row as $cell) {
                    $this->assertDoesNotMatchRegularExpression('/^[ "]*[=+\-@]/', (string) $cell);
                }
            }
        }

        $this->assertSame($guarded, $this->exportedRows()[1][0]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function namesThatSplitIntoFormulas(): array
    {
        return [
            'comma' => ['x,=1+1', "x,'=1+1"],
            'semicolon' => ['x;-1+1', "x;'-1+1"],
            'tab' => ["x\t+1+1", "x\t'+1+1"],
            'line break' => ["x\n@SUM(A1)", "x\n'@SUM(A1)"],
        ];
    }

    public function test_export_uses_semicolons_and_quotes_values_that_contain_them(): void
    {
        $this->registerAttendee(UserModel::factory()->create(['name' => 'Pérez; Ana', 'email' => 'ana@example.com']));

        $csv = $this->exportedCsv();
        $rows = $this->exportedRows();

        $this->assertStringContainsString('"Pérez; Ana";ana@example.com;', $csv);
        $this->assertCount(6, $rows[0]);
        $this->assertSame('Pérez; Ana', $rows[1][0]);
        $this->assertSame('ana@example.com', $rows[1][1]);
    }

    public function test_export_includes_registrations_of_deactivated_users(): void
    {
        $attendee = UserModel::factory()->create(['name' => 'Usuaria desactivada', 'email' => 'gone@example.com']);
        $this->registerAttendee($attendee);
        $attendee->delete();

        $rows = $this->exportedRows();

        $this->assertCount(2, $rows);
        $this->assertSame('Usuaria desactivada', $rows[1][0]);
        $this->assertSame('gone@example.com', $rows[1][1]);
    }

    public function test_export_is_hidden_without_the_export_permission(): void
    {
        EventRegistrationConfigModel::create(['event_id' => $this->event->id, 'registration_enabled' => true]);
        $this->actingAs($this->editorWithPermissions(['events.update', 'event-registrations:registrations.view_any']));

        Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->assertTableActionHidden('export');
    }

    public function test_the_stats_widget_is_registered_on_the_dashboard(): void
    {
        $this->assertContains(
            RegistrationStatsWidget::class,
            (new EventRegistrationsServiceProvider($this->app))->registerFilamentWidgets(),
        );
    }

    public function test_the_stats_widget_is_visible_to_users_who_can_list_registrations(): void
    {
        $this->assertTrue(RegistrationStatsWidget::canView());
    }

    public function test_the_stats_widget_is_hidden_without_permission_to_list_registrations(): void
    {
        $this->actingAs(UserModel::factory()->create());

        $this->assertFalse(RegistrationStatsWidget::canView());
    }

    public function test_the_settings_form_offers_only_the_emails_the_module_sends(): void
    {
        Livewire::test(RegistrationsSettings::class)
            ->assertOk()
            ->assertFormFieldExists('send_registration_email')
            ->assertFormFieldExists('send_confirmation_email')
            ->assertFormFieldExists('send_promotion_email')
            ->assertFormFieldExists('send_cancellation_email')
            ->assertFormFieldDoesNotExist('send_waiting_list_email')
            ->assertFormFieldDoesNotExist('send_rejection_email');
    }

    public function test_settings_saved_with_the_removed_email_toggles_still_load(): void
    {
        config()->set('modules.settings.event-registrations', [
            'default_registration_enabled' => true,
            'send_promotion_email' => false,
            'send_waiting_list_email' => true,
            'send_rejection_email' => true,
        ]);

        Livewire::test(RegistrationsSettings::class)
            ->assertOk()
            ->assertSet('data.default_registration_enabled', true)
            ->assertSet('data.send_promotion_email', false);
    }

    private function registerAttendee(UserModel $attendee): void
    {
        EventRegistrationConfigModel::query()->firstOrCreate(['event_id' => $this->event->id], ['registration_enabled' => true]);
        EventRegistrationModel::create([
            'event_id' => $this->event->id,
            'user_id' => $attendee->id,
            'state' => RegistrationState::Confirmed,
        ]);
    }

    private function exportedCsv(): string
    {
        $component = Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->callTableAction('export');

        return $this->downloadedContent($component);
    }

    /**
     * The exported file parsed as CSV, without the BOM.
     *
     * @return list<list<string|null>>
     */
    private function exportedRows(string $separator = ';'): array
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        fwrite($stream, substr($this->exportedCsv(), strlen("\u{FEFF}")));
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, separator: $separator, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Content of the file the component sent for download (Livewire keeps it base64 encoded in its effects).
     *
     * @param  Testable<RegistrationsRelationManager>  $component
     */
    private function downloadedContent(Testable $component): string
    {
        $content = data_get($component->__get('effects'), 'download.content');

        return base64_decode(is_string($content) ? $content : '');
    }

    private function wallTime(?\DateTimeInterface $instant): ?string
    {
        return $instant instanceof \DateTimeInterface ? app(TimezoneServiceInterface::class)->toDisplayWallTime($instant, 'Y-m-d H:i:s') : null;
    }

    private function eventStartingAt(string $startDate): EventModel
    {
        // The wall time the admin sees, whatever zone the dates are stored in
        $timezone = new DateTimeZone('Europe/Madrid');

        return EventModel::factory()->create([
            'start_date' => new DateTimeImmutable($startDate, $timezone),
            'end_date' => new DateTimeImmutable('2030-04-12 14:00:00', $timezone),
        ]);
    }
}
