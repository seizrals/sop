@props(['value'])

{{-- Checklist syarat kata sandi. `value` diisi ekspresi Alpine (mis. "form.password"). --}}
<ul class="mt-2 space-y-1.5 text-xs font-medium">
    <li class="flex items-center gap-2" :class="{{ $value }}.length >= 8 ? 'text-emerald-600' : 'text-slate-400'">
        <i class="fa-solid text-[13px]" :class="{{ $value }}.length >= 8 ? 'fa-circle-check' : 'fa-circle'"></i>
        <span>Minimal 8 karakter</span>
    </li>
    <li class="flex items-center gap-2" :class="(/[a-z]/.test({{ $value }}) && /[A-Z]/.test({{ $value }})) ? 'text-emerald-600' : 'text-slate-400'">
        <i class="fa-solid text-[13px]" :class="(/[a-z]/.test({{ $value }}) && /[A-Z]/.test({{ $value }})) ? 'fa-circle-check' : 'fa-circle'"></i>
        <span>Mengandung huruf besar dan huruf kecil</span>
    </li>
    <li class="flex items-center gap-2" :class="/[0-9]/.test({{ $value }}) ? 'text-emerald-600' : 'text-slate-400'">
        <i class="fa-solid text-[13px]" :class="/[0-9]/.test({{ $value }}) ? 'fa-circle-check' : 'fa-circle'"></i>
        <span>Mengandung angka</span>
    </li>
</ul>

<p
    x-cloak
    x-show="{{ $value }}.length > 0 && !({{ $value }}.length >= 8 && /[a-z]/.test({{ $value }}) && /[A-Z]/.test({{ $value }}) && /[0-9]/.test({{ $value }}))"
    class="mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-600"
>
    Kata sandi belum memenuhi syarat. Gunakan minimal 8 karakter dengan kombinasi huruf besar, huruf kecil, dan angka.
</p>
