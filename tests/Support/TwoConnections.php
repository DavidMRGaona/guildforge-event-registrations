<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * Two real connections, for what row locks decide. For test classes with RefreshDatabase that run on
 * PostgreSQL only: SQLite has no row locks.
 *
 * The rows are committed, so the second connection sees them: the database is migrated again for
 * whatever test comes next.
 */
trait TwoConnections
{
    /** @var list<string> */
    protected array $connectionsToTransact = [];

    private string $first;

    protected function setUpTwoConnections(): void
    {
        $this->first = (string) config('database.default');
        config(['database.connections.'.$this->second() => config('database.connections.'.$this->first)]);
        $this->beforeApplicationDestroyed(function (): void {
            DB::setDefaultConnection($this->first);

            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            DB::purge($this->second());
            RefreshDatabaseState::$migrated = false;
        });
    }

    private function second(): string
    {
        return 'event_registrations_race';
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
            $this->fail('It did not wait');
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
        DB::setDefaultConnection($this->second());

        try {
            DB::statement("SET lock_timeout = '300ms'");

            return $work();
        } finally {
            DB::setDefaultConnection($this->first);
        }
    }
}
