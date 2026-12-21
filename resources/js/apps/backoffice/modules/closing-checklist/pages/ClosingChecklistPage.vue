<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-white">Afsluit-checklist</h1>
                <p class="mt-2 text-slate-400">Bij "Zaal sluiten" aan de kassa moet elk punt apart afgevinkt worden. Hier zie je per avond wie wat afvinkte en beheer je de punten.</p>
            </div>
            <div class="inline-flex rounded-2xl border border-slate-800 bg-slate-900 p-1">
                <button
                    v-for="t in tabs"
                    :key="t.key"
                    type="button"
                    class="rounded-xl px-4 py-2 text-sm font-semibold transition"
                    :class="tab === t.key ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-white'"
                    @click="tab = t.key"
                >
                    {{ t.label }}
                </button>
            </div>
        </div>

        <div v-if="error" class="rounded-2xl border border-red-800 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ error }}</div>

        <!-- ── Overzicht per avond ─────────────────────────────────────────── -->
        <template v-if="tab === 'runs'">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-400">Van</label>
                    <input v-model="range.from" type="date" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white outline-none focus:border-blue-500" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-400">Tot</label>
                    <input v-model="range.to" type="date" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white outline-none focus:border-blue-500" />
                </div>
                <button type="button" :disabled="loadingRuns" class="rounded-xl border border-slate-700 px-4 py-2 text-sm font-medium text-slate-300 transition hover:bg-slate-800 disabled:opacity-60" @click="loadRuns">
                    {{ loadingRuns ? 'Laden...' : 'Toon' }}
                </button>
                <div v-if="runs.length" class="ml-auto flex gap-2 text-sm">
                    <span class="rounded-full bg-emerald-500/15 px-3 py-1 font-semibold text-emerald-300">{{ completedCount }} afgerond</span>
                    <span v-if="openCount" class="rounded-full bg-rose-500/15 px-3 py-1 font-semibold text-rose-300">{{ openCount }} niet afgerond</span>
                </div>
            </div>

            <div v-if="loadingRuns && !runs.length" class="rounded-2xl border border-slate-800 bg-slate-900 p-6 text-sm text-slate-400">Laden...</div>
            <div v-else-if="!runs.length" class="rounded-2xl border border-slate-800 bg-slate-900 p-6 text-sm text-slate-400">Geen afsluitingen in deze periode.</div>

            <div class="space-y-3">
                <div v-for="run in runs" :key="run.id" class="rounded-2xl border bg-slate-900" :class="run.completed_at ? 'border-slate-800' : 'border-rose-800/60'">
                    <button type="button" class="flex w-full flex-wrap items-center gap-3 px-5 py-4 text-left" @click="toggleRun(run.id)">
                        <span class="w-44 font-semibold capitalize text-white">{{ formatDate(run.business_date) }}</span>
                        <span
                            class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
                            :class="run.completed_at ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300'"
                        >
                            {{ run.completed_at ? `Afgerond ${formatTime(run.completed_at)}` : `Niet afgerond (${run.checked_count}/${run.total_count})` }}
                        </span>
                        <span class="text-sm text-slate-400">
                            <template v-if="run.completed_by">door {{ run.completed_by }}</template>
                            <template v-else-if="run.started_by">gestart door {{ run.started_by }} om {{ formatTime(run.started_at) }}</template>
                        </span>
                        <span v-if="run.notes" class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2.5 py-1 text-xs font-semibold text-amber-200">Opmerking</span>
                        <span class="ml-auto text-xs text-slate-500">{{ expanded[run.id] ? 'Verbergen' : 'Details' }}</span>
                    </button>

                    <div v-if="expanded[run.id]" class="space-y-3 border-t border-slate-800 px-5 py-4">
                        <p v-if="run.notes" class="whitespace-pre-line rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">{{ run.notes }}</p>
                        <table class="min-w-full text-sm">
                            <thead class="text-slate-400">
                                <tr>
                                    <th class="py-2 pr-4 text-left font-semibold">Punt</th>
                                    <th class="py-2 pr-4 text-left font-semibold">Afgevinkt door</th>
                                    <th class="py-2 text-left font-semibold">Om</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="check in run.checks" :key="check.id" class="border-t border-slate-800">
                                    <td class="py-2 pr-4" :class="check.checked ? 'text-white' : 'text-rose-300'">
                                        {{ check.checked ? '✓' : '✗' }} {{ check.label }}
                                    </td>
                                    <td class="py-2 pr-4 text-slate-300">{{ check.checked ? (check.checked_by || 'Onbekend') : '—' }}</td>
                                    <td class="py-2 text-slate-300">{{ check.checked ? formatTime(check.checked_at) : '—' }}</td>
                                </tr>
                                <tr v-if="!run.checks.length" class="border-t border-slate-800">
                                    <td colspan="3" class="py-2 text-slate-500">Geen punten in deze ronde.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </template>

        <!-- ── Punten beheren ──────────────────────────────────────────────── -->
        <template v-else>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" :disabled="loadingItems" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800 disabled:opacity-60" @click="restoreDefaults">Standaardpunten toevoegen</button>
                <button type="button" class="rounded-xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500" @click="openCreate">Nieuw punt</button>
            </div>

            <div class="rounded-2xl border border-slate-800 bg-slate-900">
                <div v-if="loadingItems && !items.length" class="p-6 text-sm text-slate-400">Laden...</div>
                <div v-else-if="!items.length" class="p-6 text-sm text-slate-400">Nog geen punten. Zonder actieve punten verschijnt er bij "Zaal sluiten" geen checklist.</div>
                <table v-else class="min-w-full text-sm">
                    <thead class="bg-slate-950 text-slate-300">
                        <tr>
                            <th class="w-16 px-4 py-3 text-left font-semibold">#</th>
                            <th class="px-4 py-3 text-left font-semibold">Punt</th>
                            <th class="px-4 py-3 text-left font-semibold">Actief</th>
                            <th class="px-4 py-3 text-right font-semibold">Acties</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(item, index) in items"
                            :key="item.id"
                            draggable="true"
                            class="border-t border-slate-800"
                            :class="draggingId === item.id ? 'opacity-40' : ''"
                            @dragstart="draggingId = item.id"
                            @dragend="draggingId = null"
                            @dragover.prevent
                            @drop="onDrop(item.id)"
                        >
                            <td class="cursor-move px-4 py-3 text-slate-400">↕ {{ index + 1 }}</td>
                            <td class="px-4 py-3">
                                <div :class="item.is_active ? 'text-white' : 'text-slate-500 line-through'">{{ item.label }}</div>
                                <div v-if="item.description" class="text-xs text-slate-400">{{ item.description }}</div>
                            </td>
                            <td class="px-4 py-3"><ToggleSwitch :model-value="item.is_active" @update:model-value="(v) => toggleActive(item, v)" /></td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2">
                                    <button type="button" class="rounded-lg border border-slate-700 px-3 py-2 text-xs font-medium text-slate-300 transition hover:bg-slate-800" @click="openEdit(item)">Bewerken</button>
                                    <button type="button" class="rounded-lg border border-red-800 px-3 py-2 text-xs font-medium text-red-300 transition hover:bg-red-950/40" @click="remove(item)">Verwijderen</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-slate-500">Versleep rijen om de volgorde te wijzigen. Wijzigingen gelden vanaf de volgende afsluiting; oude afsluitingen blijven ongewijzigd.</p>
        </template>

        <ModalDialog :open="modalOpen" :title="form.id ? 'Punt bewerken' : 'Nieuw punt'" @close="modalOpen = false">
            <form class="space-y-4" @submit.prevent="save">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-300">Punt</label>
                    <input v-model="form.label" type="text" maxlength="150" required class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-white outline-none focus:border-blue-500" placeholder="Bijvoorbeeld: Schuifdeur afgesloten" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-300">Uitleg (optioneel)</label>
                    <input v-model="form.description" type="text" maxlength="255" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-white outline-none focus:border-blue-500" placeholder="Bijvoorbeeld: slot omdraaien en aan de deur trekken" />
                </div>
                <label class="flex items-center gap-3 text-sm text-slate-300">
                    <ToggleSwitch v-model="form.is_active" /> Actief
                </label>
                <div class="flex gap-3 pt-2">
                    <button type="submit" :disabled="saving || !form.label.trim()" class="rounded-xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-60">{{ saving ? 'Opslaan...' : 'Opslaan' }}</button>
                    <button type="button" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="modalOpen = false">Annuleren</button>
                </div>
            </form>
        </ModalDialog>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import ModalDialog from '../../../components/ModalDialog.vue'
