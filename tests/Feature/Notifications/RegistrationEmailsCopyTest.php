<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Notifications;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Modules\EventRegistrations\Application\Services\RegistrationNotificationServiceInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Notifications\EventReminderNotification;
use Modules\EventRegistrations\Notifications\RegistrationCancelledNotification;
use Modules\EventRegistrations\Notifications\RegistrationConfirmedNotification;
use Modules\EventRegistrations\Notifications\RegistrationRejectedNotification;
use Modules\EventRegistrations\Notifications\UserRegisteredNotification;
use Modules\EventRegistrations\Notifications\WaitingListPromotedNotification;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The registration emails say what happened, in the site's Spanish style.
 */
final class RegistrationEmailsCopyTest extends ModuleTestCase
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
        $this->event = EventModel::factory()->published()->create(['title' => 'Jornada de rol', 'start_date' => now()->addWeek()]);
    }

    public function test_a_confirmed_registration_does_not_say_it_was_only_received(): void
    {
        $message = (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Confirmed)))->toMail($this->user);
        $text = implode(' ', $message->introLines);

        $this->assertSame('Inscripción confirmada: Jornada de rol', $message->subject);
        $this->assertStringContainsString('"Jornada de rol"', $text);
        $this->assertStringContainsString('confirmada', $text);
        $this->assertStringNotContainsString('recibida', $text);
        $this->assertSame('¡Hola, John!', $message->greeting);
        $this->assertNull($message->toArray()['salutation']);
    }

    public function test_a_waiting_list_registration_says_so_with_the_position(): void
    {
        $message = (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::WaitingList, 3)))->toMail($this->user);
        $text = implode(' ', $message->introLines);

        $this->assertSame('Lista de espera: Jornada de rol', $message->subject);
        $this->assertStringContainsString('lista de espera', $text);
        $this->assertStringContainsString('**3**', $text);
    }

    public function test_a_pending_registration_is_received_and_waits_for_confirmation(): void
    {
        $message = (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Pending)))->toMail($this->user);
        $text = implode(' ', $message->introLines);

        $this->assertSame('Inscripción recibida: Jornada de rol', $message->subject);
        $this->assertStringContainsString('pendiente de confirmación', $text);
    }

    public function test_the_promotion_subject_reads_naturally(): void
    {
        $message = (new WaitingListPromotedNotification($this->event, $this->registration(RegistrationState::Confirmed)))->toMail($this->user);

        $this->assertSame('¡Plaza disponible en Jornada de rol!', $message->subject);
        $this->assertStringContainsString('"Jornada de rol"', implode(' ', $message->introLines));
    }

    public function test_every_mail_to_participants_carries_the_event_information(): void
    {
        $this->storeInformation('Trae tu ejército pintado');

        foreach ($this->participantMails() as $name => $mail) {
            $index = $this->lineOf($this->lines($mail), 'Trae tu ejército pintado');

            $this->assertStringContainsString('Información para los inscritos', $this->lines($mail)[$index], $name);
            $this->assertLessThan(
                $this->lineOf($this->lines($mail), 'Detalles del evento:') === PHP_INT_MAX
                    ? $this->lineOf($this->lines($mail), 'cancela tu inscripción')
                    : $this->lineOf($this->lines($mail), 'Detalles del evento:'),
                $index,
                $name,
            );
        }
    }

    public function test_the_event_information_is_text_not_markdown_or_html(): void
    {
        $this->storeInformation("Ver [aquí](https://x.test/a) **ya**\n<b>sala 2</b>");

        foreach ($this->participantMails() as $name => $mail) {
            $html = (string) $mail->render();

            $this->assertStringContainsString('**ya**', $html, $name);
            $this->assertStringContainsString('&lt;b&gt;sala 2&lt;/b&gt;', $html, $name);
            $this->assertStringNotContainsString('<b>sala 2', $html, $name);
            $this->assertMatchesRegularExpression('#<a href="https://x\.test/a" rel="nofollow noopener"[ >]#', $html, $name);
        }
    }

    public function test_mails_without_information_or_not_to_participants_do_not_mention_it(): void
    {
        foreach ($this->participantMails() as $name => $mail) {
            $this->assertStringNotContainsString('Información para los inscritos', (string) $mail->render(), $name);
        }

        $this->storeInformation("  \u{00A0}\n\u{200B}  ");
        foreach ($this->participantMails() as $name => $mail) {
            $this->assertStringNotContainsString('Información para los inscritos', (string) $mail->render(), $name);
        }

        $this->storeInformation('Trae tu ejército');
        foreach ([
            new RegistrationRejectedNotification($this->event, $this->registration(RegistrationState::Rejected)),
            new RegistrationCancelledNotification($this->event, $this->registration(RegistrationState::Cancelled)),
        ] as $notification) {
            $this->assertStringNotContainsString('Trae tu ejército', (string) $notification->toMail($this->user)->render());
        }
    }

    public function test_the_information_is_read_when_the_mail_is_built_not_when_queued(): void
    {
        $this->storeInformation('Sala 2');
        Notification::fake();

        $service = app(RegistrationNotificationServiceInterface::class);
        $service->sendConfirmationEmail($this->registration(RegistrationState::Confirmed));
        $service->sendPromotionEmail($this->registration(RegistrationState::Confirmed));
        $service->sendRegistrationEmail($this->registration(RegistrationState::Confirmed));

        // Changed while the mails waited in the queue: they carry the text in force when built
        $this->storeInformation('Sala 5, primer piso');

        foreach ([RegistrationConfirmedNotification::class, WaitingListPromotedNotification::class, UserRegisteredNotification::class] as $class) {
            $text = implode("\n", $this->lines(Notification::sent($this->user, $class)->first()->toMail($this->user)));

            $this->assertStringContainsString('Sala 5, primer piso', $text, $class);
            $this->assertStringNotContainsString('Sala 2', $text, $class);
        }

        $reminder = new EventReminderNotification($this->event);
        $this->storeInformation(null);
        $this->assertStringNotContainsString('Información para los inscritos', (string) $reminder->toMail($this->user)->render());
    }

    /**
     * @return array<string, MailMessage>
     */
    private function participantMails(): array
    {
        $confirmed = $this->registration(RegistrationState::Confirmed);

        return [
            'received' => (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::Pending)))->toMail($this->user),
            'registered confirmed' => (new UserRegisteredNotification($this->event, $confirmed))->toMail($this->user),
            'waiting list' => (new UserRegisteredNotification($this->event, $this->registration(RegistrationState::WaitingList, 2)))->toMail($this->user),
            'confirmed' => (new RegistrationConfirmedNotification($this->event, $confirmed))->toMail($this->user),
            'promoted' => (new WaitingListPromotedNotification($this->event, $confirmed))->toMail($this->user),
            'reminder' => (new EventReminderNotification($this->event))->toMail($this->user),
        ];
    }

    /**
     * The mail's lines before the button as text: the information block is HTML of its own.
     *
     * @return list<string>
     */
    private function lines(MailMessage $mail): array
    {
        return array_values(array_map(
            static fn (mixed $line): string => $line instanceof Htmlable ? $line->toHtml() : (string) $line,
            $mail->introLines,
        ));
    }

    private function storeInformation(?string $text): void
    {
        EventRegistrationConfigModel::query()->updateOrCreate(
            ['event_id' => $this->event->id],
            ['registration_enabled' => true, 'confirmation_message' => $text],
        );
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function lineOf(array $lines, string $needle): int
    {
        foreach ($lines as $index => $line) {
            if (str_contains($line, $needle)) {
                return $index;
            }
        }

        return PHP_INT_MAX;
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
}
