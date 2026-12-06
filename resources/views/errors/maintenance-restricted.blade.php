@extends('layouts.app')

@section('title', 'الموقع تحت الصيانة — ClickUp Core')

@section('content')
<div dir="rtl" class="min-h-full flex items-center justify-center bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-6 sm:p-8 border border-slate-200/60 text-center space-y-5">
        <div class="mx-auto w-14 h-14 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-[#4F46E5]">
            <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 1 1-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 0 0 4.486-6.336l-3.276 3.277a3.004 3.004 0 0 1-2.25-2.25l3.276-3.276a4.5 4.5 0 0 0-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085m-1.745 1.437L5.909 7.5H4.5L2.25 3.75l1.5-1.5L7.5 4.5v1.409l4.26 4.26m-1.745 1.437 1.745-1.437m6.615 8.206L15.75 15.75M4.867 19.125h.008v.008h-.008v-.008Z" />
            </svg>
        </div>

        <div class="space-y-2">
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900">الموقع تحت الصيانة</h1>
            <p class="text-sm text-slate-600 leading-relaxed">
                نعمل حالياً على تحديثات وتحسينات مهمة على النظام. يرجى المحاولة مرة أخرى بعد قليل.
            </p>
        </div>

        @if (! empty($attemptedEmail))
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-500" dir="ltr">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <span>{{ $attemptedEmail }}</span>
            </div>
        @endif

        <div class="pt-2">
            @if (! empty($isAuthenticated))
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                        class="w-full py-2.5 px-4 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white font-semibold text-sm shadow transition">
                        تسجيل الخروج والدخول بحساب آخر
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}"
                    class="inline-flex items-center justify-center w-full py-2.5 px-4 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white font-semibold text-sm shadow transition">
                    العودة إلى صفحة تسجيل الدخول
                </a>
            @endif
        </div>
    </div>
</div>
@endsection