import ToggleSwitch from '../../../components/ToggleSwitch.vue'
import {
    addDefaultItems,
    createItem,
    deleteItem,
    fetchItems,
    fetchRuns,
    reorderItems,
    updateItem,
} from '../services/closingChecklistApi'

const tabs = [
    { key: 'runs', label: 'Overzicht per avond' },
    { key: 'items', label: 'Punten' },
]
const tab = ref('runs')
const error = ref('')

// ── Overzicht ───────────────────────────────────────────────────────────────
const runs = ref([])
const loadingRuns = ref(false)
const expanded = reactive({})
const range = reactive({ from: '', to: '' })

const completedCount = computed(() => runs.value.filter(r => r.completed_at).length)
const openCount = computed(() => runs.value.length - completedCount.value)

function message(e, fallback) {
    return e?.data?.message || e?.message || fallback
}

async function loadRuns() {
    loadingRuns.value = true
    error.value = ''
    try {
        const data = await fetchRuns({ from: range.from, to: range.to })
        runs.value = data.runs
        range.from = data.from
        range.to = data.to
        // Niet afgeronde avonden staan standaard open.
        for (const r of data.runs) if (!r.completed_at && expanded[r.id] === undefined) expanded[r.id] = true
    } catch (e) {
        error.value = message(e, 'Kon de afsluitingen niet laden.')
    } finally {
        loadingRuns.value = false
    }
}

