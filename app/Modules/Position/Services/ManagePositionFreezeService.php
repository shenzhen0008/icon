<?php

namespace App\Modules\Position\Services;

use App\Models\User;
use App\Modules\Position\Models\Position;
use App\Modules\Position\Models\PositionFreezeLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManagePositionFreezeService
{
    public function freeze(User $actor, int $positionId, string $statusLabel, string $reason): Position
    {
        return $this->change($actor, $positionId, PositionFreezeLog::FREEZE, trim($statusLabel), trim($reason));
    }

    public function unfreeze(User $actor, int $positionId): Position
    {
        return $this->change($actor, $positionId, PositionFreezeLog::UNFREEZE, null, null);
    }

    private function change(User $actor, int $positionId, string $action, ?string $statusLabel, ?string $reason): Position
    {
        return DB::transaction(function () use ($actor, $positionId, $action, $statusLabel, $reason): Position {
            $position = Position::query()->lockForUpdate()->findOrFail($positionId);
            Gate::forUser($actor)->authorize($action, $position);

            $freezing = $action === PositionFreezeLog::FREEZE;

            if ($freezing) {
                Validator::make(['status_label' => $statusLabel, 'reason' => $reason], [
                    'status_label' => ['required', 'string', 'max:12'],
                    'reason' => ['required', 'string', 'max:500'],
                ])->validate();
            }

            if ($position->status !== 'open' || $freezing === ($position->frozen_at !== null)) {
                throw ValidationException::withMessages(['position' => '订单状态已变化，请刷新后重试。']);
            }

            $at = now('UTC');
            $expiresAt = $position->effectiveExpiresAt();

            if ($expiresAt === null || ($freezing && $expiresAt->lte($at))) {
                throw ValidationException::withMessages(['position' => '该订单已到期或没有有效周期。']);
            }

            if (! $freezing) {
                $elapsed = max(0, (int) $position->frozen_at->diffInMicroseconds($at, false));
                $expiresAt = $expiresAt->copy()->addMicroseconds($elapsed);
            }

            $position->forceFill([
                'frozen_at' => $freezing ? $at->format('Y-m-d H:i:s.u') : null,
                'current_expires_at' => $expiresAt->utc()->format('Y-m-d H:i:s.u'),
            ])->save();

            $position->freezeLogs()->create([
                'admin_user_id' => $actor->getKey(),
                'action' => $action,
                'status_label' => $statusLabel,
                'reason' => $reason,
                'action_at' => $at,
                'effective_expires_at' => $expiresAt,
            ]);

            return $position->refresh();
        }, 3);
    }
}
