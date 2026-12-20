<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;

/**
 * What the panel's preview shows (event-registrations#151): a made-up event a week from today at
 * 18:00 in the display zone, and a made-up registration and person. Never stored, never a real
 * event or person.
 */
final readonly class RegistrationMailSample
{
    public const string EVENT_ID = '00000000-0000-7000-8000-000000000000';

    public const string REGISTRATION_ID = '00000000-0000-7000-8000-000000000001';

    public const string USER_ID = '00000000-0000-7000-8000-000000000002';

    public const int POSITION = 3;

    private function __construct(
        public EventModel $event,
        public string $name,
        public string $participantInformation,
    ) {}

    public static function make(): self
    {
        $timezone = app(TimezoneServiceInterface::class);
        $day = $timezone->today()->modify('+7 days')->format('Y-m-d');

        $event = new EventModel;
        $event->forceFill([
            'id' => self::EVENT_ID,
            'title' => __('event-registrations::messages.emails.editable.sample.event'),
            'slug' => 'ejemplo',
            'location' => __('event-registrations::messages.emails.editable.sample.location'),
            'start_date' => $timezone->fromDisplayWallTime($day.' 18:00'),
        ]);

        return new self(
            event: $event,
            name: __('event-registrations::messages.emails.editable.sample.name'),
            participantInformation: __('event-registrations::messages.emails.editable.sample.participant_information'),
        );
    }

    public function registration(RegistrationState $state): EventRegistration
    {
        return new EventRegistration(
            id: EventRegistrationId::fromString(self::REGISTRATION_ID),
            eventId: self::EVENT_ID,
            userId: self::USER_ID,
            state: $state,
            position: $state === RegistrationState::WaitingList ? self::POSITION : null,
        );
    }
}
