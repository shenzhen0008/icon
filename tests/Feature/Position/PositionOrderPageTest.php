<?php

namespace Tests\Feature\Position;

use App\Models\User;
use App\Modules\Position\Models\Position;
use App\Modules\Position\Services\ManagePositionFreezeService;
use App\Modules\Product\Models\Product;
use App\Modules\Settlement\Models\DailySettlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PositionOrderPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_own_position_order_page_with_daily_profit_list(): void
    {
        $user = User::factory()->create();
        $product = Product::query()->create([
            'name' => 'Mobile AMM',
            'code' => 'MAMM',
            'unit_price' => 1000,
            'is_active' => true,
        ]);

        $position = Position::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'principal' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => '2026-04-05',
            'rate' => 0.0183,
            'profit' => 18.3,
        ]);

        DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => '2026-04-06',
            'rate' => 0.02,
            'profit' => 20,
        ]);

        $response = $this->actingAs($user)->get('/me/positions/'.$position->id);

        $response->assertOk();
        $response->assertSee('订单详情');
        $response->assertSee('Mobile AMM');
        $response->assertSee('每日收益');
        $response->assertSeeInOrder(['2026-04-06', '2026-04-05']);
        $response->assertSee('2.00%');
        $response->assertSee('1.83%');
        $response->assertSee('20.00');
        $response->assertSee('18.30');
        $response->assertDontSee('申请赎回');
        $response->assertDontSee('mt-2.5 mx-auto flex h-[clamp(1.9rem,7vw,2.2rem)] w-[clamp(7rem,42vw,9rem)] items-center justify-center rounded-2xl bg-[rgb(var(--theme-primary))]', false);
        $response->assertDontSee('产品赎回后产品价值将会回到账户余额不会得到收益');
    }

    public function test_user_cannot_view_others_position_order_page(): void
    {
        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();
        $product = Product::query()->create([
            'name' => 'Mobile AMM',
            'code' => 'MAMM',
            'unit_price' => 1000,
            'is_active' => true,
        ]);

        $position = Position::query()->create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'principal' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $this->actingAs($anotherUser)
            ->get('/me/positions/'.$position->id)
            ->assertForbidden();
    }

    public function test_frozen_order_detail_shows_latest_freeze_text_as_escaped_plain_text(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::query()->create(['name' => 'Frozen product', 'code' => 'FROZEN', 'unit_price' => 100, 'cycle_days' => 10]);
        $position = Position::query()->create([
            'user_id' => $user->id, 'product_id' => $product->id, 'principal' => 100,
            'status' => 'open', 'opened_at' => now(),
        ]);

        $service = app(ManagePositionFreezeService::class);
        $service->freeze($admin, $position->id, '审核中', 'Old reason', '冻结处理中');
        $service->edit($admin, $position->id, '资料复核', '<b>Plain text only</b>', '自定义展示状态');

        $this->actingAs($user)->get('/me/positions/'.$position->id)
            ->assertOk()
            ->assertSee('自定义展示状态')
            ->assertDontSee(__('pages/positions.status.open'))
            ->assertSee('&lt;b&gt;Plain text only&lt;/b&gt;', false)
            ->assertDontSee('Old reason');

        $this->actingAs($user)->get('/me/orders')->assertOk()->assertSee('资料复核');

        $service->edit($admin, $position->id, '资料复核', '<b>Plain text only</b>');
        $this->actingAs($user)->get('/me/positions/'.$position->id)
            ->assertOk()
            ->assertSee(__('pages/positions.status.open'))
            ->assertDontSee('自定义展示状态');

        $service->unfreeze($admin, $position->id);
        $this->actingAs($user)->get('/me/positions/'.$position->id)
            ->assertOk()
            ->assertSee(__('pages/positions.status.open'))
            ->assertDontSee('自定义展示状态');
    }

    public function test_position_order_page_returns_404_for_invalid_position_id(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/me/positions/999999')
            ->assertNotFound();
    }
}
