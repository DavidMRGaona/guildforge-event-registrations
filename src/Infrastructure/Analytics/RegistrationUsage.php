<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Analytics;

use App\Application\Analytics\DTOs\UsageEventDefinitionDTO;
use App\Application\Analytics\DTOs\UsagePropertyDTO;
use App\Application\Analytics\Services\UsagePublisherInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\ConfirmationSource;
use Modules\EventRegistrations\Domain\Enums\PromotionTrigger;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;

/**
 * The module's usage events (core#943): what people do on the web, plus the promotion from the
 * waiting list. What the staff does from the panel is counted by the panel's own events. Only
 * closed values, counts in buckets and yes or no: never an event, a registration or a person.
 */
final readonly class RegistrationUsage
{
    public const string CONFIRMED = 'event-registrations.registration.confirmed';

    public const string REQUESTED = 'event-registrations.registration.requested';

    public const string WAITLISTED = 'event-registrations.registration.waitlisted';

    public const string PROMOTED = 'event-registrations.registration.promoted';

    public const string CANCELLED = 'event-registrations.registration.cancelled';

    public function __construct(private UsagePublisherInterface $usage) {}

    /**
     * @return list<UsageEventDefinitionDTO>
     */
    public static function definitions(): array
    {
        $config = [
            'members_only' => UsagePropertyDTO::boolean(),
            'requires_confirmation' => UsagePropertyDTO::boolean(),
            'requires_payment' => UsagePropertyDTO::boolean(),
            'capacity_bucket' => UsagePropertyDTO::bucket(),
            'limited' => UsagePropertyDTO::boolean(),
        ];

        return [
            new UsageEventDefinitionDTO(
                self::CONFIRMED,
                'Inscripción confirmada desde la web o por pase de la lista de espera',
                ['source' => UsagePropertyDTO::choice([ConfirmationSource::Registration, ConfirmationSource::WaitingListPromotion]), ...$config],
            ),
            new UsageEventDefinitionDTO(
                self::REQUESTED,
                'Inscripción pendiente de confirmación',
                $config,
            ),
            new UsageEventDefinitionDTO(
                self::WAITLISTED,
                'Inscripción que entra en la lista de espera',
                ['capacity_bucket' => $config['capacity_bucket'], 'limited' => $config['limited']],
            ),
            new UsageEventDefinitionDTO(
                self::PROMOTED,
                'Pase de la lista de espera (cuenta también como confirmada)',
                ['trigger' => UsagePropertyDTO::choice(PromotionTrigger::class)],
            ),
            new UsageEventDefinitionDTO(
                self::CANCELLED,
                'Inscripción cancelada por la persona',
                ['previous_state' => UsagePropertyDTO::choice(RegistrationState::class)],
            ),
        ];
    }

    public function confirmed(EventRegistrationConfig $config, ConfirmationSource $source): void
    {
        $this->safely(fn () => $this->usage->record(self::CONFIRMED, ['source' => $source, ...$this->configProperties($config)]));
    }

    public function requested(EventRegistrationConfig $config): void
    {
        $this->safely(fn () => $this->usage->record(self::REQUESTED, $this->configProperties($config)));
    }

    public function waitlisted(?EventRegistrationConfig $config): void
    {
        $this->safely(fn () => $config instanceof EventRegistrationConfig
            ? $this->usage->record(self::WAITLISTED, $this->capacityProperties($config))
            : null);
    }

    public function promoted(PromotionTrigger $trigger): void
    {
        $this->safely(fn () => $this->usage->record(self::PROMOTED, ['trigger' => $trigger]));
    }

    public function cancelled(RegistrationState $previousState): void
    {
        $this->safely(fn () => $this->usage->record(self::CANCELLED, ['previous_state' => $previousState]));
    }

    /**
     * Counting never costs the action it counts.
     */
    private function safely(callable $record): void
    {
        try {
            $record();
        } catch (\Throwable) {
            // Nothing to report: the analytics are best effort
        }
    }

    /**
     * @return array<string, bool|int>
     */
    private function configProperties(EventRegistrationConfig $config): array
    {
        return [
            'members_only' => $config->isMembersOnly(),
            'requires_confirmation' => $config->requiresConfirmation(),
            'requires_payment' => $config->requiresPayment(),
            ...$this->capacityProperties($config),
        ];
    }

    /**
     * The limit goes as a bucket and is left out when there is none.
     *
     * @return array<string, bool|int>
     */
    private function capacityProperties(EventRegistrationConfig $config): array
    {
        $limit = $config->participantLimit();

        return [
            ...($limit === null ? [] : ['capacity_bucket' => $limit]),
            'limited' => $limit !== null,
        ];
    }
}
