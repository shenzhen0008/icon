<?php

namespace App\Modules\User\Listeners;

use App\Models\User;
use App\Modules\User\Models\UserLoginRecord;
use Illuminate\Auth\Events\Login;

use function Illuminate\Support\defer;

class RecordUserLogin
{
    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $userId = $event->user->getKey();
        $loggedInAt = now('UTC');

        defer(static fn () => UserLoginRecord::create([
            'user_id' => $userId,
            'logged_in_at' => $loggedInAt,
        ]))->always();
    }
}
