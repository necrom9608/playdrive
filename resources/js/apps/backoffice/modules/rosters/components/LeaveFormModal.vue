<template>
    <teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-950/80" @click="$emit('close')" />

            <div class="relative z-10 max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl border border-slate-800 bg-slate-900 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4">
                    <div>
                        <h2 class="text-lg font-semibold text-white">{{ isEdit ? 'Verlof bewerken' : 'Verlof toevoegen' }}</h2>
                        <p v-if="!isEdit" class="mt-1 text-xs text-slate-400">Verlof dat je hier invoert is meteen goedgekeurd.</p>
                    </div>
                    <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-700 text-slate-300 transition hover:bg-slate-800 hover:text-white" @click="$emit('close')">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                    </button>
                </div>

                <div class="p-6">
                    <div v-if="error" class="mb-4 rounded-2xl border border-red-800 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ error }}</div>

                    <div class="space-y-4">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-300">Medewerker *</label>
                            <select v-model="form.user_id" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none transition focus:border-sky-500">
                                <option :value="null" disabled>Kies een medewerker</option>
                                <option v-for="s in activeStaff" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-slate-300">Soort</label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="t in types"
                                    :key="t.code"
                                    type="button"
                                    class="flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition"
                                    :class="form.type === t.code ? 'border-white bg-slate-800 text-white' : 'border-slate-700 text-slate-300 hover:bg-slate-800'"
                                    @click="form.type = t.code"
                                >
                                    <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: t.color }" />
                                    {{ t.label }}
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="mb-1 block text-sm font-medium text-slate-300">Van *</label>
                                <input v-model="form.start_date" type="date" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none transition focus:border-sky-500" @change="syncEnd" />
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-slate-300">Tot en met *</label>
                                <input v-model="form.end_date" type="date" :min="form.start_date" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none transition focus:border-sky-500" />
                            </div>
                        </div>

                        <div>
                            <div class="flex gap-1 rounded-xl border border-slate-800 bg-slate-950 p-1 w-fit">
                                <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-medium transition" :class="!form.partial ? 'bg-slate-700 text-white' : 'text-slate-400'" @click="form.partial = false">Hele dag</button>
                                <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-medium transition" :class="form.partial ? 'bg-slate-700 text-white' : 'text-slate-400'" @click="form.partial = true">Deel van de dag</button>
                            </div>
                            <div v-if="form.partial" class="mt-3 grid grid-cols-2 gap-3">
                                <input v-model="form.start_time" type="time" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none transition focus:border-sky-500" />
                                <input v-model="form.end_time" type="time" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none transition focus:border-sky-500" />
                                <p class="col-span-2 text-[11px] text-slate-500">Geldt voor elke dag in de periode. Enkel shiften die in deze uren vallen tellen als conflict.</p>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-300">Notitie</label>
                            <input v-model="form.reason" type="text" maxlength="500" placeholder="optioneel" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white outline-none transition focus:border-sky-500" />
                        </div>

                        <label v-if="!isEdit || leave?.status === 'approved'" class="flex items-start gap-3 rounded-xl border border-slate-800 bg-slate-950/60 px-3.5 py-3">
                            <input v-model="form.remove_from_shifts" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-slate-600 bg-slate-950" />
                            <span class="text-sm text-slate-300">
                                Haal deze persoon uit de shiften die al ingepland staan in deze periode
                                <span class="block text-[11px] text-slate-500">De plek komt dan open te staan op het weekbord.</span>
                            </span>
                        </label>

                        <div class="flex flex-wrap gap-3 pt-2">
                            <button type="button" :disabled="saving || !valid" class="rounded-xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-60" @click="submitForm">
                                {{ saving ? 'Opslaan...' : 'Opslaan' }}
                            </button>
                            <button type="button" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="$emit('close')">Annuleren</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script setup>
import { computed, reactive, watch } from 'vue'

const props = defineProps({
    open:   { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    error:  { type: String, default: '' },
    leave:  { type: Object, default: null },
    staff:  { type: Array, default: () => [] },
    types:  { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'submit'])

const isEdit = computed(() => !!props.leave?.id)
const activeStaff = computed(() => props.staff.filter(s => s.is_active || s.id === props.leave?.user_id))

const form = reactive({
    user_id: null, type: 'V', start_date: '', end_date: '',
    partial: false, start_time: '09:00', end_time: '13:00',
    reason: '', remove_from_shifts: true,
})

function todayISO() {
    const d = new Date()
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

watch(() => props.open, (open) => {
    if (!open) return
    const l = props.leave
    form.user_id    = l?.user_id ?? null
    form.type       = l?.type ?? 'V'
    form.start_date = l?.start_date ?? todayISO()
    form.end_date   = l?.end_date ?? form.start_date
    form.partial    = !!(l?.start_time && l?.end_time)
    form.start_time = l?.start_time ?? '09:00'
    form.end_time   = l?.end_time ?? '13:00'
    form.reason     = l?.reason ?? ''
    form.remove_from_shifts = true
})

function syncEnd() {
    if (!form.end_date || form.end_date < form.start_date) form.end_date = form.start_date
}

const valid = computed(() =>
    form.user_id && form.type && form.start_date && form.end_date && form.end_date >= form.start_date
    && (!form.partial || (form.start_time && form.end_time && form.start_time !== form.end_time)))

function submitForm() {
    if (!valid.value) return
    emit('submit', {
        user_id: form.user_id,
        type: form.type,
        start_date: form.start_date,
        end_date: form.end_date,
        start_time: form.partial ? form.start_time : null,
        end_time: form.partial ? form.end_time : null,
        reason: form.reason || null,
        remove_from_shifts: form.remove_from_shifts,
    })
}
</script>
