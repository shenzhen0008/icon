<div>
    @if ($records->isEmpty())
        <p>暂无登录记录</p>
    @else
        <table class="w-full text-start text-sm">
            <thead>
                <tr><th scope="col" class="py-2 text-start">登录时间</th></tr>
            </thead>
            <tbody>
                @foreach ($records as $record)
                    <tr>
                        <td class="py-2">
                            <time datetime="{{ $record->logged_in_at->toIso8601String() }}">
                                {{ $record->logged_in_at->copy()->setTimezone(config('settlement.timezone', 'Asia/Shanghai'))->format('Y-m-d H:i:s') }}
                            </time>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($records->hasPages())
            <nav class="flex gap-2 py-2" aria-label="登录历史分页">
                <x-filament::button type="button" :disabled="$records->onFirstPage()" wire:click="previousPage('loginHistoryPage')">
                    上一页
                </x-filament::button>
                <x-filament::button type="button" :disabled="! $records->hasMorePages()" wire:click="nextPage('loginHistoryPage')">
                    下一页
                </x-filament::button>
            </nav>
        @endif
    @endif
</div>
