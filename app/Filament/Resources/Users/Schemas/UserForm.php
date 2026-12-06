<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('用户信息')
                    ->columns(2)
                    ->schema([
                        TextInput::make('username')
                            ->label('用户名')
                            ->required()
                            ->maxLength(21)
                            ->disabledOn('edit')
                            ->unique(ignoreRecord: true),
                        Select::make('user_level')
                            ->label('用户等级')
                            ->options([0 => '0', 1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
                            ->disabled(fn (): bool => Gate::denies('access-admin')),
                        Textarea::make('remark')
                            ->label('备注')
                            ->rows(3)
                            ->columnSpanFull(),
                        TextInput::make('balance')
                            ->label('余额(USDT)')
                            ->numeric()
                            ->step(0.01)
                            ->required(),
                        Actions::make([
                            Action::make('set_custom_balance_display')
                                ->label('设置自定义展示金额')
                                ->icon(Heroicon::OutlinedPencilSquare)
                                ->color('warning')
                                ->button()
                                ->modalDescription('此功能仅供前台展示，不会冻结或扣除用户实际余额，也不会产生账目记录。')
                                ->visible(fn (?User $record): bool => $record?->exists ?? false)
                                ->schema([
                                    TextInput::make('custom_balance_label')->label('展示标题')->required()->maxLength(255),
                                    TextInput::make('custom_balance_amount')
                                        ->label('展示金额')
                                        ->required()
                                        ->inputMode('decimal')
                                        ->rule('regex:/\\A[0-9]{1,14}(?:\\.[0-9]{1,2})?\\z/')
                                        ->numeric()
                                        ->minValue(0),
                                ])
                                ->fillForm(fn (?User $record): array => [
                                    'custom_balance_label' => $record?->custom_balance_label,
                                    'custom_balance_amount' => $record?->custom_balance_amount,
                                ])
                                ->action(fn (array $data, ?User $record) => $record?->update($data))
                                ->successNotificationTitle('展示金额已保存'),
                            Action::make('clear_custom_balance_display')
                                ->label('删除自定义展示')
                                ->icon(Heroicon::OutlinedTrash)
                                ->color('danger')
                                ->button()
                                ->visible(fn (?User $record): bool => ($record?->exists ?? false)
                                    && (filled($record->custom_balance_label) || $record->custom_balance_amount !== null))
                                ->action(fn (?User $record) => $record?->update([
                                    'custom_balance_label' => null,
                                    'custom_balance_amount' => null,
                                ]))
                                ->successNotificationTitle('自定义展示内容已删除'),
                        ])->key('custom_balance_actions')->verticallyAlignEnd(),
                        TextInput::make('password')
                            ->label('密码')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->minLength(8)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
