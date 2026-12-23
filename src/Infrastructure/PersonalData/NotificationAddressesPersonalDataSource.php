<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;

/**
 * The address typed in an event's «Email de notificación» (event-registrations#159), which is told
 * of each new registration. It is found by the address alone: an account only by its verified one.
 *
 * Erasing takes the address away, so no more notices go to it; the event keeps everything else.
 */
final readonly class NotificationAddressesPersonalDataSource implements PersonalDataSourceInterface
{
    public const string KEY = 'event-registrations.notification-addresses';

    private const string PREFIX = 'event-registrations::personal_data.notification_addresses.';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __(self::PREFIX.'label');
    }

    public function describe(): array
    {
        return [new PersonalDataCategoryDTO(
            __(self::PREFIX.'category'),
            __(self::PREFIX.'purpose'),
            PersonalDataLegalBasis::LegitimateInterests,
        )];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $email = $subject->email();

        if ($email === null) {
            return PersonalDataExportDTO::nothing();
        }

        $configs = $this->writingTo($email)->with('event')->orderBy('event_id')->get();

        if ($configs->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        $data = [];
        $records = [];

        foreach ($configs as $config) {
            // Null for a proposal its author took back: nothing of it is read, its title included
            $event = $config->getRelationValue('event');
            $title = $event instanceof EventModel ? $event->title : __('event-registrations::personal_data.unpublished_event');

            $data[] = [
                'event_id' => $config->event_id,
                'event_title' => $title,
                'email' => (string) $config->notification_email,
            ];
            $records[] = new PersonalDataRecordDTO($title, [
                __(self::PREFIX.'field') => (string) $config->notification_email,
            ]);
        }

        return new PersonalDataExportDTO(['notification_addresses' => $data], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $email = $subject->email();

        if ($email === null) {
            return PersonalDataErasureDTO::erased();
        }

        DB::transaction(function () use ($email): void {
            $ids = $this->writingTo($email)->orderBy('event_id')->lockForUpdate()->pluck('event_id')->all();

            EventRegistrationConfigModel::query()->whereKey($ids)->update(['notification_email' => null]);
        });

        return PersonalDataErasureDTO::erased();
    }

    /**
     * @return Builder<EventRegistrationConfigModel>
     */
    private function writingTo(string $email): Builder
    {
        return EventRegistrationConfigModel::query()->whereRaw('LOWER(TRIM(notification_email)) = ?', [$email]);
    }
}
