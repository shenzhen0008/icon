<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use App\Modules\Balance\Models\AdminReservationFundOrder as Order;
use App\Modules\Balance\Models\BalanceLedger;
use App\Modules\Balance\Services\AdjustUserBalanceService;
use App\Modules\Balance\Services\CreateAdminReservationFundOrderService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class UserLedgerActionTest extends AdminPanelTestCase
{
    use RefreshDatabase;

    public function test_admin_can_release_an_existing_debit_and_view_the_ledger(): void
    {
        $user = User::factory()->create(['balance' => '50.00']);
        $action = TestAction::make('create_reservation_fund_order')->table($user);

        $table = Livewire::test(ListUsers::class)
            ->callAction($action, data: [
                'name' => '预约扣款 🌟', 'amount' => '100.50',
            ])
            ->assertHasNoErrors();

        $order = Order::query()->sole();
        $table->callAction(TestAction::make('release_reservation_fund_order')->table($user), data: [
            'order_id' => $order->id,
        ])->assertHasNoErrors();

        $this->assertDatabaseCount('admin_reservation_fund_orders', 1);
        $this->assertSame('100.50', $user->refresh()->balance);
        $this->assertDatabaseHas('admin_reservation_fund_orders', [
            'user_id' => $user->id, 'name' => '预约扣款 🌟', 'amount' => '100.50',
        ]);

        $table->mountAction(TestAction::make('view_bill')->table($user));
        $bill = $table->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('预约扣款 🌟', $bill);
        $this->assertStringContainsString('+100.50', $bill);
    }

    public function test_admin_form_rejects_invalid_amount(): void
    {
        $user = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('create_reservation_fund_order')->table($user), data: [
                'type' => Order::DEBIT, 'name' => '扣款', 'amount' => '0',
            ])
            ->assertHasErrors();

        $this->assertDatabaseCount('admin_reservation_fund_orders', 0);
        $this->assertDatabaseCount('balance_ledgers', 0);
    }

    public function test_admin_balance_adjustment_updates_balance_and_both_frontend_records(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['balance' => '100.00']);
        $this->actingAs($admin);

        view()->share('errors', new ViewErrorBag);
        $component = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->mountAction(TestAction::make('adjust_balance'))->instance();
        $modal = $component->getSchema($component->getMountedActionSchemaName())->toEmbeddedHtml();
        $this->assertStringContainsString('显示在用户端「交易记录」页面的“类型”列。', $modal);
        $this->assertStringContainsString('显示在用户端「交易记录」页面的“内容”列。', $modal);
        $this->assertStringContainsString('显示在用户端「收入记录」页面的“产品”列。', $modal);
        $this->assertStringContainsString('提交后会真实增加或扣除用户的实际余额，并生成对应账目记录。', $modal);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->callAction(TestAction::make('adjust_balance'), data: [
                'direction' => 'credit',
                'amount' => '12.35',
                'trade_type' => '活动奖励',
                'trade_content' => '周末活动奖励',
                'income_product_name' => '活动奖励',
            ])
            ->assertHasNoErrors();

        $this->assertSame('112.35', $user->fresh()->balance);
        $credit = BalanceLedger::query()->sole();
        $this->assertSame($admin->id, $credit->admin_user_id);
        $this->assertSame('112.35', $credit->after_balance);

        $this->actingAs($user)
            ->get('/home/hero-panel/trade-records?locale=en')
            ->assertOk()
            ->assertSee('活动奖励')
            ->assertSee('周末活动奖励');
        $this->actingAs($user)
            ->get('/home/hero-panel/income-records?locale=en')
            ->assertOk()
            ->assertSee('活动奖励')
            ->assertSee('12.35');

        $this->actingAs($admin);
        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->callAction(TestAction::make('adjust_balance'), data: [
                'direction' => 'debit',
                'amount' => '4.00',
                'trade_type' => '余额扣除',
                'trade_content' => '故障补偿撤回',
                'income_product_name' => '故障补偿撤回',
            ])
            ->assertHasNoErrors();

        $this->assertSame('108.35', $user->fresh()->balance);
        $this->assertDatabaseHas('balance_ledgers', [
            'user_id' => $user->id,
            'type' => BalanceLedger::ADMIN_ADJUSTMENT_DEBIT,
            'amount' => '-4.00',
            'admin_income_product_name' => '故障补偿撤回',
        ]);

        $this->actingAs($user)
            ->get('/home/hero-panel/trade-records?locale=en')
            ->assertOk()
            ->assertSee('余额扣除')
            ->assertSee('故障补偿撤回')
            ->assertSee('-4.00');
        $this->actingAs($user)
            ->get('/home/hero-panel/income-records?locale=en')
            ->assertOk()
            ->assertSee('故障补偿撤回')
            ->assertSee('-4.00');
    }

    public function test_balance_adjustment_rejects_invalid_or_overdrawn_amounts(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['balance' => '5.00']);

        foreach ([
            ['direction' => 'debit', 'amount' => '6.00'],
            ['direction' => 'credit', 'amount' => '-1'],
        ] as $invalidAdjustment) {
            try {
                app(AdjustUserBalanceService::class)->handle($admin, $user->id, $invalidAdjustment + [
                    'trade_type' => '余额调整',
                    'trade_content' => '测试记录',
                    'income_product_name' => '测试记录',
                ]);
                $this->fail('The invalid adjustment should have been rejected.');
            } catch (ValidationException) {
                $this->assertSame('5.00', $user->fresh()->balance);
                $this->assertDatabaseCount('balance_ledgers', 0);
            }
        }

    }

    public function test_non_admin_cannot_adjust_user_balance(): void
    {
        $user = User::factory()->create();

        try {
            app(AdjustUserBalanceService::class)->handle($user, $user->id, [
                'direction' => 'credit', 'amount' => '1.00', 'trade_type' => '奖励',
                'trade_content' => '活动奖励', 'income_product_name' => '活动奖励',
            ]);
            $this->fail('The non-admin should have been denied.');
        } catch (AuthorizationException) {
            $this->assertSame('0.00', $user->fresh()->balance);
            $this->assertDatabaseCount('balance_ledgers', 0);
        }
    }

    public function test_non_admin_cannot_access_the_user_table_or_create_an_order(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/users')->assertRedirect('/admin/login');

        try {
            app(CreateAdminReservationFundOrderService::class)->handle($user, $user->id, [
                'type' => Order::DEBIT, 'name' => '扣款', 'amount' => '1.00',
            ]);
            $this->fail('The non-admin should have been denied.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('admin_reservation_fund_orders', 0);
            $this->assertDatabaseCount('balance_ledgers', 0);
        }
    }
}
