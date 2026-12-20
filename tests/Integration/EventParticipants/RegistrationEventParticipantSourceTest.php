<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Integration\EventParticipants;

use App\Application\EventParticipants\Services\EventParticipantSourceRegistryInterface;
use Illuminate\Support\Str;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Infrastructure\EventParticipants\RegistrationEventParticipantSource;
use Modules\EventRegistrations\Tests\Support\BuildsSurveyableEvents;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Who took part in an event through its registrations (core#1004): the confirmed ones.
 */
final class RegistrationEventParticipantSourceTest extends ModuleTestCase
{
    use BuildsSurveyableEvents;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    public function test_the_module_registers_the_source(): void
    {
        $this->assertSame(
            'event-registrations',
            $this->app->make(EventParticipantSourceRegistryInterface::class)->all()[RegistrationEventParticipantSource::class] ?? null,
        );
    }

    public function test_confirmed_registrations_take_part_in_the_order_they_came(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00');
        $first = $this->registrant($event);
        foreach ([RegistrationState::Pending, RegistrationState::WaitingList, RegistrationState::Cancelled, RegistrationState::Rejected] as $state) {
            $this->registrant($event, $state);
        }
        $second = $this->registrant($event);
        $this->registrant($this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00'));

        $participants = $this->source()->participantsOf($event->id);

        $this->assertSame([$first->id, $second->id], $participants->userIds);
        $this->assertSame([], $participants->guests);
    }

    public function test_an_event_without_registrations_has_nobody(): void
    {
        $this->assertSame([], $this->source()->participantsOf((string) Str::uuid7())->userIds);
    }

    private function source(): RegistrationEventParticipantSource
    {
        return $this->app->make(RegistrationEventParticipantSource::class);
    }
}
