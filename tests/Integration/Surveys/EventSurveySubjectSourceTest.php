<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Integration\Surveys;

use App\Application\EventParticipants\DTOs\EventGuestDTO;
use App\Application\EventParticipants\DTOs\EventParticipantsDTO;
use App\Application\Surveys\DTOs\SurveyAudienceDTO;
use App\Application\Surveys\DTOs\SurveyGuestDTO;
use App\Application\Surveys\DTOs\SurveySubjectDTO;
use App\Application\Surveys\Enums\SurveySubjectStatus;
use App\Application\Surveys\Services\SurveySubjectSourceRegistryInterface;
use App\Domain\Surveys\Events\SurveySubjectEnded;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Services\Clock;
use Modules\EventRegistrations\Infrastructure\Surveys\EndedEventAnnouncer;
use Modules\EventRegistrations\Infrastructure\Surveys\EventSurveySubjectSource;
use Modules\EventRegistrations\Tests\Support\BuildsSurveyableEvents;
use Modules\EventRegistrations\Tests\Support\FixedClock;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A published event as something a survey can be about: its snapshot, who is asked to answer
 * (whoever took part, through its registrations or another module) and who manages its surveys.
 */
final class EventSurveySubjectSourceTest extends ModuleTestCase
{
    use BuildsSurveyableEvents;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useUtcStorage();
        $this->app->instance(Clock::class, FixedClock::at('2030-01-05T12:00:00+00:00'));
    }

    public function test_the_registry_offers_events(): void
    {
        $source = $this->app->make(SurveySubjectSourceRegistryInterface::class)->source('event');

        $this->assertInstanceOf(EventSurveySubjectSource::class, $source);
        $this->assertSame('event', $source->sourceType());
        $this->assertSame('Evento', $source->sourceLabel());
    }

    public function test_find_returns_the_event_snapshot(): void
    {
        $manager = $this->userWithPermission(EventSurveySubjectSource::MANAGE_PERMISSION);
        $this->userWithPermission('events.update');
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00', ['members_only' => true]);

        $subject = $this->source()->find($event->id);

        $this->assertInstanceOf(SurveySubjectDTO::class, $subject);
        $this->assertSame('event', $subject->sourceType);
        $this->assertSame($event->id, $subject->subjectId);
        $this->assertSame('Evento de ejemplo', $subject->title);
        $this->assertEquals(new DateTimeImmutable('2030-01-10T16:00:00+00:00'), $subject->startsAt);
        $this->assertEquals(new DateTimeImmutable('2030-01-10T20:00:00+00:00'), $subject->endsAt);
        $this->assertSame([$manager->id], $subject->organizerIds);
        $this->assertSame(route('events.show', $event->slug), $subject->url);
        $this->assertCount(1, $subject->attributes);
        $this->assertSame('members_only', $subject->attributes[0]->key);
        $this->assertSame('Solo socios', $subject->attributes[0]->label);
        $this->assertTrue($subject->attributes[0]->value);
    }

    public function test_find_reports_active_before_the_end_and_ended_after_it(): void
    {
        $running = $this->surveyableEvent('2030-01-05T10:00:00+00:00', '2030-01-05T12:00:01+00:00');
        $ended = $this->surveyableEvent('2030-01-05T10:00:00+00:00', '2030-01-05T12:00:00+00:00');

        $this->assertSame(SurveySubjectStatus::Active, $this->source()->find($running->id)?->status);
        $this->assertSame(SurveySubjectStatus::Ended, $this->source()->find($ended->id)?->status);
    }

    public function test_an_ended_event_with_people_to_ask_ends_for_surveys_once_announced(): void
    {
        // Its end reaches surveys with the hourly announcement: until then preparing its survey
        // waits for that end, as with tables and tournaments (DavidMRGaona/guildforge-surveys#160)
        Event::fake([SurveySubjectEnded::class]);
        $ended = $this->surveyableEvent('2030-01-05T10:00:00+00:00', '2030-01-05T12:00:00+00:00');
        $this->registrant($ended);

        $before = $this->source()->find($ended->id);
        $this->assertInstanceOf(SurveySubjectDTO::class, $before);
        $this->assertSame(SurveySubjectStatus::Active, $before->status);

        $this->app->make(EndedEventAnnouncer::class)->announce();

        $after = $this->source()->find($ended->id);
        $this->assertInstanceOf(SurveySubjectDTO::class, $after);
        $this->assertSame(SurveySubjectStatus::Ended, $after->status);
    }

    public function test_an_event_announced_and_later_moved_ahead_is_active_again(): void
    {
        Event::fake([SurveySubjectEnded::class]);
        $event = $this->surveyableEvent('2030-01-05T10:00:00+00:00', '2030-01-05T12:00:00+00:00');
        $this->registrant($event);
        $this->app->make(EndedEventAnnouncer::class)->announce();

        $event->update(['end_date' => new DateTimeImmutable('2030-01-06T12:00:00+00:00')]);

        $this->assertSame(SurveySubjectStatus::Active, $this->source()->find($event->id)?->status);
    }

    public function test_find_ignores_unpublished_events_and_unknown_ids(): void
    {
        $unpublished = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00', published: false);

        $this->assertNull($this->source()->find($unpublished->id));
        $this->assertNull($this->source()->find(Str::uuid()->toString()));
        $this->assertNull($this->source()->find('not-a-uuid'));
    }

    public function test_an_event_without_registrations_is_offered_too(): void
    {
        // Its participants may come from another module: the tables played at it, say
        $disabled = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00', ['registration_enabled' => false]);
        $withoutConfig = EventModel::factory()->published()->create();

        $this->assertInstanceOf(SurveySubjectDTO::class, $this->source()->find($disabled->id));
        $this->assertInstanceOf(SurveySubjectDTO::class, $this->source()->find($withoutConfig->id));
    }

    public function test_an_event_whose_only_participants_come_from_another_module_ends_once_announced(): void
    {
        Event::fake([SurveySubjectEnded::class]);
        $ended = $this->eventWithoutRegistrations('2030-01-05T10:00:00+00:00', '2030-01-05T12:00:00+00:00');
        $this->otherModuleParticipants($ended, new EventParticipantsDTO([UserModel::factory()->create()->id]));

        $before = $this->source()->find($ended->id);
        $this->assertInstanceOf(SurveySubjectDTO::class, $before);
        $this->assertSame(SurveySubjectStatus::Active, $before->status);

        $this->app->make(EndedEventAnnouncer::class)->announce();

        $after = $this->source()->find($ended->id);
        $this->assertInstanceOf(SurveySubjectDTO::class, $after);
        $this->assertSame(SurveySubjectStatus::Ended, $after->status);
    }

    public function test_an_event_that_ended_over_a_week_ago_has_ended_without_an_announcement(): void
    {
        // Never announced (that only looks a week back), so nothing waits for it
        $old = $this->surveyableEvent('2029-12-29T08:00:00+00:00', '2029-12-29T11:59:59+00:00');
        $this->registrant($old);

        $this->assertSame(SurveySubjectStatus::Ended, $this->source()->find($old->id)?->status);
    }

    public function test_an_event_that_ended_exactly_a_week_ago_still_waits_for_its_announcement(): void
    {
        $weekAgo = $this->surveyableEvent('2029-12-29T08:00:00+00:00', '2029-12-29T12:00:00+00:00');
        $this->registrant($weekAgo);

        $this->assertSame(SurveySubjectStatus::Active, $this->source()->find($weekAgo->id)?->status);
    }

    public function test_an_ended_event_whose_participants_cannot_be_read_waits_for_its_announcement(): void
    {
        $ended = $this->surveyableEvent('2030-01-05T10:00:00+00:00', '2030-01-05T12:00:00+00:00');
        $this->failingParticipantSource();

        $this->assertSame(SurveySubjectStatus::Active, $this->source()->find($ended->id)?->status);
    }

    public function test_audience_lists_confirmed_registrations_only(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00');
        $confirmed = $this->registrant($event);
        foreach ([RegistrationState::Pending, RegistrationState::WaitingList, RegistrationState::Cancelled, RegistrationState::Rejected] as $state) {
            $this->registrant($event, $state);
        }

        $audience = $this->source()->audience($event->id);

        $this->assertSame([$confirmed->id], $audience->userIds);
        $this->assertSame([], $audience->guests);
    }

    public function test_audience_joins_whoever_took_part_through_other_modules(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00');
        $registrant = $this->registrant($event);
        $player = UserModel::factory()->create();
        $this->otherModuleParticipants($event, new EventParticipantsDTO(
            userIds: [$player->id, $registrant->id],
            guests: [new EventGuestDTO('7', 'Ana', 'ana@example.test')],
        ));

        $audience = $this->source()->audience($event->id);

        $this->assertSame([$registrant->id, $player->id], $audience->userIds);
        $this->assertEquals([new SurveyGuestDTO('game-tables:7', 'Ana', 'ana@example.test')], $audience->guests);
    }

    public function test_audience_fails_instead_of_leaving_people_out_when_participants_cannot_be_read(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00');
        $this->registrant($event);
        $this->failingParticipantSource();

        $this->expectException(RuntimeException::class);

        $this->source()->audience($event->id);
    }

    public function test_audience_leaves_out_anonymized_accounts(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00');
        $kept = $this->registrant($event);
        $gone = $this->registrant($event);
        UserModel::query()->whereKey($gone->id)->update(['anonymized_at' => now()]);

        $this->assertSame([$kept->id], $this->source()->audience($event->id)->userIds);
    }

    public function test_audience_of_an_event_not_offered_is_empty(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00', published: false);
        $this->registrant($event);

        $this->assertEquals(SurveyAudienceDTO::empty(), $this->source()->audience($event->id));
        $this->assertEquals(SurveyAudienceDTO::empty(), $this->source()->audience('not-a-uuid'));
    }

    public function test_only_holders_of_the_survey_permission_can_manage(): void
    {
        $event = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00');
        $hidden = $this->surveyableEvent('2030-01-10T16:00:00+00:00', '2030-01-10T20:00:00+00:00', published: false);
        $manager = $this->userWithPermission(EventSurveySubjectSource::MANAGE_PERMISSION);
        $eventEditor = $this->userWithPermission('events.update');
        $registrant = $this->registrant($event);

        $this->assertTrue($this->source()->canManage($manager->id, $event->id));
        $this->assertFalse($this->source()->canManage($eventEditor->id, $event->id));
        $this->assertFalse($this->source()->canManage($registrant->id, $event->id));
        $this->assertFalse($this->source()->canManage(Str::uuid()->toString(), $event->id));
        $this->assertFalse($this->source()->canManage($manager->id, $hidden->id));
    }

    private function source(): EventSurveySubjectSource
    {
        return $this->app->make(EventSurveySubjectSource::class);
    }
}
