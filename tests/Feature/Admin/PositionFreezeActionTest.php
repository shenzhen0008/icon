<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Positions\Pages\ListPositions;
use App\Models\User;
use App\Modules\Position\Models\Position;
use App\Modules\Product\Models\Product;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

class PositionFreezeActionTest extends AdminPanelTestCase
{
    use RefreshDatabase;

    public function test_admin_freezes_and_unfreezes_from_the_order_list(): void
    {
        $product = Product::query()->create([
            'name' => 'Admin freeze', 'code' => 'ADMIN-FREEZE', 'unit_price' => 100, 'cycle_days' => 10,
        ]);
        $position = Position::query()->create([
            'user_id' => User::factory()->create()->id,
            'product_id' => $product->id,
            'principal' => 100,
            'status' => 'open',
            'opened_at' => now()->subDay(),
        ]);

        $this->get('/admin/positions')->assertOk();
        $table = Livewire::test(ListPositions::class)
            ->callAction(TestAction::make('freeze')->table($position), data: ['status_label' => '审核中', 'reason' => 'Review'])
            ->assertHasNoErrors();
        $this->assertNotNull($position->refresh()->frozen_at);
        $table->callAction(TestAction::make('unfreeze')->table($position))->assertHasNoErrors();
        $this->assertNull($position->refresh()->frozen_at);
    }
}
