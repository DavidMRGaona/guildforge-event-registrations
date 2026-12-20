<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Http;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Text\ParticipantInformation;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use ArrayObject;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Información para los inscritos» of an event (event-registrations#151): only the people
 * registered (confirmed or waiting) and its organisers see it on the event page, and whoever
 * proposed the event edits it from there at any time, without review, the change logged
 * without its text.
 */
final class ParticipantInformationTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private const string TEXT = "Llama al timbre del 3.º\nMás en https://example.test/acceso";

    private EventModel $event;

    private UserModel $proposer;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->proposer = UserModel::factory()->create();
        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'proposed_by' => $this->proposer->id,
        ]);
        EventRegistrationConfigModel::create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'confirmation_message' => self::TEXT,
        ]);
    }

    /**
     * @return array<string, array{RegistrationState}>
     */
    public static function seeingStates(): array
    {
        return [
            'confirmed' => [RegistrationState::Confirmed],
            'waiting list' => [RegistrationState::WaitingList],
        ];
    }

    #[DataProvider('seeingStates')]
    public function test_registered_people_see_the_information(RegistrationState $state): void
    {
        $user = $this->registered($state);

        $this->actingAs($user)
            ->getJson($this->statusUrl())
            ->assertOk()
            ->assertJsonPath('data.participant_information', ParticipantInformation::lines(self::TEXT))
            ->assertJsonPath('data.participant_information_editor', null);
    }

    public function test_the_proposer_sees_it_and_may_edit_it(): void
    {
        $this->actingAs($this->proposer)
            ->getJson($this->statusUrl())
            ->assertOk()
            ->assertJsonPath('data.participant_information', ParticipantInformation::lines(self::TEXT))
            ->assertJsonPath('data.participant_information_editor', [
                'text' => self::TEXT,
                'max_length' => ParticipantInformation::MAX_LENGTH,
            ]);
    }

    public function test_whoever_manages_registrations_sees_it_but_edits_it_in_the_panel(): void
    {
        $manager = $this->editorWithPermissions(['event-registrations:registrations.manage_config']);

        $this->actingAs($manager)
            ->getJson($this->statusUrl())
            ->assertOk()
            ->assertJsonPath('data.participant_information', ParticipantInformation::lines(self::TEXT))
            ->assertJsonPath('data.participant_information_editor', null);
    }

    /**
     * @return array<string, array{RegistrationState|null}>
     */
    public static function notSeeingStates(): array
    {
        return [
            'another member' => [null],
            'pending' => [RegistrationState::Pending],
            'cancelled' => [RegistrationState::Cancelled],
            'rejected' => [RegistrationState::Rejected],
        ];
    }

    #[DataProvider('notSeeingStates')]
    public function test_nobody_else_sees_the_information(?RegistrationState $state): void
    {
        $user = $state instanceof RegistrationState ? $this->registered($state) : UserModel::factory()->create();

        $this->actingAs($user)
            ->getJson($this->statusUrl())
            ->assertOk()
            ->assertJsonPath('data.participant_information', [])
            ->assertJsonPath('data.participant_information_editor', null);
    }

    public function test_a_visitor_never_receives_the_text(): void
    {
        $response = $this->getJson($this->statusUrl())->assertOk();

        $response->assertJsonPath('data.participant_information', [])
            ->assertJsonPath('data.participant_information_editor', null)
            ->assertJsonMissingPath('data.confirmation_message');
        $this->assertStringNotContainsString('timbre', (string) $response->getContent());
    }

    public function test_the_proposer_changes_it_on_a_published_event_without_review(): void
    {
        $logged = $this->listenToLog();

        $this->actingAs($this->proposer)
            ->putJson($this->informationUrl(), ['participant_information' => "Nueva sala:\r\nla 5"])
            ->assertOk()
            ->assertJsonPath('data.participant_information', ParticipantInformation::lines("Nueva sala:\nla 5"))
            ->assertJsonPath('data.participant_information_editor.text', "Nueva sala:\r\nla 5");

        $this->assertSame("Nueva sala:\r\nla 5", EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);
        // Still published: the change goes to no review
        $this->assertTrue((bool) $this->event->fresh()?->is_published);

        $entries = array_values(array_filter($logged->getArrayCopy(), static fn (MessageLogged $entry): bool => $entry->message === 'Event participant information changed'));
        $this->assertCount(1, $entries);
        $this->assertSame(['actor_id' => (string) $this->proposer->id, 'event_id' => $this->event->id], $entries[0]->context);
        $this->assertStringNotContainsString('Nueva sala', json_encode(array_map(
            static fn (MessageLogged $entry): array => [$entry->message, $entry->context],
            $logged->getArrayCopy(),
        ), JSON_THROW_ON_ERROR));
    }

    public function test_the_proposer_may_empty_it(): void
    {
        $this->actingAs($this->proposer)
            ->putJson($this->informationUrl(), ['participant_information' => ''])
            ->assertOk()
            ->assertJsonPath('data.participant_information', []);

        $this->assertNull(EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);
    }

    public function test_the_common_length_is_checked(): void
    {
        $this->actingAs($this->proposer)
            ->putJson($this->informationUrl(), ['participant_information' => str_repeat('a', ParticipantInformation::MAX_LENGTH + 1)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participant_information');

        $this->actingAs($this->proposer)
            ->putJson($this->informationUrl(), ['participant_information' => str_repeat('a', 500)."\r\n".str_repeat('b', ParticipantInformation::MAX_LENGTH - 501)])
            ->assertOk();
    }

    public function test_nobody_but_the_proposer_edits_it_from_the_web(): void
    {
        $manager = $this->editorWithPermissions(['event-registrations:registrations.manage_config']);

        foreach ([$this->registered(RegistrationState::Confirmed), UserModel::factory()->create(), $manager] as $user) {
            $this->actingAs($user)
                ->putJson($this->informationUrl(), ['participant_information' => 'Otra cosa'])
                ->assertForbidden();
        }

        $this->assertSame(self::TEXT, EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);
    }

    public function test_a_visitor_cannot_edit_it(): void
    {
        $this->putJson($this->informationUrl(), ['participant_information' => 'Otra cosa'])->assertUnauthorized();
    }

    public function test_an_unpublished_event_is_not_found(): void
    {
        $draft = EventModel::factory()->create(['proposed_by' => $this->proposer->id, 'is_published' => false]);
        EventRegistrationConfigModel::create(['event_id' => $draft->id, 'registration_enabled' => true]);

        $this->actingAs($this->proposer)
            ->putJson("/eventos/{$draft->id}/inscripcion/informacion", ['participant_information' => 'Hola'])
            ->assertNotFound();
    }

    public function test_without_registrations_the_proposer_is_told_why_it_cannot_be_edited(): void
    {
        $closed = EventModel::factory()->published()->create(['proposed_by' => $this->proposer->id]);
        EventRegistrationConfigModel::create(['event_id' => $closed->id, 'registration_enabled' => false]);
        $noConfig = EventModel::factory()->published()->create(['proposed_by' => $this->proposer->id]);

        foreach ([$closed, $noConfig] as $event) {
            $this->actingAs($this->proposer)
                ->putJson("/eventos/{$event->id}/inscripcion/informacion", ['participant_information' => 'Hola'])
                ->assertForbidden()
                ->assertJsonPath('message', __('event-registrations::messages.errors.participant_information_without_registrations'));
        }

        // Somebody else is never told whether the event takes registrations
        $this->actingAs(UserModel::factory()->create())
            ->putJson("/eventos/{$closed->id}/inscripcion/informacion", ['participant_information' => 'Hola'])
            ->assertForbidden()
            ->assertJsonPath('message', __('event-registrations::messages.errors.cannot_edit_participant_information'));
    }

    public function test_a_request_without_the_field_changes_nothing(): void
    {
        $this->actingAs($this->proposer)
            ->putJson($this->informationUrl(), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participant_information');

        $this->assertSame(self::TEXT, EventRegistrationConfigModel::query()->findOrFail($this->event->id)->confirmation_message);
    }

    public function test_the_status_answers_for_one_person_and_is_never_cached(): void
    {
        foreach ([null, $this->proposer] as $viewer) {
            $request = $viewer instanceof UserModel ? $this->actingAs($viewer) : $this;
            $cacheControl = (string) $request->getJson($this->statusUrl())->assertOk()->headers->get('Cache-Control');

            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('private', $cacheControl);
        }
    }

    public function test_changing_it_never_reverts_a_config_change_saved_meanwhile(): void
    {
        // The panel saves another field right after the change read the config: it must stay
        $saved = false;
        DB::listen(function (QueryExecuted $query) use (&$saved): void {
            if (! $saved && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'event_registrations_configs')) {
                $saved = true;
                DB::table('event_registrations_configs')->where('event_id', $this->event->id)->update(['max_participants' => 7]);
            }
        });

        app(EventRegistrationServiceInterface::class)->updateParticipantInformation($this->event->id, 'Sala 9', (string) $this->proposer->id);

        $config = EventRegistrationConfigModel::query()->findOrFail($this->event->id);
        $this->assertSame('Sala 9', $config->confirmation_message);
        $this->assertSame(7, $config->max_participants);
    }

    public function test_no_log_line_while_impersonating(): void
    {
        $this->app->instance(ImpersonationContextInterface::class, new class implements ImpersonationContextInterface
        {
            public function isActive(): bool
            {
                return true;
            }

            public function impersonator(): ?Authenticatable
            {
                return null;
            }

            public function target(): ?Authenticatable
            {
                return null;
            }

            public function mode(): ImpersonationMode
            {
                return ImpersonationMode::Simulate;
            }
        });
        $logged = $this->listenToLog();

        app(EventRegistrationServiceInterface::class)->updateParticipantInformation($this->event->id, 'Sala 9', (string) $this->proposer->id);

        $this->assertSame([], array_values(array_filter(
            $logged->getArrayCopy(),
            static fn (MessageLogged $entry): bool => $entry->message === 'Event participant information changed',
        )));
    }

    private function registered(RegistrationState $state): UserModel
    {
        $user = UserModel::factory()->create();
        EventRegistrationModel::create([
            'event_id' => $this->event->id,
            'user_id' => $user->id,
            'state' => $state,
            'position' => $state === RegistrationState::WaitingList ? 1 : null,
        ]);

        return $user;
    }

    private function statusUrl(): string
    {
        return "/eventos/{$this->event->id}/inscripcion/estado";
    }

    private function informationUrl(): string
    {
        return "/eventos/{$this->event->id}/inscripcion/informacion";
    }

    /**
     * @return ArrayObject<int, MessageLogged>
     */
    private function listenToLog(): ArrayObject
    {
        /** @var ArrayObject<int, MessageLogged> $logged */
        $logged = new ArrayObject;
        Log::listen(static function (MessageLogged $message) use ($logged): void {
            $logged->append($message);
        });

        return $logged;
    }
}
