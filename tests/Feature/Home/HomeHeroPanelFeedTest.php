<?php

namespace Tests\Feature\Home;

use App\Models\User;
use App\Modules\Balance\Models\BalanceLedger;
use App\Modules\Position\Models\Position;
use App\Modules\Product\Models\Product;
use App\Modules\Settlement\Models\DailySettlement;
use App\Modules\Withdrawal\Models\WithdrawalRequest;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeHeroPanelFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_mode_returns_user_balance_profit_and_records(): void
    {
        Carbon::setTestNow('2026-04-16 12:00:00');

        $user = User::factory()->create([
            'balance' => '1200.50',
        ]);

        \DB::table('savings_yield_settings')->updateOrInsert([
            'id' => 1,
        ], [
            'daily_rate' => '0.0123',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::query()->create([
            'name' => 'Mobile AMM',
            'code' => 'MOB-AMM',
            'unit_price' => '1000.00',
            'is_active' => true,
            'sort' => 1,
        ]);

        $position = Position::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'principal' => '500.00',
            'status' => 'open',
            'opened_at' => '2026-04-15 10:00:00',
        ]);

        $withdrawalRequest = WithdrawalRequest::query()->create([
            'user_id' => $user->id,
            'asset_code' => 'USDT',
            'network' => 'TRC20',
            'destination_address' => 'T1234567890abcdef',
            'amount' => '100.00',
            'status' => 'rejected',
            'submitted_at' => '2026-04-16 11:00:00',
            'reviewed_at' => '2026-04-16 11:30:00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'purchase_debit',
            'amount' => '-500.00',
            'before_balance' => '1700.50',
            'after_balance' => '1200.50',
            'biz_ref_type' => 'position',
            'biz_ref_id' => (string) $position->id,
            'occurred_at' => '2026-04-15 10:00:00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'withdrawal_debit',
            'amount' => '-100.00',
            'before_balance' => '1200.50',
            'after_balance' => '1100.50',
            'biz_ref_type' => 'withdrawal_request',
            'biz_ref_id' => (string) $withdrawalRequest->id,
            'occurred_at' => '2026-04-16 11:00:00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'withdrawal_refund',
            'amount' => '100.00',
            'before_balance' => '1100.50',
            'after_balance' => '1200.50',
            'biz_ref_type' => 'withdrawal_request',
            'biz_ref_id' => (string) $withdrawalRequest->id,
            'occurred_at' => '2026-04-16 11:30:00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'referral_commission_credit',
            'amount' => '15.10',
            'before_balance' => '1200.50',
            'after_balance' => '1215.60',
            'biz_ref_type' => 'referral_commission',
            'biz_ref_id' => 'settlement:23:level:1',
            'occurred_at' => '2026-04-16 11:50:00',
        ]);

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'savings_interest_credit',
            'amount' => '3.40',
            'before_balance' => '1215.60',
            'after_balance' => '1219.00',
            'biz_ref_type' => 'savings_interest',
            'biz_ref_id' => '2026-04-16:'.$user->id,
            'occurred_at' => '2026-04-16 11:55:00',
        ]);

        $settlementWithin24h = DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => '2026-04-16',
            'rate' => '0.0200',
            'profit' => '30.00',
        ]);

        $settlementOutOf24h = DailySettlement::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'position_id' => $position->id,
            'settlement_date' => '2026-04-15',
            'rate' => '0.0200',
            'profit' => '70.00',
        ]);

        $settlementWithin24h->forceFill([
            'created_at' => '2026-04-16 10:00:00',
            'updated_at' => '2026-04-16 10:00:00',
        ])->saveQuietly();

        $settlementOutOf24h->forceFill([
            'created_at' => '2026-04-15 05:00:00',
            'updated_at' => '2026-04-15 05:00:00',
        ])->saveQuietly();

        $this->actingAs($user)
            ->getJson('/home-hero-panel?mode=live')
            ->assertOk()
            ->assertJson([
                'mode' => 'live',
                'badge' => '#live',
                'available_balance' => '1200.50',
                'total_earnings' => '103.40',
                'earnings_24h' => '33.40',
            ])
            ->assertJsonPath('trade_records.0.event_type', 'withdrawal_refund')
            ->assertJsonPath('trade_records.1.event_type', 'withdrawal_debit')
            ->assertJsonPath('trade_records.2.title', 'Mobile AMM')
            ->assertJsonPath('income_records.0.product_name', '储蓄收益')
            ->assertJsonPath('income_records.0.profit', '3.40')
            ->assertJsonPath('income_records.0.rate_percent', '1.23%')
            ->assertJsonPath('income_records.1.product_name', '推荐提成')
            ->assertJsonPath('income_records.1.profit', '15.10');

        DB::enableQueryLog();
        try {
            $this->getJson('/home-hero-panel?mode=live&view=summary')
                ->assertOk()
                ->assertExactJson([
                    'mode' => 'live',
                    'badge' => '#live',
                    'available_balance' => '1200.50',
                    'total_earnings' => '103.40',
                    'earnings_24h' => '33.40',
                ]);

            $sql = implode("\n", array_column(DB::getQueryLog(), 'query'));
            $this->assertStringNotContainsString('savings_yield_settings', $sql);
            $this->assertStringNotContainsString('order by `occurred_at`', $sql);
        } finally {
            DB::disableQueryLog();
            Carbon::setTestNow();
        }
    }

    public function test_guest_live_mode_returns_zeroed_payload(): void
    {
        $this->getJson('/home-hero-panel?mode=live')
            ->assertOk()
            ->assertJson([
                'mode' => 'live',
                'badge' => '#live',
                'available_balance' => '0.00',
                'total_earnings' => '0.00',
                'earnings_24h' => '0.00',
                'trade_records' => [],
                'income_records' => [],
            ]);
    }

    public function test_guest_live_summary_only_returns_zeroed_amounts_and_mode_metadata(): void
    {
        $this->getJson('/home-hero-panel?mode=live&view=summary')
            ->assertOk()
            ->assertExactJson([
                'mode' => 'live',
                'badge' => '#live',
                'available_balance' => '0.00',
                'total_earnings' => '0.00',
                'earnings_24h' => '0.00',
            ]);
    }

    public function test_live_summary_still_enforces_client_environment_policy(): void
    {
        config()->set('client_env.middleware.enabled', true);
        config()->set('client_env.decision.enabled', true);
        config()->set('client_env.decision.mode', 'enforce');

        $this->withHeader('User-Agent', 'Mozilla/5.0')
            ->getJson('/home-hero-panel?mode=live&view=summary')
            ->assertForbidden();
    }

    public function test_invalid_view_is_rejected(): void
    {
        $this->getJson('/home-hero-panel?mode=live&view=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['view']);
    }

    public function test_invalid_mode_is_rejected(): void
    {
        $this->getJson('/home-hero-panel?mode=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mode']);
    }

    public function test_home_page_persists_selected_hero_panel_mode_in_local_storage(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('id="home-data-panel"', false)
            ->assertSee('data-mode-badge-demo=', false)
            ->assertSee('data-mode-badge-live=', false)
            ->assertSee('data-locale=', false);
    }

    public function test_home_page_seeds_only_demo_payload(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('id="home-hero-panel-payloads" type="application/json"', false)
            ->assertSee('"demo":{"mode":"demo"', false)
            ->assertDontSee('"live":{"mode":"live"', false);
    }
}
