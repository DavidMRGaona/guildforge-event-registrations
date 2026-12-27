<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\Legal\Enums\PolicyListSlot;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Notifications\AdminNewRegistrationNotification;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of the registrations for events (event-registrations#190), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    protected ?string $moduleName = 'event-registrations';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('event-registrations', $policy->ownTextModules);
        $this->assertNotContains('event-registrations', $policy->reserveModules);
        $this->assertNotContains('event-registrations', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Correo de avisos de quien organiza</h3>', 'Quien recibe por correo los avisos de las inscripciones de un evento, que ve su nombre público, si lo tiene, su correo y el estado de su inscripción. Quienes gestionan las inscripciones de la asociación ven el nombre de su cuenta.'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * Nobody signs up for an event without an account, and the policy no longer says so
     */
    public function test_signing_up_needs_an_account_as_the_policy_says(): void
    {
        $slots = array_map(static fn ($item): PolicyListSlot => $item->slot, $this->policyPieces()->listItems);
        $this->assertNotContains(PolicyListSlot::GuestOrigins, $slots);
        $this->assertStringNotContainsString('sin cuenta', $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble()->html);

        $writes = array_filter(
            Routes::getRoutes()->getRoutes(),
            static fn (Route $route): bool => str_starts_with($route->uri(), 'eventos/{eventId}/inscripcion') && ! in_array('GET', $route->methods(), true),
        );
        $this->assertNotSame([], $writes);
        foreach ($writes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
        }
    }

    /**
     * «que ve su nombre público, si lo tiene, su correo y el estado de su inscripción», and nothing else of what they wrote
     */
    public function test_the_address_of_the_event_gets_only_what_the_policy_says(): void
    {
        $event = EventModel::factory()->published()->create();
        $user = UserModel::factory()->create(['name' => 'Ana Cuenta', 'display_name' => 'Ana Roca', 'email' => 'ana@example.org']);
        $registration = new EventRegistration(
            id: EventRegistrationId::generate(),
            eventId: $event->id,
            userId: $user->id,
            state: RegistrationState::Confirmed,
            formData: ['phone' => '600123456'],
            notes: 'Llevo muletas',
            adminNotes: 'Debe una cuota',
        );

        $mail = strip_tags((string) (new AdminNewRegistrationNotification($event, $registration, $user))->toMail(new AnonymousNotifiable)->render());

        foreach (['Ana Roca', 'ana@example.org', RegistrationState::Confirmed->label()] as $seen) {
            $this->assertStringContainsString($seen, $mail);
        }
        foreach (['Ana Cuenta', '600123456', 'muletas', 'cuota'] as $kept) {
            $this->assertStringNotContainsString($kept, $mail);
        }
    }
}
