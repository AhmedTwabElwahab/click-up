@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
])

@php
    $base = 'inline-flex items-center justify-center gap-1.5 font-medium rounded-lg transition focus:outline-none focus:ring-2 focus:ring-brand-500/25 disabled:opacity-50 disabled:cursor-not-allowed';

    $variants = [
        'primary' => 'bg-brand-600 hover:bg-brand-700 text-white shadow-pill',
        'secondary' => 'bg-white hover:bg-surface-subtle text-ink-secondary border border-line-strong shadow-card',
        'ghost' => 'bg-transparent hover:bg-surface-hover text-ink-muted hover:text-ink-primary',
        'danger' => 'bg-white hover:bg-rose-50 text-priority-urgent border border-rose-200',
    ];

    $sizes = [
        'xs' => 'px-2 py-1 text-2xs',
        'sm' => 'px-2.5 py-1.5 text-xs',
        'md' => 'px-3.5 py-2 text-13',
    ];

    $classes = $base.' '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp

<button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</button>
