<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use App\Modules\Balance\Models\AdminReservationFundOrder;
use App\Modules\Balance\Models\BalanceLedger;
use App\Modules\Balance\Services\CreateAdminReservationFundOrderService;
use App\Modules\Balance\Services\ReleaseAdminReservationFundOrderService;
use App\Modules\Position\Models\Position;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\UserProductPurchaseLimit;
use App\Modules\PopupPush\Services\PopupCampaignService;
use App\Modules\User\Models\UserLoginRecord;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('username')
                    ->label('用户名')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user_level')
                    ->label('用户等级')
                    ->placeholder('—'),
                TextColumn::make('remark')
                    ->label('备注')
                    ->limit(30)
                    ->tooltip(fn ($record): ?string => $record->remark),
                TextColumn::make('balance')
                    ->label('余额(USDT)')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('创建时间')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('view_positions')
                    ->label('购买记录')
                    ->icon('heroicon-o-shopping-bag')
                    ->color('info')
                    ->modalHeading(fn (User $record): string => "用户 {$record->username} 的购买记录")
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('关闭')
                    ->modalContent(fn (User $record) => view('filament.users.positions-modal', [
                        'positions' => Position::query()
                            ->with('product')
                            ->where('user_id', $record->id)
                            ->latest('opened_at')
                            ->latest('id')
                            ->get(),
                    ])),
                Action::make('create_reservation_fund_order')
                    ->label('创建预约资金订单')
                    ->authorize(fn (): bool => Filament::auth()->user()?->can('access-admin') ?? false)
                    ->modalHeading(fn (User $record): string => "为 {$record->username} 创建预约资金订单")
                    ->modalDescription(fn (User $record): string => "当前余额 {$record->balance} USDT")
                    ->schema([
                        TextInput::make('name')->label('订单名称')->required()->maxLength(255),
                        TextInput::make('amount')->label('金额 (USDT)')->required()
                            ->inputMode('decimal')
                            ->rule(CreateAdminReservationFundOrderService::AMOUNT_RULE),
                    ])
                    ->successNotificationTitle('预约资金订单已创建')
                    ->action(function (User $record, array $data, Action $action): void {
                        app(CreateAdminReservationFundOrderService::class)
                            ->handle(Filament::auth()->user(), $record->id, $data);

                        $action->success();
                    }),
                Action::make('release_reservation_fund_order')
                    ->label('解冻预约资金')
                    ->authorize(fn (): bool => Filament::auth()->user()?->can('access-admin') ?? false)
                    ->modalHeading(fn (User $record): string => "为 {$record->username} 解冻预约资金")
                    ->modalDescription('解冻金额为所选扣款订单的原始金额。')
                    ->schema([
                        Select::make('order_id')->label('扣款订单')->options(fn (User $record): array => AdminReservationFundOrder::query()
                            ->where('user_id', $record->id)
                            ->where('type', AdminReservationFundOrder::DEBIT)
                            ->whereDoesntHave('releaseLedger')
                            ->latest('id')
                            ->get()
                            ->mapWithKeys(fn (AdminReservationFundOrder $order): array => [
                                $order->id => "#{$order->id} {$order->name} · {$order->amount} USDT",
                            ])->all())->searchable()->required(),
                    ])
                    ->successNotificationTitle('预约资金已解冻')
                    ->action(function (User $record, array $data, Action $action): void {
                        app(ReleaseAdminReservationFundOrderService::class)
                            ->handle(Filament::auth()->user(), $record->id, (int) $data['order_id']);

                        $action->success();
                    }),
                Action::make('view_bill')
                    ->label('账单')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->modalHeading(fn (User $record): string => "用户 {$record->username} 的账单")
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('关闭')
                    ->modalContent(function (User $record) {
                        $ledgers = BalanceLedger::query()
                            ->where('user_id', $record->id)
                            ->orderByDesc('occurred_at')
                            ->orderByDesc('id')
                            ->paginate(15, ['*'], 'ledgerPage');

                        $ledgers->getCollection()
                            ->where('biz_ref_type', AdminReservationFundOrder::REFERENCE_TYPE)
                            ->load('reservationFundOrder');

                        return view('filament.users.ledger-modal', ['ledgers' => $ledgers]);
                    }),
                Action::make('view_login_history')
                    ->label('登录历史')
                    ->authorize(fn (): bool => Filament::auth()->user()?->can('access-admin') ?? false)
                    ->mountUsing(fn ($livewire) => $livewire->resetPage('loginHistoryPage'))
                    ->modalHeading('登录历史')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('关闭')
                    ->modalContent(fn (User $record) => view('filament.users.login-history-modal', [
                        'records' => UserLoginRecord::query()
                            ->where('user_id', $record->getKey())
                            ->latest('logged_in_at')
                            ->latest('id')
                            ->simplePaginate(15, ['logged_in_at'], 'loginHistoryPage'),
                    ])),
                Action::make('set_purchase_limit_override')
                    ->label('限购覆盖')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->modalHeading('设置用户产品可购次数')
                    ->form([
                        Select::make('product_id')
                            ->label('产品')
                            ->options(static fn (): array => Product::query()
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id')
                                ->mapWithKeys(static fn (mixed $name, mixed $id): array => [(string) $id => (string) $name])
                                ->all())
                            ->searchable()
                            ->required(),
                        TextInput::make('allowed_purchase_limit')
                            ->label('允许购买次数')
                            ->numeric()
                            ->rule('integer')
                            ->minValue(0)
                            ->step(1)
                            ->required(),
                    ])
                    ->action(function (User $record, array $data): void {
                        UserProductPurchaseLimit::query()->updateOrCreate(
                            [
                                'user_id' => $record->id,
                                'product_id' => (int) $data['product_id'],
                            ],
                            [
                                'allowed_purchase_limit' => max(0, (int) $data['allowed_purchase_limit']),
                                'updated_by' => auth()->id(),
                            ],
                        );

                        Notification::make()
                            ->title('限购覆盖已更新')
                            ->success()
                            ->send();
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('push_popup')
                    ->label('发送弹窗')
                    ->icon('heroicon-o-bell-alert')
                    ->color('warning')
                    ->deselectRecordsAfterCompletion()
                    ->requiresConfirmation()
                    ->modalHeading('向已选用户发送弹窗')
                    ->form([
                        Textarea::make('content')
                            ->label('内容')
                            ->required()
                            ->rows(5)
                            ->maxLength(3000),
                        Toggle::make('requires_ack')
                            ->label('仅允许确认（禁用关闭）')
                            ->default(false),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        try {
                            $campaign = app(PopupCampaignService::class)->createAndSend(
                                $records->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                                $data,
                                (int) auth()->id(),
                            );

                            Notification::make()
                                ->title('弹窗发送成功')
                                ->body(sprintf('活动 #%d 已发送给 %d 位用户。', $campaign->id, $records->count()))
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            report($exception);
                            Notification::make()
                                ->title('发送失败')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                DeleteBulkAction::make(),
            ]);
    }
}
