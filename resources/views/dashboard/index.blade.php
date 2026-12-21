@extends('layouts.app')

@php
    $lautHero = \Illuminate\Support\Facades\Vite::asset('resources/img/laut-1.png');
    $lautCard = \Illuminate\Support\Facades\Vite::asset('resources/img/laut-2.png');
    $previewStatusCounts = [
        'draft' => 0,
        'revisi' => 0,
        'final' => 0,
    ];

    $resolvedStatusCounts = collect($statusCounts ?? $previewStatusCounts);

    // Data tren pembuatan SOP (per tahun + per triwulan) untuk diagram garis.
    $trendDataset = collect($trendData ?? [])
        ->map(fn ($row) => [
            'year' => (int) $row['year'],
            'total' => (int) $row['total'],
            'quarters' => array_values(array_map('intval', $row['quarters'] ?? [0, 0, 0, 0])),
        ])
        ->values();

    if ($trendDataset->isEmpty()) {
        $trendDataset = collect([['year' => (int) now()->year, 'total' => 0, 'quarters' => [0, 0, 0, 0]]]);
    }

    // Komposisi status untuk diagram donat.
    $statusTotal = max(1, (int) $resolvedStatusCounts->sum());
    $statusSegments = [
        ['label' => 'Draft', 'value' => (int) $resolvedStatusCounts->get('draft', 0), 'color' => '#38bdf8'],
        ['label' => 'Revisi', 'value' => (int) $resolvedStatusCounts->get('revisi', 0), 'color' => '#4f46e5'],
        ['label' => 'Final', 'value' => (int) $resolvedStatusCounts->get('final', 0), 'color' => '#10b981'],
    ];
    $donutOffset = 0;

    $greetingName = auth()->user()?->name ? \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') : 'Pengguna';

    $monitoring = collect($teamMonitoring ?? []);
    $firstTeamId = optional($monitoring->first())['team']->id ?? 0;
@endphp

