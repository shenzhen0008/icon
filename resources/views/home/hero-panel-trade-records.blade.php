<!doctype html>
<html lang="{{ __('pages/trade-records.html_lang') }}" data-theme="{{ config('themes.active') }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <title>{{ __('pages/trade-records.meta_title', ['app_name' => config('app.name')]) }}</title>
  <x-meta.favicons />
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-theme text-theme">
  <x-layout.background-glow />
  <x-nav.top />
  @php
    $modeLabel = $mode === 'demo'
      ? __('pages/trade-records.mode.demo')
      : __('pages/trade-records.mode.live');
    $formatMobileTime = static function (?string $value): string {
      $text = trim((string) $value);
      if ($text === '' || $text === '--') {
        return '--';
      }

      try {
        return \Illuminate\Support\Carbon::parse($text)->format('m-d H:i');
      } catch (\Throwable $e) {
        $length = mb_strlen($text);
        if ($length <= 11) {
          return $text;
        }

        return mb_substr($text, 0, 5).'..'.mb_substr($text, -5);
      }
    };
    $eventTypeLabels = [
      'purchase_debit' => __('pages/trade-records.event_type.purchase_debit'),
      'principal_return_credit' => __('pages/trade-records.event_type.principal_return_credit'),
      'withdrawal_debit' => __('pages/trade-records.event_type.withdrawal_debit'),
      'withdrawal_refund' => __('pages/trade-records.event_type.withdrawal_refund'),
    ];
    $statusLabels = [
      'completed' => __('pages/trade-records.status.completed'),
      'pending' => __('pages/trade-records.status.pending'),
      'approved' => __('pages/trade-records.status.approved'),
      'rejected' => __('pages/trade-records.status.rejected'),
      'refunded' => __('pages/trade-records.status.refunded'),
      'cancelled' => __('pages/trade-records.status.cancelled'),
    ];
  @endphp

  <main class="mx-auto w-full max-w-4xl px-4 pb-4 pt-8 md:pb-8">
    <section class="rounded-2xl border border-theme bg-theme-card p-5">
      <div class="flex items-center justify-between gap-3">
        <div>
          <h1 class="text-scale-title font-semibold text-theme">{{ __('pages/trade-records.title') }}</h1>
          <p class="mt-2 text-scale-body text-theme-secondary">{{ __('pages/trade-records.intro', ['mode' => $modeLabel]) }}</p>
        </div>
      </div>
    </section>

    <section class="mt-5 overflow-hidden rounded-2xl border border-theme bg-theme-card">
      @if (count($records))
        <div class="divide-y divide-theme md:hidden">
          @foreach ($records as $record)
            @php
              $eventType = !empty($record['event_type_is_custom'])
                ? ($record['event_type'] ?? '--')
                : ($eventTypeLabels[$record['event_type'] ?? ''] ?? ($record['event_type'] ?? '--'));
              $title = $record['title'] ?? '--';
              $status = $statusLabels[$record['status'] ?? ''] ?? ($record['status'] ?? '--');
            @endphp
            <article class="p-4">
              <dl class="space-y-3">
                <div class="flex items-start justify-between gap-4">
                  <div class="min-w-0 flex-1">
                    <dt class="text-xs text-theme-secondary">{{ __('pages/trade-records.columns.type') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-theme">
                      @if (mb_strlen($eventType) > 14)
                        <details>
                          <summary class="cursor-pointer list-inside">
                            <span class="line-clamp-1 break-all">{{ $eventType }}</span>
                          </summary>
                          <p class="mt-2 break-words font-normal">{{ $eventType }}</p>
                        </details>
                      @else
                        {{ $eventType }}
                      @endif
                    </dd>
                  </div>
                  <div class="shrink-0 text-right">
                    <dt class="text-xs text-theme-secondary">{{ __('pages/trade-records.columns.amount_usdt') }}</dt>
                    <dd class="mt-1 text-sm font-semibold text-theme">{{ $record['amount'] ?? '0.00' }}</dd>
                  </div>
                </div>

                <div class="min-w-0">
                  <dt class="text-xs text-theme-secondary">{{ __('pages/trade-records.columns.content') }}</dt>
                  <dd class="mt-1 text-sm text-theme" title="{{ $title }}">
                    @if (mb_strlen($title) > 24)
                      <details>
                        <summary class="cursor-pointer list-inside">
                          <span class="line-clamp-2 break-words">{{ $title }}</span>
                        </summary>
                        <p class="mt-2 whitespace-pre-wrap break-words">{{ $title }}</p>
                      </details>
                    @else
                      {{ $title }}
                    @endif
                  </dd>
                </div>

                <div class="flex items-end justify-between gap-4 border-t border-theme pt-3">
                  <div class="min-w-0">
                    <dt class="text-xs text-theme-secondary">{{ __('pages/trade-records.columns.status') }}</dt>
                    <dd class="mt-1 text-sm text-theme-secondary">{{ $status }}</dd>
                  </div>
                  <div class="shrink-0 text-right">
                    <dt class="text-xs text-theme-secondary">{{ __('pages/trade-records.columns.time_mobile') }}</dt>
                    <dd class="mt-1 text-sm whitespace-nowrap text-theme-secondary">{{ $formatMobileTime($record['occurred_at'] ?? '--') }}</dd>
                  </div>
                </div>
              </dl>
            </article>
          @endforeach
        </div>

        <div class="hidden md:block">
          <table class="min-w-full table-fixed text-scale-body">
            <thead class="bg-theme-secondary/80 text-theme-secondary">
              <tr>
                <th class="w-[18%] px-2 py-3 text-left font-medium md:px-4">{{ __('pages/trade-records.columns.type') }}</th>
                <th class="w-[28%] px-2 py-3 text-left font-medium md:px-4">{{ __('pages/trade-records.columns.content') }}</th>
                <th class="w-[18%] px-2 py-3 text-right font-medium md:px-4">{{ __('pages/trade-records.columns.amount_usdt') }}</th>
                <th class="w-[16%] px-2 py-3 text-center font-medium md:px-4">{{ __('pages/trade-records.columns.status') }}</th>
                <th class="w-[20%] px-2 py-3 text-right font-medium whitespace-nowrap md:px-4">{{ __('pages/trade-records.columns.time') }}</th>
              </tr>
            </thead>
            <tbody class="bg-theme-secondary/40">
              @foreach ($records as $record)
                <tr class="border-t border-theme">
                  <td class="px-2 py-3 text-theme break-words md:px-4">{{ !empty($record['event_type_is_custom']) ? ($record['event_type'] ?? '--') : ($eventTypeLabels[$record['event_type'] ?? ''] ?? ($record['event_type'] ?? '--')) }}</td>
                  <td class="px-2 py-3 text-theme break-words md:px-4" title="{{ $record['title'] ?? '--' }}">{{ $record['title'] ?? '--' }}</td>
                  <td class="px-2 py-3 text-right text-theme md:px-4">{{ $record['amount'] ?? '0.00' }}</td>
                  <td class="px-2 py-3 text-center text-theme-secondary md:px-4">{{ $statusLabels[$record['status'] ?? ''] ?? ($record['status'] ?? '--') }}</td>
                  <td class="px-2 py-3 text-right text-theme-secondary whitespace-nowrap overflow-hidden text-ellipsis md:px-4" title="{{ $record['occurred_at'] ?? '--' }}">{{ $record['occurred_at'] ?? '--' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @else
        <p class="px-4 py-6 text-center text-theme-secondary">{{ __('pages/trade-records.empty') }}</p>
      @endif
    </section>

    @if ($pagination?->hasPages())
      <div class="mt-4">{{ $pagination->links() }}</div>
    @endif
  </main>

  <x-nav.mobile />
</body>
</html>
