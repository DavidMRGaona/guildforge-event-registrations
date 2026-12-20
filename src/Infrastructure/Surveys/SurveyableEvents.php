<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Surveys;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The events offered as survey subjects: the published ones. Who is asked to answer comes from
 * the core's event participants (core#1004), so an event whose people come through another
 * module (the tables played at it, say) is offered as well as one with registrations.
 */
final readonly class SurveyableEvents
{
    /**
     * @return Builder<EventModel>
     */
    public function query(): Builder
    {
        return EventModel::query()->where('is_published', true);
    }

    public function find(string $eventId): ?EventModel
    {
        return Str::isUuid($eventId) ? $this->query()->whereKey($eventId)->first() : null;
    }
}
