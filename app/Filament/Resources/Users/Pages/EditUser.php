<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Modules\Balance\Services\AdjustUserBalanceService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('adjust_balance')
                ->label('调整余额')
                ->authorize(fn (): bool => Gate::allows('access-admin'))
                ->schema([
                    Select::make('direction')->label('调整方向')->options(['credit' => '增加', 'debit' => '扣除'])->required(),
                    TextInput::make('amount')->label('金额 (USDT)')->required()
                        ->inputMode('decimal')->rule(AdjustUserBalanceService::AMOUNT_RULE),
                    TextInput::make('trade_type')->label('交易记录类型')->required()->maxLength(64),
                    TextInput::make('trade_content')->label('交易记录内容')->required()->maxLength(255),
                    TextInput::make('income_product_name')->label('收入记录产品名称')->required()->maxLength(255),
                ])
                ->successNotificationTitle('用户余额已调整')
                ->action(fn (array $data) => app(AdjustUserBalanceService::class)->handle(
                    auth()->user(),
                    (int) $this->getRecord()->getKey(),
                    $data,
                )),
            DeleteAction::make(),
        ];
    }
}
