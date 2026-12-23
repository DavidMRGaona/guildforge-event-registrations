<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;

/**
 * @property string $id
 * @property string $event_id
 * @property string $user_id
 * @property RegistrationState $state
 * @property int|null $position
 * @property array<string, mixed>|null $form_data
 * @property array<string, array{label: string, type: string}>|null $form_questions
 * @property string|null $notes
 * @property string|null $admin_notes
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reminder_sent_at
 * @property bool $spot_to_hand_out
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EventModel $event
 * @property-read UserModel|null $user (null once the user is soft-deleted, unless loaded withTrashed)
 */
final class EventRegistrationModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'event_registrations_registrations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'event_id',
        'user_id',
        'state',
        'position',
        'form_data',
        'form_questions',
        'notes',
        'admin_notes',
        'confirmed_at',
        'cancelled_at',
        'reminder_sent_at',
        'spot_to_hand_out',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => RegistrationState::class,
            'position' => 'integer',
            'form_data' => 'array',
            'form_questions' => 'array',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'spot_to_hand_out' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<EventModel, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(EventModel::class, 'event_id');
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }
}
