<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Notifications;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Notifications\AdminNewRegistrationNotification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The notice to the address typed in «Email de notificación» (event-registrations#140). The address
 * may belong to anybody, often an organiser without panel access, so the email never links to the
 * panel and names the registrant as the site does.
 */
final class AdminNewRegistrationNotificationTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    public function test_the_email_has_no_button_or_link_to_the_panel(): void
    {
        $registrant = UserModel::factory()->create();
        $mail = $this->mailFor($registrant);

        $this->assertNull($mail->actionText);
        $this->assertNull($mail->actionUrl);
        $this->assertStringNotContainsString('/admin', (string) $mail->render());
    }

    public function test_the_registrant_is_named_by_their_public_name(): void
    {
        $registrant = UserModel::factory()->create(['name' => 'Account Name', 'display_name' => 'Public Name']);
        $notification = $this->notificationFor($registrant);

        $body = implode("\n", $notification->toMail($this->mailbox())->introLines);

        $this->assertStringContainsString('Public Name', $body);
        $this->assertStringNotContainsString('Account Name', $body);
        $this->assertSame('Public Name', $notification->toArray($this->mailbox())['user_name']);
    }

    #[TestWith([null])]
    #[TestWith(['   '])]
    #[TestWith(["\u{A0}"])]
    #[TestWith(["\t\u{A0}\u{3000} "])]
    public function test_without_a_public_name_the_account_name_is_not_said(?string $none): void
    {
        $registrant = UserModel::factory()->create(['name' => 'Account Name', 'display_name' => $none]);

        $body = implode("\n", $this->mailFor($registrant)->introLines);

        $this->assertStringContainsString(__('event-registrations::messages.no_public_name'), $body);
        $this->assertStringNotContainsString('Account Name', $body);
    }

    private function mailFor(UserModel $registrant): MailMessage
    {
        return $this->notificationFor($registrant)->toMail($this->mailbox());
    }

    private function notificationFor(UserModel $registrant): AdminNewRegistrationNotification
    {
        $event = EventModel::factory()->create();

        return new AdminNewRegistrationNotification(
            $event,
            new EventRegistration(
                id: EventRegistrationId::generate(),
                eventId: $event->id,
                userId: $registrant->id,
                state: RegistrationState::Confirmed,
            ),
            $registrant,
        );
    }

    private function mailbox(): AnonymousNotifiable
    {
        return (new AnonymousNotifiable)->route('mail', 'organisers@example.test');
    }
}
