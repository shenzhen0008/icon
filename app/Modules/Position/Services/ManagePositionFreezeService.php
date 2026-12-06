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
    public function freeze(User $actor, int $positionId, string $statusLabel, string $reason, ?string $detailStatusLabel = null): Position
    {
        return $this->change($actor, $positionId, PositionFreezeLog::FREEZE, trim($statusLabel), trim($reason), $detailStatusLabel === null ? null : trim($detailStatusLabel));
    }

    public function unfreeze(User $actor, int $positionId): Position
    {
        return $this->change($actor, $positionId, PositionFreezeLog::UNFREEZE, null, null);
    }

    public function edit(User $actor, int $positionId, string $statusLabel, string $reason, ?string $detailStatusLabel = null): Position
    {
        return DB::transaction(function () use ($actor, $positionId, $statusLabel, $reason, $detailStatusLabel): Position {
            $position = Position::query()->lockForUpdate()->findOrFail($positionId);
            Gate::forUser($actor)->authorize('freeze', $position);

            $data = Validator::make(['status_label' => $statusLabel, 'reason' => $reason, 'detail_status_label' => $detailStatusLabel], [
                'status_label' => ['required', 'string', 'max:12'],
                'reason' => ['required', 'string', 'max:500'],
                'detail_status_label' => ['nullable', 'string', 'max:50'],
            ])->validate();

            if ($position->status !== 'open' || $position->frozen_at === null) {
                throw ValidationException::withMessages(['position' => '订单当前未冻结，请刷新后重试。']);
            }

            $at = now('UTC');
            $freeze = $position->freezeLogs()
                ->where('action', PositionFreezeLog::FREEZE)
                ->where('action_at', $position->frozen_at->format('Y-m-d H:i:s.u'))
                ->latest('id')
                ->firstOrFail();

            $position->freezeLogs()->create([
                'admin_user_id' => $actor->getKey(),
                'action' => PositionFreezeLog::EDIT,
                'status_label' => trim($statusLabel),
                'detail_status_label' => isset($data['detail_status_label']) ? trim($data['detail_status_label']) : null,
                'reason' => trim($reason),
                'action_at' => $at,
                'effective_expires_at' => $freeze->effective_expires_at,
            ]);

            return $position->refresh();
        }, 3);
    }

    private function change(User $actor, int $positionId, string $action, ?string $statusLabel, ?string $reason, ?string $detailStatusLabel = null): Position
    {
        return DB::transaction(function () use ($actor, $positionId, $action, $statusLabel, $reason, $detailStatusLabel): Position {
            $position = Position::query()->lockForUpdate()->findOrFail($positionId);
            Gate::forUser($actor)->authorize($action, $position);

            $freezing = $action === PositionFreezeLog::FREEZE;

            if ($freezing) {
                Validator::make(['status_label' => $statusLabel, 'reason' => $reason, 'detail_status_label' => $detailStatusLabel], [
                    'status_label' => ['required', 'string', 'max:12'],
                    'reason' => ['required', 'string', 'max:500'],
                    'detail_status_label' => ['nullable', 'string', 'max:50'],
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
                'detail_status_label' => $detailStatusLabel,
                'reason' => $reason,
                'action_at' => $at,
                'effective_expires_at' => $expiresAt,
            ]);

            return $position->refresh();
        }, 3);
    }
}
