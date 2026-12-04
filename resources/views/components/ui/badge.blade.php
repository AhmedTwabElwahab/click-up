@props([
    'tone' => 'neutral',
])

@php
    $tones = [
        'neutral' => 'bg-status-todoBg text-status-todoText',
        'brand' => 'bg-brand-50 text-brand-600',
        'success' => 'bg-status-completeBg text-status-completeText',
        'design' => 'bg-tag-designBg text-tag-designText',
        'engineering' => 'bg-tag-engBg text-tag-engText',
        'content' => 'bg-tag-contentBg text-tag-contentText',
    ];

    $classes = 'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-xs font-medium '.($tones[$tone] ?? $tones['neutral']);
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</span>
