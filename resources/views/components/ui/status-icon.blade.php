@props([
    'typeExpr' => "'open'",
])

<span class="inline-flex items-center justify-center w-4 h-4 shrink-0">
    {{-- Closed / Complete: solid emerald check circle --}}
    <span
        x-show="({{ $typeExpr }}) === 'closed'"
        class="w-4 h-4 rounded-full bg-status-completeDot text-white inline-flex items-center justify-center"
    >
        <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
        </svg>
    </span>

    {{-- In Progress: indigo ring --}}
    <span
        x-show="({{ $typeExpr }}) === 'in_progress'"
        class="w-3.5 h-3.5 rounded-full border-[1.75px] border-brand-600 inline-block"
    ></span>

    {{-- Open / To Do: calm slate ring --}}
    <span
        x-show="({{ $typeExpr }}) !== 'closed' && ({{ $typeExpr }}) !== 'in_progress'"
        class="w-3.5 h-3.5 rounded-full border-[1.5px] border-ink-faint inline-block"
    ></span>
</span>
