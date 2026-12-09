<?php

namespace Tests\Feature\Modules\User;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Modules\User\Models\UserLoginRecord;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUserLoginHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_page_through_only_the_selected_users_history(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach (range(1, 16) as $day) {
            UserLoginRecord::create(['user_id' => $user->id, 'logged_in_at' => sprintf('2026-01-%02d 00:00:00', $day)]);
        }

        UserLoginRecord::create(['user_id' => $other->id, 'logged_in_at' => '2026-01-31 00:00:00']);

        $table = Livewire::test(ListUsers::class)
            ->mountAction(TestAction::make('view_login_history')->table($user));
        $modal = fn () => $table->instance()->getMountedAction()->getModalContent()->render();

        $this->assertStringContainsString('2026-01-16 08:00:00', $modal());
        $this->assertStringNotContainsString('2026-01-31 08:00:00', $modal());
        $this->assertStringNotContainsString('2026-01-01 08:00:00', $modal());

        $table->call('nextPage', 'loginHistoryPage')->assertSet('paginators.loginHistoryPage', 2);
        $this->assertStringContainsString('2026-01-01 08:00:00', $modal());

        $table->unmountAction()
            ->mountAction(TestAction::make('view_login_history')->table($other))
            ->assertSet('paginators.loginHistoryPage', 1);
        $this->assertStringContainsString('2026-01-31 08:00:00', $modal());

        $table->unmountAction()
            ->mountAction(TestAction::make('view_login_history')->table(User::factory()->create()));
        $this->assertStringContainsString('暂无登录记录', $modal());
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(UserResource::getUrl('index', panel: 'admin'))
            ->assertRedirect('/admin/login');
    }
}