@section('content')
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-[26px] border border-white/40 bg-[linear-gradient(135deg,rgba(8,26,64,0.92)_0%,rgba(13,47,116,0.84)_54%,rgba(18,85,157,0.72)_100%)] p-5 text-white shadow-[0_35px_100px_-45px_rgba(8,26,64,0.48)] backdrop-blur-2xl sm:rounded-[34px] sm:p-7">
            <div class="absolute inset-0 opacity-18" style="background-image: url('{{ $lautHero }}'); background-size: cover; background-position: center;"></div>
            <div class="absolute inset-0 bg-[linear-gradient(135deg,rgba(6,24,56,0.78)_0%,rgba(7,30,72,0.45)_46%,rgba(11,70,140,0.25)_100%)]"></div>
            <div class="relative flex flex-col justify-center rounded-[22px] border border-white/14 bg-white/14 p-5 shadow-[0_20px_50px_-35px_rgba(0,0,0,0.22)] backdrop-blur-xl sm:rounded-[30px] sm:p-7">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="inline-flex rounded-full border border-white/18 bg-white/10 px-4 py-2 text-[11px] font-semibold uppercase tracking-[0.3em] text-cyan-100">
                        Dashboard
                    </span>
                </div>

                <div class="mt-4 max-w-3xl sm:mt-6">
                    <h1 class="text-2xl font-bold tracking-tight text-white sm:text-4xl">
                        Selamat datang, {{ $greetingName }}.
                    </h1>
                    <p class="mt-3 hidden max-w-2xl text-sm leading-7 text-blue-50/85 sm:block sm:text-base">
                        Pantau tren pembuatan SOP per tahun maupun per triwulan, komposisi status dokumen, serta dokumen SOP yang perlu difinalkan dan disahkan dalam satu halaman yang lebih hidup, elegan, dan selaras dengan identitas SOPERA.
                    </p>
                </div>
            </div>
        </section>

        <section class="relative overflow-hidden rounded-[26px] border border-white/70 bg-white/92 p-4 shadow-[0_30px_90px_-45px_rgba(15,23,42,0.18)] backdrop-blur-2xl sm:rounded-[34px] sm:p-6">
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.3em] text-blue-700">Tren Pembuatan SOP</p>
                    <h3 class="mt-2 text-xl font-bold text-slate-900 sm:text-2xl">Diagram dokumen per tahun &amp; per triwulan</h3>
                    <p class="mt-2 hidden text-sm leading-6 text-slate-500 sm:block">Lihat laju pembuatan SOP secara keseluruhan per tahun, atau pilih tahun tertentu untuk memantau capaian per triwulan.</p>
                </div>
                <a href="{{ route('archives.index') }}" class="inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-white/85 px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-white">
                    Buka Arsip
                </a>
            </div>

            <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                {{-- Diagram garis --}}
                <div
                    x-data="sopTrendChart(@js($trendDataset))"
                    class="rounded-[28px] border border-slate-200 bg-white p-5 shadow-[0_18px_45px_-35px_rgba(15,23,42,0.35)]"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="inline-flex rounded-2xl border border-slate-200 bg-slate-50 p-1">
                            <button
                                type="button"
                                x-on:click="mode = 'tahun'"
                                :class="mode === 'tahun' ? 'bg-white text-blue-700 shadow-[0_8px_20px_-14px_rgba(37,99,235,0.9)]' : 'text-slate-500 hover:text-slate-700'"
                                class="rounded-xl px-4 py-2 text-xs font-bold uppercase tracking-[0.14em] transition"
                            >
                                Per Tahun
                            </button>
                            <button
                                type="button"
                                x-on:click="mode = 'triwulan'"
                                :class="mode === 'triwulan' ? 'bg-white text-blue-700 shadow-[0_8px_20px_-14px_rgba(37,99,235,0.9)]' : 'text-slate-500 hover:text-slate-700'"
                                class="rounded-xl px-4 py-2 text-xs font-bold uppercase tracking-[0.14em] transition"
                            >
                                Per Triwulan
                            </button>
                        </div>

                        <label x-cloak x-show="mode === 'triwulan'" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600">
                            <span class="text-xs uppercase tracking-[0.18em] text-slate-400">Tahun</span>
                            <select x-model.number="year" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm focus:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                @foreach ($trendDataset as $row)
                                    <option value="{{ (int) $row['year'] }}">{{ $row['year'] }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>

                    <div class="mt-4" x-ref="chartArea" x-init="observeChart($refs.chartArea)" x-html="svg"></div>
                </div>

                {{-- Donat komposisi status --}}
                <div class="flex flex-col rounded-[28px] border border-slate-200 bg-white p-5 shadow-[0_18px_45px_-35px_rgba(15,23,42,0.35)]">
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-blue-700">Komposisi Status</p>
                    <h4 class="mt-1 text-lg font-bold text-slate-900">Sebaran dokumen</h4>

                    <div class="relative mx-auto mt-4">
                        <svg viewBox="0 0 180 180" class="h-44 w-44 -rotate-90">
                            <circle cx="90" cy="90" r="64" fill="none" stroke="#eef2f7" stroke-width="22" pathLength="100" />
                            @foreach ($statusSegments as $segment)
                                @php
                                    $percent = ($segment['value'] / $statusTotal) * 100;
                                @endphp
                                @if ($segment['value'] > 0)
                                    <circle
                                        cx="90"
                                        cy="90"
                                        r="64"
                                        fill="none"
                                        stroke="{{ $segment['color'] }}"
                                        stroke-width="22"
                                        pathLength="100"
                                        stroke-dasharray="{{ round($percent, 3) }} {{ round(100 - $percent, 3) }}"
                                        stroke-dashoffset="{{ -round($donutOffset, 3) }}"
                                    />
                                @endif
                                @php $donutOffset += $percent; @endphp
                            @endforeach
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <p class="text-3xl font-extrabold text-slate-900">{{ (int) $resolvedStatusCounts->sum() }}</p>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-400">Dokumen</p>
                        </div>
                    </div>

                    <div class="mt-5 space-y-2.5">
                        @foreach ($statusSegments as $segment)
                            <div class="flex items-center justify-between rounded-2xl border border-slate-100 bg-slate-50/70 px-4 py-2.5">
                                <div class="flex items-center gap-3">
                                    <span class="h-3 w-3 rounded-full" style="background-color: {{ $segment['color'] }};"></span>
                                    <span class="text-sm font-semibold text-slate-700">{{ $segment['label'] }}</span>
                                </div>
                                <span class="text-sm font-bold text-slate-900">{{ $segment['value'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <section class="relative overflow-visible">
            @if ($monitoring->isEmpty())
                <div class="rounded-[34px] border border-white/70 bg-white/92 p-6 shadow-[0_30px_90px_-45px_rgba(15,23,42,0.18)] backdrop-blur-2xl">
                    <div class="rounded-[28px] border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center">
                        <p class="text-base font-bold text-slate-900">Belum ada data tim</p>
                        <p class="mt-2 text-sm leading-6 text-slate-500">Data tim pengelola SOP belum tersedia.</p>
                    </div>
                </div>
            @else
                <div x-data="{ selected: {{ (int) $firstTeamId }} }" class="relative">
                    {{-- Poni: bar menu yang menggantung di tepi atas card --}}
                    <div class="relative z-20 flex justify-center px-3">
                        <div class="flex max-w-full flex-wrap items-center justify-center gap-1 rounded-[26px] bg-white p-1.5 shadow-[0_26px_55px_-28px_rgba(6,10,25,0.8)] ring-1 ring-slate-200/80 sm:rounded-full">
                            @foreach ($monitoring as $row)
                                @php $teamId = (int) $row['team']->id; @endphp
                                <button
                                    type="button"
                                    x-on:click="selected = {{ $teamId }}"
                                    :class="selected === {{ $teamId }} ? 'bg-[linear-gradient(135deg,#0ea5e9_0%,#4f46e5_100%)] text-white shadow-[0_16px_32px_-16px_rgba(37,99,235,0.95)]' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800'"
                                    class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold transition sm:px-5 sm:py-2.5 sm:text-sm"
                                >
                                    <span>{{ $row['team']->display_name }}</span>
                                    <span :class="selected === {{ $teamId }} ? 'bg-white/30 text-white' : 'bg-slate-200 text-slate-600'" class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full px-1.5 text-[11px] font-bold transition">{{ $row['pending'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Badan card: dasar biru + tekstur laut transparan tipis --}}
                    <div class="relative z-10 -mt-3 overflow-hidden rounded-[32px] bg-[linear-gradient(150deg,#0b1c3f_0%,#12275c_56%,#17327a_100%)] px-4 pb-6 pt-11 shadow-[0_45px_110px_-55px_rgba(6,10,25,0.75)] sm:-mt-7 sm:px-5 sm:pt-14">
                        <div class="pointer-events-none absolute inset-0 opacity-20" style="background-image: url('{{ $lautCard }}'); background-size: cover; background-position: center;"></div>

                        <div class="relative">
                            @foreach ($monitoring as $row)
                                @php $teamId = (int) $row['team']->id; @endphp
                                <div x-cloak x-show="selected === {{ $teamId }}">
                                    <div class="flex flex-wrap items-center justify-end gap-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded-full bg-white/12 px-3 py-1 text-xs font-semibold text-white/85">Total {{ $row['total'] }}</span>
                                            <span class="rounded-full bg-amber-400/25 px-3 py-1 text-xs font-semibold text-amber-100">Belum {{ $row['pending'] }}</span>
                                            <span class="rounded-full bg-emerald-400/25 px-3 py-1 text-xs font-semibold text-emerald-100">Selesai {{ $row['done'] }}</span>
                                        </div>
                                    </div>

                                    @if ($row['items']->isEmpty())
                                        <div class="mt-4 rounded-[22px] border border-dashed border-white/25 bg-white/5 px-6 py-10 text-center">
                                            <p class="text-base font-bold text-white">Tidak ada SOP yang perlu tindakan</p>
                                            <p class="mt-1 text-sm text-white/70">Seluruh SOP tim ini sudah difinalkan dan disahkan.</p>
                                        </div>
                                    @else
                                        <div class="mt-4 overflow-x-auto rounded-[22px] bg-white shadow-[0_24px_60px_-30px_rgba(2,6,23,0.6)] ring-1 ring-white/60">
                                            <table class="w-full min-w-[680px] table-fixed text-left text-sm">
                                                <colgroup>
                                                    <col>
                                                    <col class="w-[26%]">
                                                    <col class="w-[190px]">
                                                    <col class="w-[130px]">
                                                </colgroup>
                                                <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                                                    <tr>
                                                        <th class="px-5 py-3.5 font-semibold">Judul SOP</th>
                                                        <th class="px-5 py-3.5 font-semibold">Kegiatan</th>
                                                        <th class="px-5 py-3.5 font-semibold">Status</th>
                                                        <th class="px-5 py-3.5 text-right font-semibold">Tindakan</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    @foreach ($row['items'] as $item)
                                                        @php
                                                            $document = $item['document'];
                                                            if ($item['category'] === 'unfinalized') {
                                                                $url = route('sop.edit', $document);
                                                                $badgeLabel = 'Belum Difinalkan';
                                                                $badgeClass = 'border-sky-200 bg-sky-50 text-sky-700';
                                                                $actionLabel = 'Finalkan';
                                                            } else {
                                                                $url = $document->activity
                                                                    ? route('sop.activity', [$row['team'], $document->activity])
                                                                    : route('sop.team', $row['team']);
                                                                $badgeLabel = 'Belum Disahkan';
                                                                $badgeClass = 'border-amber-200 bg-amber-50 text-amber-700';
                                                                $actionLabel = 'Lihat Daftar SOP';
                                                            }
                                                        @endphp
                                                        <tr class="cursor-pointer transition hover:bg-slate-50" onclick="window.location.href='{{ $url }}'">
                                                            <td class="px-5 py-3.5">
                                                                <p class="truncate font-semibold text-slate-900">{{ $document->title ?: 'SOP Tanpa Judul' }}</p>
                                                            </td>
                                                            <td class="px-5 py-3.5 text-slate-600">
                                                                <p class="truncate">{{ $document->activity?->name ?? '-' }}</p>
                                                            </td>
                                                            <td class="px-5 py-3.5">
                                                                <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-bold {{ $badgeClass }}">{{ $badgeLabel }}</span>
                                                            </td>
                                                            <td class="px-5 py-3.5 text-right">
                                                                <span class="inline-flex items-center justify-end gap-1.5 text-sm font-semibold text-blue-700">
                                                                    {{ $actionLabel }}
                                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg>
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
