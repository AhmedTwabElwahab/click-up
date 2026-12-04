@extends('layouts.app')

@section('title', 'Members & Roles — '.$workspace['name'])

@section('content')
<div
    x-data="workspaceMembers({
        workspace: @js($workspace),
        currentUser: @js($currentUser),
        initialMembers: @js($members),
        roles: @js($roles)
    })"
    @keydown.window.escape="showAddModal = false; confirmRemoveId = null"
    class="min-h-screen bg-[#F8FAFC] text-slate-900"
>
    {{-- Toast Notification --}}
    <div x-show="toast" x-cloak x-transition
        class="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl shadow-lg text-13 font-medium"
        :class="toast?.type === 'error' ? 'bg-rose-600 text-white' : 'bg-slate-900 text-white'">
        <span x-text="toast?.message"></span>
    </div>

    {{-- Top Navigation Header --}}
    <header class="sticky top-0 z-30 h-14 bg-white border-b border-[#E2E8F0] px-4 sm:px-6 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 sm:gap-3 text-13 min-w-0">
            <a href="{{ route('app.index') }}"
                class="inline-flex items-center gap-1.5 px-2.5 py-2 sm:py-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 font-medium transition shrink-0">
                <span>←</span>
                <span class="hidden sm:inline">Back to Workspace</span>
                <span class="sm:hidden">Back</span>
            </a>
            <span class="hidden sm:inline text-slate-300">/</span>
            <span class="hidden sm:inline font-medium text-slate-500 truncate">{{ $workspace['name'] }}</span>
            <span class="text-slate-300">/</span>
            <span class="font-semibold text-slate-900 truncate">Members &amp; Roles</span>
        </div>

        <div class="hidden sm:flex items-center gap-2 text-xs text-slate-500 shrink-0">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>{{ $currentUser['name'] }}</span>
        </div>
    </header>

    {{-- Main Centered Container --}}
    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-5 sm:space-y-6">
        {{-- Page Title & CTA --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Members &amp; Roles</h1>
                <p class="text-13 text-slate-500 mt-1">
                    Manage access permissions for <span class="font-medium text-slate-700">{{ $workspace['name'] }}</span>. Only admins and the workspace owner can modify memberships.
                </p>
            </div>

            <button
                type="button"
                @click="openAddModal()"
                class="w-full sm:w-auto min-h-[44px] sm:min-h-0 inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-13 font-medium shadow-sm transition"
            >
                <span>+</span>
                <span>Add Member</span>
            </button>
        </div>

        {{-- Filter & Search Card Bar --}}
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-3.5 sm:p-4 shadow-card flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-3">
            {{-- Role Filter Pills --}}
            <div class="inline-flex items-center gap-1 bg-slate-100/90 p-1 rounded-lg text-xs font-medium overflow-x-auto no-scrollbar max-w-full">
                <button type="button" @click="roleFilter = 'all'"
                    class="px-3 py-2 sm:py-1.5 rounded-md shrink-0 transition"
                    :class="roleFilter === 'all' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">
                    All <span class="ml-1 text-slate-400 tabular-nums" x-text="roleCounts().all"></span>
                </button>
                <button type="button" @click="roleFilter = 'admin'"
                    class="px-3 py-2 sm:py-1.5 rounded-md shrink-0 transition"
                    :class="roleFilter === 'admin' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">
                    Admin <span class="ml-1 text-slate-400 tabular-nums" x-text="roleCounts().admin"></span>
                </button>
                <button type="button" @click="roleFilter = 'member'"
                    class="px-3 py-2 sm:py-1.5 rounded-md shrink-0 transition"
                    :class="roleFilter === 'member' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">
                    Member <span class="ml-1 text-slate-400 tabular-nums" x-text="roleCounts().member"></span>
                </button>
                <button type="button" @click="roleFilter = 'guest'"
                    class="px-3 py-2 sm:py-1.5 rounded-md shrink-0 transition"
                    :class="roleFilter === 'guest' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">
                    Guest <span class="ml-1 text-slate-400 tabular-nums" x-text="roleCounts().guest"></span>
                </button>
            </div>

            {{-- Live Search Input --}}
            <div class="relative w-full sm:w-72">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                </svg>
                <input
                    type="text"
                    x-model="search"
                    placeholder="Search by name, email, or role…"
                    aria-label="Search workspace members"
                    class="w-full pl-9 pr-3 py-2 text-base sm:text-13 bg-white border border-[#E2E8F0] rounded-lg text-slate-900 placeholder:text-slate-400 focus:border-[#4F46E5] focus:ring-2 focus:ring-indigo-500/15 outline-none transition"
                >
            </div>
        </div>

        {{-- Members Directory: Stacked Responsive Cards (< md) & 12-Col Table (md+) --}}
        <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
            <div class="hidden md:grid grid-cols-12 gap-4 px-5 py-3 bg-[#F8FAFC] border-b border-[#E2E8F0] text-2xs font-semibold uppercase tracking-wider text-slate-500">
                <div class="col-span-5">Member</div>
                <div class="col-span-3">Role</div>
                <div class="col-span-2">Joined</div>
                <div class="col-span-2 text-right">Actions</div>
            </div>

            <div class="divide-y divide-[#E2E8F0]">
                <template x-for="member in filteredMembers()" :key="member.id">
                    <div class="flex flex-col md:grid md:grid-cols-12 gap-3 md:gap-4 px-4 md:px-5 py-4 md:py-3.5 md:items-center hover:bg-slate-50/70 transition">
                        {{-- Member Identity --}}
                        <div class="md:col-span-5 flex items-center gap-3 min-w-0">
                            <span class="w-9 h-9 rounded-full bg-indigo-50 border border-indigo-100 text-[#4F46E5] text-xs font-semibold flex items-center justify-center shrink-0"
                                x-text="initials(member.name)"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-13.5 font-medium text-slate-900 truncate" x-text="member.name"></span>
                                    <span x-show="member.is_owner"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-900 text-white shrink-0">
                                        Owner
                                    </span>
                                    <span x-show="Number(member.id) === Number(currentUser.id)"
                                        class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-500 shrink-0">
                                        You
                                    </span>
                                </div>
                                <div class="text-xs text-slate-500 truncate" x-text="member.email"></div>
                                <div class="md:hidden text-2xs text-slate-400 mt-0.5 tabular-nums" x-text="`Joined ${formatDate(member.joined_at)}`"></div>
                            </div>
                        </div>

                        {{-- Inline Role Selector + Mobile Actions Row --}}
                        <div class="md:contents flex items-center justify-between gap-3 pt-1 md:pt-0 border-t border-slate-100 md:border-0">
                            {{-- Inline Role Selector (Owner Protected) --}}
                            <div class="md:col-span-3 flex items-center gap-2">
                                <template x-if="member.is_owner">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-medium bg-indigo-50 text-indigo-700 border-indigo-200">
                                        <span>Admin</span>
                                        <span class="text-[10px] text-indigo-400" title="Workspace owner role is protected">🔒</span>
                                    </span>
                                </template>

                                <template x-if="!member.is_owner">
                                    <div class="flex items-center gap-2">
                                        <select
                                            :value="member.role"
                                            @change="changeRole(member, $event.target.value)"
                                            :disabled="updatingRoleId === member.id"
                                            aria-label="Member role"
                                            class="text-base sm:text-xs font-medium rounded-lg border px-2.5 py-1.5 outline-none focus:border-[#4F46E5] transition cursor-pointer disabled:opacity-50"
                                            :class="roleBadgeClass(member.role)"
                                        >
                                            <option value="admin">Admin</option>
                                            <option value="member">Member</option>
                                            <option value="guest">Guest</option>
                                        </select>
                                        <span x-show="updatingRoleId === member.id" x-cloak class="text-[11px] text-[#4F46E5] animate-pulse">Saving…</span>
                                    </div>
                                </template>
                            </div>

                            {{-- Joined Date (Desktop md+) --}}
                            <div class="hidden md:block md:col-span-2 text-xs text-slate-500 tabular-nums" x-text="formatDate(member.joined_at)"></div>

                            {{-- Remove Action with Inline Confirmation --}}
                            <div class="md:col-span-2 flex items-center justify-end gap-1.5">
                                <template x-if="member.is_owner">
                                    <span class="text-2xs text-slate-400">Protected</span>
                                </template>

                                <template x-if="!member.is_owner">
                                    <div>
                                        <template x-if="confirmRemoveId !== member.id">
                                            <button
                                                type="button"
                                                @click="confirmRemoveId = member.id"
                                                class="min-h-[36px] md:min-h-0 px-3 md:px-2.5 py-1.5 md:py-1 rounded-lg text-xs font-medium text-slate-500 hover:text-rose-600 hover:bg-rose-50 transition"
                                            >
                                                Remove
                                            </button>
                                        </template>

                                        <template x-if="confirmRemoveId === member.id">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="removeMember(member)"
                                                    :disabled="removingId === member.id"
                                                    class="min-h-[36px] md:min-h-0 px-3 md:px-2.5 py-1.5 md:py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-medium disabled:opacity-50 transition"
                                                    x-text="removingId === member.id ? 'Removing…' : 'Confirm'"
                                                ></button>
                                                <button
                                                    type="button"
                                                    @click="confirmRemoveId = null"
                                                    class="min-h-[36px] md:min-h-0 px-2.5 md:px-2 py-1.5 md:py-1 rounded-lg border border-[#E2E8F0] bg-white text-xs text-slate-600 hover:bg-slate-50"
                                                >
                                                    Cancel
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>

                <div x-show="filteredMembers().length === 0" class="px-6 py-12 text-center text-13 text-slate-400">
                    No workspace members match your current filter.
                </div>
            </div>
        </div>
    </main>

    {{-- + Add Member Modal (iOS-safe 16px inputs & w-[95vw] mobile margin) --}}
    <div x-show="showAddModal" x-cloak x-transition.opacity.duration.150ms
        class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-2.5 sm:p-4">
        <form
            @submit.prevent="addMember()"
            @click.outside="if (!submitting) showAddModal = false"
            class="bg-white border border-[#E2E8F0] rounded-2xl shadow-modal w-[95vw] max-w-md overflow-hidden"
        >
            <div class="px-5 sm:px-6 py-4 border-b border-[#E2E8F0] flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Add Workspace Member</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Existing users are attached instantly; new emails receive an account &amp; invite.</p>
                </div>
                <button type="button" @click="showAddModal = false" class="min-w-[36px] min-h-[36px] rounded-lg inline-flex items-center justify-center text-slate-400 hover:text-slate-700 shrink-0">✕</button>
            </div>

            <div class="p-5 sm:p-6 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
                    <input
                        x-ref="addNameInput"
                        type="text"
                        x-model="addForm.name"
                        required
                        placeholder="e.g. Alex Rivera"
                        class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5] focus:ring-2 focus:ring-indigo-500/15"
                    >
                    <p x-show="addErrors.name" x-text="addErrors.name?.[0]" class="text-xs text-rose-600 mt-1"></p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address</label>
                    <input
                        type="email"
                        x-model="addForm.email"
                        required
                        placeholder="alex@company.com"
                        class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5] focus:ring-2 focus:ring-indigo-500/15"
                    >
                    <p x-show="addErrors.email" x-text="addErrors.email?.[0]" class="text-xs text-rose-600 mt-1"></p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Workspace Role</label>
                    <select
                        x-model="addForm.role"
                        class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 bg-white outline-none focus:border-[#4F46E5] focus:ring-2 focus:ring-indigo-500/15"
                    >
                        <option value="admin">Admin — Full workspace &amp; member management</option>
                        <option value="member">Member — Create &amp; collaborate across spaces</option>
                        <option value="guest">Guest — Limited collaboration access</option>
                    </select>
                    <p x-show="addErrors.role" x-text="addErrors.role?.[0]" class="text-xs text-rose-600 mt-1"></p>
                </div>
            </div>

            <div class="px-5 sm:px-6 py-3.5 bg-[#F8FAFC] border-t border-[#E2E8F0] flex items-center justify-end gap-2">
                <button type="button" @click="showAddModal = false" :disabled="submitting"
                    class="min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg border border-[#E2E8F0] bg-white text-xs font-medium text-slate-600 hover:bg-slate-50">
                    Cancel
                </button>
                <button type="submit" :disabled="submitting"
                    class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-medium shadow-sm disabled:opacity-50 transition"
                    x-text="submitting ? 'Adding…' : 'Add Member'">
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
