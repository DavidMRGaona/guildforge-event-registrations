<?php

declare(strict_types=1);

namespace Modules\EventRegistrations;

use App\Application\Activity\Contracts\ActivitySourceInterface;
use App\Application\Analytics\DTOs\UsageEventDefinitionDTO;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Calendar\Contracts\CalendarAttendanceSourceInterface;
use App\Application\EventParticipants\Contracts\EventParticipantSourceInterface;
use App\Application\Legal\Contracts\PrivacyPolicyPiecesInterface;
use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\DTOs\MailCategoryDTO;
use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\Modules\DTOs\PermissionDTO;
use App\Application\Modules\DTOs\SlotRegistrationDTO;
use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\Profiles\Contracts\ProfileSectionInterface;
use App\Application\Profiles\Contracts\ProfileStatInterface;
use App\Application\Proposals\Contracts\EventProposalRequestInterface;
use App\Application\Surveys\Contracts\SurveySubjectSourceInterface;
use App\Domain\Events\UserAnonymized;
use App\Domain\Events\UserDeactivated;
use App\Filament\Forms\Components\EndSurveyField;
use App\Filament\Resources\EventResource;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\ModuleServiceProvider;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Widgets\Widget;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Livewire\Livewire;
use Modules\EventRegistrations\Application\Proposals\RegistrationsProposalRequest;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\MembershipCheckerInterface;
use Modules\EventRegistrations\Application\Services\PublishedEventCheckerInterface;
use Modules\EventRegistrations\Application\Services\RegistrationAccountInterface;
use Modules\EventRegistrations\Application\Services\RegistrationNotificationServiceInterface;
use Modules\EventRegistrations\Application\Services\RegistrationQueryServiceInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Console\Commands\AnnounceEndedEventsCommand;
use Modules\EventRegistrations\Console\Commands\SendEventRemindersCommand;
use Modules\EventRegistrations\Domain\Events\RegistrationConfirmed;
use Modules\EventRegistrations\Domain\Events\RegistrationRejected;
use Modules\EventRegistrations\Domain\Events\UserRegisteredToEvent;
use Modules\EventRegistrations\Domain\Events\UserUnregisteredFromEvent;
use Modules\EventRegistrations\Domain\Events\WaitingListPromoted;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\Services\Clock;
use Modules\EventRegistrations\Filament\Pages\RegistrationsSettings;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationConfigRelationManager;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationsRelationManager;
use Modules\EventRegistrations\Filament\Widgets\RegistrationStatsWidget;
use Modules\EventRegistrations\Infrastructure\Activity\AnnouncesActivityChanges;
use Modules\EventRegistrations\Infrastructure\Activity\EventActivitySource;
use Modules\EventRegistrations\Infrastructure\Analytics\RegistrationUsage;
use Modules\EventRegistrations\Infrastructure\Calendar\EventAttendanceSource;
use Modules\EventRegistrations\Infrastructure\EventParticipants\RegistrationEventParticipantSource;
use Modules\EventRegistrations\Infrastructure\Legal\EventRegistrationsPolicyPieces;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Repositories\EloquentEventRegistrationConfigRepository;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Repositories\EloquentEventRegistrationRepository;
use Modules\EventRegistrations\Infrastructure\PersonalData\NotificationAddressesPersonalDataSource;
use Modules\EventRegistrations\Infrastructure\PersonalData\RegistrationsPersonalDataSource;
use Modules\EventRegistrations\Infrastructure\Profiles\AttendedEventsProfileStat;
use Modules\EventRegistrations\Infrastructure\Profiles\PastEventsProfileSection;
use Modules\EventRegistrations\Infrastructure\Profiles\RegistrationsVisibleOnProfile;
use Modules\EventRegistrations\Infrastructure\Profiles\UpcomingEventsProfileSection;
use Modules\EventRegistrations\Infrastructure\Services\AssociationMembershipChecker;
use Modules\EventRegistrations\Infrastructure\Services\EloquentPublishedEventChecker;
use Modules\EventRegistrations\Infrastructure\Services\EventRegistrationService;
use Modules\EventRegistrations\Infrastructure\Services\LockedRegistrationAccount;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationNotificationService;
use Modules\EventRegistrations\Infrastructure\Services\RegistrationQueryService;
use Modules\EventRegistrations\Infrastructure\Services\SystemClock;
use Modules\EventRegistrations\Infrastructure\Services\WaitingListService;
use Modules\EventRegistrations\Infrastructure\Surveys\EventSurveySubjectSource;
use Modules\EventRegistrations\Listeners\AnnounceDeletedEventCancellation;
use Modules\EventRegistrations\Listeners\HandOutFreedSpotsOnPublication;
use Modules\EventRegistrations\Listeners\NotifyRegistrationManagers;
use Modules\EventRegistrations\Listeners\PromoteFromWaitingListOnCancellation;
use Modules\EventRegistrations\Listeners\ReleaseSpotsOfGoneAccount;
use Modules\EventRegistrations\Listeners\SendRegistrationCancelledEmail;
use Modules\EventRegistrations\Listeners\SendRegistrationConfirmedEmail;
use Modules\EventRegistrations\Listeners\SendRegistrationRejectedEmail;
use Modules\EventRegistrations\Listeners\SendUserRegisteredEmail;
use Modules\EventRegistrations\Listeners\SendWaitingListPromotedEmail;
use Modules\EventRegistrations\Notifications\EditableMails\EventReminderEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationCancelledEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationConfirmedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationReceivedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationRejectedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\WaitingListEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\WaitingListPromotedEditableMail;
use Modules\EventRegistrations\Notifications\EventReminderNotification;
use Modules\EventRegistrations\Notifications\NewRegistrationToManageNotification;
use Modules\EventRegistrations\Policies\EventRegistrationPolicy;
use WeakMap;

