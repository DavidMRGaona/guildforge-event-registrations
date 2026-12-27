<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Privacy;

use App\Application\EventParticipants\Services\EventParticipantsInterface;
use App\Application\Profiles\DTOs\ProfileOwnerDTO;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\RegistrationQueryServiceInterface;
use Modules\EventRegistrations\EventRegistrationsServiceProvider;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Notifications\AdminNewRegistrationNotification;
use Modules\EventRegistrations\Notifications\NewRegistrationToManageNotification;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The account name (`users.name`), usually the person's own full name, never leaves the team
 * (event-registrations#192). Nobody who signs up here has a public name, and the whole of each answer is
 * read, not only what the page draws.
 */
final class AccountNameNeverShownTest extends ModuleTestCase
{
    private const string UNNAMED = 'Participante sin nombre público';

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    private UserModel $registrant;

    private UserModel $waiting;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
        $this->event = EventModel::factory()->published()->create([
            'title' => 'Jornadas', 'slug' => 'jornadas', 'start_date' => now()->addWeek(), 'end_date' => now()->addWeek()->addHours(4),
        ]);
        EventRegistrationConfigModel::create([
            'event_id' => $this->event->id, 'registration_enabled' => true, 'max_participants' => 1, 'waiting_list_enabled' => true,
            'notification_email' => 'mailbox@example.com',
        ]);
        $this->registrant = UserModel::factory()->create(['name' => 'Inscritareal Secretísima', 'display_name' => null, 'email' => 'one@example.com']);
        $this->waiting = UserModel::factory()->create(['name' => 'Esperareal Secretísima', 'display_name' => " \u{A0}", 'email' => 'two@example.com']);
    }

    /** The address of the event is written by hand and may be anybody's */
    public function test_the_mail_to_the_address_of_the_event_names_nobody(): void
    {
        Notification::fake();

        $this->signUpBoth();

        $read = 0;
        Notification::assertSentOnDemand(AdminNewRegistrationNotification::class, function (AdminNewRegistrationNotification $notification, array $channels, AnonymousNotifiable $mailbox) use (&$read): bool {
            $read++;
            $mail = $notification->toMail($mailbox);

            $this->assertSame('mailbox@example.com', $mailbox->routes['mail']);
            $this->assertStringContainsString(self::UNNAMED, (string) $mail->render());
            $this->assertNamesNobody($mail->subject.' '.$mail->render());
            $this->assertSame(self::UNNAMED, $notification->toArray($mailbox)['user_name']);
            // Nothing of the account name waits in the queue either
            $this->assertNamesNobody(serialize($notification));

            return true;
        });
        $this->assertSame(2, $read);
    }

    public function test_no_page_nor_answer_carries_an_account_name(): void
    {
        $this->signUpBoth();
        $viewer = UserModel::factory()->create(['name' => 'Ana Cuenta', 'display_name' => 'Ana']);

        foreach (['/eventos', '/eventos/jornadas', "/eventos/{$this->event->id}/inscripcion/estado", '/calendario'] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $this->assertNamesNobody((string) $response->getContent());
        }

        foreach (['/eventos/jornadas', "/eventos/{$this->event->id}/inscripcion/estado", "/eventos/{$this->event->id}/inscripcion", '/mis-inscripciones', "/eventos/{$this->event->id}/encuestas"] as $url) {
            $response = $this->actingAs($viewer)->get($url);
            $response->assertOk();
            $this->assertNamesNobody((string) $response->getContent());
        }

        $answer = $this->actingAs($viewer)->postJson("/eventos/{$this->event->id}/inscripcion");
        $answer->assertCreated();
        $this->assertNamesNobody((string) $answer->getContent());
    }

    public function test_the_lists_of_the_event_name_nobody(): void
    {
        $this->signUpBoth();
        $query = $this->app->make(RegistrationQueryServiceInterface::class);

        $lists = [$query->getEventRegistrations($this->event->id), $query->getConfirmedRegistrations($this->event->id), $query->getWaitingList($this->event->id)];

        $this->assertSame([2, 1, 1], array_map(count(...), $lists));
        foreach ($lists as $list) {
            foreach ($list as $row) {
                $this->assertSame(self::UNNAMED, $row->toArray()['user_name']);
            }
        }
        $this->assertNamesNobody(print_r($lists, true));
    }

    public function test_nothing_handed_to_the_core_or_other_modules_carries_an_account_name(): void
    {
        $this->signUpBoth();
        $provider = $this->app->getProvider(EventRegistrationsServiceProvider::class);
        $this->assertInstanceOf(EventRegistrationsServiceProvider::class, $provider);
        $id = (string) $this->registrant->id;
        $past = EventModel::factory()->published()->create(['start_date' => now()->subWeek(), 'end_date' => now()->subWeek()->addHours(4)]);
        EventRegistrationConfigModel::create(['event_id' => $past->id, 'registration_enabled' => true]);
        EventRegistrationModel::create(['id' => (string) Str::uuid(), 'event_id' => $past->id, 'user_id' => $id, 'state' => 'confirmed', 'confirmed_at' => now()->subWeek()]);

        $read = [$this->app->make(EventParticipantsInterface::class)->participantsOf($this->event->id)];

        foreach ($provider->registerSurveySubjectSources() as $source) {
            $read[] = $this->app->make($source)->find($this->event->id);
            $read[] = $this->app->make($source)->audience($this->event->id);
        }

        foreach ($provider->registerCalendarAttendanceSources() as $source) {
            $read[] = $this->app->make($source)->attendedEntries($id, new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 month'));
        }

        foreach ($provider->registerActivitySources() as $source) {
            $read[] = $this->app->make($source)->facts($past->id);
            $read[] = $this->app->make($source)->describe([$past->id], null);
        }

        $owner = new ProfileOwnerDTO($id, 'inscrita', 'Inscrita');
        foreach ($provider->registerProfileSections() as $section) {
            $read[] = $this->app->make($section)->props($owner, $this->registrant);
        }

        $this->assertGreaterThan(6, count(array_filter($read)));
        $this->assertNamesNobody(print_r($read, true));
    }

    /** Whoever manages registrations in the panel is the team, and goes on reading who it is */
    public function test_the_notice_to_the_team_still_says_who_it_is(): void
    {
        Notification::fake();
        $manager = UserModel::factory()->admin()->create();

        $this->signUp($this->registrant);

        Notification::assertSentTo($manager, NewRegistrationToManageNotification::class, function (NewRegistrationToManageNotification $notification) use ($manager): bool {
            $this->assertStringContainsString('Inscritareal Secretísima', (string) $notification->toSiteNotification($manager)?->title);

            return true;
        });
    }

    private function signUpBoth(): void
    {
        $this->signUp($this->registrant);
        $this->signUp($this->waiting);
    }

    private function signUp(UserModel $account): void
    {
        $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO($this->event->id, (string) $account->id));
    }

    private function assertNamesNobody(string $content): void
    {
        foreach (['Inscritareal', 'Esperareal', 'Secretísima', 'Secret\u00edsima', 'Secret&iacute;sima'] as $piece) {
            $this->assertStringNotContainsString($piece, $content);
        }
    }
}
