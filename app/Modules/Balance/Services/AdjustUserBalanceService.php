<?php

namespace App\Modules\Balance\Services;

use App\Models\User;
use App\Modules\Balance\Models\BalanceLedger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdjustUserBalanceService
{
    public const AMOUNT_RULE = 'regex:/\\A[0-9]{1,14}(?:\\.[0-9]{1,2})?\\z/';

    public function handle(User $actor, int $userId, array $input): BalanceLedger
    {
        Gate::forUser($actor)->authorize('access-admin');

        $data = Validator::make($input, [
            'direction' => ['required', Rule::in(['credit', 'debit'])],
            'amount' => ['bail', 'required', self::AMOUNT_RULE, 'numeric', 'min:0.01'],
            'trade_type' => ['required', 'string', 'max:64'],
            'trade_content' => ['required', 'string', 'max:255'],
            'income_product_name' => ['required', 'string', 'max:255'],
        ])->validate();

        $amount = BigDecimal::of((string) $data['amount'])->toScale(2);

        return DB::transaction(function () use ($actor, $userId, $data, $amount): BalanceLedger {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $before = BigDecimal::of($user->balance);
            $credit = $data['direction'] === 'credit';
            $after = $credit ? $before->plus($amount) : $before->minus($amount);

            if (! $credit && $after->isLessThan('0')) {
                throw ValidationException::withMessages(['amount' => '扣除金额不能超过用户当前余额。']);
            }

            if ($after->isGreaterThan(BalanceLedger::MAX_BALANCE)) {
                throw ValidationException::withMessages(['amount' => '调整后的余额超过允许上限。']);
            }

            $user->update(['balance' => (string) $after]);

            return BalanceLedger::query()->create([
                'user_id' => $user->id,
                'type' => $credit ? BalanceLedger::ADMIN_ADJUSTMENT_CREDIT : BalanceLedger::ADMIN_ADJUSTMENT_DEBIT,
                'amount' => $credit ? (string) $amount : (string) $amount->negated(),
                'before_balance' => (string) $before,
                'after_balance' => (string) $after,
                'admin_user_id' => $actor->getKey(),
                'admin_trade_type' => trim($data['trade_type']),
                'admin_trade_content' => trim($data['trade_content']),
                'admin_income_product_name' => trim($data['income_product_name']),
                'biz_ref_type' => BalanceLedger::ADMIN_ADJUSTMENT_REFERENCE,
                'biz_ref_id' => (string) Str::uuid(),
                'occurred_at' => now(),
            ]);
        }, 3);
    }
}
