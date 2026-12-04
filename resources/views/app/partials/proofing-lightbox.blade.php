{{-- VISUAL PROOFING LIGHTBOX (Pixel-Accurate Translation of design.pdf Page 6) --}}
<div
    data-proofing-lightbox
    x-show="proofingAttachment"
    x-cloak
    x-transition.opacity.duration.150ms
    class="fixed inset-0 z-[70] bg-proofing-canvas flex flex-col overflow-hidden"
>
    {{-- Dark Top Header Bar --}}
    <header class="h-14 bg-proofing-bar border-b border-proofing-border px-3 sm:px-5 flex items-center justify-between gap-2 sm:gap-4 shrink-0">
        <div class="flex items-center gap-2 sm:gap-3 min-w-0">
            <span class="px-2 py-1 rounded-md bg-proofing-control border border-proofing-border text-brand-200 text-[10px] font-bold tracking-wider uppercase shrink-0"
                x-text="proofingAttachment?.is_pdf ? 'PDF' : 'IMG'"></span>
            <div class="min-w-0">
                <div class="text-13.5 font-semibold text-white truncate" x-text="proofingAttachment?.file_name"></div>
                <div class="text-2xs text-slate-400 truncate"
                    x-text="`${selectedTask?.title || ''} / ${activeList?.name || ''}`"></div>
            </div>
        </div>

        <div class="flex items-center gap-2 sm:gap-3 shrink-0">
            <span class="hidden sm:inline text-xs text-slate-400"
                x-text="`Uploaded by ${proofingAttachment?.uploader?.name || 'Member'} · ${formatMonthDay(proofingAttachment?.created_at)}`"></span>

            <a
                :href="proofingAttachment?.url"
                :download="proofingAttachment?.file_name"
                class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 rounded-lg bg-proofing-control border border-proofing-border text-xs font-medium text-slate-200 hover:bg-slate-700/60 transition"
            >
                <span>↓</span>
                <span class="hidden sm:inline">Download</span>
            </a>

            <button
                type="button"
                @click="closeProofing()"
                class="min-w-[36px] min-h-[36px] sm:w-8 sm:h-8 rounded-lg inline-flex items-center justify-center text-slate-400 hover:text-white hover:bg-proofing-control transition text-sm"
                title="Close proofing lightbox"
            >✕</button>
        </div>
    </header>

    {{-- Stacked Mobile (60vh canvas / 40vh drawer) & Split Desktop (8/4 cols) Main Area --}}
    <div class="flex-1 flex flex-col lg:grid lg:grid-cols-12 min-h-0 overflow-hidden">
        {{-- Top / Left Dark Stage --}}
        <div class="h-[60vh] lg:h-auto lg:col-span-8 flex flex-col min-h-0 bg-proofing-canvas overflow-hidden">
            {{-- Pinch & Pan Safe Scrollable Asset Surface --}}
            <div class="flex-1 overflow-auto touch-pan-x touch-pan-y flex items-center justify-center p-3 sm:p-6 lg:p-8">
                <div
                    x-ref="proofingSurface"
                    @click="handleProofingClick($event)"
                    @touchstart.passive="recordProofingTouchStart($event)"
                    @touchend="handleProofingTouchEnd($event)"
                    class="relative inline-block select-none shadow-modal rounded-md overflow-hidden bg-white"
                    :class="proofingAddPinMode ? 'cursor-crosshair' : 'cursor-default'"
                >
                    <template x-if="proofingAttachment?.is_image">
                        <img
                            :src="proofingAttachment.url"
                            :alt="proofingAttachment.file_name"
                            class="block pointer-events-none max-w-none transition-all"
                            :style="`width: ${Math.round(proofingImageBaseWidth() * (proofingZoom / 100))}px; height: auto;`"
                        >
                    </template>

                    <div x-show="proofingAttachment?.is_pdf" class="relative">
                        <div x-show="proofingLoadingPdf" class="p-12 sm:p-20 text-13 text-ink-muted">
                            Rendering PDF page via PDF.js…
                        </div>
                        <canvas x-ref="pdfCanvas" class="block max-w-none"></canvas>
                    </div>

                    {{-- Numbered Circular Proofing Pins --}}
                    <template x-for="(pin, index) in visibleProofingPins()" :key="pin.id">
                        <button
                            type="button"
                            @click.stop="highlightedCommentId = pin.id"
                            @touchend.stop.prevent="highlightedCommentId = pin.id"
                            class="proofing-pin absolute w-7 h-7 lg:w-6 lg:h-6 rounded-full border-2 border-white shadow-modal text-2xs font-bold text-white flex items-center justify-center tabular-nums"
                            :class="pin.is_resolved
                                ? 'bg-status-completeDot'
                                : (highlightedCommentId === pin.id ? 'bg-brand-600 ring-4 ring-brand-500/40 scale-110' : 'bg-brand-600')"
                            :style="`left: ${pin.pin_x}%; top: ${pin.pin_y}%;`"
                            x-text="pin.is_resolved ? '✓' : (index + 1)"
                        ></button>
                    </template>

                    {{-- Pending Unsaved Pin Marker --}}
                    <div
                        x-show="pendingPin"
                        x-cloak
                        class="proofing-pin absolute w-7 h-7 lg:w-6 lg:h-6 rounded-full border-2 border-white bg-brand-600 ring-4 ring-brand-500/40 text-white text-xs font-bold flex items-center justify-center shadow-modal animate-pulse"
                        :style="pendingPin ? `left: ${pendingPin.x}%; top: ${pendingPin.y}%;` : ''"
                    >+</div>
                </div>
            </div>

            {{-- Dark Bottom Controls Bar matching Page 6 --}}
            <div class="px-3 sm:px-6 py-2.5 sm:py-3.5 border-t border-proofing-border bg-proofing-bar/90 flex flex-wrap items-center justify-between gap-2 sm:gap-3 shrink-0">
                <div class="flex items-center gap-2 sm:gap-3">
                    <button
                        type="button"
                        @click="proofingAddPinMode = !proofingAddPinMode"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium transition"
                        :class="proofingAddPinMode
                            ? 'bg-brand-600 hover:bg-brand-700 text-white shadow-pill'
                            : 'bg-proofing-control border border-proofing-border text-slate-300 hover:text-white'"
                    >
                        <span>⌖</span>
                        <span>Add pin</span>
                    </button>
                    <span class="hidden sm:inline text-xs text-slate-400">Click anywhere to leave feedback</span>
                </div>

                <div class="flex items-center gap-2 sm:gap-2.5 tabular-nums">
                    {{-- PDF Page Stepper ‹ 1 / 3 › --}}
                    <div
                        x-show="proofingAttachment?.is_pdf"
                        class="inline-flex items-center gap-2 bg-proofing-control border border-proofing-border rounded-lg px-2.5 py-1.5 text-xs text-slate-200"
                    >
                        <button type="button" @click="changePdfPage(-1)" :disabled="proofingPage <= 1"
                            class="hover:text-white disabled:opacity-35 px-1">‹</button>
                        <span x-text="`${proofingPage} / ${proofingTotalPages}`"></span>
                        <button type="button" @click="changePdfPage(1)" :disabled="proofingPage >= proofingTotalPages"
                            class="hover:text-white disabled:opacity-35 px-1">›</button>
                    </div>

                    {{-- Zoom Control - 100% + --}}
                    <div class="inline-flex items-center gap-2 bg-proofing-control border border-proofing-border rounded-lg px-2.5 py-1.5 text-xs text-slate-200">
                        <button type="button" @click="changeProofingZoom(-25)" :disabled="proofingZoom <= 50"
                            class="hover:text-white disabled:opacity-35 px-1">−</button>
                        <span class="min-w-[36px] text-center" x-text="`${proofingZoom}%`"></span>
                        <button type="button" @click="changeProofingZoom(25)" :disabled="proofingZoom >= 200"
                            class="hover:text-white disabled:opacity-35 px-1">+</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Bottom (40vh Mobile) / Right (Desktop) Crisp White Pinned Comments Sidebar --}}
        <div class="h-[40vh] lg:h-auto lg:col-span-4 bg-white border-t lg:border-t-0 lg:border-l border-line flex flex-col min-h-0 overflow-hidden">
            {{-- Header --}}
            <div class="px-5 py-4 border-b border-line flex items-center justify-between gap-2 shrink-0">
                <h4 class="text-[15px] font-semibold text-ink-primary">Pinned comments</h4>
                <select
                    x-model="proofingFilter"
                    aria-label="Filter pinned comments"
                    class="bg-white border border-line-strong rounded-lg px-2.5 py-1 text-xs font-medium text-ink-secondary shadow-card outline-none"
                >
                    <option value="unresolved" x-text="`Unresolved ${unresolvedProofingPinsCount()}`"></option>
                    <option value="all" x-text="`All ${visibleProofingPins().length}`"></option>
                    <option value="resolved">Resolved</option>
                </select>
            </div>

            {{-- Page / Pins Subheader --}}
            <div class="px-5 pt-3.5 pb-2 text-xs text-ink-faint shrink-0 tabular-nums">
                <span class="font-medium text-brand-600"
                    x-text="proofingAttachment?.is_pdf ? `Page ${proofingPage}` : 'Asset'"></span>
                <span class="mx-1.5">·</span>
                <span x-text="`${visibleProofingPins().length} ${visibleProofingPins().length === 1 ? 'pin' : 'pins'}`"></span>
            </div>

            {{-- Pinned Comment Cards --}}
            <div class="flex-1 overflow-y-auto shell-scroll px-5 pb-4 space-y-3">
                <template x-for="pin in filteredProofingPins()" :key="pin.id">
                    <div
                        @click="highlightedCommentId = pin.id"
                        class="rounded-xl border p-4 space-y-2.5 transition cursor-pointer bg-white shadow-card"
                        :class="highlightedCommentId === pin.id ? 'border-brand-500 ring-1 ring-brand-200' : 'border-line hover:border-line-strong'"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span
                                    class="w-5 h-5 rounded-full text-2xs font-bold flex items-center justify-center shrink-0 tabular-nums"
                                    :class="pin.is_resolved
                                        ? 'bg-status-completeBg text-status-completeText'
                                        : (highlightedCommentId === pin.id ? 'bg-brand-600 text-white' : 'bg-surface-muted text-ink-secondary')"
                                    x-text="pinNumberForComment(pin) || '•'"
                                ></span>
                                <span class="text-13 font-semibold text-ink-primary truncate" x-text="pin.author?.name || 'Member'"></span>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-2xs text-ink-faint" x-text="relativeTime(pin.created_at)"></span>
                                <span x-show="pin.edited_at" class="text-[10px] text-ink-faint italic">(edited)</span>
                                <button
                                    type="button"
                                    x-show="canEditComment(pin) && editingCommentId !== pin.id"
                                    @click.stop="startEditComment(pin)"
                                    class="text-2xs font-medium text-ink-faint hover:text-brand-600 transition ml-1"
                                >
                                    Edit
                                </button>
                            </div>
                        </div>

                        <template x-if="editingCommentId === pin.id">
                            <div @click.stop class="space-y-2">
                                <textarea
                                    x-model="editingCommentBody"
                                    @keydown.escape.prevent="cancelEditComment()"
                                    rows="2"
                                    class="w-full text-13 text-ink-primary bg-surface-subtle border border-brand-500 rounded-lg p-2 outline-none resize-none"
                                ></textarea>
                                <div class="flex items-center justify-end gap-1.5">
                                    <x-ui.button type="button" variant="secondary" size="xs" @click="cancelEditComment()">Cancel</x-ui.button>
                                    <x-ui.button type="button" variant="primary" size="xs" @click="saveEditComment(pin)" x-bind:disabled="savingCommentEdit">
                                        <span x-text="savingCommentEdit ? 'Saving…' : 'Save'"></span>
                                    </x-ui.button>
                                </div>
                            </div>
                        </template>

                        <p x-show="editingCommentId !== pin.id" class="text-13 text-ink-secondary leading-relaxed whitespace-pre-wrap" x-text="pin.body"></p>

                        <div x-show="pin.assignee" class="text-2xs text-ink-faint"
                            x-text="`Assigned to ${pin.assignee?.name || ''}`"></div>

                        <div class="flex items-center justify-between pt-1">
                            <button
                                type="button"
                                @click.stop="highlightedCommentId = pin.id; $refs.pinCommentInput?.focus()"
                                class="text-xs font-medium text-ink-muted hover:text-ink-primary transition"
                            >
                                Reply
                            </button>

                            <button
                                type="button"
                                @click.stop="toggleResolveComment(pin.id)"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-medium transition"
                                :class="pin.is_resolved
                                    ? 'border-status-completeBg bg-status-completeBg text-status-completeText'
                                    : 'border-line-strong bg-white text-ink-secondary hover:bg-surface-subtle'"
                            >
                                <span x-show="!pin.is_resolved" class="w-3 h-3 rounded-full border border-ink-faint inline-block"></span>
                                <span x-show="pin.is_resolved">✓</span>
                                <span x-text="pin.is_resolved ? 'Resolved' : 'Resolve'"></span>
                            </button>
                        </div>
                    </div>
                </template>

                <div x-show="filteredProofingPins().length === 0" class="py-10 text-center text-xs text-ink-faint">
                    No pins matching this filter on this page yet.
                </div>
            </div>

            {{-- Bottom Pin Composer matching Page 6 --}}
            <div class="p-4 border-t border-line bg-surface-subtle/50 space-y-2.5 shrink-0">
                <div x-show="!pendingPin" class="text-2xs text-ink-faint leading-relaxed">
                    Feedback stays attached to the exact spot.<br>
                    Select a pin to jump to its conversation, or click the canvas to drop a new pin.
                </div>

                <form @submit.prevent="submitPinComment()" class="bg-white border border-line-strong rounded-xl p-3 space-y-2.5 focus-within:border-brand-500 transition">
                    <div x-show="pendingPin" x-cloak class="flex items-center justify-between text-2xs">
                        <span class="font-medium text-brand-600 tabular-nums"
                            x-text="`Pin at (${pendingPin?.x}%, ${pendingPin?.y}%)${pendingPin?.page_number ? ' · Page ' + pendingPin.page_number : ''}`"></span>
                        <button type="button" @click="pendingPin = null" class="text-ink-faint hover:text-ink-primary">Cancel</button>
                    </div>

                    <textarea
                        x-ref="pinCommentInput"
                        x-model="pinComment.body"
                        rows="2"
                        :placeholder="pendingPin ? 'Add feedback for this pin…' : 'Tap or click the canvas to place a pin first…'"
                        class="w-full text-base sm:text-13 text-ink-primary placeholder:text-ink-faint outline-none resize-none bg-transparent"
                    ></textarea>

                    <div class="flex items-center justify-between gap-2 pt-1">
                        <button type="button" @click="insertMention('pin')" class="text-xs text-ink-faint hover:text-ink-primary transition">
                            @ Mention
                        </button>

                        <div class="flex items-center gap-2">
                            <select
                                x-model="pinComment.assigned_to"
                                aria-label="Assign pinned comment"
                                class="bg-white border border-line-strong rounded-lg px-2.5 py-1.5 text-xs font-medium text-ink-secondary outline-none"
                            >
                                <option value="">Assign ▾</option>
                                <template x-for="m in members" :key="m.id">
                                    <option :value="m.id" x-text="m.name"></option>
                                </template>
                            </select>

                            <x-ui.button type="submit" variant="primary" size="sm" x-bind:disabled="!pendingPin || !pinComment.body.trim()">
                                Send
                            </x-ui.button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
