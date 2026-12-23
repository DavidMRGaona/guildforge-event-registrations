<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Filament\RelationManagers;

use App\Domain\Text\ParticipantInformation;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use App\Http\Rules\ParticipantInformationLength;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Modules\EventRegistrations\Application\DTOs\UpdateRegistrationConfigDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Filament\Concerns\CapsDatesAtEventStart;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;

/**
 * @property Schema $configForm
 */
final class RegistrationConfigRelationManager extends RelationManager
{
    use CapsDatesAtEventStart;
    use HasKnowledgeGuideAction;

    /**
     * Key of the tab on the event edit page, used in its `?relation=` query string.
     */
    public const string RELATION_KEY = 'registration-config';

    protected static string $relationship = 'registrationConfig';

    protected static ?string $recordTitleAttribute = 'event_id';

    // The module registers its view namespace at runtime, so Larastan cannot resolve it as a view-string
    protected string $view = 'event-registrations::filament.relation-managers.registration-config-form'; // @phpstan-ignore property.defaultValue

    /** @var array<string, mixed> */
    public array $configData = [];

    /** The notification address the form was filled with */
    #[Locked]
    public ?string $shownNotificationEmail = null;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('event-registrations::messages.config.title');
    }

    /**
     * Show the config tab on every event to who may configure registrations.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof EventModel && self::userCanManageConfig();
    }

    public function mount(): void
    {
        abort_unless(self::userCanManageConfig(), 403);

        parent::mount();

        $eventId = $this->getOwnerRecord()->getKey();
        $configRepository = app(EventRegistrationConfigRepositoryInterface::class);
        $config = $configRepository->findByEventOrDefault($eventId);

        $this->configForm->fill([
            'registration_enabled' => $config->isRegistrationEnabled(),
            'max_participants' => $config->participantLimit(),
            'waiting_list_enabled' => $config->isWaitingListEnabled(),
            'max_waiting_list' => $config->maxWaitingList(),
            'registration_opens_at' => $config->registrationOpensAt()?->format('Y-m-d H:i:s'),
            'registration_closes_at' => $config->registrationClosesAt()?->format('Y-m-d H:i:s'),
            'cancellation_deadline' => $config->cancellationDeadline()?->format('Y-m-d H:i:s'),
            'requires_confirmation' => $config->requiresConfirmation(),
            'members_only' => $config->isMembersOnly(),
            'notification_email' => $config->notificationEmail(),
            'confirmation_message' => $config->confirmationMessage(),
        ]);

        $this->shownNotificationEmail = $config->notificationEmail();
    }

    public function configForm(Schema $schema): Schema
    {
        return $schema
            ->components($this->getFormSchema())
            ->statePath('configData');
    }

    /**
     * @return array<Component>
     */
    protected function getFormSchema(): array
    {
        $owner = $this->getOwnerRecord();
        $eventStartsAt = $owner instanceof EventModel ? $owner->start_date : null;

        return [
            Section::make(__('event-registrations::messages.config.general'))
                // The tab has no page header of its own: its help button goes in the first section
                ->afterHeader(array_filter([$this->knowledgeGuideAction('event-registrations.panel.configure')]))
                ->schema([
                    Toggle::make('registration_enabled')
                        ->label(__('event-registrations::messages.config.registration_enabled'))
                        ->default(false)
                        ->live()
                        ->columnSpanFull(),
                ]),

            Fieldset::make(__('event-registrations::messages.config.capacity'))
                ->schema([
                    TextInput::make('max_participants')
                        ->label(__('event-registrations::messages.config.max_participants'))
                        ->helperText(__('event-registrations::messages.config.max_participants_help'))
                        ->numeric()
                        ->minValue(1)
                        ->nullable(),
                    Toggle::make('waiting_list_enabled')
                        ->label(__('event-registrations::messages.config.waiting_list_enabled'))
                        ->default(true),
                    TextInput::make('max_waiting_list')
                        ->label(__('event-registrations::messages.config.max_waiting_list'))
                        ->helperText(__('event-registrations::messages.config.max_waiting_list_help'))
                        ->numeric()
                        ->minValue(0)
                        ->nullable(),
                ])
                ->columns(3)
                ->visible(fn (Get $get): bool => (bool) $get('registration_enabled')),

            Fieldset::make(__('event-registrations::messages.config.dates'))
                ->schema([
                    DateTimePicker::make('registration_opens_at')
                        ->label(__('event-registrations::messages.config.registration_opens_at'))
                        ->native(false)
                        ->displayFormat('d/m/Y H:i')
                        ->nullable(),
                    $this->capAtEventStart(
                        DateTimePicker::make('registration_closes_at')
                            ->label(__('event-registrations::messages.config.registration_closes_at'))
                            ->native(false)
                            ->displayFormat('d/m/Y H:i')
                            ->after('registration_opens_at')
                            ->nullable(),
                        $eventStartsAt,
                    ),
                    $this->capAtEventStart(
                        DateTimePicker::make('cancellation_deadline')
                            ->label(__('event-registrations::messages.config.cancellation_deadline'))
                            ->native(false)
                            ->displayFormat('d/m/Y H:i')
                            ->nullable(),
                        $eventStartsAt,
                    ),
                ])
                ->columns(3)
                ->visible(fn (Get $get): bool => (bool) $get('registration_enabled')),

            Fieldset::make(__('event-registrations::messages.config.options'))
                ->schema([
                    Toggle::make('requires_confirmation')
                        ->label(__('event-registrations::messages.config.requires_confirmation'))
                        ->helperText(__('event-registrations::messages.config.requires_confirmation_help')),
                    Toggle::make('members_only')
                        ->label(__('event-registrations::messages.config.members_only'))
                        ->helperText(__('event-registrations::messages.config.members_only_help')),
                ])
                ->columns(2)
                ->visible(fn (Get $get): bool => (bool) $get('registration_enabled')),

            Fieldset::make(__('event-registrations::messages.config.notifications'))
                ->schema([
                    TextInput::make('notification_email')
                        ->label(__('event-registrations::messages.config.notification_email'))
                        ->helperText(__('event-registrations::messages.config.notification_email_help'))
                        ->email()
                        ->nullable(),
                    // The core's common field (core#1006): its length counts a line break once,
                    // which Filament's maxLength() would count twice
                    Textarea::make('confirmation_message')
                        ->label(__('event-registrations::messages.config.confirmation_message'))
                        ->helperText(__('event-registrations::messages.config.confirmation_message_help', [
                            'max' => ParticipantInformation::MAX_LENGTH,
                        ]))
                        ->rows(5)
                        ->rule(new ParticipantInformationLength)
                        ->nullable()
                        ->columnSpanFull(),
                ])
                ->visible(fn (Get $get): bool => (bool) $get('registration_enabled')),
        ];
    }

    public function save(): void
    {
        // Livewire methods can be called without the tab on screen: check again on every save
        abort_unless(self::userCanManageConfig(), 403);

        $formData = $this->configForm->getState();
        $eventId = $this->getOwnerRecord()->getKey();

        // Left as the form showed it is not a change: an address erased since then stays erased
        if (array_key_exists('notification_email', $formData) && $formData['notification_email'] === $this->shownNotificationEmail) {
            unset($formData['notification_email']);
        }

        $service = app(EventRegistrationServiceInterface::class);
        $service->updateConfig(UpdateRegistrationConfigDTO::fromArray([
            'event_id' => $eventId,
            ...$formData,
            // Who changes the information for participants is logged (never the text)
            'actor_id' => auth()->id(),
        ]));

        $stored = app(EventRegistrationConfigRepositoryInterface::class)->findByEvent($eventId)?->notificationEmail();
        $this->configData['notification_email'] = $stored;
        $this->shownNotificationEmail = $stored;

        Notification::make()
            ->title(__('event-registrations::messages.config.saved'))
            ->success()
            ->send();
    }

    private static function userCanManageConfig(): bool
    {
        return auth()->user()?->can('manageConfig', EventRegistrationModel::class) ?? false;
    }
}
