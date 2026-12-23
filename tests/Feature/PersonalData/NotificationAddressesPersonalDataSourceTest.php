<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\Proposals\Enums\ProposalStatus;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\PersonalData\NotificationAddressesPersonalDataSource;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * The address typed in an event's «Email de notificación» (event-registrations#159): the only place
 * where the module keeps somebody's address, whether or not it has an account.
 */
final class NotificationAddressesPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    private const string TABLE = 'event_registrations_configs';

    protected ?string $moduleName = 'event-registrations';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(NotificationAddressesPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $this->configWith($person->email);
    }

    protected function personalDataTables(): array
    {
        return [self::TABLE];
    }

    protected function storesDataOfEmailsWithoutAccount(): bool
    {
        return true;
    }

    public function test_the_export_says_which_events_write_to_the_address(): void
    {
        $event = $this->configWith(' Ana@Example.ORG ', 'Jornada de rol');
        $this->configWith('somebody.else@example.org', 'Torneo');

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forEmail('ana@example.org'));

        $this->assertSame(
            [['event_id' => $event->id, 'event_title' => 'Jornada de rol', 'email' => ' Ana@Example.ORG ']],
            $export->data['notification_addresses'],
        );
        $this->assertSame('Jornada de rol', $export->records[0]->title);
        $this->assertContains(' Ana@Example.ORG ', $export->records[0]->fields);
    }

    public function test_an_event_whose_proposal_was_withdrawn_is_handed_over_without_its_title(): void
    {
        $event = $this->configWith('ana@example.org', 'Borrador de otra persona');
        // As ProposalService::withdraw() leaves it: a draft never sent, hidden from every query
        $event->forceFill(['proposal_status' => ProposalStatus::Draft, 'submitted_at' => null])->save();
        $subject = PersonalDataSubject::forEmail('ana@example.org');

        $export = $this->personalDataSource()->exportFor($subject);

        $this->assertSame(
            [['event_id' => $event->id, 'event_title' => 'Evento sin publicar', 'email' => 'ana@example.org']],
            $export->data['notification_addresses'],
        );
        $this->assertSame('Evento sin publicar', $export->records[0]->title);
        $this->assertStringNotContainsString('Borrador de otra persona', (string) json_encode([$export->data, $export->records]));
    }

    public function test_erasing_takes_the_address_away_and_leaves_the_rest_of_the_event(): void
    {
        $event = $this->configWith('ana@example.org');
        $other = $this->configWith('somebody.else@example.org');

        $erasure = DB::transaction(fn () => $this->personalDataSource()->eraseFor(PersonalDataSubject::forEmail('ana@example.org')));

        $this->assertSame(PersonalDataErasureOutcome::Erased, $erasure->outcome);
        $config = EventRegistrationConfigModel::query()->find($event->id);
        $this->assertNull($config?->notification_email);
        $this->assertTrue($config?->registration_enabled);
        $this->assertSame('somebody.else@example.org', EventRegistrationConfigModel::query()->find($other->id)?->notification_email);
    }

    public function test_an_account_is_found_only_by_its_verified_address(): void
    {
        $user = UserModel::factory()->create(['email' => 'ana@example.org']);
        $event = $this->configWith('ana@example.org');
        // An unverified address is not carried by the subject
        $subject = PersonalDataSubject::forAccount($user->id);

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        DB::transaction(fn () => $this->personalDataSource()->eraseFor($subject));
        $this->assertSame('ana@example.org', EventRegistrationConfigModel::query()->find($event->id)?->notification_email);
    }

    private function configWith(string $email, string $title = 'Partida'): EventModel
    {
        $event = EventModel::factory()->published()->create(['title' => $title]);
        EventRegistrationConfigModel::query()->create([
            'event_id' => $event->id,
            'registration_enabled' => true,
            'notification_email' => $email,
        ]);

        return $event;
    }
}
