<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Notifications;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Notifications\AdminNewRegistrationNotification;
use Modules\EventRegistrations\Notifications\EventReminderNotification;
use Modules\EventRegistrations\Notifications\RegistrationCancelledNotification;
use Modules\EventRegistrations\Notifications\RegistrationConfirmedNotification;
use Modules\EventRegistrations\Notifications\RegistrationRejectedNotification;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What people write (the event's title and place, names) goes into the registration mails as text
 * (event-registrations#156): its Markdown never formats or links anything, in HTML or in plain text,
 * and the plain text shows it as written, without the backslashes of the escaping.
 */
final class RegistrationMailsMarkdownTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private const string LINK = '[x](https://example.com)';

    private EventModel $lastEvent;

    /**
     * @return array<string, array{string}>
     */
    public static function values(): array
    {
        return [
            'link' => [self::LINK],
            'image' => ['![i](https://example.com/i.png)'],
            'asterisks' => ['Rol *uno* y **dos**'],
            'underscores' => ['Rol _uno_ y __dos__'],
            'html' => ['<script>alert(1)</script> & <b>dos</b>'],
            'autolink' => ['<https://example.com>'],
            'backticks' => ['Rol `uno` y ``dos``'],
            'backslashes' => ['Sala \\*uno\\* C:\\Rol'],
            'other punctuation' => ['Mesa (v. 2) - #1 + {3} | ~4~ `5`!'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function participantMailsAndValues(): array
    {
        $cases = [];

        foreach (self::participantMails() as $mail) {
            foreach (self::values() as $name => [$value]) {
                $cases["{$mail} / {$name}"] = [$mail, $value];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mailsWithLocationAndValues(): array
    {
        $cases = [];

        foreach (['received', 'registered-confirmed', 'waiting-list', 'confirmed', 'promoted', 'reminder'] as $mail) {
            foreach (self::values() as $name => [$value]) {
                $cases["{$mail} / {$name}"] = [$mail, $value];
            }
        }

        return $cases;
    }

    #[DataProvider('participantMailsAndValues')]
    public function test_the_event_title_is_text(string $mail, string $title): void
    {
        $message = $this->mail($mail, event: ['title' => $title]);

        $this->assertLiteral($title, $message);
    }

    #[DataProvider('mailsWithLocationAndValues')]
    public function test_the_event_location_is_text(string $mail, string $location): void
    {
        $message = $this->mail($mail, event: ['location' => $location]);

        $this->assertLiteral($location, $message);
        $this->assertStringContainsString('**Ubicación:** '.$location, $this->text($message));
        $this->assertMatchesRegularExpression('~<strong[^>]*>Ubicación:</strong>~', $this->html($message));
    }

    #[DataProvider('participantMailsAndValues')]
    public function test_the_name_in_the_greeting_is_text(string $mail, string $name): void
    {
        $message = $this->mail($mail, user: ['name' => $name]);

        $this->assertLiteral($name, $message);
        $this->assertStringContainsString('¡Hola, '.$name.'!', $this->text($message));
    }

    #[DataProvider('values')]
    public function test_the_registrant_and_the_event_are_text_in_the_mail_to_the_notification_address(string $value): void
    {
        foreach ([['display_name' => $value], ['display_name' => null, 'name' => $value]] as $registrant) {
            $this->assertLiteral($value, $this->adminMail(registrant: $registrant));
        }

        $this->assertLiteral($value, $this->adminMail(event: ['title' => $value]));
    }

    /**
     * Everyday punctuation (a dot, a dash, brackets, an ampersand) is escaped in the HTML part only:
     * both parts read as they did when the values went in as they were.
     */
    public function test_everyday_punctuation_leaves_the_mails_as_they_were(): void
    {
        $title = 'D&D 5e: sesión 1. (iniciación) - mesa #2!';
        $location = 'Sala 1.2 - planta (baja)';
        $name = 'Ana-María O. Pérez';
        $e = 'event-registrations::messages.emails.';

        foreach (['received', 'reminder'] as $mail) {
            $sent = $this->mail($mail, event: ['title' => $title, 'location' => $location], user: ['name' => $name]);
            $date = app(TimezoneServiceInterface::class)->format($this->lastEvent->start_date);
            $url = url('/eventos/'.$this->lastEvent->slug);
            $before = (new MailMessage)->greeting(__($e.'greeting', ['name' => $name]));

            $before = $mail === 'received'
                ? $before->subject(__($e.'registered_subject', ['event' => $title]))
                    ->line(__($e.'registered_body', ['event' => $title]))
                    ->line(__($e.'registered_pending'))
                    ->line(__($e.'event_details'))
                    ->line('**'.__($e.'date').':** '.$date)
                    ->line('**'.__($e.'location').':** '.$location)
                    ->action(__($e.'view_event'), $url)
                : $before->subject(__($e.'reminder_subject', ['event' => $title, 'date' => $date]))
                    ->line(__($e.'reminder_body', ['event' => $title, 'date' => $date]))
                    ->line('**'.__($e.'location').':** '.$location)
                    ->line(__($e.'reminder_cancel'))
                    ->action(__($e.'view_event'), $url);

            $this->assertSame($this->html($before), $this->html($sent), $mail);
            $this->assertSame($this->text($before), $this->text($sent), $mail);
        }
    }

    public function test_plain_values_keep_plain_lines(): void
    {
        $message = $this->mail('received');

        $this->assertContains('**Ubicación:** Sala 2', $message->introLines);
        $this->assertContains('Hemos recibido tu inscripción al evento "Jornada de rol".', $message->introLines);
        $this->assertSame('¡Hola, John!', $message->greeting);
    }

    /**
     * @return list<string>
     */
    private static function participantMails(): array
    {
        return ['received', 'registered-confirmed', 'waiting-list', 'confirmed', 'promoted', 'reminder', 'rejected', 'cancelled'];
    }

    /**
     * Shown as written in both parts, once escaped: no link, image, emphasis, code or tag, and no
     * backslash but the ones the value has.
     */
    private function assertLiteral(string $value, MailMessage $message): void
    {
        $html = $this->html($message);
        $text = $this->text($message);
        $shownInHtml = substr_count($html, e($value));
        $shownInText = substr_count($text, $value);

        $this->assertGreaterThan(0, $shownInHtml, 'The value is not in the HTML as written');
        $this->assertDoesNotMatchRegularExpression('~href="https://example\.com|<img\b|<script\b|<b>dos~', $html);
        $this->assertDoesNotMatchRegularExpression('~<(em|strong|code|del|s)\b[^>]*>(uno|dos|4|5)</\1>~', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringNotContainsString('&amp;lt;', $html);
        $this->assertSame($shownInHtml * substr_count($value, '\\'), substr_count($html, '\\'));

        $this->assertGreaterThan(0, $shownInText, 'The value is not in the plain text as written');
        $this->assertSame($shownInText * substr_count($value, '\\'), substr_count($text, '\\'));
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $user
     */
    private function mail(string $mail, array $event = [], array $user = []): MailMessage
    {
        $user = UserModel::factory()->create(['name' => 'John', ...$user]);
        $event = $this->event($event);
        $registration = fn (RegistrationState $state, ?int $position = null): EventRegistration => new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: $event->id,
            userId: $user->id,
            state: $state,
            position: $position,
        );

        /** @var Closure(): MailMessage $build */
        $build = match ($mail) {
            'received' => fn (): MailMessage => (new UserRegisteredNotification($event, $registration(RegistrationState::Pending)))->toMail($user),
            'registered-confirmed' => fn (): MailMessage => (new UserRegisteredNotification($event, $registration(RegistrationState::Confirmed)))->toMail($user),
            'waiting-list' => fn (): MailMessage => (new UserRegisteredNotification($event, $registration(RegistrationState::WaitingList, 3)))->toMail($user),
            'confirmed' => fn (): MailMessage => (new RegistrationConfirmedNotification($event, $registration(RegistrationState::Confirmed)))->toMail($user),
            'promoted' => fn (): MailMessage => (new WaitingListPromotedNotification($event, $registration(RegistrationState::Confirmed)))->toMail($user),
            'reminder' => fn (): MailMessage => (new EventReminderNotification($event))->toMail($user),
            'rejected' => fn (): MailMessage => (new RegistrationRejectedNotification($event, $registration(RegistrationState::Rejected)))->toMail($user),
            'cancelled' => fn (): MailMessage => (new RegistrationCancelledNotification($event, $registration(RegistrationState::Cancelled)))->toMail($user),
            default => throw new InvalidArgumentException("Unknown mail {$mail}"),
        };

        return $build();
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $registrant
     */
    private function adminMail(array $event = [], array $registrant = []): MailMessage
    {
        $user = UserModel::factory()->create(['name' => 'John', 'display_name' => 'Johnny', ...$registrant]);
        $event = $this->event($event);
        $registration = new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: $event->id,
            userId: $user->id,
            state: RegistrationState::Confirmed,
        );

        return (new AdminNewRegistrationNotification($event, $registration, $user))
            ->toMail((new AnonymousNotifiable)->route('mail', 'avisos@example.test'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes): EventModel
    {
        return $this->lastEvent = EventModel::factory()->published()->create([
            'title' => 'Jornada de rol',
            'location' => 'Sala 2',
            'start_date' => CarbonImmutable::now()->addWeek()->setTime(17, 0),
            ...$attributes,
        ]);
    }

    private function html(MailMessage $message): string
    {
        return (string) $message->render();
    }

    private function text(MailMessage $message): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $message->markdown, $message->data());
    }

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
    }
}
