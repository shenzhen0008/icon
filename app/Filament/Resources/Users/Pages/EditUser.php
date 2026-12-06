<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Modules\Balance\Services\AdjustUserBalanceService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Callout;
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
                    TextInput::make('trade_type')->label('交易记录类型')
                        ->helperText('显示在用户端「交易记录」页面的“类型”列。')
                        ->required()->maxLength(64),
                    TextInput::make('trade_content')->label('交易记录内容')
                        ->helperText('显示在用户端「交易记录」页面的“内容”列。')
                        ->required()->maxLength(255),
                    TextInput::make('income_product_name')->label('收入记录产品名称')
                        ->helperText('显示在用户端「收入记录」页面的“产品”列。')
                        ->required()->maxLength(255),
                    Callout::make('余额变动说明')
                        ->description('提交后会真实增加或扣除用户的实际余额，并生成对应账目记录。')
                        ->color('warning')
                        ->columnSpanFull(),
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
