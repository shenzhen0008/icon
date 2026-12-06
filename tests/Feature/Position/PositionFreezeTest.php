<?php

namespace Tests\Feature\Position;

use App\Models\User;
use App\Modules\Position\Models\Position;
use App\Modules\Position\Services\ManagePositionFreezeService;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductDailyReturn;
use App\Modules\Settlement\Services\DailySettlementService;
use App\Modules\Settlement\Services\ProcessMaturedPositionPrincipalReturnService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PositionFreezeTest extends TestCase
{
    use RefreshDatabase;

    private function position(): Position
    {
        $product = Product::query()->create([
            'name' => 'Freeze test', 'code' => 'FREEZE', 'unit_price' => 100,
            'cycle_days' => 10, 'is_active' => true,
        ]);

        return Position::query()->create([
            'user_id' => User::factory()->create()->id,
            'product_id' => $product->id,
            'principal' => 100,
            'status' => 'open',
            'opened_at' => '2026-11-01 09:00:00',
        ]);
    }

    public function test_freeze_pauses_cycle_and_preserves_the_original_batch_decision(): void
    {
        $position = $this->position();
        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(ManagePositionFreezeService::class);
        $settlement = app(DailySettlementService::class);

        foreach (['2026-11-04', '2026-11-07'] as $date) {
            ProductDailyReturn::query()->create([
                'product_id' => $position->product_id, 'return_date' => $date, 'rate' => 0.01,
            ]);
        }

        $this->travelTo(now()->parse('2026-11-04 09:00:00.123456'));
        $position = $service->freeze($admin, $position->id, '  审核中  ', '  <b>Review</b>  ');
        $this->assertSame('123456', $position->frozen_at->format('u'));
        $remaining = $position->remainingSeconds();

        $this->actingAs($position->user)->get('/me/orders')->assertOk()->assertSee('data-position-frozen', false)->assertSee('审核中')->assertDontSee('持有中');
        $this->get('/me/positions/'.$position->id)->assertOk()->assertSee('<b>Review</b>')->assertDontSee('<b>Review</b>', false);
        $this->actingAs(User::factory()->create())->get('/me/positions/'.$position->id)->assertForbidden();

        $this->travelTo(now()->parse('2026-11-04 10:00:00'));
        $settlement->settleByProductAndDate($position->product_id, '2026-11-04');
        $this->assertDatabaseCount('daily_settlements', 0);

        $this->travelTo(now()->parse('2026-11-07 09:00:00.123456'));
        $this->assertSame($remaining, $position->refresh()->remainingSeconds());
        app(ProcessMaturedPositionPrincipalReturnService::class)->handle('2026-11-11');
        $this->assertSame('open', $position->refresh()->status);
        $position = $service->unfreeze($admin, $position->id);
        $this->assertSame('2026-11-14 09:00:00', $position->current_expires_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('position_freeze_logs', 2);
        $this->actingAs($position->user)->get('/me/positions/'.$position->id)->assertOk()->assertDontSee('data-position-frozen', false);

        $this->travelTo(now()->parse('2026-11-07 10:00:00'));
        $settlement->settleByProductAndDate($position->product_id, '2026-11-04');
        $this->assertDatabaseCount('daily_settlements', 0);
        $settlement->settleByProductAndDate($position->product_id, '2026-11-07');
        $this->assertDatabaseCount('daily_settlements', 1);
    }

    public function test_unfreeze_after_the_original_expiry_preserves_the_remaining_cycle(): void
    {
        $position = $this->position();
        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(ManagePositionFreezeService::class);

        $this->travelTo(now()->parse('2026-11-04 09:00:00'));
        $position = $service->freeze($admin, $position->id, '审核中', 'Extended review');
        $this->assertSame(7 * 86400, $position->remainingSeconds());

        $this->travelTo(now()->parse('2026-11-24 09:00:00'));
        app(ProcessMaturedPositionPrincipalReturnService::class)->handle('2026-11-24');
        $this->assertSame('open', $position->refresh()->status);
        $this->assertSame(7 * 86400, $position->remainingSeconds());

        $position = $service->unfreeze($admin, $position->id);
        $this->assertNull($position->frozen_at);
        $this->assertSame('2026-12-01 09:00:00', $position->current_expires_at->toDateTimeString());
        $this->assertSame(7 * 86400, $position->remainingSeconds());
    }

    public function test_non_admin_cannot_freeze(): void
    {
        $position = $this->position();
        $this->expectException(AuthorizationException::class);
        app(ManagePositionFreezeService::class)->freeze($position->user, $position->id, '审核中', 'Review');
    }

    public function test_a_later_freeze_does_not_change_an_unprocessed_historical_batch(): void
    {
        $position = $this->position();
        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(ManagePositionFreezeService::class);
        $settlement = app(DailySettlementService::class);

        $this->travelTo(now()->parse('2026-11-04 09:00:00'));
        $service->freeze($admin, $position->id, '审核中', 'First review');
        $this->travelTo(now()->parse('2026-11-07 09:00:00'));
        $service->unfreeze($admin, $position->id);

        \Illuminate\Support\Facades\DB::table('settlement_batches')->insert([
            'settlement_date' => '2026-11-12',
            'evaluated_at' => '2026-11-12 10:00:00.000000',
        ]);
        ProductDailyReturn::query()->create([
            'product_id' => $position->product_id, 'return_date' => '2026-11-12', 'rate' => 0.01,
        ]);

        $this->travelTo(now()->parse('2026-11-13 09:00:00'));
        $service->freeze($admin, $position->id, '已冻结', 'Second review');
        $settlement->settleByProductAndDate($position->product_id, '2026-11-12');
        $this->assertDatabaseCount('daily_settlements', 1);

        $this->travelTo(now()->parse('2026-11-15 09:00:00'));
        $position = $service->unfreeze($admin, $position->id);
        $this->assertSame('2026-11-16 09:00:00', $position->current_expires_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('position_freeze_logs', [
            'position_id' => $position->id,
            'action' => 'unfreeze',
            'effective_expires_at' => '2026-11-14 09:00:00.000000',
        ]);
        $settlement->settleByProductAndDate($position->product_id, '2026-11-12');
        $this->assertDatabaseCount('daily_settlements', 1);
    }

    public function test_blank_reason_is_rejected(): void
    {
        $position = $this->position();
        $this->expectException(ValidationException::class);
        app(ManagePositionFreezeService::class)->freeze(User::factory()->create(['is_admin' => true]), $position->id, '审核中', '   ');
    }

    public function test_admin_can_edit_frozen_details_without_changing_freeze_or_expiry_and_history_is_kept(): void
    {
        $position = $this->position();
        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(ManagePositionFreezeService::class);

        $this->travelTo(now()->parse('2026-11-04 09:00:00'));
        $position = $service->freeze($admin, $position->id, '审核中', 'Old reason');
        $frozenAt = $position->frozen_at->toDateTimeString();
        $expiresAt = $position->current_expires_at->toDateTimeString();

        $service->edit($admin, $position->id, '资料复核', '<b>New reason</b>', '订单暂缓处理');

        $this->assertSame($frozenAt, $position->refresh()->frozen_at->toDateTimeString());
        $this->assertSame($expiresAt, $position->current_expires_at->toDateTimeString());
        $this->assertSame('open', $position->status);
        $this->assertDatabaseCount('position_freeze_logs', 2);
        $this->assertDatabaseHas('position_freeze_logs', ['position_id' => $position->id, 'action' => 'freeze', 'reason' => 'Old reason']);
        $this->assertDatabaseHas('position_freeze_logs', ['position_id' => $position->id, 'action' => 'edit', 'status_label' => '资料复核', 'detail_status_label' => '订单暂缓处理', 'reason' => '<b>New reason</b>']);

        $position->product()->update(['rate_min_percent' => 1, 'rate_max_percent' => 2]);
        app(DailySettlementService::class)->settleByProductAndDate($position->product_id, now()->toDateString());
        $this->assertDatabaseCount('daily_settlements', 0);
    }

    public function test_only_admin_can_edit_frozen_details(): void
    {
        $position = $this->position();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(now()->parse('2026-11-04 09:00:00'));
        app(ManagePositionFreezeService::class)->freeze($admin, $position->id, '审核中', 'Review');

        $this->expectException(AuthorizationException::class);
        app(ManagePositionFreezeService::class)->edit($position->user, $position->id, '审核中', 'Review', '自定义状态');
    }

    public function test_custom_detail_status_label_is_limited_to_50_characters(): void
    {
        $position = $this->position();
        $admin = User::factory()->create(['is_admin' => true]);
        $service = app(ManagePositionFreezeService::class);
        $this->travelTo(now()->parse('2026-11-04 09:00:00'));
        $service->freeze($admin, $position->id, '审核中', 'Review');

        $this->expectException(ValidationException::class);
        $service->edit($admin, $position->id, '审核中', 'Review', str_repeat('长', 51));
    }
}
