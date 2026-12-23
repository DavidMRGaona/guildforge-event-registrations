<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationConfigRelationManager;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationsRelationManager;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\PersonalData\NotificationAddressesPersonalDataSource;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationEditor;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Whatever read a row before an erasure (a staff action, a form already open) never writes back
 * what was erased (event-registrations#159).
 */
final class ErasedDataStaysErasedTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel();
        $this->actingAsPanelAdmin();
        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
        ]);
    }

    public function test_saving_a_registration_read_before_the_erasure_keeps_it_empty(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::Pending);
        $stale = $this->read($registration);
        $this->anonymize($registration);

        $stale->confirm();
        $this->app->make(EventRegistrationRepositoryInterface::class)->save($stale);

        $this->assertErased($registration);
        $this->assertSame(RegistrationState::Confirmed, $registration->refresh()->state);
    }

    public function test_moving_up_the_waiting_list_keeps_it_empty(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::WaitingList, ['position' => 2]);
        $stale = $this->read($registration);
        $this->anonymize($registration);

        $stale->updatePosition(1);
        $this->app->make(EventRegistrationRepositoryInterface::class)->save($stale);

        $this->assertErased($registration);
        $this->assertSame(1, $registration->refresh()->position);
    }

    public function test_what_an_operation_writes_is_still_saved(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::Cancelled);
        $entity = $this->read($registration);

        $entity->reactivate(RegistrationState::Pending, ['diet' => 'Sin gluten'], 'Nueva nota', ['diet' => ['label' => 'Alergias', 'type' => 'text']]);
        $this->app->make(EventRegistrationRepositoryInterface::class)->save($entity);

        $row = $registration->refresh();
        $this->assertSame(['diet' => 'Sin gluten'], $row->form_data);
        $this->assertSame(['diet' => ['label' => 'Alergias', 'type' => 'text']], $row->form_questions);
        $this->assertSame('Nueva nota', $row->notes);
        // Signing up again never touches what the organisers wrote
        $this->assertSame('Debe una cuota', $row->admin_notes);

        $entity = $this->read($registration);
        $entity->updateAdminNotes('Pagada');
        $entity->updateNotes(null);
        $this->app->make(EventRegistrationRepositoryInterface::class)->save($entity);

        $this->assertSame('Pagada', $registration->refresh()->admin_notes);
        $this->assertNull($registration->refresh()->notes);
    }

    public function test_a_configuration_read_before_the_erasure_does_not_bring_the_address_back(): void
    {
        $this->configWithAddress('ana@example.org');
        $configs = $this->app->make(EventRegistrationConfigRepositoryInterface::class);
        $stale = $configs->findByEvent($this->event->id);
        $this->assertInstanceOf(EventRegistrationConfig::class, $stale);
        $this->eraseAddress('ana@example.org');

        $stale->setMembersOnly(true);
        $configs->save($stale);

        $config = EventRegistrationConfigModel::query()->findOrFail($this->event->id);
        $this->assertNull($config->notification_email);
        $this->assertTrue($config->members_only);
    }

    public function test_the_edit_dialog_opened_before_the_account_was_anonymized_does_not_write_the_notes_back(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::Confirmed);
        $table = $this->registrationsTab()->mountTableAction('edit', $registration);
        $this->anonymize($registration);

        $table->callMountedTableAction()->assertHasNoErrors();

        $this->assertErased($registration);
    }

    public function test_an_anonymized_registration_takes_no_new_notes_and_can_still_be_edited(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::Pending);
        $this->anonymize($registration);

        $this->registrationsTab()
            ->mountTableAction('edit', $registration)
            ->assertFormFieldDisabled('admin_notes')
            ->setTableActionData(['state' => RegistrationState::Confirmed->value, 'admin_notes' => 'Otra vez'])
            ->callMountedTableAction()
            ->assertHasNoErrors();

        $row = $registration->refresh();
        $this->assertSame(RegistrationState::Confirmed, $row->state);
        $this->assertNull($row->admin_notes);
    }

    public function test_the_edit_dialog_saves_the_notes_of_an_account(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::Confirmed);

        $this->registrationsTab()
            ->callTableAction('edit', $registration, ['admin_notes' => 'Pagada'])
            ->assertHasNoErrors();

        $this->assertSame('Pagada', $registration->refresh()->admin_notes);
    }

    public function test_saving_the_dialog_decides_again_whether_the_account_takes_notes(): void
    {
        $registration = $this->writtenRegistration(RegistrationState::Pending);
        $editor = $this->app->make(RegistrationEditor::class);
        $this->assertTrue($editor->takesNotes($registration));
        $this->anonymize($registration);

        // As if the dialog had sent them a moment before the erasure finished
        $editor->save($registration, ['state' => RegistrationState::Confirmed, 'admin_notes' => 'Debe una cuota']);

        $this->assertFalse($editor->takesNotes($registration));
        $this->assertErased($registration);
        $this->assertSame(RegistrationState::Confirmed, $registration->refresh()->state);
    }

    public function test_the_config_tab_opened_before_the_erasure_does_not_bring_the_address_back(): void
    {
        $this->configWithAddress('ana@example.org');
        $tab = $this->configTab();
        $this->eraseAddress('ana@example.org');

        $tab->set('configData.members_only', true)->call('save')->assertHasNoErrors();

        $config = EventRegistrationConfigModel::query()->findOrFail($this->event->id);
        $this->assertNull($config->notification_email);
        $this->assertTrue($config->members_only);
        // The tab shows what is stored, so saving it again brings nothing back either
        $tab->assertSet('configData.notification_email', null)->call('save');
        $this->assertNull(EventRegistrationConfigModel::query()->findOrFail($this->event->id)->notification_email);
    }

    public function test_the_config_tab_saves_an_address_typed_again_after_the_erasure(): void
    {
        $this->configWithAddress('ana@example.org');
        $tab = $this->configTab();
        $this->eraseAddress('ana@example.org');

        $tab->set('configData.notification_email', 'otra@example.org')->call('save')->assertHasNoErrors();

        $this->assertSame('otra@example.org', EventRegistrationConfigModel::query()->findOrFail($this->event->id)->notification_email);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function writtenRegistration(RegistrationState $state, array $attributes = []): EventRegistrationModel
    {
        return EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => UserModel::factory()->create()->id,
            'state' => $state,
            'form_data' => ['phone' => '600000000'],
            'form_questions' => ['phone' => ['label' => 'Teléfono', 'type' => 'text']],
            'notes' => 'Llego tarde',
            'admin_notes' => 'Debe una cuota',
            ...$attributes,
        ]);
    }

    private function read(EventRegistrationModel $registration): EventRegistration
    {
        return $this->app->make(EventRegistrationRepositoryInterface::class)
            ->findOrFail(EventRegistrationId::fromString($registration->id));
    }

    private function anonymize(EventRegistrationModel $registration): void
    {
        $this->app->make(UserServiceInterface::class)->anonymize($registration->user_id);
    }

    private function assertErased(EventRegistrationModel $registration): void
    {
        $row = $registration->refresh();
        $this->assertNull($row->form_data);
        $this->assertNull($row->form_questions);
        $this->assertNull($row->notes);
        $this->assertNull($row->admin_notes);
    }

    private function configWithAddress(string $email): void
    {
        EventRegistrationConfigModel::query()->create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'notification_email' => $email,
        ]);
    }

    private function eraseAddress(string $email): void
    {
        DB::transaction(fn () => $this->app->make(NotificationAddressesPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail($email)));
    }

    /**
     * @return Testable<RegistrationsRelationManager>
     */
    private function registrationsTab(): Testable
    {
        return Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
    }

    /**
     * @return Testable<RegistrationConfigRelationManager>
     */
    private function configTab(): Testable
    {
        return Livewire::test(RegistrationConfigRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
    }
}
