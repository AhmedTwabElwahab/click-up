@extends('layouts.app')

@section('title', 'Sign In — ClickUp Core')

@section('content')
<div class="min-h-full flex items-center justify-center bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 px-4 py-12">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-6 sm:p-8 border border-slate-200/60">
        <div class="flex items-center gap-3 mb-6">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-600 to-fuchsia-500 flex items-center justify-center text-white font-bold text-lg shadow">
                C
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900">ClickUp Core</h1>
                <p class="text-xs text-slate-500">Sign in to your workspace</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email', app()->isLocal() ? 'admin@clickup.local' : '') }}" required autofocus
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-base sm:text-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-base sm:text-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 outline-none">
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-600">
                <input type="checkbox" name="remember" class="rounded border-slate-300 text-indigo-600">
                Keep me signed in
            </label>
            <button type="submit"
                class="w-full py-2.5 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm shadow transition">
                Sign In
            </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-100 text-center text-xs text-slate-500">
            New here?
            <a href="{{ route('register') }}" class="text-indigo-600 font-semibold hover:underline">Create an account & workspace</a>
        </div>

        @if (app()->isLocal())
            <div class="mt-4 p-3 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-600">
                <span class="font-semibold text-slate-700">Seeded Demo Account:</span>
                <code>admin@clickup.local</code> / <code>password</code>
            </div>
        @endif
    </div>
</div>
@endsection
