@extends('layouts.app')

@php
    $isEdit = filled($document->id);
    $logoBps = \Illuminate\Support\Facades\Vite::asset('resources/img/logo-bps.png');
    $editorAuthUser = Auth::user();
    $editorIsAdmin = $editorAuthUser?->role === 'admin';
    $editorIsKetuaTim = $editorAuthUser?->role === 'ketua_tim' && isset($team) && (int) ($editorAuthUser?->team_id) === (int) $team->id;
    $editorCanFinalize = $editorIsAdmin || $editorIsKetuaTim;
    $statusLabel = [
        'draft' => 'Draft',
        'revisi' => 'Revisi',
        'final' => 'Final',
    ];
    $statusClass = [
        'draft' => 'border-slate-200 bg-slate-50 text-slate-700',
        'revisi' => 'border-amber-200 bg-amber-50 text-amber-700',
        'final' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
    ];
    $templatesForJs = $templates->map(fn ($template) => [
        'id' => $template->id,
        'name' => $template->name,
        'payload' => $template->template_payload,
    ])->values();
@endphp

@section('content')
    <style>
        .activity-toolbar { opacity: 0; transform: translateY(-2px); pointer-events: none; transition: opacity .15s ease, transform .15s ease; }
        .activity-item:hover .activity-toolbar,
        .activity-item.is-active .activity-toolbar { opacity: 1; transform: none; pointer-events: auto; }
        .activity-insert-btn { opacity: 0; transition: opacity .15s ease; }
        .activity-insert:hover .activity-insert-btn { opacity: 1; }
        .activity-insert:hover .activity-insert-line { background-color: rgb(147 197 253); }
        .activity-item.is-dragging { opacity: .45; }
        .activity-item.is-drop-target { box-shadow: 0 0 0 2px rgb(96 165 250); }
        .activity-drag-handle { cursor: grab; }
        .activity-drag-handle:active { cursor: grabbing; }
    </style>
    <form
        method="POST"
        action="{{ $isTemplate ? route('templates.store') : ($isEdit ? route('sop.update', $document) : route('sop.store', [$team, $activity])) }}"
        id="sop-editor-form"
        class="space-y-6"
    >
        @csrf
        @if ($isEdit)
            @method('PATCH')
        @endif

        <input type="hidden" name="status_action" id="status_action" value="{{ $document->status ?: 'draft' }}">
        <input type="hidden" name="executors_json" id="executors_json">
        <input type="hidden" name="activities_json" id="activities_json">

        <section class="overflow-hidden rounded-[32px] border border-white/70 bg-white/85 p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.3em] text-blue-700">{{ $isTemplate ? 'Template SOP Mandiri' : $team->display_name . ' / ' . $activity->name }}</p>
                    <h3 class="mt-2 text-2xl font-bold leading-tight text-slate-900">{{ $isTemplate ? 'Buat Template Baru' : ($isEdit ? ($document->title ?: 'SOP Tanpa Judul') : 'Buat SOP Baru') }}</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        @if ($isEdit)
                            Nomor SOP: <span class="font-semibold text-slate-700">{{ $document->sop_number ?: '-' }}</span>
                            <span class="mx-1.5 text-slate-300">•</span>
                        @endif
                        {{ $isTemplate ? 'Lengkapi isi template. Saat disimpan, isian ini langsung menjadi template SOP yang dapat dipakai ulang.' : 'Lengkapi identitas SOP dan uraian kegiatan sesuai format dokumen SOP BPS.' }}
                    </p>
                </div>
                @if ($isEdit)
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.2em] {{ $statusClass[$document->status] ?? 'border-slate-200 bg-slate-50 text-slate-700' }}">
                            {{ strtoupper($statusLabel[$document->status] ?? $document->status ?? 'draft') }}
                        </span>
                        @if ($document->revision_number > 0)
                            <span class="inline-flex rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">
                                Revisi ke-{{ $document->revision_number }}
                            </span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="mt-5 flex flex-col gap-3 xl:flex-row xl:items-end">
                <div class="grid flex-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="template-loader">Load Template</label>
                        <select id="template-loader" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100">
                            <option value="">Pilih template</option>
                            @foreach ($templates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }}@if (data_get($template, 'team.display_name')) — {{ data_get($template, 'team.display_name') }}@endif</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="replace-search">Replace Text</label>
                        <input id="replace-search" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" placeholder="Teks yang dicari">
                    </div>
                    <div>
                        <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="replace-with">Pengganti</label>
                        <div class="flex gap-2">
                            <input id="replace-with" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" placeholder="Teks pengganti">
                            <button class="inline-flex shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-100" type="button" id="replace-button">Replace</button>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 xl:shrink-0">
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 transition hover:-translate-y-0.5 hover:border-slate-300 hover:bg-slate-50 disabled:translate-y-0 disabled:cursor-not-allowed disabled:opacity-60"
                        id="preview-view-button"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        <span id="preview-view-label">Lihat PDF</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-2xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-700 transition hover:-translate-y-0.5 hover:border-blue-300 hover:bg-blue-600 hover:text-white disabled:translate-y-0 disabled:cursor-not-allowed disabled:border-blue-100 disabled:bg-blue-100 disabled:text-blue-500"
                        id="preview-download-button"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M12 3v12"></path><path d="m7 10 5 5 5-5"></path><path d="M4 21h16"></path></svg>
                        <span id="preview-download-label">Unduh PDF</span>
                    </button>
                    <a href="{{ $isTemplate ? route('templates.index') : route('sop.activity', [$team, $activity]) }}" class="inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="m15 18-6-6 6-6"></path></svg>
                        {{ $isTemplate ? 'Kembali ke Daftar Template' : 'Kembali ke Daftar SOP' }}
                    </a>
                </div>
            </div>
        </section>

        <section class="rounded-[32px] border border-white/70 bg-white/90 p-4 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
            <div class="grid gap-3 md:grid-cols-2">
                <button
                    type="button"
                    class="step-button rounded-[24px] bg-slate-900 px-5 py-4 text-left text-sm font-semibold text-white shadow-lg shadow-slate-900/10 transition"
                    data-step-target="identity-step"
                >
                    <span class="block text-[11px] uppercase tracking-[0.25em] text-slate-300">Langkah 1</span>
                    <span class="mt-1 block text-lg text-white">Identitas SOP</span>
                </button>
                <button
                    type="button"
                    class="step-button rounded-[24px] border border-slate-200 bg-slate-50 px-5 py-4 text-left text-sm font-semibold text-slate-600 transition hover:bg-slate-100"
                    data-step-target="activity-step"
                >
                    <span class="block text-[11px] uppercase tracking-[0.25em] text-slate-400">Langkah 2</span>
                    <span class="mt-1 block text-lg text-slate-800">Uraian Kegiatan</span>
                </button>
            </div>
        </section>

        <div id="identity-step" class="step-panel space-y-6">
            <div class="overflow-hidden rounded-[32px] border border-white/70 bg-[#efefef] p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
                <div class="overflow-hidden border border-black bg-white">
                    <div class="flex flex-col lg:flex-row">
                        <div class="flex min-h-[294px] w-full flex-col items-center justify-center border-b border-black px-6 py-8 text-center lg:w-[58%] lg:border-b-0 lg:border-r">
                            @if ($logoBps)
                                <img src="{{ $logoBps }}" alt="Logo BPS" class="mb-4 h-20 w-auto">
                            @endif
                            <h3 class="text-[17px] font-black uppercase leading-tight text-slate-900">Badan Pusat Statistik</h3>
                            <h3 class="mt-1 text-[17px] font-black uppercase leading-tight text-slate-900">Kabupaten Gorontalo Utara</h3>
                            @if ($team)
                                <h3 class="mt-1 text-[17px] font-black uppercase leading-tight text-slate-900">Tim Statistik {{ strtoupper($team->display_name) }}</h3>
                            @endif
                        </div>

                        <div class="w-full lg:w-[42%]">
                            <div class="grid grid-cols-[34%_66%] border-b border-black">
                                <div class="border-r border-black bg-[#efefef] px-3 py-3 text-[12px] font-black uppercase">Nomor SOP</div>
                                <div class="px-2 py-1.5">
                                    <input name="sop_number" value="{{ old('sop_number', $document->sop_number) }}" class="h-8 w-full border border-slate-300 px-2 text-[12px] outline-none">
                                </div>
                            </div>
                            <div class="grid grid-cols-[34%_66%] border-b border-black">
                                <div class="border-r border-black bg-[#efefef] px-3 py-3 text-[12px] font-black uppercase">Tgl. Pembuatan</div>
                                <div class="px-2 py-1.5">
                                    <input type="date" name="creation_date" value="{{ old('creation_date', optional($document->creation_date)->format('Y-m-d')) }}" class="h-8 w-full border border-slate-300 px-2 text-[12px] outline-none">
                                </div>
                            </div>
                            <div class="grid grid-cols-[34%_66%] border-b border-black">
                                <div class="border-r border-black bg-[#efefef] px-3 py-3 text-[12px] font-black uppercase">Tgl. Revisi</div>
                                <div class="px-2 py-1.5">
                                    <input type="date" name="revision_date" value="{{ old('revision_date', optional($document->revision_date)->format('Y-m-d')) }}" class="h-8 w-full border border-slate-300 px-2 text-[12px] outline-none">
                                </div>
                            </div>
                            <div class="grid grid-cols-[34%_66%] border-b border-black">
                                <div class="border-r border-black bg-[#efefef] px-3 py-3 text-[12px] font-black uppercase">Tgl. Efektif</div>
                                <div class="px-2 py-1.5">
                                    <input type="date" name="effective_date" value="{{ old('effective_date', optional($document->effective_date)->format('Y-m-d')) }}" class="h-8 w-full border border-slate-300 px-2 text-[12px] outline-none">
                                </div>
                            </div>
                            <div class="grid min-h-[132px] grid-cols-[34%_66%] border-b border-black">
                                <div class="border-r border-black bg-[#efefef] px-3 py-3 text-[12px] font-black uppercase">Disahkan Oleh</div>
                                <div class="px-2 py-2">
                                    <div class="text-[11px] text-slate-500">Kepala Badan Pusat Statistik Kabupaten Gorontalo Utara</div>
                                    <input name="approval_position" value="{{ old('approval_position', $document->approval_position) }}" class="mt-2 h-8 w-full border border-slate-300 px-2 text-[12px] outline-none" placeholder="Jabatan pengesah">
                                    <div class="h-8"></div>
                                    <input name="approval_name" value="{{ old('approval_name', $document->approval_name) }}" class="mt-1 h-8 w-full border border-slate-300 px-2 text-center text-[12px] font-bold underline outline-none" placeholder="Nama pengesah">
                                    <input name="approval_nip" value="{{ old('approval_nip', $document->approval_nip) }}" class="mt-1 h-8 w-full border border-slate-300 px-2 text-center text-[12px] outline-none" placeholder="NIP">
                                </div>
                            </div>
                            <div class="grid grid-cols-[34%_66%]">
                                <div class="border-r border-black bg-[#efefef] px-3 py-3 text-[12px] font-black uppercase">Nama SOP</div>
                                <div class="px-2 py-1.5">
                                    <input name="title" value="{{ old('title', $document->title) }}" class="h-8 w-full border border-slate-300 px-2 text-[12px] font-bold outline-none" placeholder="Nama SOP">
                                </div>
                            </div>
                    </div>
                    </div>
                </div>

                <div class="grid border-x border-b border-black bg-white lg:grid-cols-2">
                    <div class="border-b border-black p-4 lg:border-b-0 lg:border-r">
                        <p class="text-[12px] font-black uppercase">Dasar Hukum:</p>
                        <textarea name="legal_basis_text" class="hidden">{{ old('legal_basis_text', implode(PHP_EOL, $document->legal_basis ?? [])) }}</textarea>
                        <div class="list-editor mt-3 space-y-2" data-list-editor="legal_basis_text" data-numbered="true"></div>
                        <button type="button" class="mt-2 text-sm font-medium text-blue-600" data-list-add="legal_basis_text">+ Tambah</button>
                    </div>
                    <div class="p-4">
                        <p class="text-[12px] font-black uppercase">Kualifikasi Pelaksana:</p>
                        <textarea name="executor_qualifications_text" class="hidden">{{ old('executor_qualifications_text', implode(PHP_EOL, $document->executor_qualifications ?? [])) }}</textarea>
                        <div class="list-editor mt-3 space-y-2" data-list-editor="executor_qualifications_text"></div>
                        <button type="button" class="mt-2 text-sm font-medium text-blue-600" data-list-add="executor_qualifications_text">+ Tambah</button>
                    </div>
                </div>
                <div class="grid border-x border-b border-black bg-white lg:grid-cols-2">
                    <div class="border-b border-black p-4 lg:border-b-0 lg:border-r">
                        <p class="text-[12px] font-black uppercase">Keterkaitan:</p>
                        <textarea name="related_documents_text" class="hidden">{{ old('related_documents_text', implode(PHP_EOL, $document->related_documents ?? [])) }}</textarea>
                        <div class="list-editor mt-3 space-y-2" data-list-editor="related_documents_text" data-numbered="true"></div>
                        <button type="button" class="mt-2 text-sm font-medium text-blue-600" data-list-add="related_documents_text">+ Tambah</button>
                    </div>
                    <div class="p-4">
                        <p class="text-[12px] font-black uppercase">Peralatan/Perlengkapan:</p>
                        <textarea name="equipment_text" class="hidden">{{ old('equipment_text', implode(PHP_EOL, $document->equipment ?? [])) }}</textarea>
                        <div class="list-editor mt-3 space-y-2" data-list-editor="equipment_text" data-numbered="true"></div>
                        <button type="button" class="mt-2 text-sm font-medium text-blue-600" data-list-add="equipment_text">+ Tambah</button>
                    </div>
                </div>
                <div class="grid border-x border-b border-black bg-white lg:grid-cols-2">
                    <div class="border-b border-black p-4 lg:border-b-0 lg:border-r">
                        <p class="text-[12px] font-black uppercase">Peringatan:</p>
                        <textarea name="warnings_text" class="hidden">{{ old('warnings_text', implode(PHP_EOL, $document->warnings ?? [])) }}</textarea>
                        <div class="list-editor mt-3 space-y-2" data-list-editor="warnings_text" data-numbered="true"></div>
                        <button type="button" class="mt-2 text-sm font-medium text-blue-600" data-list-add="warnings_text">+ Tambah</button>
                    </div>
                    <div class="p-4">
                        <p class="text-[12px] font-black uppercase">Pencatatan dan Pendataan:</p>
                        <textarea name="recording_text" class="hidden">{{ old('recording_text', implode(PHP_EOL, $document->recording ?? [])) }}</textarea>
                        <div class="list-editor mt-3 space-y-2" data-list-editor="recording_text" data-numbered="true"></div>
                        <button type="button" class="mt-2 text-sm font-medium text-blue-600" data-list-add="recording_text">+ Tambah</button>
                    </div>
                </div>

                <div class="border-x border-b border-black bg-white p-4">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <div>
                            <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="year">Tahun Dokumen</label>
                            <input id="year" name="year" value="{{ old('year', $document->year ?: now()->year) }}" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100">
                        </div>
                        <div>
                            <label class="mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500" for="notes">Catatan</label>
                            <textarea id="notes" name="notes" class="min-h-24 w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100">{{ old('notes', $document->notes) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="activity-step" class="step-panel hidden space-y-6">
            <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_460px]">
                <section class="min-w-0 overflow-hidden rounded-[32px] border border-white/70 bg-white/85 p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
                    <div>
                        <h3 class="mt-2 text-xl font-bold text-slate-900">Uraian Kegiatan</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-500">Susun langkah kegiatan SOP, pilih pelaksana dari daftar yang tersedia, lalu cek hasilnya langsung pada preview di samping.</p>
                    </div>
                    <div id="activity-rows" class="mt-6 space-y-5"></div>
                    <div class="mt-6 flex justify-center">
                        <button type="button" class="inline-flex items-center justify-center rounded-2xl bg-slate-900 px-5 py-3 text-sm font-semibold text-white transition hover:bg-slate-800" id="add-activity-row">Tambah Kegiatan</button>
                    </div>
                </section>

                <aside class="min-w-0 xl:block">
                    <div class="space-y-6 xl:sticky xl:top-[9.75rem] xl:max-h-[calc(100vh-11.75rem)] xl:overflow-y-auto xl:overflow-x-hidden xl:px-2">
                        <section class="overflow-hidden rounded-[32px] border border-white/70 bg-white/90 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
                            <div class="border-b border-slate-200 px-5 py-4">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-semibold uppercase tracking-[0.25em] text-blue-700">Master Pelaksana</p>
                                            <h3 class="truncate text-base font-bold text-slate-900">Daftar Pelaksana SOP</h3>
                                        </div>
                                    </div>
                                    <button type="button" id="master-executor-open-modal-direct" class="inline-flex shrink-0 items-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M9 9h6v6H9z"/></svg>
                                        Lihat Semua
                                    </button>
                                </div>
                                <div class="mt-3 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                                    <div class="relative">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                                        <input
                                            id="master-executor-input"
                                            class="w-full rounded-2xl border border-slate-200 bg-white py-2.5 pl-10 pr-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100"
                                            autocomplete="off"
                                            placeholder="Cari pelaksana: Ketua Tim, PCS, PMS, dll."
                                        >
                                        <div id="master-executor-menu" class="absolute z-20 mt-2 hidden max-h-64 w-full overflow-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-[0_25px_60px_-20px_rgba(15,23,42,0.35)]"></div>
                                    </div>
                                    <button type="button" id="add-master-executor-button" class="inline-flex items-center justify-center gap-1.5 rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-[0_15px_30px_-12px_rgba(37,99,235,0.7)] transition hover:from-blue-700 hover:to-indigo-700 active:scale-[0.98]">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
                                        Simpan
                                    </button>
                                </div>
                                <div id="master-executor-feedback" class="mt-3 hidden rounded-2xl px-4 py-3 text-sm font-medium"></div>
                            </div>
                            <div class="px-5 py-4">
                                <div class="flex items-center justify-between text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-500">
                                    <span>Tersimpan</span>
                                    <span id="master-executor-pill-total" class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-white px-2.5 py-0.5 text-xs font-bold text-blue-700">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg>
                                        <span id="master-executor-total-text">0</span>
                                    </span>
                                </div>
                                <div class="mt-3 max-h-36 overflow-auto rounded-2xl border border-blue-200/70 bg-white/90 p-3" id="master-executor-chips"></div>
                            </div>
                        </section>

                        <section class="overflow-hidden rounded-[32px] border border-white/70 bg-white/90 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
                            <div class="border-b border-slate-200 px-5 py-4">
                                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-blue-700">Preview Tabel PDF</p>
                                <h3 class="mt-1 text-lg font-bold text-slate-900">Tabel Uraian Kegiatan</h3>
                                <p class="mt-2 text-sm leading-6 text-slate-500">Preview ini menampilkan tabel keluaran PDF dari isian yang sedang Anda susun.</p>
                            </div>
                            <div id="activity-preview" class="h-[46vh] min-h-[200px] max-h-[85vh] resize-y overflow-auto px-5 py-5"></div>
                        </section>
                    </div>
                </aside>
            </div>
        </div>

        <section class="overflow-hidden rounded-[32px] border border-white/70 bg-white/90 p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
            <div class="grid gap-4 xl:grid-cols-[1.4fr_auto] xl:items-center">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.3em] text-blue-700">Aksi Dokumen</p>
                    <h3 class="mt-2 text-xl font-bold text-slate-900">{{ $document->title ?: 'SOP Tanpa Judul' }}</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-500">Aksi penutup lebih nyaman diletakkan di bawah agar pengguna menyelesaikan isi SOP lebih dulu, lalu menyimpan atau finalisasi di akhir.</p>
                </div>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                @if ($isTemplate)
                    <button type="button" class="inline-flex items-center justify-center rounded-2xl bg-slate-900 px-6 py-3 text-sm font-semibold text-white transition hover:bg-slate-800" data-submit-status="draft">Simpan Template</button>
                @else
                    <button type="button" class="inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-100" data-submit-status="{{ $document->status === 'revisi' ? 'revisi' : 'draft' }}">
                        {{ $document->status === 'revisi' ? 'Simpan Revisi' : 'Simpan Draft' }}
                    </button>
                    @if ($editorCanFinalize)
                        <button type="button" class="inline-flex items-center justify-center rounded-2xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-slate-800" data-submit-status="final">Finalisasi</button>
                    @else
                        <div class="group relative inline-block">
                            <span class="inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-400" title="Finalisasi hanya dapat dilakukan oleh Ketua Tim atau Admin">
                                <svg viewBox="0 0 24 24" class="mr-2 h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                Finalisasi
                            </span>
                            <span class="pointer-events-none absolute bottom-full left-0 z-30 mb-3 w-[24rem] max-w-[26rem] whitespace-normal rounded-2xl border border-slate-800 bg-slate-900 px-5 py-3 text-left text-xs font-semibold leading-6 text-white opacity-0 shadow-[0_20px_45px_-15px_rgba(15,23,42,0.6)] transition-opacity duration-150 group-hover:opacity-100">
                                Finalisasi SOP hanya dapat dilakukan oleh <strong>Ketua Tim</strong> atau <strong>Admin</strong>. Silakan hubungi ketua tim untuk memeriksa dan menyetujui SOP ini agar bisa diproses ke tahap Final.
                                <span class="absolute -bottom-1 left-10 h-3 w-3 rotate-45 border-b border-r border-slate-800 bg-slate-900"></span>
                            </span>
                        </div>
                    @endif
                @endif
            </div>

            @if ($isTemplate)
                <p class="mt-4 text-sm leading-6 text-slate-500">Saat disimpan, isian ini langsung menjadi template SOP yang dapat dipakai ulang dan tidak masuk sebagai SOP yang harus difinalisasi.</p>
            @endif
        </section>
    </form>

    <div id="master-executor-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/45 px-4 py-6">
        <div class="w-full max-w-3xl overflow-hidden rounded-[32px] border border-white/70 bg-white shadow-[0_30px_80px_-35px_rgba(15,23,42,0.35)]">
            <div class="flex items-start gap-4 border-b border-slate-200 px-6 pt-6">
                <div class="mt-1 shrink-0 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-[0_10px_25px_-10px_rgba(37,99,235,0.7)]">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <div class="min-w-0 flex-1 pb-5">
                    <div class="flex flex-wrap items-center gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.25em] text-blue-700">Master Pelaksana SOP</p>
                            <h3 class="mt-1 text-xl font-bold text-slate-900">Daftar Pelaksana Tersimpan</h3>
                        </div>
                        <span id="master-executor-modal-counter" class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">0 data</span>
                    </div>
                </div>
                <button type="button" id="close-master-executor-modal" class="mt-2 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-700">✕</button>
            </div>
            <div class="max-h-[70vh] overflow-auto px-6 py-6">
                <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <label for="master-executor-search" class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Cari Pelaksana</label>
                    <div class="relative sm:max-w-sm sm:flex-1">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        <input id="master-executor-search" type="search" placeholder="Ketik nama pelaksana untuk memfilter..." class="w-full rounded-2xl border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" />
                    </div>
                </div>
                <div id="master-executor-modal-list" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"></div>
            </div>
        </div>
    </div>

    <div id="master-warning-modal" class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-950/45 px-4 py-6">
        <div class="w-full max-w-xl overflow-hidden rounded-[32px] border border-white/70 bg-white shadow-[0_30px_80px_-35px_rgba(15,23,42,0.4)]">
            <div class="flex items-start gap-4 px-6 pt-7">
                <div class="mt-6 shrink-0 inline-flex h-14 w-14 items-center justify-center rounded-full bg-red-50">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-7 w-7 text-red-600"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                </div>
                <div class="min-w-0 flex-1 py-5">
                    <p id="master-warning-subtitle" class="text-xs font-semibold uppercase tracking-[0.25em] text-red-600">Peringatan</p>
                    <h3 id="master-warning-title" class="mt-2 text-xl font-bold text-slate-900">Tindakan tidak dapat dilanjutkan</h3>
                    <p id="master-warning-message" class="mt-3 text-sm leading-6 text-slate-600">Pesan peringatan akan ditampilkan di sini.</p>
                    <ul id="master-warning-usages" class="mt-4 hidden flex flex-wrap gap-2"></ul>
                </div>
                <button type="button" id="close-master-warning-modal" class="mt-5 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-700">✕</button>
            </div>
            <div class="flex justify-end gap-3 border-t border-slate-100 px-6 py-5">
                <button type="button" id="master-warning-ok" class="inline-flex items-center justify-center gap-2 rounded-2xl bg-slate-900 px-5 py-3 text-sm font-semibold text-white transition hover:bg-slate-800">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><polyline points="20 6 9 17 4 12"/></svg>
                    Mengerti
                </button>
            </div>
        </div>
    </div>

    @if ($isEdit)
        <section class="mt-6 overflow-hidden rounded-[32px] border border-white/70 bg-white/85 p-6 shadow-[0_30px_80px_-35px_rgba(15,23,42,0.24)] backdrop-blur">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                <div>
                    <h3 class="text-xl font-bold text-slate-900">Simpan Sebagai Template</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-500">Template dari SOP ini akan masuk ke menu template SOP untuk dipakai ulang.</p>
                </div>
                <form method="POST" action="{{ route('sop.save-template', $document) }}" class="grid gap-3 md:grid-cols-[1fr_1fr_auto]">
                    @csrf
                    <input name="template_name" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" placeholder="Nama template">
                    <input name="description" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100" placeholder="Deskripsi template">
                    <button class="inline-flex items-center justify-center rounded-2xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-slate-800" type="submit">Simpan Template</button>
                </form>
            </div>
        </section>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('sop-editor-form');
            const statusInput = document.getElementById('status_action');
            const executorsInput = document.getElementById('executors_json');
            const activitiesInput = document.getElementById('activities_json');
            const activityRows = document.getElementById('activity-rows');
            const activityPreview = document.getElementById('activity-preview');
            const masterExecutorChips = document.getElementById('master-executor-chips');
            const masterExecutorFeedback = document.getElementById('master-executor-feedback');
            const masterExecutorInput = document.getElementById('master-executor-input');
            const masterExecutorMenu = document.getElementById('master-executor-menu');
            const addMasterExecutorButton = document.getElementById('add-master-executor-button');
            const masterExecutorModal = document.getElementById('master-executor-modal');
            const masterExecutorModalList = document.getElementById('master-executor-modal-list');
            const closeMasterExecutorModal = document.getElementById('close-master-executor-modal');
            const masterExecutorSearch = document.getElementById('master-executor-search');
            let masterExecutorSearchTerm = '';
            const masterWarningModal = document.getElementById('master-warning-modal');
            const masterWarningTitle = document.getElementById('master-warning-title');
            const masterWarningSubtitle = document.getElementById('master-warning-subtitle');
            const masterWarningMessage = document.getElementById('master-warning-message');
            const masterWarningUsages = document.getElementById('master-warning-usages');
            const masterWarningOk = document.getElementById('master-warning-ok');
            const closeMasterWarningModal = document.getElementById('close-master-warning-modal');
            const closeWarningModal = () => {
                masterWarningModal?.classList.add('hidden');
                masterWarningModal?.classList.remove('flex');
            };
            const showMasterWarning = ({ title, subtitle, message, tone = 'error', usages = [] }) => {
                if (!masterWarningModal) return;
                if (masterWarningTitle) masterWarningTitle.textContent = title || 'Peringatan';
                if (masterWarningSubtitle) {
                    masterWarningSubtitle.textContent = subtitle || (tone === 'success' ? 'Berhasil' : 'Peringatan');
                    masterWarningSubtitle.className = `text-xs font-semibold uppercase tracking-[0.25em] ${tone === 'success' ? 'text-emerald-600' : tone === 'warning' ? 'text-amber-600' : 'text-red-600'}`;
                }
                if (masterWarningMessage) masterWarningMessage.textContent = message || '';
                if (masterWarningUsages) {
                    if (Array.isArray(usages) && usages.length > 0) {
                        masterWarningUsages.classList.remove('hidden');
                        masterWarningUsages.innerHTML = usages.slice(0, 8).map((usage) => {
                            let badgeTone = 'border-slate-200 bg-slate-50 text-slate-700';
                            if (String(usage).startsWith('[SOP]')) badgeTone = 'border-indigo-200 bg-indigo-50 text-indigo-800';
                            if (String(usage).startsWith('[Template]')) badgeTone = 'border-violet-200 bg-violet-50 text-violet-800';
                            if (String(usage).startsWith('[Kegiatan]')) badgeTone = 'border-amber-200 bg-amber-50 text-amber-900';
                            return `<li class="inline-flex items-center gap-2 rounded-full border ${badgeTone} px-3 py-1.5 text-xs font-semibold"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3 w-3 opacity-70"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>${escapeHtml(String(usage).slice(0, 90) + (String(usage).length > 90 ? '…' : ''))}</li>`;
                        }).join('') + (usages.length > 8 ? `<li class="inline-flex items-center rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600">+${usages.length - 8} lainnya</li>` : '');
                    } else {
                        masterWarningUsages.classList.add('hidden');
                        masterWarningUsages.innerHTML = '';
                    }
                }
                masterWarningModal.classList.remove('hidden');
                masterWarningModal.classList.add('flex');
            };
            const templateLoader = document.getElementById('template-loader');
            const replaceButton = document.getElementById('replace-button');
            const replaceSearch = document.getElementById('replace-search');
            const replaceWith = document.getElementById('replace-with');
            const previewViewButton = document.getElementById('preview-view-button');
            const previewViewLabel = document.getElementById('preview-view-label');
            const previewDownloadButton = document.getElementById('preview-download-button');
            const previewDownloadLabel = document.getElementById('preview-download-label');
            const templates = @json($templatesForJs);
            @php
                $storeExecutorUrl = $isTemplate ? route('templates.executor.store') : route('sop.executor.store', $team);
                $destroyExecutorUrlTemplate = $isTemplate ? route('templates.executor.destroy', '__SLUG__') : route('sop.executor.destroy', [$team, '__SLUG__']);
                $previewDownloadUrl = $isTemplate ? route('templates.preview-download') : route('sop.preview-download', [$team, $activity]);
            @endphp
            const storeExecutorUrl = @json($storeExecutorUrl);
            const destroyExecutorUrlTemplate = @json($destroyExecutorUrlTemplate);
            const previewDownloadUrl = @json($previewDownloadUrl);
            const csrfToken = @json(csrf_token());
            const listFieldNames = ['legal_basis_text', 'executor_qualifications_text', 'related_documents_text', 'equipment_text', 'warnings_text', 'recording_text'];

            const fieldClass = 'w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100';
            const areaClass = 'min-h-28 w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-4 focus:ring-blue-100';
            const labelClass = 'mb-2 block text-xs font-semibold uppercase tracking-[0.25em] text-slate-500';
            const subtleButtonClass = 'inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50';
            const nodeArrowClass = 'flex h-10 w-10 shrink-0 items-center justify-center self-center text-slate-300';
            const stepActive = ['bg-slate-900', 'text-white', 'shadow-lg', 'shadow-slate-900/10'];
            const stepInactive = ['border', 'border-slate-200', 'bg-slate-50', 'text-slate-600', 'hover:bg-slate-100'];

            let executors = @json($editorPayload['executors']);
            let activities = @json($editorPayload['activities']);

            const normalizeExecutorKey = (value) => String(value || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
            const splitLines = (value) => String(value || '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
            const splitLinesPreserveEmpty = (value) => String(value || '').split(/\r?\n/).map((line) => line.trim());

            const emptyActivity = () => ({
                name: '',
                flow_nodes: [],
                selected_executor_keys: [],
                performers: {},
                quality_requirements: [],
                duration: '',
                outputs: [],
                notes: '',
                _collapsed: true,
            });

            const ensureActivityState = (row) => {
                const legacyNodes = Object.entries(row.performers || {}).map(([executorKey, performer]) => ({
                    executor_key: executorKey,
                    type: performer?.type || '',
                    label: performer?.type === 'decision' ? (performer?.label || '') : '',
                    yes_target: performer?.type === 'decision' ? (performer?.yes_target || '') : '',
                    no_target: performer?.type === 'decision' ? (performer?.no_target || '') : '',
                    yes_target_executor_key: performer?.type === 'decision' ? (performer?.yes_target_executor_key || '') : '',
                    no_target_executor_key: performer?.type === 'decision' ? (performer?.no_target_executor_key || '') : '',
                }));

                row.flow_nodes = Array.isArray(row.flow_nodes) ? row.flow_nodes : legacyNodes;
                row.flow_nodes = row.flow_nodes
                    .map((node) => {
                        const executorKey = normalizeExecutorKey(node.executor_key);
                        const type = String(node.type || '').trim();

                        if (!executorKey || !type || !executors.some((executor) => executor.key === executorKey)) {
                            return null;
                        }

                        return {
                            executor_key: executorKey,
                            type,
                            label: type === 'decision' ? String(node.label || '').trim() : '',
                            yes_target: type === 'decision' && Number(node.yes_target) > 0 ? Number(node.yes_target) : '',
                            no_target: type === 'decision' && Number(node.no_target) > 0 ? Number(node.no_target) : '',
                            yes_target_executor_key: type === 'decision' ? normalizeExecutorKey(node.yes_target_executor_key || '') : '',
                            no_target_executor_key: type === 'decision' ? normalizeExecutorKey(node.no_target_executor_key || '') : '',
                        };
                    })
                    .filter(Boolean);

                row.selected_executor_keys = [...new Set(row.flow_nodes.map((node) => node.executor_key))];
                row.performers = Object.fromEntries(
                    row.selected_executor_keys.map((key) => {
                        const node = row.flow_nodes.find((item) => item.executor_key === key);
                        return [key, {
                            type: node?.type || '',
                            label: node?.type === 'decision' ? (node?.label || '') : '',
                            yes_target: node?.type === 'decision' ? (node?.yes_target || '') : '',
                            no_target: node?.type === 'decision' ? (node?.no_target || '') : '',
                            yes_target_executor_key: node?.type === 'decision' ? (node?.yes_target_executor_key || '') : '',
                            no_target_executor_key: node?.type === 'decision' ? (node?.no_target_executor_key || '') : '',
                        }];
                    })
                );
            };

            const serialize = () => {
                executorsInput.value = JSON.stringify(executors);
                activitiesInput.value = JSON.stringify(activities);
            };

            const filenameFromDisposition = (value) => {
                const match = String(value || '').match(/filename\*?=(?:UTF-8''|")?([^";]+)/i);
                return match ? decodeURIComponent(match[1].replace(/"/g, '')) : null;
            };

            const syncActivitiesFromDom = () => {
                activities = activities.map((row, index) => {
                    const nextRow = {
                        ...row,
                        flow_nodes: Array.isArray(row.flow_nodes) ? row.flow_nodes.map((node) => ({ ...node })) : [],
                    };

                    const rowNameField = activityRows.querySelector(`[data-row-name="${index}"]`);
                    const rowQualityField = activityRows.querySelector(`[data-row-quality="${index}"]`);
                    const rowDurationField = activityRows.querySelector(`[data-row-duration="${index}"]`);
                    const rowOutputField = activityRows.querySelector(`[data-row-output="${index}"]`);
                    const rowNotesField = activityRows.querySelector(`[data-row-notes="${index}"]`);

                    if (rowNameField) {
                        nextRow.name = rowNameField.value;
                    }

                    if (rowQualityField) {
                        nextRow.quality_requirements = splitLines(rowQualityField.value);
                    }

                    if (rowDurationField) {
                        nextRow.duration = rowDurationField.value;
                    }

                    if (rowOutputField) {
                        nextRow.outputs = splitLines(rowOutputField.value);
                    }

                    if (rowNotesField) {
                        nextRow.notes = rowNotesField.value;
                    }

                    nextRow.flow_nodes = nextRow.flow_nodes.map((node, nodeIndex) => {
                        const executorField = activityRows.querySelector(`[data-node-executor="${index}"][data-node-index="${nodeIndex}"]`);
                        const typeField = activityRows.querySelector(`[data-node-type="${index}"][data-node-index="${nodeIndex}"]`);
                        const labelField = activityRows.querySelector(`[data-node-label="${index}"][data-node-index="${nodeIndex}"]`);
                        const yesTargetField = activityRows.querySelector(`[data-node-yes-target="${index}"][data-node-index="${nodeIndex}"]`);
                        const noTargetField = activityRows.querySelector(`[data-node-no-target="${index}"][data-node-index="${nodeIndex}"]`);
                        const yesTargetExecutorField = activityRows.querySelector(`[data-node-yes-target-executor="${index}"][data-node-index="${nodeIndex}"]`);
                        const noTargetExecutorField = activityRows.querySelector(`[data-node-no-target-executor="${index}"][data-node-index="${nodeIndex}"]`);
                        const nextType = typeField ? String(typeField.value || '').trim() : String(node.type || '').trim();

                        return {
                            ...node,
                            executor_key: executorField ? executorField.value : node.executor_key,
                            type: nextType,
                            label: nextType === 'decision' ? String(labelField?.value || '').trim() : '',
                            yes_target: nextType === 'decision' && yesTargetField?.value ? Number(yesTargetField.value) : '',
                            no_target: nextType === 'decision' && noTargetField?.value ? Number(noTargetField.value) : '',
                            yes_target_executor_key: nextType === 'decision' ? normalizeExecutorKey(yesTargetExecutorField?.value || '') : '',
                            no_target_executor_key: nextType === 'decision' ? normalizeExecutorKey(noTargetExecutorField?.value || '') : '',
                        };
                    });

                    return nextRow;
                });
            };

            const syncFormStateBeforeSubmit = () => {
                listFieldNames.forEach((fieldName) => syncListField(fieldName));
                syncActivitiesFromDom();
                activities.forEach((row) => ensureActivityState(row));
                serialize();
            };

            const syncListField = (fieldName) => {
                const hiddenField = document.querySelector(`[name="${fieldName}"]`);
                const container = document.querySelector(`[data-list-editor="${fieldName}"]`);

                if (!hiddenField || !container) {
                    return;
                }

                hiddenField.value = [...container.querySelectorAll('[data-list-item-input]')]
                    .map((input) => input.value.trim())
                    .filter(Boolean)
                    .join('\n');
            };

            const renderListEditor = (fieldName) => {
                const hiddenField = document.querySelector(`[name="${fieldName}"]`);
                const container = document.querySelector(`[data-list-editor="${fieldName}"]`);

                if (!hiddenField || !container) {
                    return;
                }

                const numbered = container.dataset.numbered === 'true';
                const values = splitLinesPreserveEmpty(hiddenField.value);
                const rows = values.length ? values : [''];

                container.innerHTML = rows.map((value, index) => `
                    <div class="flex items-start gap-2">
                        ${numbered ? `<div class="w-5 pt-2 text-right text-[12px] text-slate-500">${index + 1}.</div>` : ''}
                        <input type="text" value="${value.replace(/"/g, '&quot;')}" class="h-8 w-full min-w-0 border border-slate-300 px-2 text-[12px] outline-none" data-list-item-input data-list-field="${fieldName}">
                        <button type="button" class="h-8 w-8 shrink-0 text-red-500" data-remove-list-item="${fieldName}" data-remove-index="${index}">x</button>
                    </div>
                `).join('');

                container.querySelectorAll('[data-list-item-input]').forEach((input) => {
                    input.addEventListener('input', () => syncListField(fieldName));
                });

                container.querySelectorAll('[data-remove-list-item]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const nextValues = splitLinesPreserveEmpty(hiddenField.value);
                        nextValues.splice(Number(button.dataset.removeIndex), 1);
                        hiddenField.value = nextValues.join('\n');
                        renderListEditor(fieldName);
                    });
                });
            };

            const renderListEditors = () => {
                listFieldNames.forEach((fieldName) => renderListEditor(fieldName));
            };

            const escapeHtml = (value) => String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            const executorSearchResultsMarkup = (query = '') => {
                const keyword = query.trim().toLowerCase();
                const filtered = executors.filter((executor) => executor.label.toLowerCase().includes(keyword));

                return filtered.length
                    ? filtered.map((executor) => `
                        <button
                            type="button"
                            class="flex w-full items-center rounded-xl px-3 py-2 text-left text-sm text-slate-600 transition hover:bg-blue-50 hover:text-blue-700"
                            data-executor-value="${escapeHtml(executor.label)}"
                        >
                            ${escapeHtml(executor.label)}
                        </button>
                    `).join('')
                    : '<div class="rounded-xl px-3 py-2 text-sm text-slate-400">Tidak ada pelaksana yang cocok.</div>';
            };

            const openMasterExecutorModalDirect = () => {
                masterExecutorModal?.classList.remove('hidden');
                masterExecutorModal?.classList.add('flex');
                if (masterExecutorSearch) {
                    masterExecutorSearch.value = masterExecutorSearchTerm;
                    masterExecutorSearch.focus();
                }
            };

            const renderMasterExecutorPanel = () => {
                if (!masterExecutorChips) {
                    return;
                }

                const total = executors.length;

                const countBadge = document.getElementById('master-executor-count-badge');
                if (countBadge) countBadge.textContent = `${total} pelaksana`;
                const totalText = document.getElementById('master-executor-total-text');
                if (totalText) totalText.textContent = String(total);
                const modalCounter = document.getElementById('master-executor-modal-counter');
                if (modalCounter) modalCounter.textContent = `${total} data`;

                masterExecutorChips.innerHTML = executors.length
                    ? `
                        <div class="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                            ${executors.slice(0, 4).map((executor) => `<div class="truncate rounded-full border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700" title="${escapeHtml(executor.label)}">${escapeHtml(executor.label)}</div>`).join('')}
                            ${executors.length > 4 ? `<button type="button" id="open-master-executor-modal" class="shrink-0 rounded-full border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Lihat lainnya (${executors.length - 4})</button>` : ''}
                        </div>
                    `
                    : '<span class="text-sm text-slate-500">Belum ada pelaksana tersimpan.</span>';

                if (masterExecutorModalList) {
                    const needle = String(masterExecutorSearchTerm || '').trim().toLowerCase();
                    const filtered = needle === ''
                        ? executors
                        : executors.filter((e) => String(e.label || '').toLowerCase().includes(needle) || String(e.key || '').toLowerCase().includes(needle));

                    if (!filtered.length) {
                        masterExecutorModalList.innerHTML = `
                            <div class="col-span-full flex flex-col items-center gap-3 rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="h-8 w-8 text-slate-400"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                                <div>
                                    <p class="text-sm font-semibold text-slate-700">Tidak ditemukan pelaksana yang cocok.</p>
                                    <p class="mt-1 text-xs text-slate-500">Coba kata kunci lain atau simpan pelaksana baru melalui input di editor.</p>
                                </div>
                            </div>
                        `;
                    } else {
                        masterExecutorModalList.innerHTML = filtered.map((executor) => `
                            <div class="group flex items-center gap-2 rounded-2xl border border-blue-200 bg-blue-50 px-4 py-3">
                                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-blue-700" title="${escapeHtml(executor.label)}">${escapeHtml(executor.label)}</span>
                                <button type="button" data-master-delete-executor="${escapeAttr(executor.key)}" class="shrink-0 inline-flex h-8 w-8 items-center justify-center rounded-full border border-transparent text-red-500 opacity-100 transition hover:border-red-200 hover:bg-red-50 hover:text-red-700 md:opacity-0 md:group-hover:opacity-100 focus:opacity-100" title="Hapus pelaksana ini dari master">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                                </button>
                            </div>
                        `).join('');
                    }
                }

                document.getElementById('open-master-executor-modal')?.addEventListener('click', openMasterExecutorModalDirect);
                document.getElementById('master-executor-open-modal-direct')?.addEventListener('click', openMasterExecutorModalDirect);
            };

            const escapeAttr = (value) => String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');

            const renderMasterExecutorResults = (query = '') => {
                if (!masterExecutorMenu) {
                    return;
                }

                masterExecutorMenu.innerHTML = executorSearchResultsMarkup(query);
            };

            const setMasterExecutorFeedback = (message = '', tone = 'info') => {
                if (!masterExecutorFeedback) {
                    return;
                }

                if (!message) {
                    masterExecutorFeedback.className = 'mt-3 hidden rounded-2xl px-4 py-3 text-sm font-medium';
                    masterExecutorFeedback.textContent = '';
                    return;
                }

                const toneClass = tone === 'success'
                    ? 'mt-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700'
                    : tone === 'error'
                        ? 'mt-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700'
                        : 'mt-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-700';

                masterExecutorFeedback.className = toneClass;
                masterExecutorFeedback.textContent = message;
            };

            closeMasterExecutorModal?.addEventListener('click', () => {
                masterExecutorModal?.classList.add('hidden');
                masterExecutorModal?.classList.remove('flex');
            });

            closeMasterWarningModal?.addEventListener('click', closeWarningModal);
            masterWarningOk?.addEventListener('click', closeWarningModal);
            masterWarningModal?.addEventListener('click', (event) => {
                if (event.target === masterWarningModal) closeWarningModal();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && masterWarningModal && !masterWarningModal.classList.contains('hidden')) {
                    closeWarningModal();
                }
            });

            masterExecutorSearch?.addEventListener('input', (event) => {
                masterExecutorSearchTerm = String(event.target?.value || '');
                renderMasterExecutorPanel();
            });

            masterExecutorModalList?.addEventListener('click', async (event) => {
                const deleteBtn = event.target.closest('[data-master-delete-executor]');
                if (!deleteBtn) return;
                const targetKey = String(deleteBtn.dataset.masterDeleteExecutor || '').trim();
                if (!targetKey) return;

                const inUseNodes = [];
                activities.forEach((row, rowIndex) => {
                    (row.flow_nodes || []).forEach((node) => {
                        if (String(node.executor_key || '') === targetKey) {
                            inUseNodes.push({ rowIndex, label: row.name || `Kegiatan ${rowIndex + 1}` });
                        }
                        if (String(node.yes_target_executor_key || '') === targetKey) {
                            inUseNodes.push({ rowIndex, label: `Target Ya - ${row.name || `Kegiatan ${rowIndex + 1}`}` });
                        }
                        if (String(node.no_target_executor_key || '') === targetKey) {
                            inUseNodes.push({ rowIndex, label: `Target Tidak - ${row.name || `Kegiatan ${rowIndex + 1}`}` });
                        }
                    });
                });

                const targetLabel = executors.find((e) => String(e.key) === targetKey)?.label || targetKey;
                if (inUseNodes.length > 0) {
                    const usageMsg = `Pelaksana "${targetLabel}" tidak dapat dihapus karena masih digunakan pada kegiatan SOP yang sedang Anda buka. Hapus terlebih dahulu pemakaiannya pada kegiatan di bawah.`;
                    const usageList = inUseNodes.map((u) => `[Kegiatan] ${u.label}`);
                    setMasterExecutorFeedback(usageMsg, 'error');
                    showMasterWarning({
                        title: 'Pelaksana Tidak Dapat Dihapus',
                        subtitle: 'Masih Digunakan',
                        tone: 'error',
                        message: usageMsg,
                        usages: usageList,
                    });
                    return;
                }

                if (deleteBtn.dataset.pending === '1') return;
                deleteBtn.dataset.pending = '1';

                const confirmMsg = `Anda yakin menghapus pelaksana "${targetLabel}" dari daftar master? Sistem juga akan memeriksa apakah pelaksana ini digunakan di SOP lain sebelum menghapus.`;

                const executeDelete = async () => {
                    try {
                        const url = destroyExecutorUrlTemplate.replace('__SLUG__', encodeURIComponent(targetKey));
                        const response = await fetch(url, {
                            method: 'DELETE',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        const result = await response.json().catch(() => ({ message: response.ok ? 'Berhasil dihapus.' : 'Gagal menghapus pelaksana.' }));

                        if (!response.ok) {
                            const err = new Error(result.message || 'Gagal menghapus pelaksana dari master.');
                            err.usages = Array.isArray(result.usages) ? result.usages : [];
                            throw err;
                        }

                        executors = executors.filter((e) => String(e.key) !== targetKey);
                        setMasterExecutorFeedback(result.message || `Pelaksana "${targetLabel}" dihapus dari master.`, 'success');
                        renderAll();
                    } catch (error) {
                        const msg = error.message || 'Gagal menghapus pelaksana dari master.';
                        const usages = (typeof error === 'object' && error?.usages) || [];
                        setMasterExecutorFeedback(msg, 'error');
                        showMasterWarning({
                            title: 'Pelaksana Tidak Dapat Dihapus',
                            subtitle: 'Gagal Hapus',
                            tone: 'error',
                            message: msg,
                            usages: usages,
                        });
                    } finally {
                        deleteBtn?.removeAttribute('data-pending');
                    }
                };

                window.dispatchEvent(new CustomEvent('confirm-delete', {
                    detail: {
                        title: 'Hapus Pelaksana dari Master',
                        message: confirmMsg,
                        form: { submit: () => { executeDelete(); } }
                    }
                }));
            });

            masterExecutorModal?.addEventListener('click', (event) => {
                if (event.target === masterExecutorModal) {
                    masterExecutorModal.classList.add('hidden');
                    masterExecutorModal.classList.remove('flex');
                }
            });

            const activityTargetLabel = (target, executorKey = '') => {
                const number = Number(target);
                if (number <= 0) {
                    return '-';
                }

                const activity = activities[number - 1];
                if (!activity) {
                    return `Kegiatan ${number}`;
                }

                const selectedNodeLabel = selectedTargetNodeLabel(target, executorKey);
                if (selectedNodeLabel) {
                    return `Kegiatan ${number} -> ${selectedNodeLabel}`;
                }

                const firstNode = Array.isArray(activity.flow_nodes) ? activity.flow_nodes[0] : null;
                const executorLabel = firstNode
                    ? (executors.find((executor) => executor.key === firstNode.executor_key)?.label || firstNode.executor_key)
                    : null;

                return executorLabel
                    ? `Kegiatan ${number} -> ${executorLabel}`
                    : `Kegiatan ${number}`;
            };

            const activityTargetNodeOptions = (target) => {
                const activity = activities[Number(target) - 1];
                if (!activity || !Array.isArray(activity.flow_nodes)) {
                    return [];
                }

                return activity.flow_nodes
                    .filter((node) => node && node.executor_key)
                    .map((node, nodeIndex) => ({
                        key: normalizeExecutorKey(node.executor_key),
                        label: `Node ${nodeIndex + 1} - ${executors.find((executor) => executor.key === node.executor_key)?.label || node.executor_key}`,
                    }))
                    .filter((option, optionIndex, allOptions) => option.key && allOptions.findIndex((item) => item.key === option.key) === optionIndex);
            };

            const selectedTargetNodeLabel = (target, executorKey) => {
                const options = activityTargetNodeOptions(target);
                const selected = options.find((option) => option.key === normalizeExecutorKey(executorKey));
                return selected ? selected.label : '';
            };

            const renderCombobox = (options, selectedValue, placeholder, dataAttr, dataAttrValue, nodeIndex) => {
                const selected = options.find((opt) => String(opt.key) === String(selectedValue));
                const displayValue = selected ? selected.label : '';
                const sanitizedPlaceholder = (placeholder || 'Pilih...').replace(/"/g, '&quot;');
                const sanitizedDisplay = (displayValue || '').replace(/"/g, '&quot;');
                const optionsHtml = options.map((opt) => {
                    const isSelected = String(opt.key) === String(selectedValue);
                    return `<button type="button" class="w-full text-left px-3 py-2 text-sm rounded-xl transition ${isSelected ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-slate-700 hover:bg-slate-100'}" data-cb-option="${String(opt.key).replace(/"/g, '&quot;')}" data-cb-label="${String(opt.label).replace(/"/g, '&quot;')}">${escapeHtml(opt.label)}</button>`;
                }).join('');

                return `
                    <div class="relative" data-combobox="${dataAttr}" data-combobox-value="${dataAttrValue}" data-combobox-node="${nodeIndex}">
                        <div class="relative">
                            <input type="text"
                                class="${fieldClass} pr-10"
                                data-cb-input
                                placeholder="${sanitizedPlaceholder}"
                                value="${sanitizedDisplay}"
                                autocomplete="off">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"><polyline points="6 9 12 15 18 9"/></svg>
                        </div>
                        <input type="hidden"
                            data-node-${dataAttr}="${dataAttrValue}"
                            data-node-index="${nodeIndex}"
                            value="${String(selectedValue || '').replace(/"/g, '&quot;')}">
                        <div data-cb-list class="absolute z-30 mt-2 hidden max-h-60 w-full overflow-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-[0_25px_60px_-20px_rgba(15,23,42,0.35)]">
                            ${optionsHtml || '<div class="px-3 py-2 text-xs text-slate-400">Tidak ada pilihan</div>'}
                        </div>
                    </div>
                `;
            };

            const shapePreviewMarkup = (type, label = '') => {
                if (type === 'decision') {
                    return `
                        <div class="relative flex h-16 w-16 items-center justify-center">
                            <div class="absolute inset-1 rotate-45 rounded-sm border border-slate-400 bg-white"></div>
                            <span class="relative z-10 max-w-[42px] text-center text-[9px] font-semibold leading-tight text-slate-700">${escapeHtml(label || 'Keputusan')}</span>
                        </div>
                    `;
                }

                if (type === 'start' || type === 'end') {
                    return '<div class="h-8 w-16 rounded-full border border-slate-400 bg-white"></div>';
                }

                if (type === 'process') {
                    return '<div class="h-10 w-20 rounded-sm border border-slate-400 bg-white"></div>';
                }

                return '<div class="h-8 w-16 rounded-sm border border-dashed border-slate-300 bg-slate-50"></div>';
            };

            const renderActivityPreview = () => {
                if (!activityPreview) {
                    return;
                }

                if (!activities.length) {
                    activityPreview.innerHTML = `
                        <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-500">
                            Tambahkan kegiatan untuk melihat preview alur dan tabel hasil PDF.
                        </div>
                    `;
                    return;
                }

                const usedPreviewKeys = [];
                activities.forEach((row) => {
                    (row.flow_nodes || []).forEach((node) => {
                        const k = String(node.executor_key || '').trim();
                        if (k && !usedPreviewKeys.includes(k)) usedPreviewKeys.push(k);
                    });
                });
                let previewExecutors = executors;
                if (usedPreviewKeys.length > 0) {
                    const byKey = {};
                    executors.forEach((e) => { byKey[String(e.key)] = e; });
                    previewExecutors = usedPreviewKeys.map((key) => byKey[key] || { key: String(key), label: String(key) });
                }

                const executorHeaders = previewExecutors.length
                    ? previewExecutors.map((executor) => `<th class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">${escapeHtml(executor.label)}</th>`).join('')
                    : '<th class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Pelaksana</th>';

                const bodyRows = activities.map((row, index) => {
                    const firstNodeByExecutor = {};
                    (row.flow_nodes || []).forEach((node) => {
                        if (!firstNodeByExecutor[node.executor_key]) {
                            firstNodeByExecutor[node.executor_key] = node;
                        }
                    });

                    const executorCells = (previewExecutors.length ? previewExecutors : [{ key: 'executor', label: 'Pelaksana' }]).map((executor) => {
                        const node = firstNodeByExecutor[executor.key];
                        return `
                            <td class="border border-slate-300 px-2 py-2">
                                <div class="flex min-h-[42px] items-center justify-center">
                                    ${node ? `${shapePreviewMarkup(node.type, node.label)}` : ''}
                                </div>
                            </td>
                        `;
                    }).join('');

                    return `
                        <tr>
                            <td class="border border-slate-300 px-2 py-2 text-center text-[11px]">${index + 1}</td>
                            <td class="border border-slate-300 px-2 py-2 text-[11px] leading-5">${escapeHtml(row.name || '-')}</td>
                            ${executorCells}
                            <td class="border border-slate-300 px-2 py-2 text-[11px] leading-5">${(row.quality_requirements || []).map(escapeHtml).join('<br>')}</td>
                            <td class="border border-slate-300 px-2 py-2 text-center text-[11px]">${escapeHtml(row.duration || '-')}</td>
                            <td class="border border-slate-300 px-2 py-2 text-[11px] leading-5">${(row.outputs || []).map(escapeHtml).join('<br>')}</td>
                            <td class="border border-slate-300 px-2 py-2 text-[11px] leading-5">${escapeHtml(row.notes || '-')}</td>
                        </tr>
                    `;
                }).join('');

                activityPreview.innerHTML = `
                    <div>
                        <div class="overflow-auto rounded-2xl border border-slate-200 bg-white">
                            <table class="min-w-[820px] border-collapse text-left">
                                <thead>
                                    <tr>
                                        <th rowspan="2" class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">No</th>
                                        <th rowspan="2" class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Kegiatan</th>
                                        <th colspan="${Math.max(previewExecutors.length, 1)}" class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Pelaksana</th>
                                        <th colspan="3" class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Mutu Baku</th>
                                        <th rowspan="2" class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Keterangan</th>
                                    </tr>
                                    <tr>
                                        ${executorHeaders}
                                        <th class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Kelengkapan</th>
                                        <th class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Waktu</th>
                                        <th class="border border-slate-300 bg-slate-50 px-2 py-2 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">Output</th>
                                    </tr>
                                </thead>
                                <tbody>${bodyRows}</tbody>
                            </table>
                        </div>
                    </div>
                `;
            };

            const renderActivities = () => {
                activityRows.innerHTML = '';

                activities.forEach((row, index) => {
                    ensureActivityState(row);

                    const flowNodeMarkup = (row.flow_nodes || []).map((node, nodeIndex) => {
                        const executor = executors.find((item) => item.key === node.executor_key);
                        const shapeMarkup = node.type === 'decision'
                            ? `
                                <div class="relative flex h-20 w-20 items-center justify-center self-center">
                                    <div class="absolute inset-2 rotate-45 rounded-sm border border-slate-400 bg-white"></div>
                                    <span class="relative z-10 max-w-[56px] text-center text-[10px] font-semibold leading-tight text-slate-700">${node.label || 'Keputusan'}</span>
                                </div>
                            `
                            : (node.type === 'start' || node.type === 'end')
                                ? '<div class="h-10 w-20 self-center rounded-full border border-slate-400 bg-white"></div>'
                                : '<div class="h-12 w-24 self-center rounded-sm border border-slate-400 bg-white"></div>';

                        const card = `
                            <div class="min-w-0 shrink basis-[200px] rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:basis-[220px]">
                                <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2">
                                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Node ${nodeIndex + 1}</p>
                                    <button type="button" title="Hapus node" aria-label="Hapus node" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-red-200 bg-red-50 text-red-600 transition hover:bg-red-100" data-remove-node="${index}" data-node-index="${nodeIndex}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg></button>
                                </div>
                                <div class="mt-3 flex flex-col gap-3">
                                    ${shapeMarkup}
                                </div>
                                <div class="mt-3">
                                    <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-500">Pelaksana</label>
                                    ${renderCombobox(executors, node.executor_key, 'Pilih pelaksana', 'executor', index, nodeIndex)}
                                </div>
                                <div class="mt-3">
                                    <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-500">Shape</label>
                                    <select class="${fieldClass}" data-node-type="${index}" data-node-index="${nodeIndex}">
                                        <option value="">Kosong</option>
                                        <option value="start" ${node.type === 'start' ? 'selected' : ''}>Start</option>
                                        <option value="process" ${node.type === 'process' ? 'selected' : ''}>Proses</option>
                                        <option value="decision" ${node.type === 'decision' ? 'selected' : ''}>Decision</option>
                                        <option value="end" ${node.type === 'end' ? 'selected' : ''}>End</option>
                                    </select>
                                </div>
                                ${node.type === 'decision'
                                    ? `
                                        <div class="mt-3">
                                            <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-500">Teks Decision</label>
                                            <input class="${fieldClass}" value="${(node.label || '').replace(/"/g, '&quot;')}" data-node-label="${index}" data-node-index="${nodeIndex}" placeholder="Teks di dalam decision">
                                        </div>
                                        <div class="mt-3 grid gap-3">
                                            <div>
                                                <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-emerald-600">Jika Ya Ke</label>
                                                <select class="${fieldClass}" data-node-yes-target="${index}" data-node-index="${nodeIndex}">
                                                    <option value="">Pilih kegiatan tujuan</option>
                                                    ${activities.map((_, activityIndex) => `<option value="${activityIndex + 1}" ${Number(node.yes_target) === activityIndex + 1 ? 'selected' : ''}>Kegiatan ${activityIndex + 1}</option>`).join('')}
                                                </select>
                                                ${activityTargetNodeOptions(node.yes_target).length > 1 ? `
                                                    <div class="mt-3">
                                                        <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-emerald-600">Node Tujuan Ya</label>
                                                        ${renderCombobox(activityTargetNodeOptions(node.yes_target), node.yes_target_executor_key, 'Pilih node tujuan', 'yes-target-executor', index, nodeIndex)}
                                                    </div>
                                                ` : ''}
                                            </div>
                                            <div>
                                                <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-rose-600">Jika Tidak Ke</label>
                                                <select class="${fieldClass}" data-node-no-target="${index}" data-node-index="${nodeIndex}">
                                                    <option value="">Pilih kegiatan tujuan</option>
                                                    ${activities.map((_, activityIndex) => `<option value="${activityIndex + 1}" ${Number(node.no_target) === activityIndex + 1 ? 'selected' : ''}>Kegiatan ${activityIndex + 1}</option>`).join('')}
                                                </select>
                                                ${activityTargetNodeOptions(node.no_target).length > 1 ? `
                                                    <div class="mt-3">
                                                        <label class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.2em] text-rose-600">Node Tujuan Tidak</label>
                                                        ${renderCombobox(activityTargetNodeOptions(node.no_target), node.no_target_executor_key, 'Pilih node tujuan', 'no-target-executor', index, nodeIndex)}
                                                    </div>
                                                ` : ''}
                                            </div>
                                        </div>
                                    `
                                    : ''
                                }
                                <div class="mt-3 rounded-2xl bg-slate-50 px-3 py-2 text-xs text-slate-500">${executor ? executor.label : 'Pilih pelaksana untuk node ini.'}</div>
                            </div>
                        `;

                        if (nodeIndex >= row.flow_nodes.length - 1) {
                            return card;
                        }

                        return `${card}<div class="${nodeArrowClass}"><svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M5 12H19" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="M13 6L19 12L13 18" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></div>`;
                    }).join('') || '<div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-500">Belum ada node pada kegiatan ini. Tambahkan node sesuai urutan alur.</div>';

                    const collapsed = row._collapsed !== false;
                    const wrapper = document.createElement('div');
                    wrapper.className = 'activity-item rounded-[28px] border border-slate-200 bg-[linear-gradient(180deg,#ffffff_0%,#f8fbff_100%)] shadow-sm';
                    wrapper.dataset.activityIndex = String(index);
                    wrapper.innerHTML = `
                        <div class="activity-header flex items-start justify-between gap-3 px-5 py-4">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="activity-drag-handle mt-1 inline-flex text-slate-300 transition hover:text-slate-500" title="Tarik untuk memindah kegiatan" draggable="true" data-drag-handle="${index}">
                                    <svg viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>
                                </span>
                                <button type="button" title="${collapsed ? 'Buka kegiatan' : 'Tutup kegiatan'}" aria-label="Buka atau tutup kegiatan" class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100" data-collapse-row="${index}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 transition-transform ${collapsed ? '-rotate-90' : ''}"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                                <div class="min-w-0 select-none">
                                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-700">Langkah ${index + 1}</p>
                                    <h4 class="mt-1 max-w-[42ch] truncate text-lg font-semibold text-slate-900" data-row-title="${index}">${escapeHtml(row.name || 'Kegiatan SOP')}</h4>
                                </div>
                            </div>
                            <div class="activity-toolbar flex shrink-0 items-center gap-1.5">
                                <button type="button" title="Naikkan kegiatan" aria-label="Naikkan kegiatan" class="flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40" data-move-row="${index}" data-move-dir="up" ${index === 0 ? 'disabled' : ''}>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
                                </button>
                                <button type="button" title="Turunkan kegiatan" aria-label="Turunkan kegiatan" class="flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40" data-move-row="${index}" data-move-dir="down" ${index === activities.length - 1 ? 'disabled' : ''}>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>
                                </button>
                                <button type="button" title="Hapus kegiatan" aria-label="Hapus kegiatan" class="flex h-8 w-8 items-center justify-center rounded-full border border-red-200 bg-red-50 text-red-600 transition hover:bg-red-100" data-remove-row="${index}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="activity-body grid gap-4 px-5 pb-5 ${collapsed ? 'hidden' : ''}">
                            <div>
                                <label class="${labelClass}">Nama Kegiatan</label>
                                <textarea class="${areaClass}" data-row-name="${index}" placeholder="Uraian kegiatan">${row.name || ''}</textarea>
                            </div>
                            <div>
                                <div class="flex items-center justify-between gap-3">
                                    <label class="${labelClass} !mb-0">Alur Node Kegiatan</label>
                                    <button type="button" class="inline-flex h-[44px] shrink-0 items-center justify-center rounded-2xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-slate-800" data-add-node="${index}">Tambah Node</button>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-3">${flowNodeMarkup}</div>
                            </div>
                            <div class="grid gap-4 xl:grid-cols-4">
                                <div class="xl:col-span-2">
                                    <label class="${labelClass}">Mutu Baku / Kelengkapan</label>
                                    <textarea class="${areaClass} min-h-24" data-row-quality="${index}" placeholder="Satu baris untuk satu kelengkapan">${(row.quality_requirements || []).join('\n')}</textarea>
                                    <p class="mt-2 text-[11px] leading-4 text-amber-600"><i class="fa-solid fa-circle-info mr-1"></i>Tidak perlu menulis nomornya — penomoran otomatis. Tekan Enter untuk menambah baris baru.</p>
                                </div>
                                <div>
                                    <label class="${labelClass}">Waktu</label>
                                    <input class="${fieldClass}" value="${row.duration || ''}" data-row-duration="${index}" placeholder="Contoh: 2 Minggu">
                                </div>
                                <div>
                                    <label class="${labelClass}">Output</label>
                                    <textarea class="${areaClass} min-h-24" data-row-output="${index}" placeholder="Satu baris untuk satu output">${(row.outputs || []).join('\n')}</textarea>
                                    <p class="mt-2 text-[11px] leading-4 text-amber-600"><i class="fa-solid fa-circle-info mr-1"></i>Tidak perlu menulis nomornya — penomoran otomatis. Tekan Enter untuk menambah baris baru.</p>
                                </div>
                            </div>
                            <div>
                                <label class="${labelClass}">Keterangan</label>
                                <textarea class="${areaClass} min-h-24" data-row-notes="${index}" placeholder="Keterangan tambahan">${row.notes || ''}</textarea>
                            </div>
                        </div>
                    `;

                    activityRows.appendChild(wrapper);

                    const insertion = document.createElement('div');
                    insertion.className = 'activity-insert group relative flex items-center justify-center py-1';
                    insertion.innerHTML = `
                        <div class="activity-insert-line h-px w-full bg-slate-200 transition-colors"></div>
                        <button type="button" data-insert-row="${index + 1}" class="activity-insert-btn absolute inline-flex items-center gap-1 rounded-full border border-blue-200 bg-white px-3 py-1 text-xs font-semibold text-blue-700 shadow-sm transition hover:bg-blue-50">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            Tambah kegiatan di sini
                        </button>
                    `;
                    activityRows.appendChild(insertion);
                });

                activityRows.querySelectorAll('[data-insert-row]').forEach((button) => {
                    button.addEventListener('click', () => {
                        activities.splice(Number(button.dataset.insertRow), 0, { ...emptyActivity(), _collapsed: false });
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-collapse-row]').forEach((el) => {
                    el.addEventListener('click', () => {
                        const idx = Number(el.dataset.collapseRow);
                        if (!activities[idx]) return;
                        activities[idx]._collapsed = activities[idx]._collapsed === false;
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-move-row]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const idx = Number(button.dataset.moveRow);
                        const dir = button.dataset.moveDir;
                        const target = dir === 'up' ? idx - 1 : idx + 1;
                        if (target < 0 || target >= activities.length) return;
                        const [moved] = activities.splice(idx, 1);
                        activities.splice(target, 0, moved);
                        renderAll();
                    });
                });

                let dragFrom = null;
                activityRows.querySelectorAll('[data-drag-handle]').forEach((handle) => {
                    const item = handle.closest('.activity-item');
                    if (!item) return;
                    handle.addEventListener('dragstart', (e) => {
                        dragFrom = Number(handle.dataset.dragHandle);
                        item.classList.add('is-dragging');
                        e.dataTransfer.effectAllowed = 'move';
                        if (e.dataTransfer.setData) e.dataTransfer.setData('text/plain', String(dragFrom));
                    });
                    handle.addEventListener('dragend', () => {
                        item.classList.remove('is-dragging');
                        activityRows.querySelectorAll('.activity-item').forEach((n) => n.classList.remove('is-drop-target'));
                        dragFrom = null;
                    });
                });

                activityRows.querySelectorAll('.activity-item').forEach((item) => {
                    item.addEventListener('dragover', (e) => {
                        if (dragFrom === null) return;
                        e.preventDefault();
                        e.dataTransfer.dropEffect = 'move';
                        item.classList.add('is-drop-target');
                    });
                    item.addEventListener('dragleave', () => {
                        item.classList.remove('is-drop-target');
                    });
                    item.addEventListener('drop', (e) => {
                        e.preventDefault();
                        item.classList.remove('is-drop-target');
                        if (dragFrom === null) return;
                        const to = Number(item.dataset.activityIndex);
                        if (to === dragFrom) { dragFrom = null; return; }
                        const [moved] = activities.splice(dragFrom, 1);
                        activities.splice(to, 0, moved);
                        dragFrom = null;
                        renderAll();
                    });
                    item.addEventListener('click', (e) => {
                        if (e.target.closest('button')) return;
                        if (!e.target.closest('.activity-header')) return;
                        activityRows.querySelectorAll('.activity-item').forEach((n) => {
                            if (n !== item) n.classList.remove('is-active');
                        });
                        item.classList.toggle('is-active');
                    });
                });

                activityRows.querySelectorAll('[data-remove-row]').forEach((button) => {
                    button.addEventListener('click', () => {
                        activities.splice(Number(button.dataset.removeRow), 1);
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-add-node]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const row = activities[Number(button.dataset.addNode)];
                        if (!executors.length) {
                            return;
                        }

                        row.flow_nodes = Array.isArray(row.flow_nodes) ? row.flow_nodes : [];
                        row.flow_nodes.push({
                            executor_key: executors[0].key,
                            type: 'process',
                            label: '',
                            yes_target: '',
                            no_target: '',
                            yes_target_executor_key: '',
                            no_target_executor_key: '',
                        });
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-remove-node]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const rowIndex = Number(button.dataset.removeNode);
                        const nodeIndex = Number(button.dataset.nodeIndex);
                        activities[rowIndex].flow_nodes.splice(nodeIndex, 1);
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-row-name]').forEach((input) => {
                    input.addEventListener('input', () => {
                        activities[Number(input.dataset.rowName)].name = input.value;
                        const titleEl = activityRows.querySelector(`[data-row-title="${input.dataset.rowName}"]`);
                        if (titleEl) titleEl.textContent = input.value || 'Kegiatan SOP';
                        serialize();
                    });
                });

                activityRows.querySelectorAll('[data-row-quality]').forEach((input) => {
                    input.addEventListener('input', () => {
                        activities[Number(input.dataset.rowQuality)].quality_requirements = splitLines(input.value);
                        serialize();
                    });
                });

                activityRows.querySelectorAll('[data-row-duration]').forEach((input) => {
                    input.addEventListener('input', () => {
                        activities[Number(input.dataset.rowDuration)].duration = input.value;
                        serialize();
                    });
                });

                activityRows.querySelectorAll('[data-row-output]').forEach((input) => {
                    input.addEventListener('input', () => {
                        activities[Number(input.dataset.rowOutput)].outputs = splitLines(input.value);
                        serialize();
                    });
                });

                activityRows.querySelectorAll('[data-row-notes]').forEach((input) => {
                    input.addEventListener('input', () => {
                        activities[Number(input.dataset.rowNotes)].notes = input.value;
                        serialize();
                    });
                });

                activityRows.querySelectorAll('[data-combobox]').forEach((wrapper) => {
                    const cbInput = wrapper.querySelector('[data-cb-input]');
                    const cbList = wrapper.querySelector('[data-cb-list]');
                    const hiddenInput = wrapper.querySelector('input[type="hidden"]');
                    const allOptions = Array.from(cbList.querySelectorAll('[data-cb-option]'));

                    const openList = () => {
                        activityRows.querySelectorAll('[data-cb-list]').forEach((l) => {
                            if (l !== cbList) l.classList.add('hidden');
                        });
                        cbList.classList.remove('hidden');
                        allOptions.forEach((opt) => { opt.classList.remove('hidden'); });
                    };

                    const closeList = () => cbList.classList.add('hidden');

                    if (cbInput) {
                        cbInput.addEventListener('focus', openList);
                        cbInput.addEventListener('click', (e) => {
                            e.stopPropagation();
                            if (cbList.classList.contains('hidden')) openList(); else closeList();
                        });
                        cbInput.addEventListener('input', () => {
                            const q = (cbInput.value || '').trim().toLowerCase();
                            if (!q) {
                                openList();
                                return;
                            }
                            cbList.classList.remove('hidden');
                            allOptions.forEach((opt) => {
                                const label = String(opt.dataset.cbLabel || '').toLowerCase();
                                opt.classList.toggle('hidden', !label.includes(q));
                            });
                        });
                        cbInput.addEventListener('keydown', (e) => {
                            if (e.key === 'Escape') { closeList(); cbInput.blur(); }
                        });
                    }

                    allOptions.forEach((btn) => {
                        btn.addEventListener('mousedown', (e) => {
                            e.preventDefault();
                            e.stopPropagation();
                            const key = btn.dataset.cbOption || '';
                            const label = btn.dataset.cbLabel || '';
                            if (cbInput) cbInput.value = label;
                            if (hiddenInput) {
                                const prev = hiddenInput.value;
                                hiddenInput.value = key;
                                if (prev !== key) hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                            closeList();
                        });
                    });
                });

                document.removeEventListener('click', window.__cbGlobalDocClick);
                window.__cbGlobalDocClick = (e) => {
                    if (!e.target.closest('[data-combobox]')) {
                        document.querySelectorAll('[data-cb-list]').forEach((l) => l.classList.add('hidden'));
                    }
                };
                document.addEventListener('click', window.__cbGlobalDocClick);

                activityRows.querySelectorAll('[data-node-executor]').forEach((input) => {
                    input.addEventListener('change', () => {
                        const rowIndex = Number(input.dataset.nodeExecutor);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        activities[rowIndex].flow_nodes[nodeIndex].executor_key = input.value;
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-node-type]').forEach((input) => {
                    input.addEventListener('change', () => {
                        const rowIndex = Number(input.dataset.nodeType);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        activities[rowIndex].flow_nodes[nodeIndex].type = input.value;
                        if (input.value !== 'decision') {
                            activities[rowIndex].flow_nodes[nodeIndex].label = '';
                            activities[rowIndex].flow_nodes[nodeIndex].yes_target = '';
                            activities[rowIndex].flow_nodes[nodeIndex].no_target = '';
                        activities[rowIndex].flow_nodes[nodeIndex].yes_target_executor_key = '';
                        activities[rowIndex].flow_nodes[nodeIndex].no_target_executor_key = '';
                        }
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-node-label]').forEach((input) => {
                    input.addEventListener('input', () => {
                        const rowIndex = Number(input.dataset.nodeLabel);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        activities[rowIndex].flow_nodes[nodeIndex].label = input.value;
                        serialize();
                    });
                });

                activityRows.querySelectorAll('[data-node-yes-target]').forEach((input) => {
                    input.addEventListener('change', () => {
                        const rowIndex = Number(input.dataset.nodeYesTarget);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        const node = activities[rowIndex].flow_nodes[nodeIndex];
                        node.yes_target = input.value ? Number(input.value) : '';
                        const options = activityTargetNodeOptions(node.yes_target);
                        if (options.length <= 1 || !options.some((option) => option.key === normalizeExecutorKey(node.yes_target_executor_key))) {
                            node.yes_target_executor_key = '';
                        }
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-node-no-target]').forEach((input) => {
                    input.addEventListener('change', () => {
                        const rowIndex = Number(input.dataset.nodeNoTarget);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        const node = activities[rowIndex].flow_nodes[nodeIndex];
                        node.no_target = input.value ? Number(input.value) : '';
                        const options = activityTargetNodeOptions(node.no_target);
                        if (options.length <= 1 || !options.some((option) => option.key === normalizeExecutorKey(node.no_target_executor_key))) {
                            node.no_target_executor_key = '';
                        }
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-node-yes-target-executor]').forEach((input) => {
                    input.addEventListener('change', () => {
                        const rowIndex = Number(input.dataset.nodeYesTargetExecutor);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        activities[rowIndex].flow_nodes[nodeIndex].yes_target_executor_key = normalizeExecutorKey(input.value || '');
                        renderAll();
                    });
                });

                activityRows.querySelectorAll('[data-node-no-target-executor]').forEach((input) => {
                    input.addEventListener('change', () => {
                        const rowIndex = Number(input.dataset.nodeNoTargetExecutor);
                        const nodeIndex = Number(input.dataset.nodeIndex);
                        activities[rowIndex].flow_nodes[nodeIndex].no_target_executor_key = normalizeExecutorKey(input.value || '');
                        renderAll();
                    });
                });
            };

            const renderAll = () => {
                activities.forEach((row) => ensureActivityState(row));
                renderMasterExecutorPanel();
                renderActivities();
                renderActivityPreview();
                serialize();
            };

            const requestPreviewPdf = async () => {
                syncFormStateBeforeSubmit();

                const formData = new FormData(form);
                formData.delete('_method');

                const response = await fetch(previewDownloadUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/pdf, application/json',
                    },
                    body: formData,
                });

                if (!response.ok) {
                    let message = 'Gagal membuat PDF.';

                    try {
                        const errorData = await response.json();
                        if (errorData?.message) {
                            message = errorData.message;
                        } else if (errorData?.errors) {
                            const firstError = Object.values(errorData.errors).flat()[0];
                            message = firstError || message;
                        }
                    } catch (error) {
                        // Biarkan pesan default jika respons error bukan JSON.
                    }

                    throw new Error(message);
                }

                const blob = await response.blob();
                const filename = filenameFromDisposition(response.headers.get('Content-Disposition')) || 'sop-preview.pdf';

                return { blob, filename };
            };

            const previewDownload = async () => {
                if (!form || !previewDownloadButton) {
                    return;
                }

                const originalLabel = previewDownloadLabel?.textContent || 'Unduh PDF';
                previewDownloadButton.setAttribute('disabled', 'disabled');

                if (previewDownloadLabel) {
                    previewDownloadLabel.textContent = 'Sedang menyiapkan PDF...';
                }

                try {
                    const { blob, filename } = await requestPreviewPdf();
                    const downloadUrl = window.URL.createObjectURL(blob);
                    const link = document.createElement('a');

                    link.href = downloadUrl;
                    link.download = filename;
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.URL.revokeObjectURL(downloadUrl);
                } catch (error) {
                    window.alert(error.message || 'Gagal mengunduh PDF.');
                } finally {
                    previewDownloadButton.removeAttribute('disabled');

                    if (previewDownloadLabel) {
                        previewDownloadLabel.textContent = originalLabel;
                    }
                }
            };

            const previewView = async () => {
                if (!form || !previewViewButton) {
                    return;
                }

                // Buka tab lebih dulu agar tidak diblokir popup blocker saat fetch async.
                const viewWindow = window.open('', '_blank');
                const originalLabel = previewViewLabel?.textContent || 'Lihat PDF';
                previewViewButton.setAttribute('disabled', 'disabled');

                if (previewViewLabel) {
                    previewViewLabel.textContent = 'Menyiapkan...';
                }

                try {
                    const { blob, filename } = await requestPreviewPdf();
                    const viewUrl = window.URL.createObjectURL(blob);

                    if (viewWindow) {
                        // Blob URL membuat judul tab menjadi UUID, bukan nama file. Bungkus PDF
                        // dalam halaman kecil agar judul tab memakai nama file yang sama
                        // seperti saat dilihat dari daftar SOP.
                        const safeTitle = String(filename).replace(/[&<>"]/g, (ch) => (
                            { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]
                        ));

                        viewWindow.document.open();
                        viewWindow.document.write(
                            '<!DOCTYPE html><html><head><meta charset="utf-8">'
                            + '<title>' + safeTitle + '</title>'
                            + '<style>html,body{margin:0;height:100%;background:#525659}'
                            + 'embed{display:block;width:100%;height:100%;border:0}</style>'
                            + '</head><body><embed type="application/pdf" src="' + viewUrl + '"></body></html>'
                        );
                        viewWindow.document.close();
                    } else {
                        window.open(viewUrl, '_blank');
                    }

                    // Beri waktu tab baru memuat sebelum blob URL dilepas.
                    window.setTimeout(() => window.URL.revokeObjectURL(viewUrl), 60000);
                } catch (error) {
                    if (viewWindow) {
                        viewWindow.close();
                    }

                    window.alert(error.message || 'Gagal menampilkan PDF.');
                } finally {
                    previewViewButton.removeAttribute('disabled');

                    if (previewViewLabel) {
                        previewViewLabel.textContent = originalLabel;
                    }
                }
            };

            document.querySelectorAll('[data-list-add]').forEach((button) => {
                button.addEventListener('click', () => {
                    const fieldName = button.dataset.listAdd;
                    const hiddenField = document.querySelector(`[name="${fieldName}"]`);
                    const values = splitLinesPreserveEmpty(hiddenField.value).filter((v, i, arr) => !(i === arr.length - 1 && v === ''));
                    values.push('');
                    hiddenField.value = values.join('\n');
                    renderListEditor(fieldName);
                });
            });

            const saveMasterExecutor = async () => {
                const label = String(masterExecutorInput?.value || '').trim();

                if (!label) {
                    const emptyMsg = 'Isi nama pelaksana terlebih dahulu.';
                    setMasterExecutorFeedback(emptyMsg, 'error');
                    showMasterWarning({
                        title: 'Nama Pelaksana Belum Diisi',
                        subtitle: 'Data Kurang Lengkap',
                        tone: 'warning',
                        message: emptyMsg,
                        usages: [],
                    });
                    return;
                }

                const key = normalizeExecutorKey(label);
                const existing = executors.find((item) => item.label.toLowerCase() === label.toLowerCase() || item.key === key);

                if (existing) {
                    const dupMsg = `Pelaksana "${existing.label}" sudah ada di daftar master. Anda bisa langsung memakainya tanpa menyimpan ulang.`;
                    setMasterExecutorFeedback(dupMsg, 'warning');
                    if (masterExecutorInput) {
                        masterExecutorInput.value = existing.label;
                    }
                    masterExecutorMenu?.classList.add('hidden');
                    showMasterWarning({
                        title: 'Nama Pelaksana Sudah Ada',
                        subtitle: 'Duplikat',
                        tone: 'warning',
                        message: dupMsg,
                        usages: [],
                    });
                    renderAll();
                    return;
                }

                addMasterExecutorButton?.setAttribute('disabled', 'disabled');
                addMasterExecutorButton?.classList.add('opacity-60', 'cursor-not-allowed');
                setMasterExecutorFeedback('Menyimpan pelaksana ke database...', 'info');

                try {
                    const response = await fetch(storeExecutorUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ name: label }),
                    });

                    const result = await response.json();

                    if (!response.ok) {
                        const beUsages = Array.isArray(result.usages) ? result.usages : [];
                        const err = new Error(result.message || 'Gagal menyimpan pelaksana.');
                        err.usages = beUsages;
                        throw err;
                    }

                    executors.push(result.executor);
                    executors = executors.filter((executor, index, all) => all.findIndex((item) => item.key === executor.key) === index);

                    if (masterExecutorInput) {
                        masterExecutorInput.value = '';
                    }

                    masterExecutorMenu?.classList.add('hidden');
                    setMasterExecutorFeedback(result.message || 'Pelaksana berhasil disimpan.', 'success');
                    renderAll();
                } catch (error) {
                    const msg = error.message || 'Gagal menyimpan pelaksana ke database.';
                    const usages = (typeof error === 'object' && error?.usages) || [];
                    setMasterExecutorFeedback(msg, 'error');
                    showMasterWarning({
                        title: 'Gagal Menyimpan Pelaksana',
                        subtitle: 'Simpan Gagal',
                        tone: usages.length > 0 ? 'warning' : 'error',
                        message: msg,
                        usages: usages,
                    });
                } finally {
                    addMasterExecutorButton?.removeAttribute('disabled');
                    addMasterExecutorButton?.classList.remove('opacity-60', 'cursor-not-allowed');
                }
            };

            if (masterExecutorInput) {
                renderMasterExecutorResults(masterExecutorInput.value);

                masterExecutorInput.addEventListener('focus', () => {
                    renderMasterExecutorResults(masterExecutorInput.value);
                    masterExecutorMenu?.classList.remove('hidden');
                });

                masterExecutorInput.addEventListener('input', () => {
                    renderMasterExecutorResults(masterExecutorInput.value);
                    masterExecutorMenu?.classList.remove('hidden');
                });

                masterExecutorInput.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        saveMasterExecutor();
                    }
                });

                masterExecutorInput.addEventListener('blur', () => {
                    window.setTimeout(() => masterExecutorMenu?.classList.add('hidden'), 120);
                });
            }

            if (masterExecutorMenu) {
                masterExecutorMenu.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-executor-value]');

                    if (!button || !masterExecutorInput) {
                        return;
                    }

                    masterExecutorInput.value = button.dataset.executorValue || '';
                    masterExecutorMenu.classList.add('hidden');
                });
            }

            addMasterExecutorButton?.addEventListener('click', saveMasterExecutor);

            document.getElementById('add-activity-row').addEventListener('click', () => {
                activities.push({ ...emptyActivity(), _collapsed: false });
                renderAll();
            });

            document.querySelectorAll('.step-button').forEach((button) => {
                button.addEventListener('click', () => {
                    const target = button.dataset.stepTarget;
                    document.querySelectorAll('.step-panel').forEach((panel) => panel.classList.add('hidden'));
                    document.getElementById(target).classList.remove('hidden');

                    document.querySelectorAll('.step-button').forEach((item) => {
                        item.classList.remove(...stepActive);
                        item.classList.add(...stepInactive);
                        item.querySelector('span:last-child')?.classList.remove('text-white');
                        item.querySelector('span:last-child')?.classList.add('text-slate-800');
                        item.querySelector('span:first-child')?.classList.remove('text-slate-300');
                        item.querySelector('span:first-child')?.classList.add('text-slate-400');
                    });

                    button.classList.remove(...stepInactive);
                    button.classList.add(...stepActive);
                    button.querySelector('span:last-child')?.classList.remove('text-slate-800');
                    button.querySelector('span:last-child')?.classList.add('text-white');
                    button.querySelector('span:first-child')?.classList.remove('text-slate-400');
                    button.querySelector('span:first-child')?.classList.add('text-slate-300');
                });
            });

            replaceButton.addEventListener('click', () => {
                const search = replaceSearch.value.trim();

                if (!search) {
                    return;
                }

                document.querySelectorAll('input[name], textarea[name]').forEach((field) => {
                    field.value = String(field.value || '').split(search).join(replaceWith.value);
                });

                activities = activities.map((row) => ({
                    ...row,
                    name: (row.name || '').split(search).join(replaceWith.value),
                    flow_nodes: (row.flow_nodes || []).map((node) => ({
                        ...node,
                        label: (node.label || '').split(search).join(replaceWith.value),
                    })),
                    quality_requirements: (row.quality_requirements || []).map((item) => item.split(search).join(replaceWith.value)),
                    outputs: (row.outputs || []).map((item) => item.split(search).join(replaceWith.value)),
                    notes: (row.notes || '').split(search).join(replaceWith.value),
                }));

                renderListEditors();
                renderAll();
            });

            templateLoader.addEventListener('change', () => {
                const selected = templates.find((template) => String(template.id) === templateLoader.value);

                if (!selected) {
                    return;
                }

                const payload = selected.payload || {};
                const setValue = (name, value) => {
                    const field = document.querySelector(`[name="${name}"]`);
                    if (field) {
                        field.value = value || '';
                    }
                };

                setValue('sop_number', payload.sop_number || '');
                setValue('title', payload.title || '');
                setValue('year', payload.year || '');
                setValue('creation_date', payload.creation_date || '');
                setValue('revision_date', payload.revision_date || '');
                setValue('effective_date', payload.effective_date || '');
                setValue('approval_position', payload.approval_position || '');
                setValue('approval_name', payload.approval_name || '');
                setValue('approval_nip', payload.approval_nip || '');
                setValue('legal_basis_text', (payload.legal_basis || []).join('\n'));
                setValue('executor_qualifications_text', (payload.executor_qualifications || []).join('\n'));
                setValue('related_documents_text', (payload.related_documents || []).join('\n'));
                setValue('equipment_text', (payload.equipment || []).join('\n'));
                setValue('warnings_text', (payload.warnings || []).join('\n'));
                setValue('recording_text', (payload.recording || []).join('\n'));
                setValue('notes', payload.notes || '');

                executors = payload.executors || executors;
                activities = payload.activities || [];
                renderListEditors();
                renderAll();
            });

            document.querySelectorAll('[data-submit-status]').forEach((button) => {
                button.addEventListener('click', () => {
                    statusInput.value = button.dataset.submitStatus;
                    syncFormStateBeforeSubmit();
                    form.submit();
                });
            });

            previewViewButton?.addEventListener('click', previewView);
            previewDownloadButton?.addEventListener('click', previewDownload);

            if (activities.length === 0) {
                activities.push({ ...emptyActivity(), _collapsed: false });
            }

            renderListEditors();
            renderAll();
        });
    </script>
@endsection
