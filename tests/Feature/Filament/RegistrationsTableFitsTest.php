<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Tests\Feature\Filament;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\View\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Filament\RelationManagers\RegistrationsRelationManager;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The registrations table fits its container, as every table of the panel (event-registrations#166):
 * the row actions in one menu, the secondary columns from the width where they fit.
 */
final class RegistrationsTableFitsTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'event-registrations';

    protected bool $autoEnableModule = true;

    private EventRegistrationModel $registration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel();
        $this->actingAsPanelAdmin();

        $this->registration = EventRegistrationModel::query()->create([
            'event_id' => EventModel::factory()->published()->create()->id,
            'user_id' => UserModel::factory()->create(['email' => 'ana@example.com'])->id,
            'state' => RegistrationState::WaitingList,
            'position' => 3,
        ]);
    }

    public function test_the_row_actions_sit_in_a_single_menu_with_the_details_first(): void
    {
        $actions = $this->list()->instance()->getTable()->getRecordActions();

        $this->assertCount(1, $actions);
        $this->assertInstanceOf(ActionGroup::class, $actions[0]);
        $this->assertSame(
            [RowDetailsAction::NAME, 'confirm', 'reject', 'move_to_waiting', 'edit', 'delete'],
            array_keys($actions[0]->getFlatActions()),
        );
    }

    public function test_each_secondary_column_shows_from_the_width_where_it_fits(): void
    {
        $columns = $this->list()->instance()->getTable()->getColumns();

        $this->assertSame([
            'user.name' => null,
            'user.email' => 'xl',
            'state' => null,
            'position' => 'md',
            'confirmed_at' => '2xl',
            'created_at' => 'md',
        ], array_map(static fn (Column $column): ?string => $column->getVisibleFrom(), $columns));

        $name = $columns['user.name'];
        $this->assertInstanceOf(TextColumn::class, $name);
        $this->assertTrue($name->canWrap());
        $this->assertSame(Alignment::Center, $columns['position']->getAlignment());
    }

    public function test_the_details_show_what_a_narrow_screen_hides(): void
    {
        $action = $this->list()->instance()->getTable()->getAction(RowDetailsAction::NAME);
        $this->assertNotNull($action);

        $content = $action->record($this->registration)->getModalContent();

        $this->assertInstanceOf(View::class, $content);
        $html = $content->render();
        $this->assertStringContainsString('ana@example.com', $html);
        $this->assertStringContainsString('Posición', $html);
    }

    /**
     * @return Testable<RegistrationsRelationManager>
     */
    private function list(): Testable
    {
        return Livewire::test(RegistrationsRelationManager::class, [
            'ownerRecord' => $this->registration->event,
            'pageClass' => EditEvent::class,
        ]);
    }
}
