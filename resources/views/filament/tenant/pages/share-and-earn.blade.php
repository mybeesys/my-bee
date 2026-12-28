<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="text-sm text-gray-500">{{ __('referrals.visits') }}</div>
            <div class="mt-1 text-2xl font-bold">{{ number_format($visits) }}</div>
        </div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="text-sm text-gray-500">{{ __('referrals.signups') }}</div>
            <div class="mt-1 text-2xl font-bold">{{ number_format($signups) }}</div>
        </div>
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="text-sm text-gray-500">{{ __('referrals.balance') }}</div>
            <div class="mt-1 text-2xl font-bold">{{ number_format($balance) }} {{ __('referrals.points') }}</div>
        </div>
    </div>

    <div class="mt-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" x-data="{ copied: false }">
        <div class="mb-2 text-sm font-semibold">{{ __('referrals.your_link') }}</div>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input
                class="w-full rounded-xl border-gray-200 text-sm dark:border-gray-700 dark:bg-gray-800"
                readonly
                value="{{ $url }}"
            >
            <div class="flex gap-2">
                <x-filament::button
                    color="gray"
                    x-on:click="navigator.clipboard.writeText(@js($url)); copied = true; setTimeout(() => copied = false, 1600)"
                >
                    <span x-show="!copied">{{ __('referrals.copy') }}</span>
                    <span x-cloak x-show="copied">{{ __('referrals.copied') }}</span>
                </x-filament::button>
                <x-filament::button
                    tag="a"
                    href="https://wa.me/?text={{ urlencode($url) }}"
                    target="_blank"
                    rel="noopener"
                >
                    {{ __('referrals.share') }}
                </x-filament::button>
            </div>
        </div>
    </div>

    <div class="mt-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="mb-3 font-semibold">{{ __('referrals.how_title') }}</div>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($steps as $index => $step)
                <article class="rounded-xl bg-primary-50/70 p-3 ring-1 ring-primary-200/60 dark:bg-primary-500/10 dark:ring-primary-500/20">
                    <div class="mb-1 text-xs font-bold text-primary-700 dark:text-primary-300">{{ $index + 1 }}</div>
                    <div class="font-semibold">{{ $locale === 'ar' ? $step['title_ar'] : $step['title_en'] }}</div>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $locale === 'ar' ? $step['body_ar'] : $step['body_en'] }}</p>
                </article>
            @endforeach
        </div>
    </div>

    <div class="mt-4 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="border-b border-gray-100 px-4 py-3 font-semibold dark:border-gray-800">{{ __('referrals.ledger') }}</div>
        @if ($ledger->isEmpty())
            <p class="px-4 py-6 text-sm text-gray-500">{{ __('referrals.empty_ledger') }}</p>
        @else
            <table class="w-full text-sm">
                <tbody>
                    @foreach ($ledger as $row)
                        <tr class="border-t border-gray-100 dark:border-gray-800">
                            <td class="px-4 py-3">{{ \App\Filament\Tenant\Pages\ShareAndEarn::entryLabel($row) }}</td>
                            <td class="px-4 py-3 font-semibold {{ $row->points < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                {{ $row->points > 0 ? '+' : '' }}{{ $row->points }}
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $row->created_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-filament-panels::page>
