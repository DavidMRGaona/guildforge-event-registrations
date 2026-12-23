<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Http;

use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Testing\TestResponse;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationConfigModel;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The server asks for what the form marks as required, and takes only the options it offers,
 * whatever the page checked (event-registrations#167).
 */
final class RequiredAnswersTest extends ModuleTestCase
{
    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private const string REQUIRED = 'Este campo es obligatorio.';

    private const string NOT_OFFERED = 'Elige una de las opciones que se ofrecen.';

    private const array VALID = ['nickname' => 'Ana', 'size' => 'M', 'photos' => '1'];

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
            'custom_fields' => [
                ['name' => 'nickname', 'label' => 'Apodo', 'type' => 'text', 'required' => true],
                ['name' => 'size', 'label' => 'Talla', 'type' => 'select', 'required' => true, 'options' => ['S', 'M ', 'L']],
                ['name' => 'photos', 'label' => 'Acepto salir en las fotos', 'type' => 'checkbox', 'required' => true],
                ['name' => 'diet', 'label' => 'Alergias', 'type' => 'text', 'required' => false],
                ['name' => 'menu', 'label' => 'Menú', 'type' => 'select', 'required' => false, 'options' => ['Carne', 'Vegetal']],
            ],
        ]);
        $this->actingAs(UserModel::factory()->create());
    }

    public function test_every_required_answer_missing_is_pointed_at(): void
    {
        $this->postJson("/eventos/{$this->event->id}/inscripcion")
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Revisa las respuestas marcadas en el formulario.',
                'errors' => [
                    'form_data.nickname' => [self::REQUIRED],
                    'form_data.size' => [self::REQUIRED],
                    'form_data.photos' => [self::REQUIRED],
                ],
            ]);

        $this->assertSame(0, EventRegistrationModel::query()->count());
    }

    /**
     * @return array<string, array{array<string, string|null>, string, string}>
     */
    public static function refusedAnswers(): array
    {
        return [
            'empty text' => [['nickname' => ''], 'nickname', self::REQUIRED],
            'only spaces' => [['nickname' => '   '], 'nickname', self::REQUIRED],
            'nothing chosen' => [['size' => null], 'size', self::REQUIRED],
            'a required box unticked' => [['photos' => ''], 'photos', self::REQUIRED],
            'a required box with anything else' => [['photos' => 'no'], 'photos', self::REQUIRED],
            'an option of a required list that is not offered' => [['size' => 'XXL'], 'size', self::NOT_OFFERED],
            'an option of an optional list that is not offered' => [['menu' => 'Pescado'], 'menu', self::NOT_OFFERED],
        ];
    }

    /**
     * @param  array<string, string|null>  $answers
     */
    #[DataProvider('refusedAnswers')]
    public function test_a_wrong_answer_is_refused_and_pointed_at(array $answers, string $field, string $message): void
    {
        $this->signUp([...self::VALID, ...$answers])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ["form_data.{$field}" => [$message]]);

        $this->assertSame(0, EventRegistrationModel::query()->count());
    }

    public function test_optional_questions_may_stay_unanswered(): void
    {
        $this->signUp([...self::VALID, 'diet' => '', 'menu' => ''])->assertCreated();
    }

    /**
     * Pasted from elsewhere, an option may end in something nobody sees. The request loses it on
     * its way here, so it must not count when comparing.
     */
    #[TestWith(["\u{200B}"], 'zero width space')]
    #[TestWith(["\u{200D}"], 'zero width joiner')]
    #[TestWith(["\u{200E}"], 'left-to-right mark')]
    #[TestWith(["\u{00AD}"], 'soft hyphen')]
    #[TestWith(["\u{FEFF}"], 'byte order mark')]
    #[TestWith(["\u{00A0}"], 'no-break space')]
    public function test_an_option_with_something_invisible_around_can_be_chosen(string $invisible): void
    {
        $option = $invisible.'Ración'.$invisible;
        EventRegistrationConfigModel::query()->findOrFail($this->event->id)->update([
            'custom_fields' => [['name' => 'menu', 'label' => 'Menú', 'type' => 'select', 'required' => true, 'options' => [$option]]],
        ]);

        $this->signUp(['menu' => $option])->assertCreated();
    }

    public function test_an_offered_option_is_kept(): void
    {
        $this->signUp([...self::VALID, 'menu' => 'Vegetal'])->assertCreated();

        $this->assertSame('Vegetal', EventRegistrationModel::query()->sole()->form_data['menu'] ?? null);
    }

    public function test_going_straight_to_the_waiting_list_asks_for_the_same(): void
    {
        $this->fillTheOnlySpot(['waiting_list_enabled' => true]);

        $this->signUp(['size' => 'XXL'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'form_data.nickname' => [self::REQUIRED],
                'form_data.size' => [self::NOT_OFFERED],
                'form_data.photos' => [self::REQUIRED],
            ]);
        $this->assertSame(1, EventRegistrationModel::query()->count());

        $this->signUp(self::VALID)
            ->assertCreated()
            ->assertJsonPath('data.state', RegistrationState::WaitingList->value);
    }

    public function test_whoever_cannot_sign_up_anyway_is_told_why_instead(): void
    {
        $this->fillTheOnlySpot(['waiting_list_enabled' => false]);

        $this->signUp([])
            ->assertUnprocessable()
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('message', __('event-registrations::messages.errors.event_full'));
    }

    public function test_an_unpublished_event_says_nothing_about_its_form(): void
    {
        $this->event->update(['is_published' => false]);

        $this->signUp([])->assertNotFound()->assertJsonMissingPath('errors');
    }

    public function test_the_page_says_the_same(): void
    {
        foreach (['es', 'en'] as $locale) {
            $page = file_get_contents(__DIR__."/../../../resources/js/locales/{$locale}.ts");
            $this->assertIsString($page);

            $this->assertStringContainsString(
                "required: '".__('event-registrations::messages.validation.answer_required', locale: $locale)."'",
                $page,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function fillTheOnlySpot(array $config): void
    {
        EventRegistrationConfigModel::query()->findOrFail($this->event->id)->update(['max_participants' => 1, ...$config]);
        EventRegistrationModel::query()->create([
            'event_id' => $this->event->id,
            'user_id' => UserModel::factory()->create()->id,
            'state' => RegistrationState::Confirmed,
            'confirmed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, string|null>  $answers
     * @return TestResponse<Response>
     */
    private function signUp(array $answers): TestResponse
    {
        return $this->postJson("/eventos/{$this->event->id}/inscripcion", ['form_data' => $answers]);
    }
}