final class EventRegistrationsServiceProvider extends ModuleServiceProvider
{
    public const string MAIL_REGISTRATIONS = 'event-registrations.registrations';

    public const string MAIL_REMINDERS = 'event-registrations.reminders';

    public const string MAIL_MANAGEMENT = 'event-registrations.management';

    /** Rate limit of the information for participants written from the event page (event-registrations#151) */
    public const string PARTICIPANT_INFORMATION_LIMITER = 'event-registrations-participant-information';

    public function moduleName(): string
    {
        return 'event-registrations';
    }

    public function register(): void
    {
        parent::register();

        // Register model extensions (macros) early so they're available before boot
        $this->registerModelExtensions();

        // Bind repository interfaces to implementations
        $this->app->bind(
            EventRegistrationRepositoryInterface::class,
            EloquentEventRegistrationRepository::class
        );

        $this->app->bind(
            EventRegistrationConfigRepositoryInterface::class,
            EloquentEventRegistrationConfigRepository::class
        );

        // Bind service interfaces to implementations
        $this->app->bind(
            EventRegistrationServiceInterface::class,
            EventRegistrationService::class
        );

        $this->app->bind(
            RegistrationQueryServiceInterface::class,
            RegistrationQueryService::class
        );

        $this->app->bind(
            WaitingListServiceInterface::class,
            WaitingListService::class
        );

        $this->app->bind(
            RegistrationNotificationServiceInterface::class,
            RegistrationNotificationService::class
        );

        $this->app->bind(
            MembershipCheckerInterface::class,
            AssociationMembershipChecker::class
        );

        $this->app->bind(
            PublishedEventCheckerInterface::class,
            EloquentPublishedEventChecker::class
        );

        $this->app->bind(Clock::class, SystemClock::class);

        $this->app->bind(RegistrationAccountInterface::class, LockedRegistrationAccount::class);

        // Answered once per request or job: the profile's section and stat ask the same question
        $this->app->scoped(RegistrationsVisibleOnProfile::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Register Livewire components first (before Filament extensions)
        $this->registerLivewireComponents();
        $this->registerFilamentExtensions();
        $this->registerEventListeners();
        $this->registerCommands();
        $this->registerSchedule();
        $this->registerRateLimiters();
        $this->shareInertiaData();
    }

    /**
     * Per account: whoever proposed an event writes its information for participants now and
     * then, never in a loop.
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for(self::PARTICIPANT_INFORMATION_LIMITER, static function (Request $request): array {
            $key = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [
                Limit::perMinute(10)->by('minute:'.$key),
                Limit::perHour(60)->by('hour:'.$key),
            ];
        });
    }

    private function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                SendEventRemindersCommand::class,
                AnnounceEndedEventsCommand::class,
            ]);
        }
    }

    private function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Does nothing until the reminder is enabled in the module settings
            $schedule->command('event-registrations:send-reminders')
                ->hourly()
                ->withoutOverlapping(10);

            // Events have no "ended" signal of their own: the surveys module learns it from here,
            // and the activity contract's consumers get each ended event's attendance
            $schedule->command('event-registrations:announce-ended-events')
                ->everyFifteenMinutes()
                ->withoutOverlapping(10);
        });
    }

    /**
     * Register dynamic relationships on core models.
     * Uses resolveRelationUsing() which is the correct way to add relationships dynamically.
     * Called early in register() to ensure relationships are available before Filament loads.
     */
    private function registerModelExtensions(): void
    {
        // Add registrations() relationship to EventModel dynamically
        // Note: resolveRelationUsing is idempotent - calling it multiple times is safe
        EventModel::resolveRelationUsing('registrations', fn (EventModel $eventModel) => $eventModel->hasMany(EventRegistrationModel::class, 'event_id', 'id'));

        // Add registrationConfig() relationship for the configuration form section
        EventModel::resolveRelationUsing('registrationConfig', fn (EventModel $eventModel) => $eventModel->hasOne(EventRegistrationConfigModel::class, 'event_id', 'id'));
    }

    /**
     * Register Livewire components from the module.
     */
    private function registerLivewireComponents(): void
    {
        if (! class_exists(Livewire::class)) {
            return;
        }

        // Register RelationManagers
        Livewire::component(
            'modules.event-registrations.filament.relation-managers.registrations-relation-manager',
            RegistrationsRelationManager::class
        );

        Livewire::component(
            'modules.event-registrations.filament.relation-managers.registration-config-relation-manager',
            RegistrationConfigRelationManager::class
        );

        // Register Widget
        Livewire::component(
            'modules.event-registrations.filament.widgets.registration-stats-widget',
            RegistrationStatsWidget::class
        );
    }

    /**
     * Register Filament extensions: RelationManagers for config and registrations, and the end
     * survey field in the event form.
     */
    private function registerFilamentExtensions(): void
    {
        if (! class_exists(EventResource::class)) {
            return;
        }

        // Add RelationManagers:
        // 1. Config tab (always visible) - for configuring registration settings
        // 2. Registrations tab (visible when enabled OR has registrations) - for managing registered users
        // Keyed so links can open a tab with `?relation=<key>` whatever other modules add
        EventResource::extendRelations([
            RegistrationConfigRelationManager::RELATION_KEY => RegistrationConfigRelationManager::class,
            RegistrationsRelationManager::RELATION_KEY => RegistrationsRelationManager::class,
        ]);

        // Which survey goes out when the event ends; hidden without the surveys module. Keyed so
        // booting again replaces it instead of adding a second one
        EventResource::extendFormSections([
            'event-registrations.end-survey' => EndSurveyField::forSubject(EventSurveySubjectSource::TYPE)->columnSpanFull(),
        ]);
    }

    /**
     * Register domain event listeners.
     */
    private function registerEventListeners(): void
    {
        Event::listen(
            UserUnregisteredFromEvent::class,
            PromoteFromWaitingListOnCancellation::class
        );

        Event::listen(
            UserUnregisteredFromEvent::class,
            SendRegistrationCancelledEmail::class
        );

        Event::listen(
            RegistrationConfirmed::class,
            SendRegistrationConfirmedEmail::class
        );

        Event::listen(
            WaitingListPromoted::class,
            SendWaitingListPromotedEmail::class
        );

        Event::listen(
            UserRegisteredToEvent::class,
            SendUserRegisteredEmail::class
        );

        Event::listen(
            UserRegisteredToEvent::class,
            NotifyRegistrationManagers::class
        );

        Event::listen(
            RegistrationRejected::class,
            SendRegistrationRejectedEmail::class
        );

        // An account that goes frees its spots in the events to come
        Event::listen(
            [UserDeactivated::class, UserAnonymized::class],
            ReleaseSpotsOfGoneAccount::class
        );
        EventModel::saved(fn (EventModel $event) => $this->app->make(HandOutFreedSpotsOnPublication::class)->handle($event));

        // Events are core records: a deletion before the end cancels them as survey subjects
        EventModel::deleted(fn (EventModel $event) => $this->app->make(AnnounceDeletedEventCancellation::class)->handle($event));

        // ...and takes its mutes and bell notices with it, so nothing links to a page that is gone
        EventModel::deleted(fn (EventModel $event) => $this->app->make(MailSubjectMuteServiceInterface::class)->forgetSubject(EventReminderNotification::SUBJECT_TYPE, (string) $event->id));

        $this->registerActivityPublishing();
    }

    /**
     * What changes the facts of an event that already ended is published again for the activity
     * contract. Events, registrations and accounts are saved from many places (panel, repository,
     * plain models), so this listens to the models.
     */
    private function registerActivityPublishing(): void
    {
        EventRegistrationModel::saved(fn (EventRegistrationModel $registration) => $this->app->make(AnnouncesActivityChanges::class)->registrationSaved($registration));
        EventRegistrationModel::deleted(fn (EventRegistrationModel $registration) => $this->app->make(AnnouncesActivityChanges::class)->registrationDeleted($registration));
        EventModel::saved(fn (EventModel $event) => $this->app->make(AnnouncesActivityChanges::class)->eventSaved($event));
        EventModel::deleted(fn (EventModel $event) => $this->app->make(AnnouncesActivityChanges::class)->eventDeleted($event));

        // The events are asked before the account goes and published after it did
        $attended = new WeakMap;
        UserModel::forceDeleting(function (UserModel $user) use ($attended): void {
            $attended[$user] = $this->app->make(AnnouncesActivityChanges::class)->attendedEventIds($user);
        });
        UserModel::forceDeleted(function (UserModel $user) use ($attended): void {
            $eventIds = $attended[$user] ?? [];
            unset($attended[$user]);
            $this->app->make(AnnouncesActivityChanges::class)->accountRemoved($eventIds);
        });
    }

    /**
     * Share registration data with Inertia for the frontend.
     */
    private function shareInertiaData(): void
    {
        if (! class_exists(Inertia::class)) {
            return;
        }

        // Registration data is shared per-event via the controller
        // Global settings can be shared here if needed
    }

    /**
     * @return list<MailCategoryDTO>
     */
    public function registerMailCategories(): array
    {
        return [
            MailCategoryDTO::mandatory(
                key: self::MAIL_REGISTRATIONS,
                section: 'event-registrations::messages.mail.section',
                label: 'event-registrations::messages.mail.registrations.label',
                description: 'event-registrations::messages.mail.registrations.description',
                reason: 'event-registrations::messages.mail.registrations.reason',
                site: true,
            ),
            MailCategoryDTO::optional(
                key: self::MAIL_REMINDERS,
                section: 'event-registrations::messages.mail.section',
                label: 'event-registrations::messages.mail.reminders.label',
                description: 'event-registrations::messages.mail.reminders.description',
                site: true,
            ),
            // Bell only: the mail about a new registration goes to the address saved in the event
            MailCategoryDTO::optional(
                key: self::MAIL_MANAGEMENT,
                section: 'event-registrations::messages.mail.section',
                label: 'event-registrations::messages.mail.management.label',
                description: 'event-registrations::messages.mail.management.description',
                audience: static fn (object $user): bool => app(AuthorizationServiceInterface::class)
                    ->canAll($user, NewRegistrationToManageNotification::MANAGE_PERMISSIONS),
                site: true,
                mail: false,
            ),
        ];
    }

    /**
     * @return array<class-string, class-string>
     */
    public function registerPolicies(): array
    {
        return [
            EventRegistrationModel::class => EventRegistrationPolicy::class,
        ];
    }

    /**
     * @return array<PermissionDTO>
     */
    public function registerPermissions(): array
    {
        return [
            new PermissionDTO(
                name: 'registrations.view_any',
                label: __('event-registrations::messages.permissions.view_any'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            new PermissionDTO(
                name: 'registrations.view',
                label: __('event-registrations::messages.permissions.view'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            new PermissionDTO(
                name: 'registrations.create',
                label: __('event-registrations::messages.permissions.create'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            new PermissionDTO(
                name: 'registrations.update',
                label: __('event-registrations::messages.permissions.update'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            new PermissionDTO(
                name: 'registrations.delete',
                label: __('event-registrations::messages.permissions.delete'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
                roles: [],
            ),
            new PermissionDTO(
                name: 'registrations.manage_config',
                label: __('event-registrations::messages.permissions.manage_config'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            new PermissionDTO(
                name: 'registrations.export',
                label: __('event-registrations::messages.permissions.export'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            // Editing the defaults and emails of the whole module: never handed out by default
            new PermissionDTO(
                name: RegistrationsSettings::PERMISSION,
                label: __('event-registrations::messages.permissions.manage_settings'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
            // Seeing what attendees think is not editing the event: never handed out by default
            new PermissionDTO(
                name: EventSurveySubjectSource::MANAGE_PERMISSION,
                label: __('event-registrations::messages.permissions.manage_surveys'),
                group: __('event-registrations::messages.navigation'),
                module: 'event-registrations',
            ),
        ];
    }

    /**
     * Registrations asked for in event proposals made from the web (core >= 3.64).
     *
     * @return list<class-string<EventProposalRequestInterface>>
     */
    public function registerEventProposalRequests(): array
    {
        return [RegistrationsProposalRequest::class];
    }

    /**
     * What the module keeps of a person, to hand over and erase (core >= 3.117, core#1055).
     *
     * @return list<class-string<PersonalDataSourceInterface>>
     */
    public function registerPersonalDataSources(): array
    {
        return [RegistrationsPersonalDataSource::class, NotificationAddressesPersonalDataSource::class];
    }

    /**
     * What the privacy policy says about the module (core >= 3.128, core#1278).
     *
     * @return array<class-string<PrivacyPolicyPiecesInterface>>
     */
    public function registerPrivacyPolicyPieces(): array
    {
        return [EventRegistrationsPolicyPieces::class];
    }

    /**
     * Who took part in an event through its registrations, for the event's surveys (core >= 3.109).
     *
     * @return array<class-string<EventParticipantSourceInterface>>
     */
    public function registerEventParticipantSources(): array
    {
        return [RegistrationEventParticipantSource::class];
    }

    /**
     * Published events as survey subjects, for the surveys module when it is installed.
     *
     * @return array<class-string<SurveySubjectSourceInterface>>
     */
    public function registerSurveySubjectSources(): array
    {
        return [EventSurveySubjectSource::class];
    }

    /**
     * The events each person is confirmed in, for the personal calendar (core >= 3.38).
     *
     * @return array<class-string<CalendarAttendanceSourceInterface>>
     */
    public function registerCalendarAttendanceSources(): array
    {
        return [EventAttendanceSource::class];
    }

    /**
     * The upcoming and the latest attended events of the person, on their public profile (core >= 3.79).
     *
     * @return array<class-string<ProfileSectionInterface>>
     */
    public function registerProfileSections(): array
    {
        return [UpcomingEventsProfileSection::class, PastEventsProfileSection::class];
    }

    /**
     * What people do on the web (core >= 3.105, core#943): registering, joining the waiting list,
     * cancelling, plus the promotion from the waiting list. The panel counts the rest by itself.
     *
     * @return list<UsageEventDefinitionDTO>
     */
    public function registerUsageEvents(): array
    {
        return RegistrationUsage::definitions();
    }

    /**
     * «Eventos asistidos»: who attended each event that ended (core >= 3.86, core#774).
     *
     * @return array<class-string<ActivitySourceInterface>>
     */
    public function registerActivitySources(): array
    {
        return [EventActivitySource::class];
    }

    /**
     * The number of events the person attended, on their public profile (core >= 3.79).
     *
     * @return array<class-string<ProfileStatInterface>>
     */
    public function registerProfileStats(): array
    {
        return [AttendedEventsProfileStat::class];
    }

    /**
     * Dashboard widgets, discovered by the admin panel.
     *
     * @return array<class-string<Widget>>
     */
    public function registerFilamentWidgets(): array
    {
        return [
            RegistrationStatsWidget::class,
        ];
    }

    /**
     * Register slot components for the frontend: the registration button on the event
     * detail page and the "Mis inscripciones" tab of the account settings.
     *
     * @return array<SlotRegistrationDTO>
     */
    public function registerSlots(): array
    {
        return [
            new SlotRegistrationDTO(
                slot: 'event-detail-actions',
                component: 'components/RegistrationButton.vue',
                module: $this->moduleName(),
                order: 0,
                props: [],
                dataKeys: ['event'],
            ),
            // Links to the event's surveys, after the registration button and what other modules
            // put beside it (game tables 10 and 20, tournament 20); empty without a surveys module
            new SlotRegistrationDTO(
                slot: 'event-detail-actions',
                component: 'components/EventSurveyLinks.vue',
                module: $this->moduleName(),
                order: 30,
                props: [],
                dataKeys: ['event'],
            ),
            // "Mis inscripciones" tab of the account settings; the section loads GET /mis-inscripciones itself
            new SlotRegistrationDTO(
                slot: 'profile-sections',
                component: 'components/UserRegistrations.vue',
                module: $this->moduleName(),
                order: 30,
                props: [],
                dataKeys: [],
                profileTab: [
                    'tabId' => 'event-registrations',
                    'icon' => 'calendar',
                    'labelKey' => 'eventRegistrationsProfile.tabLabel',
                ],
            ),
        ];
    }

    /**
     * The defaults and emails live on a page of the module in the settings cluster (core >= 3.74).
     *
     * @return array<Component>
     */
    public function getSettingsSchema(): array
    {
        return [];
    }

    /**
     * @return class-string<Page>
     */
    public function getSettingsPage(): string
    {
        return RegistrationsSettings::class;
    }

    /**
     * @return list<class-string<Page>>
     */
    public function registerFilamentPages(): array
    {
        return [RegistrationsSettings::class];
    }

    /**
     * The mails to whoever registers, which the association may adapt from the panel
     * (event-registrations#151). The notice to the organisers stays as it is.
     *
     * @return list<class-string<EditableMailInterface>>
     */
    public function registerEditableMails(): array
    {
        return [
            RegistrationReceivedEditableMail::class,
            RegistrationConfirmedEditableMail::class,
            WaitingListEditableMail::class,
            WaitingListPromotedEditableMail::class,
            EventReminderEditableMail::class,
            RegistrationRejectedEditableMail::class,
            RegistrationCancelledEditableMail::class,
        ];
    }
}
