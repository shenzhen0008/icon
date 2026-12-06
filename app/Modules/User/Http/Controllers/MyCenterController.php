<?php

namespace App\Modules\User\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Balance\Models\BalanceLedger;
use App\Modules\Position\Services\ListUserPositionsService;
use App\Modules\Settlement\Models\DailySettlement;
use App\Modules\User\Services\TemporaryAccountService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MyCenterController extends Controller
{
    public function __construct(
        private readonly TemporaryAccountService $temporaryAccountService,
        private readonly ListUserPositionsService $listUserPositionsService,
    )
    {
    }

    public function __invoke(Request $request): View
    {
        $user = Auth::guard('web')->user();

        if ($user !== null) {
            $positions = $this->listUserPositionsService->handle($user);
            $businessDate = now((string) config('settlement.timezone', 'Asia/Shanghai'))->toDateString();

            $todayProfit = (float) DailySettlement::query()
                ->where('user_id', $user->id)
                ->whereDate('settlement_date', $businessDate)
                ->sum('profit');
            $todaySavingsProfit = (float) BalanceLedger::query()
                ->where('user_id', $user->id)
                ->where('type', 'savings_interest_credit')
                ->where('biz_ref_type', 'savings_interest')
                ->whereDate('settlement_date', $businessDate)
                ->sum('amount');

            $totalProfit = (float) DailySettlement::query()
                ->where('user_id', $user->id)
                ->sum('profit');
            $totalSavingsProfit = (float) BalanceLedger::query()
                ->where('user_id', $user->id)
                ->where('type', 'savings_interest_credit')
                ->where('biz_ref_type', 'savings_interest')
                ->sum('amount');

            return view('me.index', [
                'isGuest' => false,
                'hasMnemonic' => filled($user->mnemonic_lookup),
                'showMnemonicSetupPrompt' => ! filled($user->mnemonic_lookup) && (bool) $request->session()->pull('show_mnemonic_setup_prompt', false),
                'profile' => [
                    'label' => __('pages/me.account.formal_label'),
                    'id' => $user->username,
                    'user_level' => $user->user_level,
                    'status' => __('pages/me.account.formal_status'),
                    'created_at' => $user->created_at?->format('Y-m-d H:i') ?? '--',
                ],
                'summary' => [
                    'today_profit' => number_format($todayProfit + $todaySavingsProfit, 2, '.', ''),
                    'total_profit' => number_format($totalProfit + $totalSavingsProfit, 2, '.', ''),
                    'principal' => number_format((float) collect($positions)->sum(fn (array $position): float => (float) $position['principal']), 2, '.', ''),
                    'balance' => number_format((float) $user->balance, 2, '.', ''),
                ],
                'customBalanceLabel' => $user->custom_balance_label,
                'customBalanceAmount' => $user->custom_balance_amount,
                'positions' => $positions,
            ]);
        }

        $temporaryUsername = $this->temporaryAccountService->ensureGuestTempUsername($request);

        return view('me.index', [
            'isGuest' => true,
            'hasMnemonic' => false,
            'showMnemonicSetupPrompt' => false,
            'profile' => [
                'label' => __('pages/me.account.temp_label'),
                'id' => $temporaryUsername,
                'status' => __('pages/me.account.temp_status'),
                'created_at' => '--',
            ],
            'summary' => [
                'today_profit' => '--',
                'total_profit' => '--',
                'principal' => '--',
                'balance' => '--',
            ],
            'customBalanceLabel' => null,
            'customBalanceAmount' => null,
            'positions' => [],
        ]);
    }
}
