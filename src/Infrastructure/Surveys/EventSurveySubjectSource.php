<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Surveys;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\EventParticipants\DTOs\EventGuestDTO;
use App\Application\EventParticipants\Services\EventParticipantsInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\Surveys\Contracts\SurveySubjectSourceInterface;
use App\Application\Surveys\DTOs\SurveyAudienceDTO;
use App\Application\Surveys\DTOs\SurveyGuestDTO;
use App\Application\Surveys\DTOs\SurveySubjectAttributeDTO;
use App\Application\Surveys\DTOs\SurveySubjectDTO;
use App\Application\Surveys\Enums\SurveySubjectStatus;
use App\Infrastructure\Authorization\Services\PermissionHolderFinder;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\EventRegistrations\Domain\Services\Clock;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use RuntimeException;

/**
 * Published events as survey subjects, through the core's contract: the surveys module, when
 * installed, asks it and nothing here depends on it. Events have no organizer of their own, so
 * their surveys are managed by whoever holds the module's survey permission. Whoever took part
 * is asked to answer: the confirmed registrations and what other modules say (the players and
 * directors of its tables, say), as the core's event participants join them (core#1004).
 */
final readonly class EventSurveySubjectSource implements SurveySubjectSourceInterface
{
    /** Stored by surveys and their statistics: never changes. */
    public const string TYPE = 'event';

    public const string MANAGE_PERMISSION = 'registrations.manage_surveys';

    public function __construct(
        private SurveyableEvents $events,
        private Clock $clock,
        private TimezoneServiceInterface $timezone,
        private AuthorizationServiceInterface $authorization,
        private PermissionHolderFinder $holders,
        private EventParticipantsInterface $participants,
    ) {}

    public function sourceType(): string
    {
        return self::TYPE;
    }

    public function sourceLabel(): string
    {
        return __('event-registrations::messages.surveys.source_label');
    }

    public function find(string $subjectId): ?SurveySubjectDTO
    {
        $event = $this->events->find($subjectId);
        if (! $event instanceof EventModel) {
            return null;
        }

        $endsAt = DateTimeImmutable::createFromInterface($event->end_date);
        $config = EventRegistrationConfigModel::query()->find($event->id);

        return new SurveySubjectDTO(
            sourceType: self::TYPE,
            subjectId: $event->id,
            title: $event->title,
            startsAt: DateTimeImmutable::createFromInterface($event->start_date),
            endsAt: $endsAt,
            organizerIds: array_values($this->holders->usersWhoCan(self::MANAGE_PERMISSION)->map(static fn (UserModel $user): string => (string) $user->id)->all()),
            attributes: [
                new SurveySubjectAttributeDTO('members_only', __('event-registrations::messages.surveys.attributes.members_only'), (bool) $config?->members_only),
            ],
            url: route('events.show', $event->slug),
            status: $this->hasEnded($event, $endsAt) ? SurveySubjectStatus::Ended : SurveySubjectStatus::Active,
        );
    }

    /**
     * Its end passed and surveys were told (EndedEventAnnouncer), or never will be: without
     * participants, or ended longer ago than the announcer looks back. Until it is announced,
     * what its organizers prepare waits for that end, as with any subject whose end is announced
     * as it happens (DavidMRGaona/guildforge-surveys#160); within that week, so does it while
     * its participants cannot be read. Past it, it has ended whatever they are.
     */
    private function hasEnded(EventModel $event, DateTimeImmutable $endsAt): bool
    {
        $now = $this->timezone->toStorage($this->clock->now());
        if ($endsAt > $now) {
            return false;
        }

        if (DB::table(EndedEventAnnouncer::TABLE)->where('event_id', $event->id)->exists()
            || $endsAt < $now->sub(new DateInterval(EndedEventAnnouncer::WINDOW))) {
            return true;
        }

        $participants = $this->participants->participantsOf($event->id);

        return $participants->isRead() && $participants->count() === 0;
    }

    /**
     * @throws RuntimeException when the participants cannot be read: the survey must not open to
     *                          some of them, nor to nobody, and opening is tried again later
     */
    public function audience(string $subjectId): SurveyAudienceDTO
    {
        $event = $this->events->find($subjectId);
        if (! $event instanceof EventModel) {
            return SurveyAudienceDTO::empty();
        }

        $participants = $this->participants->participantsOf($event->id);
        if (! $participants->isRead()) {
            throw new RuntimeException('The participants of this event cannot be read right now.');
        }

        return new SurveyAudienceDTO(
            userIds: $participants->userIds,
            guests: array_map(
                static fn (EventGuestDTO $guest): SurveyGuestDTO => new SurveyGuestDTO($guest->reference, $guest->displayName, $guest->email),
                $participants->guests,
            ),
        );
    }

    public function canManage(string $userId, string $subjectId): bool
    {
        if (! Str::isUuid($userId) || ! $this->events->find($subjectId) instanceof EventModel) {
            return false;
        }

        $user = UserModel::query()->find($userId);

        return $user instanceof UserModel && $this->authorization->can($user, self::MANAGE_PERMISSION);
    }
}
