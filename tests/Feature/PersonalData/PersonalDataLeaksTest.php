<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\PersonalData;

use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Events\UserRegisteredToEvent;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationsRelationManager;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Listeners\NotifyRegistrationManagers;
use Modules\EventRegistrations\Notifications\AdminNewRegistrationNotification;
use Modules\EventRegistrations\Notifications\NewRegistrationToManageNotification;
use Modules\EventRegistrations\Notifications\RegistrationCancelledNotification;
use Modules\EventRegistrations\Notifications\RegistrationConfirmedNotification;
use Modules\EventRegistrations\Notifications\RegistrationRejectedNotification;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;
use RuntimeException;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Where a registration's personal data could end up besides its tables (event-registrations#159):
 * the queue, the log and the panel.
 */
final class PersonalDataLeaksTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    public function test_queued_mails_carry_nothing_readable_about_anybody(): void
    {
        config(['queue.default' => 'database']);
        $event = EventModel::factory()->published()->create();
        $user = UserModel::factory()->create(['name' => 'Zeferino Quintanilla', 'display_name' => 'Zeferino Quintanilla', 'email' => 'zeferino@example.org']);
        $registration = new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: $event->id,
            userId: $user->id,
            state: RegistrationState::Confirmed,
            formData: ['phone' => '600123456'],
            notes: 'Llevo muletas',
            adminNotes: 'Debe una cuota',
        );

        foreach ([
            UserRegisteredNotification::class,
            RegistrationConfirmedNotification::class,
            WaitingListPromotedNotification::class,
            RegistrationCancelledNotification::class,
            RegistrationRejectedNotification::class,
        ] as $notification) {
            $user->notify(new $notification($event, $registration));
        }
        $user->notify(new NewRegistrationToManageNotification($event->id, $registration->id()->value, $user->id, 'Zeferino Quintanilla', RegistrationState::Confirmed, null));
        Notification::route('mail', 'organisers@example.org')->notify(new AdminNewRegistrationNotification($event, $registration, $user));

        $payloads = implode("\n", DB::table('jobs')->pluck('payload')->all());
        $this->assertNotSame('', $payloads);

        foreach (['Zeferino', 'zeferino@example.org', 'organisers@example.org', '600123456', 'muletas', 'Debe una cuota'] as $secret) {
            $this->assertStringNotContainsString(str_replace('/', '\/', $secret), $payloads);
        }

        // Still delivered: the worker reads what it cannot be read from outside
        $sent = [];
        Event::listen(MessageSent::class, static function (MessageSent $message) use (&$sent): void {
            $sent[] = $message->message->getTo()[0]->getAddress();
        });

        for ($i = 0; $i < 20 && DB::table('jobs')->exists(); $i++) {
            Artisan::call('queue:work', ['--once' => true]);
        }

        $this->assertFalse(DB::table('jobs')->exists());
        $this->assertContains('organisers@example.org', $sent);
        $this->assertContains('zeferino@example.org', $sent);
    }

    public function test_a_notice_that_cannot_be_queued_logs_no_message_that_may_name_somebody(): void
    {
        $event = EventModel::factory()->published()->create(['start_date' => now()->addWeek(), 'end_date' => now()->addWeek()->addHour()]);
        $registrant = UserModel::factory()->create();
        $this->editorWithPermissions(NewRegistrationToManageNotification::MANAGE_PERMISSIONS);
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('insert into jobs: zeferino@example.org'));
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $log) use (&$logged): void {
            $logged[] = $log;
        });

        $this->app->make(NotifyRegistrationManagers::class)->handle(UserRegisteredToEvent::create(
            registrationId: EventRegistrationId::generate()->value,
            eventId: $event->id,
            userId: $registrant->id,
            state: RegistrationState::Pending,
        ));

        $errors = array_values(array_filter($logged, static fn (MessageLogged $log): bool => $log->level === 'error'));
        $this->assertNotSame([], $errors);
        $this->assertSame(RuntimeException::class, $errors[0]->context['exception']);
    }

    public function test_the_list_names_a_registration_whose_account_is_gone(): void
    {
        $this->registerOnAdminPanel();
        $this->actingAsPanelAdmin();
        $event = EventModel::factory()->create();
        $user = UserModel::factory()->create();
        EventRegistrationModel::query()->create(['event_id' => $event->id, 'user_id' => $user->id, 'state' => RegistrationState::Confirmed]);
        $user->delete();

        Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->assertSee('Cuenta dada de baja');
    }

    public function test_the_notes_field_warns_that_the_person_can_read_them(): void
    {
        $this->registerOnAdminPanel();
        $this->actingAsPanelAdmin();
        $event = EventModel::factory()->create();
        $registration = EventRegistrationModel::query()->create(['event_id' => $event->id, 'user_id' => UserModel::factory()->create()->id, 'state' => RegistrationState::Confirmed]);

        Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->mountTableAction('edit', $registration)
            ->assertMountedActionModalSee('La persona inscrita puede leer estas notas si pide una copia de sus datos.');
    }
}
