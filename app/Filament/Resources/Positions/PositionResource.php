<?php

namespace App\Filament\Resources\Positions;

use App\Filament\Resources\Positions\Pages\ListPositions;
use App\Modules\Position\Models\Position;
use App\Modules\Position\Services\ManagePositionFreezeService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PositionResource extends Resource
{
    protected static ?string $model = Position::class;

    protected static ?string $navigationLabel = '产品订单';

    protected static ?string $modelLabel = '产品订单';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('order_no')->label('订单号')->searchable(),
                TextColumn::make('user.username')->label('用户')->searchable(),
                TextColumn::make('product.name')->label('产品'),
                TextColumn::make('principal')->label('本金'),
                TextColumn::make('status')->label('状态')->badge(),
                TextColumn::make('frozen_at')->label('冻结开始时间')->dateTime(),
                TextColumn::make('current_expires_at')->label('有效到期时间')
                    ->state(fn (Position $record) => $record->frozen_at === null ? $record->current_expires_at : null)
                    ->dateTime(),
            ])
            ->filters([
                SelectFilter::make('status')->label('订单状态')->options([
                    'open' => '运行中',
                    'closed' => '已关闭',
                    'redeeming' => '赎回中',
                    'redeemed' => '已赎回',
                ]),
            ])
            ->recordActions([
                Action::make('freeze')->label('冻结')->color('warning')
                    ->visible(fn (Position $record): bool => $record->status === 'open' && $record->frozen_at === null)
                    ->authorize(fn (Position $record): bool => Gate::allows('freeze', $record))
                    ->schema([
                        TextInput::make('status_label')->label('订单列表短说明')
                            ->helperText('显示在用户端「我的订单」列表中该订单的冻结状态标记。')
                            ->trim()->required()->maxLength(12),
                        TextInput::make('detail_status_label')->label('订单详情页自定义状态文案')
                            ->helperText('显示在用户端订单详情页的「订单状态」位置；填写后会覆盖原状态文案。')
                            ->trim()->maxLength(50),
                        Textarea::make('reason')->label('订单详情页详细理由')
                            ->helperText('显示在用户端订单详情页冻结提示中的详细说明。')
                            ->trim()->required()->maxLength(500),
                        Callout::make('收益说明')
                            ->description('订单冻结期间不会产生收益。')
                            ->color('warning')
                            ->columnSpanFull(),
                    ])
                    ->action(fn (Position $record, array $data) => self::changeFreeze($record, $data)),
                Action::make('unfreeze')->label('解冻')->requiresConfirmation()
                    ->visible(fn (Position $record): bool => $record->status === 'open' && $record->frozen_at !== null)
                    ->authorize(fn (Position $record): bool => Gate::allows('unfreeze', $record))
                    ->action(fn (Position $record) => self::changeFreeze($record, null)),
                Action::make('editFreeze')->label('编辑冻结说明')->color('gray')
                    ->visible(fn (Position $record): bool => $record->status === 'open' && $record->frozen_at !== null)
                    ->authorize(fn (Position $record): bool => Gate::allows('freeze', $record))
                    ->fillForm(fn (Position $record): array => $record->freezeLogs()
                        ->whereIn('action', ['freeze', 'edit'])
                        ->where('action_at', '>=', $record->frozen_at->format('Y-m-d H:i:s.u'))
                        ->latest('id')
                        ->first(['status_label', 'detail_status_label', 'reason'])
                        ?->only(['status_label', 'detail_status_label', 'reason']) ?? [])
                    ->schema([
                        TextInput::make('status_label')->label('订单列表短说明')
                            ->helperText('显示在用户端「我的订单」列表中该订单的冻结状态标记。')
                            ->trim()->required()->maxLength(12),
                        TextInput::make('detail_status_label')->label('订单详情页自定义状态文案')
                            ->helperText('显示在用户端订单详情页的「订单状态」位置；填写后会覆盖原状态文案。')
                            ->trim()->maxLength(50),
                        Textarea::make('reason')->label('订单详情页详细理由')
                            ->helperText('显示在用户端订单详情页冻结提示中的详细说明。')
                            ->trim()->required()->maxLength(500),
                        Callout::make('收益说明')
                            ->description('订单冻结期间不会产生收益。')
                            ->color('warning')
                            ->columnSpanFull(),
                    ])
                    ->action(function (Position $record, array $data): void {
                        try {
                            app(ManagePositionFreezeService::class)->edit(auth()->user(), $record->id, $data['status_label'], $data['reason'], $data['detail_status_label'] ?? null);
                            Notification::make()->success()->title('冻结说明已更新')->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                        }
                    }),
            ]);
    }

    private static function changeFreeze(Position $record, ?array $data): void
    {
        $service = app(ManagePositionFreezeService::class);
        $actor = auth()->user();

        try {
            if ($data === null) {
                $service->unfreeze($actor, $record->id);
            } else {
                $service->freeze($actor, $record->id, $data['status_label'], $data['reason'], $data['detail_status_label'] ?? null);
            }
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($data === null ? '已解冻' : '已冻结')->send();
    }

    public static function getPages(): array
    {
        return ['index' => ListPositions::route('/')];
    }
}
