<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Integration\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Domain\Events\UserAnonymized;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Exceptions\AccountUnavailableException;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\Services\GoneAccountRegistrations;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationEditor;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An anonymization still running when something else writes, on two real connections (PostgreSQL
 * only: SQLite has no row locks). The other one must wait for it before reading anything, and once
 * it commits, find the account gone.
 *
 * The rows are committed, so the second connection sees them: the database is migrated again for
 * whatever test comes next.
 */
// Skipped before anything boots: with no wrapping transaction, booting on SQLite would leave the
// in-memory database marked as migrated for the next test classes
#[RequiresEnvironmentVariable('DB_CONNECTION', 'pgsql')]
final class ErasureRaceTest extends ModuleTestCase
{
    use RefreshDatabase;

    private const string SECOND = 'event_registrations_race';

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private string $first;

    private EventModel $event;

    private UserModel $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->first = (string) config('database.default');
        config(['database.connections.'.self::SECOND => config('database.connections.'.$this->first)]);

        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
        ]);
        EventRegistrationConfigModel::query()->create(['event_id' => $this->event->id, 'registration_enabled' => true, 'max_participants' => 1]);
        $this->user = UserModel::factory()->create();
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->first);

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        DB::purge(self::SECOND);
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_the_edit_dialog_waits_for_the_erasure_before_reading_the_account(): void
    {
        $id = EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => $this->user->id,
            'state' => RegistrationState::Confirmed,
            'admin_notes' => 'Debe una cuota',
        ])->id;
        $data = ['state' => RegistrationState::Confirmed, 'admin_notes' => 'Debe una cuota'];
        $this->startAnonymizing();
        // Read by the dialog's request while the erasure has not committed yet
        $open = $this->onSecond(fn (): EventRegistrationModel => EventRegistrationModel::query()->findOrFail($id));
        $save = fn () => $this->app->make(RegistrationEditor::class)->save($open, $data);

        $this->assertWaitsFor('for update', $save);
        DB::commit();
        $this->onSecond($save);

        $this->assertNull(EventRegistrationModel::query()->findOrFail($id)->admin_notes);
    }

    public function test_signing_up_waits_for_the_erasure_and_is_then_refused(): void
    {
        $signUp = fn () => $this->app->make(EventRegistrationServiceInterface::class)->register(new RegisterToEventDTO(
            eventId: $this->event->id,
            userId: $this->user->id,
            notes: 'Llego tarde',
        ));
        $this->startAnonymizing();

        $this->assertWaitsFor('for no key update', $signUp);
        DB::commit();

        try {
            $this->onSecond($signUp);
            $this->fail('Signing up should have been refused');
        } catch (AccountUnavailableException) {
            $this->assertSame(0, EventRegistrationModel::query()->count());
        }
    }

    public function test_the_waiting_list_waits_for_the_erasure_and_then_passes_the_person_over(): void
    {
        $this->waiting($this->user, 1);
        $next = $this->waiting(UserModel::factory()->create(), 2);
        $fill = fn (): int => $this->app->make(WaitingListServiceInterface::class)->fillFreeSpots($this->event->id);
        $this->startAnonymizing();

        $this->assertWaitsFor('for no key update', $fill);
        // Without the release that follows the erasure: here the waiting list meets the account alone
        Event::fake([UserAnonymized::class]);
        DB::commit();

        $this->assertSame(1, $this->onSecond($fill));
        $this->assertSame(RegistrationState::Confirmed, $next->refresh()->state);
        $this->assertSame(RegistrationState::WaitingList, EventRegistrationModel::query()->where('user_id', $this->user->id)->sole()->state);
    }

    public function test_releasing_the_spots_waits_for_whatever_holds_the_account(): void
    {
        $registration = $this->waiting($this->user, 1);
        DB::beginTransaction();
        $this->user->forceFill(['deleted_at' => now()])->saveQuietly();
        $release = fn () => $this->app->make(GoneAccountRegistrations::class)->release($this->user->id);

        $this->assertWaitsFor('for no key update', $release);
        DB::commit();
        $this->onSecond($release);

        $this->assertSame(RegistrationState::Cancelled, $registration->refresh()->state);
    }

    private function waiting(UserModel $user, int $position): EventRegistrationModel
    {
        return EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => $user->id,
            'state' => RegistrationState::WaitingList,
            'position' => $position,
        ]);
    }

    /** The whole anonymization, left uncommitted: its row locks stay held */
    private function startAnonymizing(): void
    {
        DB::beginTransaction();
        $this->app->make(UserServiceInterface::class)->anonymize($this->user->id);
    }

    /**
     * The attempt gives up after a short timeout, which proves it waited, and it gave up on the
     * query that takes the lock, so nothing was read before holding it.
     *
     * @param  Closure(): mixed  $attempt
     */
    private function assertWaitsFor(string $lock, Closure $attempt): void
    {
        try {
            $this->onSecond($attempt);
            $this->fail('It did not wait for the erasure');
        } catch (QueryException $exception) {
            $this->assertSame('55P03', $exception->getCode(), 'Expected a lock timeout');
            $this->assertStringContainsString($lock, $exception->getSql());
        }
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    private function onSecond(Closure $work): mixed
    {
        DB::setDefaultConnection(self::SECOND);

        try {
            DB::statement("SET lock_timeout = '300ms'");

            return $work();
        } finally {
            DB::setDefaultConnection($this->first);
        }
    }
}
