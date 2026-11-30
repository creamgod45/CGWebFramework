@php
    $statusMap = [
        'draft' => ['草稿', 'bg-slate-100 text-slate-700'],
        'submitted' => ['待審核', 'bg-amber-100 text-amber-800'],
        'approved' => ['已核准', 'bg-blue-100 text-blue-800'],
        'issued' => ['已領料', 'bg-emerald-100 text-emerald-800'],
        'rejected' => ['已駁回', 'bg-rose-100 text-rose-800'],
        'cancelled' => ['已取消', 'bg-slate-200 text-slate-600'],
        'released' => ['已發放', 'bg-cyan-100 text-cyan-800'],
        'in_progress' => ['生產中', 'bg-violet-100 text-violet-800'],
        'completed' => ['已完工', 'bg-emerald-100 text-emerald-800'],
    ];
    [$statusLabel, $statusClass] = $statusMap[$status] ?? [$status, 'bg-slate-100 text-slate-700'];
@endphp
<span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClass }}">{{ $statusLabel }}</span>
