<?php

namespace Tests\Feature\Modules\User;

use App\Filament\Pages\Auth\AdminLogin;
use App\Models\User;
use App\Modules\User\Models\UserLoginRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class UserLoginHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_defers_writing_and_page_requests_do_not_record_again(): void
    {
        $user = User::factory()->create();
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            if ($event->request->isMethod('post') && $event->request->is('login')) {
                $this->assertDatabaseCount('user_login_records', 0);
            }
        });

        $this->post('/login', [
            'username' => $user->username, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('/me');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('user_login_records', ['user_id' => $user->id]);
        $this->get('/me')->assertOk();
        $this->get('/login')->assertRedirect();
        $this->assertDatabaseCount('user_login_records', 1);

        $user->delete();
        $this->assertDatabaseCount('user_login_records', 0);
    }

    public function test_remember_cookie_restores_login_and_records_only_once(): void
    {
        $user = User::factory()->create();
        $cookieName = Auth::guard('web')->getRecallerName();
        $login = $this->post('/login', [
            'username' => $user->username, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('/me');
        $cookie = $login->getCookie($cookieName, decrypt: false);

        session()->flush();
        Auth::forgetGuards();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())->get('/me')->assertOk();
        $this->assertTrue(Auth::guard('web')->viaRemember());
        $this->assertDatabaseCount('user_login_records', 2);

        Auth::forgetGuards();
        $this->get('/me')->assertOk();
        $this->assertDatabaseCount('user_login_records', 2);
    }

    public function test_invalidated_remember_cookie_does_not_record_and_a_new_account_does(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $cookieName = Auth::guard('web')->getRecallerName();
        $response = $this->post('/login', [
            'username' => $first->username, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('/me');
        $cookie = $response->getCookie($cookieName, decrypt: false);

        $this->post('/logout')->assertRedirect('/');
        Auth::forgetGuards();
        $this->withUnencryptedCookie($cookieName, $cookie->getValue())->get('/login')->assertOk();
        $this->assertGuest();
        $this->assertDatabaseCount('user_login_records', 1);

        $this->post('/login', ['username' => $second->username, 'password' => 'password'])
            ->assertRedirect('/me');
        $this->assertAuthenticatedAs($second);
        $this->assertSame([$first->id, $second->id], UserLoginRecord::query()->orderBy('id')->pluck('user_id')->all());
    }

    public function test_failed_credentials_do_not_record_and_valid_mnemonic_does(): void
    {
        $phrase = 'apple book cat dog egg fish game hand ice jump';
        $user = User::factory()->create(['mnemonic_lookup' => hash('sha256', $phrase)]);

        $this->post('/login', ['username' => $user->username, 'password' => 'wrong'])
            ->assertSessionHasErrors('username');
        $this->post('/login/mnemonic', ['mnemonic_phrase' => 'apple book cat'])
            ->assertSessionHasErrors('mnemonic_phrase');
        $this->assertDatabaseCount('user_login_records', 0);

        $this->post('/login/mnemonic', ['mnemonic_phrase' => $phrase])->assertRedirect('/me');
        $this->assertSame($user->id, UserLoginRecord::query()->sole()->user_id);
    }

    public function test_history_write_failure_does_not_prevent_login(): void
    {
        Exceptions::fake();
        UserLoginRecord::creating(fn () => throw new RuntimeException('History write failed'));
        $user = User::factory()->create();

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect('/me');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('user_login_records', 0);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_registering_and_automatically_logging_in_records_once(): void
    {
        $this->get('/')->assertOk();
        $username = session('temp_username');

        $this->post('/register', ['password' => '123456', 'password_confirmation' => '123456'])
            ->assertRedirect('/me');

        $user = User::query()->where('username', $username)->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertEquals($user->id, UserLoginRecord::query()->sole()->user_id);
    }

    public function test_filament_login_records_the_admin_login(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->get('/admin/login')->assertOk();

        Livewire::test(AdminLogin::class)
            ->set('data.username', $admin->username)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseCount('user_login_records', 0);

        // Livewire's test broker disables the HTTP middleware.
        app(InvokeDeferredCallbacks::class)->terminate(request(), response()->noContent());

        $this->assertEquals($admin->id, UserLoginRecord::query()->sole()->user_id);
    }
}
