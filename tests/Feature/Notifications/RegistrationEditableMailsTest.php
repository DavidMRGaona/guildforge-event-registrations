<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Notifications;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\DTOs\EditableMailRegistrationDTO;
use App\Application\Mail\Content\Services\EditableMailRegistryInterface;
use App\Application\Mail\Content\Services\MailContentStoreInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Mail\Content\MailButton;
use App\Domain\Mail\Content\MailContentDocument;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Infrastructure\Services\TimezoneService;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Notifications\EditableMails\EventReminderEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationCancelledEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationConfirmedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationReceivedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\RegistrationRejectedEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\WaitingListEditableMail;
use Modules\EventRegistrations\Notifications\EditableMails\WaitingListPromotedEditableMail;
use Modules\EventRegistrations\Notifications\EventReminderNotification;
use Modules\EventRegistrations\Notifications\RegistrationCancelledNotification;
use Modules\EventRegistrations\Notifications\RegistrationConfirmedNotification;
use Modules\EventRegistrations\Notifications\RegistrationRejectedNotification;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The registration mails, editable from the panel (event-registrations#151): the lines with the
 * event's data stay, and a mail nobody customized says exactly what it said before.
 */
final class RegistrationEditableMailsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private UserModel $user;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
        $this->user = UserModel::factory()->create(['name' => 'John']);
        $this->event = EventModel::factory()->published()->create([
            'title' => 'Jornada de rol',
            'slug' => 'jornada-de-rol',
            'location' => 'Sala 2',
            'start_date' => CarbonImmutable::now()->addWeek()->setTime(17, 0),
        ]);
    }

    /**
     * @return array<string, array{class-string<EditableMailInterface>, string, bool}>
     */
    public static function mails(): array
    {
        return [
            'received' => [RegistrationReceivedEditableMail::class, 'event-registrations.registration_received', true],
            'confirmed' => [RegistrationConfirmedEditableMail::class, 'event-registrations.registration_confirmed', true],
            'waiting list' => [WaitingListEditableMail::class, 'event-registrations.waiting_list', true],
            'promoted' => [WaitingListPromotedEditableMail::class, 'event-registrations.waiting_list_promoted', true],
            'reminder' => [EventReminderEditableMail::class, 'event-registrations.event_reminder', true],
            'rejected' => [RegistrationRejectedEditableMail::class, 'event-registrations.registration_rejected', false],
            'cancelled' => [RegistrationCancelledEditableMail::class, 'event-registrations.registration_cancelled', false],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_registered_with_the_module_and_its_slots(string $class, string $key, bool $buttons): void
    {
        $registration = $this->app->make(EditableMailRegistryInterface::class)->find($key);

        $this->assertSame($class, $registration?->class);
        $this->assertSame('event-registrations', $registration->module);

        $slots = $this->app->make($class)->slots();
        $this->assertTrue($slots->subject);
        $this->assertTrue($slots->body);
        $this->assertTrue($slots->signOff);
        // The main button leads to the event (or the events): never the association's
        $this->assertFalse($slots->mainButton);
        $this->assertSame($buttons, $slots->extraButtons);
        $this->assertNull($this->app->make($class)->defaultMainButton());
    }

    public function test_only_the_seven_mails_to_participants_are_editable(): void
    {
        $keys = array_values(array_filter(array_map(
            static fn (EditableMailRegistrationDTO $registration): string => $registration->key,
            $this->app->make(EditableMailRegistryInterface::class)->all(),
        ), static fn (string $key): bool => str_starts_with($key, 'event-registrations.')));
        sort($keys);

        $expected = array_column(self::mails(), 1);
        sort($expected);

        $this->assertSame($expected, $keys);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unchangedMails(): array
    {
        return [
            'received' => ['received'],
            'confirmed on sign-up' => ['registered-confirmed'],
            'waiting list' => ['waiting-list'],
            'confirmed by the organisers' => ['confirmed'],
            'promoted' => ['promoted'],
            'reminder' => ['reminder'],
            'reminder without location' => ['reminder-no-location'],
            'rejected' => ['rejected'],
            'cancelled' => ['cancelled'],
        ];
    }

    #[DataProvider('unchangedMails')]
    public function test_not_customized_mail_is_unchanged(string $mail): void
    {
        [$sent, $before] = $this->sentAndBefore($mail);

        $this->assertSame($before->subject, $sent->subject);
        $this->assertEquals($before->data(), $sent->data());
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->text($before), $this->text($sent));
    }

    public function test_customized_subject_body_buttons_and_sign_off_keep_the_data_lines(): void
    {
        $this->save(WaitingListPromotedEditableMail::class, new MailContentDocument(
            subject: 'Tienes plaza, {{name}}: {{event}}',
            body: '<p>Paga la entrada por <a href="https://example.test/pago">Bizum</a> antes del <span data-type="mergeTag" data-id="date"></span>.</p>',
            signOff: 'Nos vemos en la partida',
            mainButton: new MailButton('Ignorado', 'https://example.test/ignorado'),
            extraButtons: [new MailButton('Normas', 'https://example.test/normas'), new MailButton('Ficha', '{{event_url}}')],
            fingerprint: '',
        ));

        $mail = (new WaitingListPromotedNotification($this->event, $this->registration(RegistrationState::Confirmed)))->toMail($this->user);
        $html = (string) $mail->render();
        $date = app(TimezoneServiceInterface::class)->format($this->event->start_date);

        $this->assertSame('Tienes plaza, John: Jornada de rol', $mail->subject);
        $this->assertStringContainsString('antes del '.$date.'.', $html);
        $this->assertStringNotContainsString(__('event-registrations::messages.emails.promoted_info'), $html);
        $this->assertSame('¡Hola, John!', $mail->greeting);
        $this->assertSame([
            __('event-registrations::messages.emails.promoted_body', ['event' => 'Jornada de rol']),
        ], array_slice($mail->introLines, 0, 1));
        $this->assertContains('**'.__('event-registrations::messages.emails.date').':** '.$date, $mail->introLines);
        $this->assertContains('**'.__('event-registrations::messages.emails.location').':** Sala 2', $mail->introLines);
        // The main button stays the module's, whatever is stored
        $this->assertSame(__('event-registrations::messages.emails.view_event'), $mail->actionText);
        $this->assertSame(url('/eventos/jornada-de-rol'), $mail->actionUrl);
        $this->assertStringNotContainsString('example.test/ignorado', $html);
        $this->assertStringContainsString('href="https://example.test/normas"', $html);
        $this->assertStringContainsString('Nos vemos en la partida', $html);
        $this->assertStringContainsString('Bizum (https://example.test/pago)', $this->text($mail));
    }

    public function test_one_customization_applies_to_both_confirmations(): void
    {
        $this->save(RegistrationConfirmedEditableMail::class, new MailContentDocument(
            subject: '¡Dentro, {{name}}!',
            body: '<p>Trae tus dados.</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $confirmed = $this->registration(RegistrationState::Confirmed);

        foreach ([
            new RegistrationConfirmedNotification($this->event, $confirmed),
            new UserRegisteredNotification($this->event, $confirmed),
        ] as $notification) {
            $mail = $notification->toMail($this->user);

            $this->assertSame('¡Dentro, John!', $mail->subject);
            $this->assertStringContainsString('Trae tus dados.', (string) $mail->render());
        }

        // Other states of the registration mail are other mails
        $pending = (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Pending)))->toMail($this->user);
        $this->assertSame('Inscripción recibida: Jornada de rol', $pending->subject);
    }

    public function test_the_waiting_list_mail_names_the_position(): void
    {
        $this->save(WaitingListEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Vas el <span data-type="mergeTag" data-id="position"></span>.º</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::WaitingList, 4)))->toMail($this->user);

        $this->assertStringContainsString('Vas el 4.º', (string) $mail->render());
        $this->assertContains(__('event-registrations::messages.emails.your_position', ['position' => 4]), $mail->introLines);
        $this->assertNotContains(__('event-registrations::messages.emails.waiting_list_info'), $mail->introLines);
    }

    public function test_values_are_never_html_or_markdown(): void
    {
        $this->event->forceFill(['title' => '<b>Rol</b> *uno*'])->save();
        $this->save(RegistrationReceivedEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Evento: <span data-type="mergeTag" data-id="event"></span></p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Pending)))->toMail($this->user);

        $this->assertStringContainsString('Evento: &lt;b&gt;Rol&lt;/b&gt; *uno*', (string) $mail->render());
        $this->assertStringContainsString('Evento: <b>Rol</b> *uno*', $this->text($mail));
    }

    public function test_an_event_without_location_fills_its_marker_with_nothing(): void
    {
        $this->event->forceFill(['location' => null])->save();
        $this->save(EventReminderEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Lugar:[<span data-type="mergeTag" data-id="location"></span>]</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $html = (string) (new EventReminderNotification($this->event))->toMail($this->user)->render();

        $this->assertStringContainsString('Lugar:[]', $html);
    }

    /**
     * @return array<string, array{string, class-string<EditableMailInterface>}>
     */
    public static function onlyTextMails(): array
    {
        return [
            'rejected' => ['rejected', RegistrationRejectedEditableMail::class],
            'cancelled' => ['cancelled', RegistrationCancelledEditableMail::class],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('onlyTextMails')]
    public function test_only_text_mails_keep_their_button(string $mail, string $class): void
    {
        $this->save($class, new MailContentDocument(
            subject: 'Lo sentimos, {{name}}',
            body: '<p>Escríbenos si tienes dudas sobre <span data-type="mergeTag" data-id="event"></span>.</p>',
            signOff: 'Gracias por tu paciencia',
            mainButton: new MailButton('Otro', 'https://example.test/otro'),
            extraButtons: [new MailButton('Extra', 'https://example.test/extra')],
            fingerprint: '',
        ));

        [$sent, $before] = $this->sentAndBefore($mail);
        $html = (string) $sent->render();

        $this->assertSame('Lo sentimos, John', $sent->subject);
        $this->assertStringContainsString('Escríbenos si tienes dudas sobre Jornada de rol.', $html);
        $this->assertSame($before->introLines[0], $sent->introLines[0]);
        $this->assertSame($before->actionText, $sent->actionText);
        $this->assertSame($before->actionUrl, $sent->actionUrl);
        $this->assertStringNotContainsString('example.test', $html);
        $this->assertStringContainsString('Gracias por tu paciencia', $html);
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_preview_uses_sample_data_and_unsaved_content(string $class, string $key, bool $buttons): void
    {
        $mail = $this->app->make($class);
        $variants = array_keys($mail->variants()) ?: [null];

        foreach ($variants as $variant) {
            $original = (string) $mail->preview(null, $variant)->render();
            $changed = $mail->preview(new MailContentDocument('Asunto sin guardar de {{name}}', null, null, null, [], ''), $variant);

            $this->assertStringContainsString(__('event-registrations::messages.emails.editable.sample.name'), $original);
            $this->assertStringContainsString(e(__('event-registrations::messages.emails.editable.sample.event')), $original);
            $this->assertSame('Asunto sin guardar de '.__('event-registrations::messages.emails.editable.sample.name'), $changed->subject);
        }

        $this->assertNull($this->app->make(MailContentStoreInterface::class)->find($key));
    }

    public function test_only_the_confirmation_has_variants(): void
    {
        $this->assertSame(
            ['by_organisers', 'on_sign_up'],
            array_keys($this->app->make(RegistrationConfirmedEditableMail::class)->variants()),
        );

        foreach (self::mails() as [$class]) {
            if ($class !== RegistrationConfirmedEditableMail::class) {
                $this->assertSame([], $this->app->make($class)->variants(), $class);
            }
        }

        $mail = $this->app->make(RegistrationConfirmedEditableMail::class);
        $this->assertSame(
            __('event-registrations::messages.emails.confirmed_body', ['event' => __('event-registrations::messages.emails.editable.sample.event')]),
            $mail->preview(null, 'by_organisers')->introLines[0],
        );
        $this->assertSame(
            __('event-registrations::messages.emails.registered_confirmed_body', ['event' => __('event-registrations::messages.emails.editable.sample.event')]),
            $mail->preview(null, 'on_sign_up')->introLines[0],
        );
    }

    /**
     * @return array<string, array{class-string<EditableMailInterface>, bool}>
     */
    public static function informationInPreview(): array
    {
        return [
            'received' => [RegistrationReceivedEditableMail::class, true],
            'confirmed' => [RegistrationConfirmedEditableMail::class, true],
            'waiting list' => [WaitingListEditableMail::class, true],
            'promoted' => [WaitingListPromotedEditableMail::class, true],
            'reminder' => [EventReminderEditableMail::class, true],
            'rejected' => [RegistrationRejectedEditableMail::class, false],
            'cancelled' => [RegistrationCancelledEditableMail::class, false],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('informationInPreview')]
    public function test_the_preview_shows_where_the_participant_information_goes(string $class, bool $shown): void
    {
        $html = (string) $this->app->make($class)->preview(null, null)->render();
        $sample = e(__('event-registrations::messages.emails.editable.sample.participant_information'));

        $shown
            ? $this->assertStringContainsString($sample, $html)
            : $this->assertStringNotContainsString($sample, $html);
    }

    public function test_the_sample_event_is_a_week_from_today_in_the_display_zone(): void
    {
        $this->app->instance(TimezoneServiceInterface::class, new TimezoneService('Pacific/Kiritimati'));
        // Already 2 March at UTC+14, still 1 March in Europe
        $this->travelTo(CarbonImmutable::create(2026, 3, 1, 12, 0, 0, 'UTC'));

        $mail = $this->app->make(EventReminderEditableMail::class)->preview(null, null);

        $this->assertStringContainsString('09/03/2026 18:00', $mail->subject ?? '');
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_placeholders_name_what_the_mail_knows(string $class, string $key, bool $buttons): void
    {
        $placeholders = [];
        foreach ($this->app->make($class)->placeholders() as $placeholder) {
            $placeholders[$placeholder->name] = $placeholder;
        }

        $expected = ['name', 'site', 'event', 'date', 'location', 'event_url'];
        if ($key === 'event-registrations.waiting_list') {
            $expected[] = 'position';
        }

        $this->assertSame($expected, array_keys($placeholders));
        $this->assertTrue($placeholders['event_url']->isLink);
        $this->assertSame(['location'], array_keys(array_filter($placeholders, static fn ($placeholder): bool => $placeholder->mayBeEmpty)));
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_defaults_are_the_mail_s_own_text(string $class, string $key, bool $buttons): void
    {
        $mail = $this->app->make($class);
        $emails = 'event-registrations::messages.emails.';

        [$subject, $body] = match ($key) {
            'event-registrations.registration_received' => ['registered_subject', 'registered_pending'],
            'event-registrations.registration_confirmed' => ['confirmed_subject', null],
            'event-registrations.waiting_list' => ['waiting_list_subject', 'waiting_list_info'],
            'event-registrations.waiting_list_promoted' => ['promoted_subject', 'promoted_info'],
            'event-registrations.event_reminder' => ['reminder_subject', 'reminder_cancel'],
            'event-registrations.registration_rejected' => ['rejected_subject', null],
            'event-registrations.registration_cancelled' => ['cancelled_subject', 'cancelled_info'],
            default => throw new InvalidArgumentException($key),
        };

        $this->assertSame(__($emails.$subject, ['event' => '{{event}}', 'date' => '{{date}}']), $mail->defaultSubject());
        $this->assertSame($body === null ? '' : '<p>'.e(__($emails.$body)).'</p>', $mail->defaultBody());
        $this->assertSame('', $mail->defaultSignOff());
    }

    /**
     * The mail as sent now and as it was written before it became editable.
     *
     * @return array{MailMessage, MailMessage}
     */
    private function sentAndBefore(string $mail): array
    {
        $e = 'event-registrations::messages.emails.';
        $date = app(TimezoneServiceInterface::class)->format($this->event->start_date);
        $url = url('/eventos/jornada-de-rol');
        $start = fn (string $subject, array $subjectValues, string $body): MailMessage => (new MailMessage)
            ->subject(__($e.$subject, $subjectValues))
            ->greeting(__($e.'greeting', ['name' => 'John']))
            ->line(__($e.$body, ['event' => $this->event->title, 'date' => $date]));
        $details = static fn (MailMessage $message): MailMessage => $message
            ->line(__($e.'event_details'))
            ->line('**'.__($e.'date').':** '.$date)
            ->line('**'.__($e.'location').':** Sala 2')
            ->action(__($e.'view_event'), $url);

        return match ($mail) {
            'received' => [
                (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Pending)))->toMail($this->user),
                $details($start('registered_subject', ['event' => 'Jornada de rol'], 'registered_body')->line(__($e.'registered_pending'))),
            ],
            'registered-confirmed' => [
                (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Confirmed)))->toMail($this->user),
                $details($start('confirmed_subject', ['event' => 'Jornada de rol'], 'registered_confirmed_body')),
            ],
            'waiting-list' => [
                (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::WaitingList, 3)))->toMail($this->user),
                $details($start('waiting_list_subject', ['event' => 'Jornada de rol'], 'registered_waiting_list_body')
                    ->line(__($e.'your_position', ['position' => 3]))
                    ->line(__($e.'waiting_list_info'))),
            ],
            'confirmed' => [
                (new RegistrationConfirmedNotification($this->event, $this->registration(RegistrationState::Confirmed)))->toMail($this->user),
                $details($start('confirmed_subject', ['event' => 'Jornada de rol'], 'confirmed_body')),
            ],
            'promoted' => [
                (new WaitingListPromotedNotification($this->event, $this->registration(RegistrationState::Confirmed)))->toMail($this->user),
                $details($start('promoted_subject', ['event' => 'Jornada de rol'], 'promoted_body')->line(__($e.'promoted_info'))),
            ],
            'reminder' => [
                (new EventReminderNotification($this->event))->toMail($this->user),
                $start('reminder_subject', ['event' => 'Jornada de rol', 'date' => $date], 'reminder_body')
                    ->line('**'.__($e.'location').':** Sala 2')
                    ->line(__($e.'reminder_cancel'))
                    ->action(__($e.'view_event'), $url),
            ],
            'reminder-no-location' => [
                (new EventReminderNotification(tap($this->event)->forceFill(['location' => null])))->toMail($this->user),
                $start('reminder_subject', ['event' => 'Jornada de rol', 'date' => $date], 'reminder_body')
                    ->line(__($e.'reminder_cancel'))
                    ->action(__($e.'view_event'), $url),
            ],
            'rejected' => [
                (new RegistrationRejectedNotification($this->event, $this->registration(RegistrationState::Rejected)))->toMail($this->user),
                $start('rejected_subject', ['event' => 'Jornada de rol'], 'rejected_body')
                    ->action(__($e.'view_events'), url('/eventos')),
            ],
            'cancelled' => [
                (new RegistrationCancelledNotification($this->event, $this->registration(RegistrationState::Cancelled)))->toMail($this->user),
                $start('cancelled_subject', ['event' => 'Jornada de rol'], 'cancelled_body')
                    ->line(__($e.'cancelled_info'))
                    ->action(__($e.'view_event'), $url),
            ],
            default => throw new InvalidArgumentException("Unknown mail {$mail}"),
        };
    }

    private function registration(RegistrationState $state, ?int $position = null): EventRegistration
    {
        return new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: $this->event->id,
            userId: $this->user->id,
            state: $state,
            position: $position,
        );
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    private function save(string $class, MailContentDocument $document): void
    {
        $this->app->make(MailContentStoreInterface::class)->save($this->app->make($class)->key(), $document);
    }

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
