@extends('layouts.app')

@php
    $authUser = Auth::user();
    $isAdmin = $authUser?->role === 'admin';
    $tableActivities = $activities->map(fn ($activity) => [
        'model' => $activity,
        'name' => $activity->name,
        'description' => $activity->description,
        'metrics' => $activityMetrics[$activity->id] ?? ['total' => 0, 'pending' => 0],
    ]);
@endphp

@section('content')
    <div class="space-y-6">
        @if (session('success'))
            <div class="rounded-[28px] border border-emerald-200 bg-emerald-50 px-6 py-4 shadow-[0_20px_60px_-35px_rgba(16,185,129,0.35)] backdrop-blur">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-9 w-9 flex-none items-center justify-center rounded-full bg-emerald-500 text-white">
                        <i class="fa-solid fa-check"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-emerald-900">Berhasil</p>
                        <p class="mt-1 text-sm text-emerald-700">{{ session('success') }}</p>
                    </div>
                </div>
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-[28px] border border-rose-200 bg-rose-50 px-6 py-4 shadow-[0_20px_60px_-35px_rgba(244,63,94,0.35)] backdrop-blur">
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-9 w-9 flex-none items-center justify-center rounded-full bg-rose-500 text-white">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-rose-900">Gagal</p>
                        <p class="mt-1 text-sm text-rose-700">{{ session('error') }}</p>
                    </div>
                </div>
            </div>
        @endif

        {{-- Tambah kegiatan: bar horizontal di atas daftar --}}
        <section class="overflow-hidden rounded-[24px] sm:rounded-[32px] border border-white/70 bg-white/85 p-4 sm:p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="lg:max-w-md">
                    <p class="text-xs font-semibold uppercase tracking-[0.3em] text-blue-700">Tambah Kegiatan</p>
                    <h3 class="mt-2 text-xl font-bold text-slate-900 sm:text-2xl">Tambah kegiatan baru</h3>
                </div>

                <form method="POST" action="{{ route('sop.activity.store', $team) }}" class="flex w-full flex-col gap-3 sm:flex-row sm:items-end lg:w-[36rem] lg:shrink-0">
                    @csrf
                    <div class="flex-1">
                        <label class="mb-2 block text-sm font-semibold text-slate-600" for="name">Nama Kegiatan</label>
                        <input
                            id="name"
                            name="name"
                            required
                            class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-base text-slate-700 outline-none ring-0 transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100"
                            placeholder="Contoh: Statistik Air Bersih Tahunan"
                        />
                    </div>
                    <button class="inline-flex h-[3.15rem] shrink-0 items-center justify-center whitespace-nowrap rounded-2xl bg-slate-900 px-6 text-base font-semibold text-white transition hover:bg-slate-800" type="submit">
                        Tambah Kegiatan
                    </button>
                </form>
            </div>
        </section>

        {{-- Daftar kegiatan --}}
        <section class="overflow-hidden rounded-[24px] sm:rounded-[32px] border border-white/70 bg-white/85 p-4 sm:p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div class="flex-1">
                    <p class="text-xs font-semibold uppercase tracking-[0.3em] text-blue-700">Daftar Kegiatan</p>
                    <h3 class="mt-2 text-xl font-bold text-slate-900 sm:text-2xl">{{ $team->display_name }}</h3>
                    <p class="mt-2 text-base leading-7 text-slate-500">Pilih <span class="font-semibold text-slate-700">Masuk</span> untuk melihat daftar SOP pada kegiatan tersebut.</p>
                </div>
                <div class="flex flex-wrap items-center justify-start gap-3 xl:justify-end">
                    <form method="GET" action="{{ route('sop.team', $team) }}" class="w-full sm:w-auto sm:min-w-[300px]">
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400">
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
                            </div>
                            <input
                                id="activity-search"
                                type="search"
                                name="q"
                                value="{{ e($search) }}"
                                placeholder="Cari nama kegiatan..."
                                class="w-full rounded-2xl border border-slate-200 bg-white py-3 pl-11 pr-12 text-base text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-blue-400 focus:ring-4 focus:ring-blue-100"
                            >
                            @if (filled($search))
                                <a href="{{ route('sop.team', $team) }}" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 transition hover:text-slate-600" title="Bersihkan pencarian">
                                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
                                </a>
                            @endif
                        </div>
                    </form>
                    <a href="{{ route('sop.index') }}" class="inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-base font-semibold text-slate-700 transition hover:bg-slate-100">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="m15 18-6-6 6-6"></path></svg>
                        Kembali ke Tim
                    </a>
                </div>
            </div>

            @if (filled($search))
                <div class="mt-6 inline-flex items-center gap-2 rounded-2xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-800">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
                    Hasil pencarian: <span class="font-bold">"{{ e($search) }}"</span>
                    <span class="text-blue-600">— {{ $activities->total() }} kegiatan ditemukan.</span>
                </div>
            @endif

            @if ($tableActivities->isEmpty())
                <div class="mt-6 rounded-[28px] border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
                    <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-full bg-blue-50 text-blue-500">
                        <i class="fa-solid fa-list-ul text-xl"></i>
                    </div>
                    @if (filled($search))
                        <h4 class="mt-4 text-lg font-bold text-slate-900">Kegiatan tidak ditemukan</h4>
                        <p class="mt-2 text-base leading-7 text-slate-500">Tidak ada kegiatan yang cocok dengan kata kunci "{{ e($search) }}".</p>
                    @else
                        <h4 class="mt-4 text-lg font-bold text-slate-900">Belum ada kegiatan untuk tim ini</h4>
                        <p class="mt-2 text-base leading-7 text-slate-500">Tambahkan kegiatan baru melalui form di bagian atas halaman ini.</p>
                    @endif
                </div>
            @else
                <div class="mt-6 overflow-x-auto rounded-[28px] border border-slate-200">
                    <table class="w-full min-w-[860px] table-fixed divide-y divide-slate-200 text-base">
                        <colgroup>
                            <col>
                            <col class="w-[130px]">
                            <col class="w-[170px]">
                            <col class="w-[130px]">
                            <col class="w-[130px]">
                        </colgroup>
                        <thead class="bg-slate-50/90">
                            <tr>
                                <th class="px-5 py-4 text-left font-semibold text-slate-500">Kegiatan</th>
                                <th class="px-5 py-4 text-center font-semibold text-slate-500">Jumlah SOP</th>
                                <th class="px-5 py-4 text-center font-semibold text-slate-500">Belum Disahkan</th>
                                <th class="px-5 py-4 text-center font-semibold text-slate-500">Aksi</th>
                                <th class="px-5 py-4"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach ($tableActivities as $activity)
                                @php
                                    $totalSop = $activity['metrics']['total'] ?? 0;
                                    $pendingSop = $activity['metrics']['pending'] ?? 0;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-4">
                                        <div class="max-w-xl">
                                            <p class="font-semibold text-slate-800">{{ $activity['name'] }}</p>
                                            @if ($activity['description'])
                                                <p class="mt-1 text-sm leading-6 text-slate-500">{{ \Illuminate\Support\Str::limit($activity['description'], 120) }}</p>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-center">
                                        <span class="text-xl font-bold text-slate-700">{{ $totalSop }}</span>
                                    </td>
                                    <td class="px-5 py-4 text-center">
                                        @if ($pendingSop > 0)
                                            <span class="inline-flex min-w-[3rem] items-center justify-center rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-base font-bold text-amber-700" title="{{ $pendingSop }} SOP belum disahkan">
                                                {{ $pendingSop }}
                                            </span>
                                        @else
                                            <span class="inline-flex min-w-[3rem] items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-base font-bold text-emerald-700" title="Semua SOP sudah disahkan">
                                                0
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap items-center justify-center gap-2">
                                            @if ($isAdmin)
                                                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-2xl border border-amber-200 bg-amber-50 text-amber-700 transition hover:bg-amber-100" title="Edit Kegiatan" data-activity-edit="{{ $activity['model']->id }}" data-activity-name="{{ $activity['name'] }}" data-activity-description="{{ $activity['description'] ?? '' }}">
                                                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M12 20h9"></path>
                                                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5Z"></path>
                                                    </svg>
                                                </button>
                                                @if ($totalSop === 0)
                                                    <form method="POST" action="{{ route('sop.activity.destroy', [$team, $activity['model']]) }}" class="inline" data-delete-confirm data-delete-title="Hapus Kegiatan" data-delete-message="Anda yakin menghapus kegiatan ini? Tindakan ini tidak dapat dibatalkan.">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="inline-flex h-9 w-9 items-center justify-center rounded-2xl border border-red-200 bg-red-50 text-red-700 transition hover:bg-red-100" type="submit" title="Hapus Kegiatan (Admin Only)">
                                                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="M3 6h18"></path>
                                                                <path d="M8 6V4h8v2"></path>
                                                                <path d="M19 6l-1 14H6L5 6"></path>
                                                                <path d="M10 11v6"></path>
                                                                <path d="M14 11v6"></path>
                                                            </svg>
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-center">
                                        <a href="{{ route('sop.activity', [$team, $activity['model']]) }}" class="inline-flex items-center justify-center rounded-2xl border border-blue-200 bg-blue-50 px-4 py-2 text-base font-semibold text-blue-700 transition hover:border-blue-300 hover:bg-blue-100">
                                            Masuk
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if ($activities->hasPages())
                        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 bg-slate-50/60 px-5 py-4">
                            <div class="text-sm text-slate-500">
                                Menampilkan
                                <span class="font-bold text-slate-800">{{ $activities->firstItem() }}</span>
                                sampai
                                <span class="font-bold text-slate-800">{{ $activities->lastItem() }}</span>
                                dari
                                <span class="font-bold text-slate-800">{{ $activities->total() }}</span>
                                kegiatan
                            </div>
                            <div>
                                {{ $activities->onEachSide(1)->links('pagination::tailwind') }}
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </section>
    </div>

    @if ($isAdmin)
        <x-modal name="edit-activity-modal" focusable>
            <div class="p-6">
                <h3 class="text-lg font-bold text-slate-900">Edit Kegiatan</h3>
                <form id="edit-activity-form" method="POST" action="" class="mt-4">
                    @csrf
                    @method('PATCH')
                    <div class="space-y-4">
                        <div>
                            <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="edit-name">Nama Kegiatan</label>
                            <input id="edit-name" name="name" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" placeholder="Nama kegiatan" required />
                        </div>
                        <div>
                            <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="edit-description">Deskripsi</label>
                            <textarea id="edit-description" name="description" class="min-h-32 w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" placeholder="Keterangan singkat kegiatan"></textarea>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" class="inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-100" x-on:click.prevent="$dispatch('close-modal', 'edit-activity-modal')">
                            Batal
                        </button>
                        <button type="submit" class="inline-flex items-center justify-center rounded-2xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-slate-800">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </x-modal>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const editButtons = document.querySelectorAll('[data-activity-edit]');
                const form = document.getElementById('edit-activity-form');
                const nameInput = document.getElementById('edit-name');
                const descInput = document.getElementById('edit-description');

                editButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        const activityId = button.dataset.activityEdit;
                        const name = button.dataset.activityName || '';
                        const description = button.dataset.activityDescription || '';

                        const baseUrl = `{{ url('/sop/team/' . $team->id . '/activity') }}/${activityId}`;
                        form.action = baseUrl;
                        nameInput.value = name;
                        descInput.value = description;

                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'edit-activity-modal' }));
                    });
                });
            });
        </script>
    @endif
@endsection
