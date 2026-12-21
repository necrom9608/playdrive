<template>
    <teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-950/80" @click="$emit('close')" />
            <div class="relative z-10 flex max-h-[90vh] w-full max-w-xl flex-col overflow-hidden rounded-3xl border border-slate-800 bg-slate-900 shadow-2xl">
                <div class="flex items-center gap-3 border-b border-slate-800 px-6 py-4">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl border border-slate-700 bg-slate-950">
                        <ClipboardDocumentCheckIcon class="h-6 w-6 text-amber-300" />
                    </div>
                    <div class="flex-1">
                        <h2 class="text-lg font-semibold text-white">Afsluit-checklist</h2>
                        <p class="text-sm text-slate-400">
                            Vink elk punt pas af als het echt gedaan is<span v-if="auth.displayName">, je vinkt af als <span class="font-semibold text-slate-200">{{ auth.displayName }}</span></span>.
                        </p>
                    </div>
                    <button type="button" class="rounded-xl p-2 text-slate-400 transition hover:bg-slate-800 hover:text-white" aria-label="Sluiten" @click="$emit('close')">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </div>

                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-6">
                    <div v-if="loading && !run" class="py-10 text-center text-slate-500">Laden…</div>
                    <div v-if="error" class="rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-200">{{ error }}</div>

                    <template v-if="run">
                        <div v-if="completed" class="flex items-center gap-3 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
                            <CheckCircleIcon class="h-5 w-5 shrink-0" />
                            <span>Checklist afgerond om {{ time(run.completed_at) }}<span v-if="run.completed_by"> door {{ run.completed_by }}</span>.</span>
                        </div>

                        <p v-if="!run.checks.length" class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3 text-sm text-slate-400">
                            Er zijn geen punten ingesteld. Voeg ze toe in de backoffice (Afsluit-checklist).
                        </p>

                        <button
                            v-for="check in run.checks"
                            :key="check.id"
                            type="button"
                            :disabled="completed || busyId === check.id"
                            class="flex w-full items-center gap-4 rounded-2xl border px-4 py-4 text-left transition disabled:cursor-default"
                            :class="check.checked
                                ? 'border-emerald-500/40 bg-emerald-500/10'
                                : 'border-slate-700 bg-slate-950 hover:border-slate-500'"
                            @click="toggle(check)"
                        >
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border-2"
                                :class="check.checked ? 'border-emerald-400 bg-emerald-500 text-white' : 'border-slate-600'"
                            >
                                <ArrowPathIcon v-if="busyId === check.id" class="h-4 w-4 animate-spin text-slate-300" />
                                <CheckIcon v-else-if="check.checked" class="h-5 w-5" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-base font-semibold" :class="check.checked ? 'text-emerald-100' : 'text-white'">{{ check.label }}</span>
                                <span v-if="check.description" class="block text-sm text-slate-400">{{ check.description }}</span>
                                <span v-if="check.checked" class="mt-0.5 block text-xs text-emerald-300/80">
                                    {{ check.checked_by || 'Onbekend' }} · {{ time(check.checked_at) }}
                                </span>
                            </span>
                        </button>

                        <div v-if="!completed" class="pt-2">
                            <label class="mb-1 block text-sm font-medium text-slate-300">Opmerking (optioneel)</label>
                            <textarea
                                v-model="notes"
                                rows="2"
                                maxlength="2000"
                                class="w-full rounded-2xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none focus:border-blue-500"
                                placeholder="Bv. popcornmachine stuk, lamp boven kapot…"
                            />
                        </div>
                        <p v-else-if="run.notes" class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3 text-sm text-slate-300">{{ run.notes }}</p>
                    </template>
                </div>

                <div class="flex items-center gap-3 border-t border-slate-800 px-6 py-4">
                    <button
                        v-if="completed"
                        type="button"
                        class="rounded-2xl bg-rose-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-rose-500"
                        @click="$emit('completed', run)"
                    >
                        {{ continueLabel }}
                    </button>
                    <button
                        v-else
                        type="button"
                        :disabled="!run || remaining > 0 || saving"
                        class="rounded-2xl bg-rose-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-rose-500 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="complete"
                    >
                        {{ saving ? 'Bezig…' : continueLabel }}
                    </button>
                    <span v-if="run && !completed && remaining > 0" class="text-sm text-amber-200">
                        Nog {{ remaining }} {{ remaining === 1 ? 'punt' : 'punten' }} open
                    </span>
                    <button type="button" class="ml-auto rounded-2xl border border-slate-700 px-5 py-3 text-sm font-medium text-slate-300 hover:bg-slate-800" @click="$emit('close')">Annuleren</button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import {
    ArrowPathIcon,
    CheckCircleIcon,
    CheckIcon,
    ClipboardDocumentCheckIcon,
    XMarkIcon,
} from '@heroicons/vue/24/outline'
import { useAuthStore } from '../../../stores/authStore'
import { completeClosingChecklist, openClosingChecklist, setClosingCheck } from '../services/floorApi'

const props = defineProps({
    open: { type: Boolean, default: false },
    // tekst van de knop na het afronden (bv. "Verder: stroom uitzetten")
    continueLabel: { type: String, default: 'Afronden' },
})
const emit = defineEmits(['close', 'completed'])

const auth = useAuthStore()
const run = ref(null)
const loading = ref(false)
const saving = ref(false)
const busyId = ref(null)
const error = ref('')
const notes = ref('')

const completed = computed(() => !!run.value?.completed_at)
const remaining = computed(() => (run.value?.checks ?? []).filter(c => !c.checked).length)

function time(iso) {
    return iso ? new Date(iso).toLocaleTimeString('nl-BE', { hour: '2-digit', minute: '2-digit' }) : ''
}

function message(e, fallback) {
    return e?.data?.message || e?.message || fallback
}

async function load() {
    loading.value = true
    error.value = ''
    try {
        run.value = await openClosingChecklist()
        notes.value = run.value?.notes || ''
    } catch (e) {
        error.value = message(e, 'Kon de checklist niet laden.')
    } finally {
        loading.value = false
    }
}

async function toggle(check) {
    if (completed.value || busyId.value) return
    busyId.value = check.id
    error.value = ''
    try {
        run.value = await setClosingCheck(run.value.id, check.id, !check.checked)
    } catch (e) {
        error.value = message(e, 'Kon dit punt niet opslaan.')
    } finally {
        busyId.value = null
    }
}

async function complete() {
    if (remaining.value > 0 || saving.value) return
    saving.value = true
    error.value = ''
    try {
        run.value = await completeClosingChecklist(run.value.id, notes.value)
        emit('completed', run.value)
    } catch (e) {
        error.value = message(e, 'Kon de checklist niet afronden.')
    } finally {
        saving.value = false
    }
}

watch(() => props.open, (isOpen) => {
    if (isOpen) {
        run.value = null
        load()
    }
}, { immediate: true })
</script>
