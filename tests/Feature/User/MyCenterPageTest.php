<?php

namespace Tests\Feature\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MyCenterPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_center_shows_badge_only_for_assigned_levels(): void
    {
        $this->get('/me')->assertOk()->assertDontSee('images/user-level/');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/me')->assertOk()->assertDontSee('images/user-level/');

        foreach (range(0, 5) as $level) {
            $user->update(['user_level' => $level]);
            $this->get('/me')->assertOk()
                ->assertSee('aria-label="Level '.$level.'"', false)
                ->assertSee('images/user-level/on-light-'.$level.'.webp')
                ->assertDontSee('images/user-level/on-dark-'.$level.'.webp');
        }

        $user->update(['user_level' => null]);
        $this->get('/me')->assertOk()->assertDontSee('images/user-level/');
    }

    public function test_guest_can_view_my_center_with_temp_username(): void
    {
        $response = $this->get('/me');

        $response->assertOk();
        $response->assertSee('账号信息');
        $response->assertSee('存取款方式');
        $response->assertDontSee('持仓产品');
        $response->assertSee('临时账号');
        $response->assertDontSee('设置密码并注册');
        $response->assertSee('theme-pin-modal');
        $response->assertSee('请输入并确认 6 位数字交易 PIN');
        $response->assertSee('输入 6 位 PIN');
        $response->assertSee('确认 6 位 PIN');
        $response->assertSee('设置交易 PIN');
        $response->assertSee('注册新账户');
        $response->assertSee('登录账户');
        $response->assertSee('data-switch-panel="login"', false);
        $response->assertSee('grid gap-3 grid-cols-2', false);
        $response->assertSee('const shouldAutoOpen = true;', false);
        $response->assertSee('const closeRedirectUrl =', false);
        $response->assertSee('locale=zh-CN', false);
        $response->assertDontSee('const lockOpen = true;', false);
        $response->assertDontSee('退出登录');

        $this->assertTrue(session()->has('temp_username'));
    }

    public function test_guest_can_activate_from_my_center_modal_form(): void
    {
        $this->get('/me')->assertOk();
        $tempUsername = session('temp_username');

        $response = $this->from('/me')->post('/register', [
            'password' => '123456',
            'password_confirmation' => '123456',
        ]);

        $response->assertRedirect('/me');
        $this->assertAuthenticated();

        $user = User::query()->where('username', $tempUsername)->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('123456', $user->password));
    }

    public function test_activation_from_my_center_rejects_invalid_input(): void
    {
        $this->get('/me')->assertOk();

        $this->from('/me')->post('/register', [
            'password' => '12ab56',
            'password_confirmation' => '12ab56',
        ])->assertRedirect('/me')
            ->assertSessionHasErrors(['password']);
    }

    public function test_authenticated_user_sees_formal_username_on_my_center(): void
    {
        $user = User::factory()->create([
            'username' => 'AbC123xYz987QwErT654X',
            'remark' => '这是管理员备注',
            'password' => bcrypt('password1234'),
        ]);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertSee('账号信息')
            ->assertSee('存取款方式')
            ->assertDontSee('持仓产品')
            ->assertSee('正式账号')
            ->assertSee('加密货币存款')
            ->assertSee('id="payment-method-form"', false)
            ->assertSee('action="/recharge/entry"', false)
            ->assertSee('AbC123xYz987QwErT654X')
            ->assertSee('data-copy-account-button', false)
            ->assertSee('data-copy-text="AbC123xYz987QwErT654X"', false)
            ->assertSee('data-copy-success-label="已复制"', false)
            ->assertSee('退出登录')
            ->assertDontSee('这是管理员备注')
            ->assertDontSee('前往充值')
            ->assertDontSee('设置密码并注册');
    }

    public function test_my_center_shows_admin_custom_balance_display_as_escaped_text(): void
    {
        $user = User::factory()->create([
            'balance' => '100.00',
            'custom_balance_label' => '<b>冻结金额</b>',
            'custom_balance_amount' => '25.50',
        ]);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertSee('&lt;b&gt;冻结金额&lt;/b&gt;', false)
            ->assertSee('data-custom-balance-warning', false)
            ->assertSee('scale-125', false)
            ->assertSee('data-custom-balance-row', false)
            ->assertSee('custom-balance-subgrid', false)
            ->assertSee('h-fit self-center', false)
            ->assertSee('border-t border-theme pt-0.75', false)
            ->assertSee('border-b border-theme pb-0.75', false)
            ->assertSee('gap-y-1', false)
            ->assertSee('leading-tight', false)
            ->assertSee('viewBox="0 0 24 24"', false)
            ->assertSee('fill="#facc15"', false)
            ->assertSee('$25.50');
    }

    public function test_my_center_temporarily_hides_bank_card_payment_option(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertSee('加密货币存款')
            ->assertSee('value="crypto"', false)
            ->assertDontSee('银行卡')
            ->assertDontSee('value="bank-card"', false)
            ->assertDontSee('/images/card.png', false);
    }

    public function test_authenticated_my_center_with_no_blocking_prompt_marks_private_page_cache_context(): void
    {
        $user = User::factory()->create([
            'mnemonic_lookup' => hash('sha256', 'apple book cat dog egg fish game hand ice jump'),
        ]);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertSee('data-page-cache-root', false)
            ->assertSee('data-page-cache-key="/me"', false)
            ->assertSee('data-page-cache-context="user:'.$user->id.'"', false);
    }

    public function test_guest_my_center_keeps_full_page_navigation_for_activation_modal(): void
    {
        $this->get('/me')
            ->assertOk()
            ->assertDontSee('data-page-cache-root', false)
            ->assertSee('const shouldAutoOpen = true;', false);
    }

    public function test_my_center_places_account_panel_after_profit_panel(): void
    {
        $response = $this->get('/me');

        $response->assertOk()
            ->assertSeeInOrder(['存取款方式', '账号信息']);
    }

    public function test_my_center_uses_shared_home_hero_panel_mode_storage_key(): void
    {
        $this->get('/me')
            ->assertOk()
            ->assertSee('id="home-data-panel"', false)
            ->assertSee('id="hero-available-balance" data-fit-number', false)
            ->assertSee('id="hero-total-earnings" data-fit-number', false)
            ->assertSee('id="hero-earnings-24h" data-fit-number', false)
            ->assertSee('data-mode-badge-demo=', false)
            ->assertSee('data-mode-badge-live=', false);
    }

    public function test_my_center_seeds_only_demo_payload(): void
    {
        $user = User::factory()->create([
            'balance' => '1234.56',
        ]);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertSee('id="home-hero-panel-payloads" type="application/json"', false)
            ->assertSee('"demo":{"mode":"demo"', false)
            ->assertDontSee('"live":{"mode":"live"', false)
            ->assertDontSee('"available_balance":"1234.56"', false);
    }

    public function test_my_center_renders_english_ui_copy_when_locale_is_en(): void
    {
        $this->get('/me?locale=en')
            ->assertOk()
            ->assertSee('My Center | '.config('app.name'))
            ->assertSee('Deposit & Withdrawal')
            ->assertSee('Please choose a deposit and withdrawal method.')
            ->assertSee('Crypto Deposit')
            ->assertDontSee('Bank Card')
            ->assertSee('Next')
            ->assertSee('Account Info')
            ->assertSee('Temporary Account')
            ->assertSee('Guest Not Registered')
            ->assertSee('Account Status')
            ->assertSee('Created At')
            ->assertSee('Copy Account')
            ->assertSee('Set Trading PIN')
            ->assertSee('Please enter and confirm a 6-digit trading PIN.')
            ->assertSee('Enter 6-digit PIN')
            ->assertSee('Confirm 6-digit PIN')
            ->assertSee('Create Account');
    }

    public function test_my_center_shows_mnemonic_setup_notice_when_user_has_no_mnemonic(): void
    {
        $user = User::factory()->create([
            'mnemonic_lookup' => null,
        ]);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertSee('你还没有生成助记词，请先生成并妥善保存。');
    }

    public function test_my_center_hides_mnemonic_setup_notice_when_user_has_mnemonic(): void
    {
        $user = User::factory()->create([
            'mnemonic_lookup' => hash('sha256', 'apple book cat dog egg fish game hand ice jump'),
        ]);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertDontSee('你还没有生成助记词，请先生成并妥善保存。');
    }
}
