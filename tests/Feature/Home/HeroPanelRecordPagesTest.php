<?php

namespace Tests\Feature\Home;

use App\Models\User;
use App\Modules\Balance\Services\AdjustUserBalanceService;
use App\Modules\Balance\Services\CreateAdminReservationFundOrderService;
use App\Modules\Balance\Services\ReleaseAdminReservationFundOrderService;
use App\Modules\Balance\Models\BalanceLedger;
use App\Modules\Position\Models\Position;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductTranslation;
use App\Modules\Settlement\Models\DailySettlement;
use App\Modules\Withdrawal\Models\WithdrawalRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeroPanelRecordPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_income_records_show_fund_debit_and_release_with_the_original_name(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['balance' => '200.00']);
        $otherUser = User::factory()->create();
        $create = app(CreateAdminReservationFundOrderService::class);
        $name = '推荐提成';
        $order = $create->handle($admin, $user->id, ['name' => $name, 'amount' => '1000.00']);
        $create->handle($admin, $otherUser->id, ['name' => '其他用户预约', 'amount' => '321.00']);
        app(ReleaseAdminReservationFundOrderService::class)->handle($admin, $user->id, $order->id);

        $this->actingAs($user)->get('/home/hero-panel/income-records?locale=en')
            ->assertOk()
            ->assertSeeInOrder([$name, '+1000.00', $name, '-1000.00'])
            ->assertDontSee('其他用户预约');
    }

    public function test_trade_records_show_full_custom_type_and_content(): void
    {
        $user = User::factory()->create();
        $type = '活动奖励-长期连续签到特别奖励';
        $content = '周末活动奖励内容说明以及额外补偿详情';

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => BalanceLedger::ADMIN_ADJUSTMENT_CREDIT,
            'amount' => '10.00',
            'before_balance' => '0.00',
            'after_balance' => '10.00',
            'admin_trade_type' => $type,
            'admin_trade_content' => $content,
            'admin_income_product_name' => '活动奖励',
            'biz_ref_type' => BalanceLedger::ADMIN_ADJUSTMENT_REFERENCE,
            'biz_ref_id' => 'long-copy-test',
            'occurred_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/home/hero-panel/trade-records')
            ->assertOk()
            ->assertSee($type)
            ->assertSee($content)
            ->assertSee('<details', false)
            ->assertSee('break-words', false);
    }

    public function test_authenticated_user_can_open_trade_and_income_record_pages(): void
    {
        $user = User::factory()->create();
        $product = Product::query()->create([
            'name' => 'Alpha Pool',
            'code' => 'ALPHA',
            'unit_price' => '1000.00',
            'is_active' => true,
            'sort' => 1,
        ]);

        $position = Position::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'principal' => '500.00',
            'status' => 'open',
            'opened_at' => now()->subDay(),
        ]);

        $withdrawalRequest = WithdrawalRequest::query()->create([
            'user_id' => $user->id,
            'asset_code' => 'USDT',
            'network' => 'TRC20',
            'destination_address' => 'T1234567890abcdef',
            'amount' => '100.00',
            'status' => 'rejected',
            'submitted_at' => now()->subHours(10),
            'reviewed_at' => now()->subHours(9),
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'purchase_debit',
            'amount' => '-500.00',
            'before_balance' => '1000.00',
            'after_balance' => '500.00',
            'biz_ref_type' => 'position',
            'biz_ref_id' => (string) $position->id,
            'occurred_at' => now()->subDay(),
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'withdrawal_debit',
            'amount' => '-100.00',
            'before_balance' => '500.00',
            'after_balance' => '400.00',
            'biz_ref_type' => 'withdrawal_request',
            'biz_ref_id' => (string) $withdrawalRequest->id,
            'occurred_at' => now()->subHours(10),
        ]);

        DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => now()->toDateString(),
            'rate' => '0.0200',
            'profit' => '10.00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'referral_commission_credit',
            'amount' => '15.10',
            'before_balance' => '400.00',
            'after_balance' => '415.10',
            'biz_ref_type' => 'referral_commission',
            'biz_ref_id' => 'settlement:99:level:1',
            'occurred_at' => now()->subHour(),
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'savings_interest_credit',
            'amount' => '3.40',
            'before_balance' => '415.10',
            'after_balance' => '418.50',
            'biz_ref_type' => 'savings_interest',
            'biz_ref_id' => now()->toDateString().':'.$user->id,
            'occurred_at' => now()->subMinutes(30),
        ]);

        $this->actingAs($user)
            ->get('/home/hero-panel/trade-records')
            ->assertOk()
            ->assertSee('data-page-cache-context="user:'.$user->id.'"', false)
            ->assertSee('交易记录')
            ->assertSee('类型')
            ->assertSee('Alpha Pool')
            ->assertSee('提款至 T1234567890abcdef')
            ->assertSee('500.00');

        $this->actingAs($user)
            ->get('/home/hero-panel/income-records')
            ->assertOk()
            ->assertSee('data-page-cache-context="user:'.$user->id.'"', false)
            ->assertSee('收入记录')
            ->assertSee('Alpha Pool')
            ->assertSee('10.00')
            ->assertSee('推荐提成')
            ->assertSee('储蓄收益')
            ->assertSee('15.10');
    }

    public function test_demo_mode_pages_render_fixed_records(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/home/hero-panel/trade-records?mode=demo')
            ->assertOk()
            ->assertSee('DEMO')
            ->assertSee('BTC Grid Alpha')
            ->assertSee('1200.00');

        $this->actingAs($user)
            ->get('/home/hero-panel/income-records?mode=demo')
            ->assertOk()
            ->assertSee('DEMO')
            ->assertSee('ETH Trend Pulse')
            ->assertSee('1.88%');
    }

    public function test_guest_cannot_open_hero_panel_record_pages(): void
    {
        $this->get('/home/hero-panel/trade-records')
            ->assertRedirect('/login');

        $this->get('/home/hero-panel/income-records')
            ->assertRedirect('/login');
    }

    public function test_invalid_per_page_is_rejected_for_trade_records_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/home/hero-panel/trade-records?per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_trade_records_page_localizes_fixed_ui_copy_for_english(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/home/hero-panel/trade-records?locale=en')
            ->assertOk()
            ->assertSee('Trade Records')
            ->assertSee('No trade records yet')
            ->assertDontSee('Back to Home');

        $admin = User::factory()->create(['is_admin' => true]);
        app(AdjustUserBalanceService::class)->handle($admin, $user->id, [
            'direction' => 'credit',
            'amount' => '1.00',
            'trade_type' => 'Example credit',
            'trade_content' => 'Example order',
            'income_product_name' => 'Example credit',
        ]);

        $this->get('/home/hero-panel/trade-records?locale=en')
            ->assertOk()
            ->assertSee('Type')
            ->assertSee('Example order')
            ->assertDontSee('No trade records yet');
    }

    public function test_income_records_page_localizes_fixed_ui_copy_for_english(): void
    {
        $user = User::factory()->create();
        $product = Product::query()->create([
            'name' => 'Alpha Pool',
            'code' => 'ALPHA',
            'unit_price' => '1000.00',
            'is_active' => true,
            'sort' => 1,
        ]);

        $position = Position::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'principal' => '500.00',
            'status' => 'open',
            'opened_at' => now()->subDay(),
        ]);

        DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => now()->toDateString(),
            'rate' => '0.0200',
            'profit' => '10.00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'referral_commission_credit',
            'amount' => '15.10',
            'before_balance' => '400.00',
            'after_balance' => '415.10',
            'biz_ref_type' => 'referral_commission',
            'biz_ref_id' => 'settlement:99:level:1',
            'occurred_at' => now()->subHour(),
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'savings_interest_credit',
            'amount' => '3.40',
            'before_balance' => '415.10',
            'after_balance' => '418.50',
            'biz_ref_type' => 'savings_interest',
            'biz_ref_id' => now()->toDateString().':'.$user->id,
            'occurred_at' => now()->subMinutes(30),
        ]);

        $this->actingAs($user)
            ->get('/home/hero-panel/income-records?locale=en')
            ->assertOk()
            ->assertSee('Income Records')
            ->assertSee('Product')
            ->assertDontSee('Back to Home')
            ->assertSee('Referral Commission')
            ->assertSee('Savings Interest');
    }

    public function test_income_records_page_uses_translated_product_title_for_current_locale(): void
    {
        $user = User::factory()->create();
        $product = Product::query()->create([
            'name' => '中文收益产品',
            'code' => 'ALPHA',
            'unit_price' => '1000.00',
            'is_active' => true,
            'sort' => 1,
        ]);

        ProductTranslation::query()->create([
            'product_id' => $product->id,
            'locale' => 'en',
            'title' => 'English Income Product',
            'description' => 'desc',
        ]);

        $position = Position::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'principal' => '500.00',
            'status' => 'open',
            'opened_at' => now()->subDay(),
        ]);

        DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => now()->toDateString(),
            'rate' => '0.0200',
            'profit' => '10.00',
        ]);

        $this->actingAs($user)
            ->get('/home/hero-panel/income-records?locale=en')
            ->assertOk()
            ->assertSee('English Income Product')
            ->assertDontSee('中文收益产品');
    }
}
