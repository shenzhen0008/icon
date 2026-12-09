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
        $component = Livewire::test(ListPositions::class)
            ->mountAction(TestAction::make('freeze')->table($position))->instance();
        $modal = $component->getSchema($component->getMountedActionSchemaName())->toEmbeddedHtml();
        $this->assertStringContainsString('显示在用户端「我的订单」列表中该订单的冻结状态标记。', $modal);
        $this->assertStringContainsString('显示在用户端订单详情页的「订单状态」位置；填写后会覆盖原状态文案。', $modal);
        $this->assertStringContainsString('显示在用户端订单详情页冻结提示中的详细说明。', $modal);
        $this->assertStringContainsString('订单冻结期间不会产生收益。', $modal);

        $table = Livewire::test(ListPositions::class)
            ->callAction(TestAction::make('freeze')->table($position), data: ['status_label' => '审核中', 'detail_status_label' => '订单暂缓处理', 'reason' => 'Review'])
            ->assertHasNoErrors();
        $this->assertNotNull($position->refresh()->frozen_at);
        $component = Livewire::test(ListPositions::class)
            ->mountAction(TestAction::make('editFreeze')->table($position))->instance();
        $modal = $component->getSchema($component->getMountedActionSchemaName())->toEmbeddedHtml();
        $this->assertStringContainsString('显示在用户端「我的订单」列表中该订单的冻结状态标记。', $modal);
        $this->assertStringContainsString('显示在用户端订单详情页的「订单状态」位置；填写后会覆盖原状态文案。', $modal);
        $this->assertStringContainsString('显示在用户端订单详情页冻结提示中的详细说明。', $modal);
        $this->assertStringContainsString('订单冻结期间不会产生收益。', $modal);
        Livewire::test(ListPositions::class)
            ->callAction(TestAction::make('editFreeze')->table($position), data: ['status_label' => '资料复核', 'detail_status_label' => '系统维护中', 'reason' => 'Updated reason'])
            ->assertHasNoErrors();
        $this->assertDatabaseHas('position_freeze_logs', ['position_id' => $position->id, 'action' => 'edit', 'status_label' => '资料复核', 'reason' => 'Updated reason']);
        $this->assertDatabaseHas('position_freeze_logs', ['position_id' => $position->id, 'action' => 'edit', 'detail_status_label' => '系统维护中']);
        $table->callAction(TestAction::make('unfreeze')->table($position))->assertHasNoErrors();
        $this->assertNull($position->refresh()->frozen_at);
    }
}