function toggleRun(id) {
    expanded[id] = !expanded[id]
}

function formatDate(date) {
    return new Date(`${date}T12:00:00`).toLocaleDateString('nl-BE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
}

function formatTime(iso) {
    return iso ? new Date(iso).toLocaleTimeString('nl-BE', { hour: '2-digit', minute: '2-digit' }) : ''
}

// ── Punten ──────────────────────────────────────────────────────────────────
const items = ref([])
const loadingItems = ref(false)
const saving = ref(false)
const modalOpen = ref(false)
const draggingId = ref(null)
const form = reactive({ id: null, label: '', description: '', is_active: true })

async function loadItems() {
    loadingItems.value = true
    error.value = ''
    try {
        items.value = await fetchItems()
    } catch (e) {
        error.value = message(e, 'Kon de punten niet laden.')
    } finally {
        loadingItems.value = false
    }
}

function openCreate() {
    Object.assign(form, { id: null, label: '', description: '', is_active: true })
    modalOpen.value = true
}

function openEdit(item) {
    Object.assign(form, { id: item.id, label: item.label, description: item.description || '', is_active: item.is_active })
    modalOpen.value = true
}

async function save() {
    saving.value = true
    error.value = ''
    const payload = { label: form.label, description: form.description || null, is_active: form.is_active }
    try {
        if (form.id) await updateItem(form.id, payload)
        else await createItem(payload)
        modalOpen.value = false
        await loadItems()
    } catch (e) {
        error.value = message(e, 'Kon het punt niet opslaan.')
    } finally {
        saving.value = false
    }
}

async function toggleActive(item, value) {
    try {
        await updateItem(item.id, { label: item.label, description: item.description, is_active: value })
        item.is_active = value
    } catch (e) {
        error.value = message(e, 'Kon het punt niet bijwerken.')
    }
}

async function remove(item) {
    if (!window.confirm(`"${item.label}" verwijderen? Oude afsluitingen blijven bewaard.`)) return
    try {
        await deleteItem(item.id)
        await loadItems()
    } catch (e) {
        error.value = message(e, 'Kon het punt niet verwijderen.')
    }
}

async function onDrop(targetId) {
    const fromId = draggingId.value
    draggingId.value = null
    if (!fromId || fromId === targetId) return
    const list = [...items.value]
    const from = list.findIndex(i => i.id === fromId)
    const to = list.findIndex(i => i.id === targetId)
    const [moved] = list.splice(from, 1)
    list.splice(to, 0, moved)
    items.value = list
    try {
        items.value = await reorderItems(list.map(i => i.id))
    } catch (e) {
        error.value = message(e, 'Kon de volgorde niet opslaan.')
        loadItems()
    }
}

async function restoreDefaults() {
    try {
        items.value = await addDefaultItems()
    } catch (e) {
        error.value = message(e, 'Kon de standaardpunten niet toevoegen.')
    }
}

watch(tab, (t) => {
    if (t === 'items' && !items.value.length) loadItems()
})

onMounted(loadRuns)
</script>
