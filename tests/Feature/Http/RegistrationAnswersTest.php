<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Http;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Testing\TestResponse;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Signing up keeps only what answers the event's form (event-registrations#159).
 */
final class RegistrationAnswersTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventModel $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->event = EventModel::factory()->published()->create([
            'start_date' => now()->addWeek(),
            'end_date' => now()->addWeek()->addHours(4),
        ]);
        EventRegistrationConfigModel::query()->create([
            'event_id' => $this->event->id,
            'registration_enabled' => true,
            'custom_fields' => [['name' => 'diet', 'label' => 'Alergias', 'type' => 'text', 'required' => false]],
        ]);
        $this->actingAs(UserModel::factory()->create());
    }

    public function test_answers_to_no_question_of_the_form_are_not_kept(): void
    {
        $this->signUp(['diet' => 'Sin gluten', 'phone' => '600000000'])->assertCreated();

        $this->assertSame(['diet' => 'Sin gluten'], EventRegistrationModel::query()->sole()->form_data);
    }

    public function test_an_event_that_asks_nothing_keeps_nothing(): void
    {
        EventRegistrationConfigModel::query()->findOrFail($this->event->id)->update(['custom_fields' => null]);

        $this->signUp(['phone' => '600000000'])->assertCreated();

        $this->assertSame([], EventRegistrationModel::query()->sole()->form_data);
    }

    public function test_an_oversized_set_of_answers_is_refused(): void
    {
        $this->signUp(array_fill_keys(array_map(static fn (int $i): string => "field_{$i}", range(1, 101)), 'x'))
            ->assertJsonValidationErrors(['form_data']);
        $this->signUp(['diet' => str_repeat('a', 1001)])->assertJsonValidationErrors(['form_data.diet']);

        $this->assertSame(0, EventRegistrationModel::query()->count());
    }

    /**
     * @param  array<string, string>  $answers
     * @return TestResponse<Response>
     */
    private function signUp(array $answers): TestResponse
    {
        return $this->postJson("/eventos/{$this->event->id}/inscripcion", ['form_data' => $answers]);
    }
}
