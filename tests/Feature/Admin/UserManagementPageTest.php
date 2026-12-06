<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use App\Modules\Balance\Models\BalanceLedger;
use App\Modules\Position\Models\Position;
use App\Modules\Product\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

class UserManagementPageTest extends AdminPanelTestCase
{
    use RefreshDatabase;

    public function test_admin_can_assign_change_and_clear_user_level(): void
    {
        $user = User::factory()->create();
        $form = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()]);

        foreach ([0, 5, null] as $level) {
            $form->fillForm(['user_level' => $level])->call('save')->assertHasNoFormErrors();
            $this->assertSame($level, $user->fresh()->user_level);
        }

        $form->fillForm(['user_level' => 6])->call('save')->assertHasFormErrors(['user_level']);
        $this->assertNull($user->fresh()->user_level);
    }

    public function test_admin_can_set_custom_balance_display_from_balance_field_action(): void
    {
        $user = User::factory()->create(['balance' => '100.00']);

        $form = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->assertFormComponentActionExists('custom_balance_actions', 'set_custom_balance_display')
            ->assertFormComponentActionExists('custom_balance_actions', 'clear_custom_balance_display')
            ->callFormComponentAction('custom_balance_actions', 'set_custom_balance_display', data: [
                'custom_balance_label' => '<b>冻结金额</b>',
                'custom_balance_amount' => '25.50',
            ])
            ->assertHasNoFormComponentActionErrors();

        $this->assertSame('100.00', $user->fresh()->balance);
        $this->assertSame('<b>冻结金额</b>', $user->fresh()->custom_balance_label);
        $this->assertSame('25.50', $user->fresh()->custom_balance_amount);
        $this->assertDatabaseCount('balance_ledgers', 0);

        $form->callFormComponentAction('custom_balance_actions', 'clear_custom_balance_display')
            ->assertHasNoFormComponentActionErrors();

        $this->assertSame('100.00', $user->fresh()->balance);
        $this->assertNull($user->fresh()->custom_balance_label);
        $this->assertNull($user->fresh()->custom_balance_amount);
        $this->assertDatabaseCount('balance_ledgers', 0);
    }

    public function test_non_admin_cannot_access_user_level_editor(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/admin/users/'.$user->id.'/edit')->assertRedirect();
        $this->assertNull($user->fresh()->user_level);
    }

    public function test_existing_username_cannot_be_changed_by_admin_form(): void
    {
        $user = User::factory()->create(['username' => 'StableCustomer123']);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->assertFormFieldIsDisabled('username')
            ->fillForm(['username' => 'ChangedCustomer123', 'remark' => 'Updated remark'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('StableCustomer123', $user->fresh()->username);
        $this->assertSame('Updated remark', $user->fresh()->remark);
    }

    public function test_new_user_username_remains_editable_and_can_be_created(): void
    {
        Livewire::test(CreateUser::class)
            ->assertFormFieldIsEnabled('username')
            ->fillForm(['username' => 'NewCustomer123', 'balance' => 0, 'password' => 'password123'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', ['username' => 'NewCustomer123']);
    }

    public function test_guest_can_access_user_management_pages_in_local_environment(): void
    {
        $user = User::factory()->create();

        $this->get('/admin')
            ->assertOk()
            ->assertSee('产品管理')
            ->assertSee('用户管理')
            ->assertSee('客服工作台')
            ->assertSee('/stream-chat-agent', false);
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/users')
            ->assertOk()
            ->assertSee('限购覆盖');
        $this->get('/admin/users/create')
            ->assertOk()
            ->assertSee('备注')
            ->assertDontSee('设置自定义展示金额')
            ->assertDontSee('昵称')
            ->assertDontSee('邮箱')
            ->assertDontSee('邮箱验证时间');
        $this->get('/admin/users/'.$user->id.'/edit')
            ->assertOk()
            ->assertSee('备注')
            ->assertSee('余额(USDT)')
            ->assertSee('设置自定义展示金额')
            ->assertDontSee('昵称')
            ->assertDontSee('邮箱')
            ->assertDontSee('邮箱验证时间');
    }

    public function test_deleting_user_cascades_related_records(): void
    {
        $user = User::factory()->create([
            'balance' => 5000,
        ]);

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

        BalanceLedger::query()->create([
            'user_id' => $user->id,
            'type' => 'purchase_debit',
            'amount' => -1000,
            'before_balance' => 5000,
            'after_balance' => 4000,
            'biz_ref_type' => 'position',
            'biz_ref_id' => (string) $position->id,
            'occurred_at' => now(),
        ]);

        $user->delete();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('positions', ['id' => $position->id]);
        $this->assertDatabaseCount('balance_ledgers', 0);
    }

    public function test_user_remark_can_be_persisted_via_mass_assignment(): void
    {
        $user = User::factory()->create([
            'remark' => null,
        ]);

        $user->update([
            'remark' => '需要人工跟进',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'remark' => '需要人工跟进',
        ]);
    }
}
