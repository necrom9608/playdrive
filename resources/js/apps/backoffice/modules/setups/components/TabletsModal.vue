<template>
    <ModalDialog
        :open="open"
        title="Tablets bedienen"
        :description="summary"
        @close="$emit('close')"
    >
        <div v-if="error" class="mb-4 rounded-2xl border border-red-800 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ error }}</div>
        <div v-if="done" class="mb-4 rounded-2xl border border-emerald-700/50 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{{ done }}</div>

        <!-- Game -->
        <span class="block text-sm font-medium text-slate-300">Game</span>
        <div class="mt-2 grid gap-2 sm:grid-cols-3">
            <button
                v-for="g in games"
                :key="g.id"
                type="button"
                class="rounded-xl border px-4 py-3 text-left text-sm transition"
                :class="selectedId === g.id ? 'border-blue-500 bg-blue-500/15 text-white' : 'border-slate-700 bg-slate-950 text-slate-200 hover:bg-slate-800'"
                @click="selectGame(g)"
            >
                <span class="block font-semibold">{{ g.name }}</span>
                <span class="block text-xs text-slate-500">{{ g.needs_room ? 'Met kamercode' : g.uses_seat ? 'Met stoelnummer' : 'Zelfde pagina' }} · {{ g.orientation === 'portrait' ? 'staand' : 'liggend' }}</span>
            </button>
            <button
                type="button"
                class="rounded-xl border px-4 py-3 text-left text-sm transition"
                :class="selectedId === 0 ? 'border-blue-500 bg-blue-500/15 text-white' : 'border-slate-700 bg-slate-950 text-slate-200 hover:bg-slate-800'"
                @click="selectGame(null)"
            >
                <span class="block font-semibold">Wachtscherm</span>
                <span class="block text-xs text-slate-500">Geen game</span>
            </button>
        </div>

        <!-- Pc (vaste kamer per pc) -->
        <div v-if="selected?.per_pc && pcs.length" class="mt-5">
            <span class="block text-sm font-medium text-slate-300">Op welke pc speel je?</span>
            <div class="mt-2 grid gap-2 sm:grid-cols-3">
                <button
                    v-for="p in pcs"
                    :key="p.id"
                    type="button"
                    class="flex items-center gap-2 rounded-xl border px-3 py-2 text-left text-sm transition"
                    :class="pcId === p.id ? 'border-blue-500 bg-blue-500/15 text-white' : 'border-slate-700 bg-slate-950 text-slate-200 hover:bg-slate-800'"
                    @click="selectPc(p)"
                >
                    <span class="truncate">{{ p.name || `Pc #${p.id}` }}</span>
                    <span v-if="!selected.default_room" class="ml-auto shrink-0 font-mono text-xs text-slate-500">{{ selected.rooms?.[p.id] || 'nieuw' }}</span>
                </button>
            </div>
        </div>

        <!-- Kamercode -->
        <div v-if="selected?.needs_room" class="mt-5 space-y-2">
            <span class="block text-sm font-medium text-slate-300">Kamercode</span>
            <input
                v-model="room"
                type="text"
                maxlength="12"
                placeholder="GAME"
                class="input w-40 font-mono uppercase tracking-widest"
                @keydown.enter.prevent="launch(false)"
            >
            <p v-if="selected.per_pc && selected.default_room" class="text-xs text-slate-500">
                In de zaak heet de kamer altijd {{ selected.default_room }}. Staat er een andere code op de tv, omdat er al een pc in die kamer speelt, neem dan die.
            </p>
            <p v-else-if="selected.per_pc" class="text-xs text-slate-500">
                De code staat op het tv-scherm en wordt onthouden{{ pc ? ` voor ${pc.name || 'deze pc'}` : '' }}.
                Zet in TubeGames op de werkbon "Vaste kamercode" aan, dan houdt de pc altijd dezelfde code.
            </p>
            <p v-else class="text-xs text-slate-500">
                Wordt onthouden voor de volgende keer. Met een vaste kamer in de game (bv. GAME) hoef je hem nooit te wijzigen.
            </p>
        </div>
        <p v-if="preview" class="mt-3 truncate font-mono text-xs text-slate-500" :title="preview">{{ preview }}</p>

        <!-- Tablets -->
        <div class="mt-5 flex items-center justify-between">
            <span class="text-sm font-medium text-slate-300">Tablets</span>
            <span class="flex gap-3 text-xs">
                <button type="button" class="text-sky-400 hover:text-sky-300" @click="selectAll">Alles</button>
                <button type="button" class="text-sky-400 hover:text-sky-300" @click="chosen = []">Geen</button>
                <button type="button" class="text-sky-400 hover:text-sky-300" @click="selectOnline">Enkel online</button>
                <button v-if="tablets.length" type="button" class="text-sky-400 hover:text-sky-300" title="Stickers voor de gekozen tablets (of alle)" @click="printStickers">QR-stickers printen</button>
            </span>
        </div>
        <div v-if="!tablets.length" class="mt-2 rounded-xl border border-slate-800 px-4 py-3 text-sm text-slate-500">
            Nog geen tablets gekoppeld.
        </div>
        <div class="mt-2 grid gap-2 sm:grid-cols-3">
            <label
                v-for="t in tablets"
                :key="t.id"
                class="flex items-center gap-2 rounded-xl border border-slate-800 bg-slate-950 px-3 py-2 text-sm"
                :class="t.is_active ? 'text-slate-200' : 'text-slate-600'"
            >
                <input v-model="chosen" type="checkbox" :value="t.id" :disabled="!t.is_active" class="h-4 w-4 accent-blue-500">
                <span class="truncate">{{ t.name || `Tablet #${t.id}` }}</span>
                <span class="ml-auto shrink-0 text-xs" :class="badgeClass(t)">{{ badge(t) }}</span>
            </label>
        </div>

        <div class="mt-6 flex flex-wrap justify-between gap-2">
            <button type="button" :disabled="sending || !chosen.length" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800 disabled:opacity-50" @click="launch(true)">
                Alle gekozen naar wachtscherm
            </button>
            <button type="button" :disabled="sending || !chosen.length || selectedId === null" class="rounded-xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50" @click="launch(false)">
                {{ launchLabel }}
            </button>
        </div>

        <!-- Games beheren -->
        <div class="mt-6 border-t border-slate-800 pt-4">
            <button type="button" class="text-sm text-slate-400 hover:text-slate-200" @click="manage = !manage">
                {{ manage ? 'Games beheren sluiten' : 'Games beheren' }}
            </button>
            <div v-if="manage" class="mt-3 space-y-3">
                <div v-for="g in games" :key="g.id" class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-800 px-3 py-2 text-sm">
                    <GameArt :game="g" class="h-14 w-28 shrink-0 rounded-lg" />
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold text-slate-200">{{ g.name }}<span v-if="g.default_room" class="ml-2 font-mono text-xs text-slate-500">{{ g.default_room }}</span></div>
                        <div class="truncate font-mono text-xs text-slate-500">{{ g.url }}</div>
                    </div>
                    <button type="button" class="text-xs text-sky-400 hover:text-sky-300" @click="editGame(g)">Wijzigen</button>
                    <button type="button" class="text-xs text-rose-400 hover:text-rose-300" @click="removeGame(g)">Verwijderen</button>
                    <!-- Beeld voor de tegels in de frontdesk en de staff-app -->
                    <div class="flex w-full flex-wrap gap-x-5 gap-y-1 text-xs">
                        <span v-for="a in ART" :key="a.slot" class="inline-flex items-center gap-2">
                            <label class="cursor-pointer text-sky-400 focus-within:underline hover:text-sky-300">
                                {{ g[a.key] ? `${a.label} vervangen` : `${a.label} opladen` }}
                                <input type="file" accept="image/png,image/webp,image/jpeg,image/gif" class="sr-only" :disabled="sending" @change="uploadArt(g, a.slot, $event)">
                            </label>
                            <button v-if="g[a.key]" type="button" class="text-slate-500 hover:text-rose-300" :aria-label="`${a.label} van ${g.name} wissen`" :disabled="sending" @click="removeArt(g, a.slot)">wissen</button>
                        </span>
                    </div>
                </div>
                <p class="text-xs text-slate-500">Een logo zonder achtergrond (png of webp) staat het mooist. Zonder logo tonen de frontdesk en de staff-app de naam in grote letters.</p>

                <div class="space-y-2 rounded-xl border border-slate-800 p-3">
                    <span class="block text-sm font-medium text-slate-300">{{ form.id ? 'Game wijzigen' : 'Game toevoegen' }}</span>
                    <div class="grid gap-2 sm:grid-cols-[1fr_8rem]">
                        <input v-model="form.name" type="text" maxlength="80" placeholder="Naam (bv. Top Hat Derby)" class="input">
                        <input v-model="form.default_room" type="text" maxlength="12" placeholder="Kamer" class="input font-mono uppercase">
                    </div>
                    <input v-model="form.url" type="text" maxlength="1000" placeholder="https://derby.playmix.be/controller?room={room}&seat={seat}" class="input w-full font-mono">
                    <div class="flex flex-wrap items-center gap-2 text-sm text-slate-300">
                        <span class="mr-1">Tablet</span>
                        <button
                            v-for="o in ORIENTATIONS"
                            :key="o.id"
                            type="button"
                            class="flex items-center gap-2 rounded-xl border px-3 py-2 transition"
                            :class="form.orientation === o.id ? 'border-blue-500 bg-blue-500/15 text-white' : 'border-slate-700 bg-slate-950 hover:bg-slate-800'"
                            :aria-pressed="form.orientation === o.id"
                            @click="form.orientation = o.id"
                        >
                            <span class="rounded-sm border-2 border-current" :class="o.icon" />
                            {{ o.label }}
                        </button>
                    </div>
                    <p class="text-xs text-slate-500">
                        In de url: <span class="font-mono">{room}</span> = kamercode, <span class="font-mono">{seat}</span> = stoelnummer 1, 2, 3 … (volgorde van de namen),
                        <span class="font-mono">{device}</span> = naam van de tablet.
                    </p>
                    <div class="flex gap-2">
                        <button type="button" :disabled="sending || !form.name.trim() || !form.url.trim()" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50" @click="saveGame">
                            {{ form.id ? 'Bewaren' : 'Toevoegen' }}
                        </button>
                        <button v-if="form.id" type="button" class="rounded-xl border border-slate-700 px-4 py-2 text-sm text-slate-300 hover:bg-slate-800" @click="resetForm">Annuleren</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-6 flex">
            <button type="button" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="$emit('close')">Sluiten</button>
        </div>
    </ModalDialog>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import ModalDialog from '../../../components/ModalDialog.vue'
import GameArt from '../../../../../shared/components/tablets/GameArt.vue'
import { printTabletStickers } from '../utils/tabletStickers'
import { createTabletGame, deleteTabletGame, deleteTabletGameArt, fetchTabletGames, launchTablets, updateTabletGame, uploadTabletGameArt } from '../services/setupApi'

const props = defineProps({
    open: { type: Boolean, default: false },
})
const emit = defineEmits(['close', 'launched'])

const games = ref([])
const tablets = ref([])
const pcs = ref([])
const pcId = ref(null)       // gekozen pc bij een game met een kamer per pc
const selectedId = ref(null)   // id van de game, 0 = wachtscherm, null = niets gekozen
const room = ref('')
const chosen = ref([])
const sending = ref(false)
const error = ref('')
const done = ref('')
const manage = ref(false)
const ORIENTATIONS = [
    { id: 'landscape', label: 'Liggend', icon: 'h-3 w-5' },
    { id: 'portrait', label: 'Staand', icon: 'h-5 w-3' },
]
const ART = [
    { slot: 'logo', key: 'logo_url', label: 'Logo' },
    { slot: 'background', key: 'background_url', label: 'Achtergrond' },
]
const form = reactive({ id: null, name: '', url: '', orientation: 'landscape', default_room: '' })

const selected = computed(() => games.value.find((g) => g.id === selectedId.value) || null)
const pc = computed(() => pcs.value.find((p) => p.id === pcId.value) || null)
const onlineCount = computed(() => tablets.value.filter((t) => t.online).length)
const summary = computed(() => `${onlineCount.value} van ${tablets.value.length} tablets online`)

const launchLabel = computed(() => {
    const n = chosen.value.length
    const what = selectedId.value === 0 ? 'Wachtscherm' : selected.value?.name || 'Game'
    return `${what} op ${n} tablet${n === 1 ? '' : 's'}`
})

const preview = computed(() => {
    const g = selected.value
    if (!g) return ''
    const first = tablets.value.find((t) => chosen.value.includes(t.id))
    return g.url
        .replaceAll('{room}', encodeURIComponent(room.value.trim().toUpperCase() || '…'))
        .replaceAll('{seat}', '1')
        .replaceAll('{device}', encodeURIComponent(first?.name || 'Tablet'))
        .replaceAll('{device_id}', String(first?.id || ''))
})

function badge(t) {
    if (!t.is_active) return 'uit'
    if (!t.online) return 'offline'
    return Number.isInteger(t.telemetry?.battery) ? `${t.telemetry.battery}%` : 'online'
}

function badgeClass(t) {
    if (!t.is_active || !t.online) return 'text-slate-600'
    const b = t.telemetry?.battery
    return Number.isInteger(b) && b <= 20 && !t.telemetry?.charging ? 'text-amber-300' : 'text-emerald-400'
}

function selectGame(g) {
    selectedId.value = g ? g.id : 0
    room.value = g?.default_room || ''
    pcId.value = null
    done.value = ''
}

function selectPc(p) {
    pcId.value = p.id
    room.value = selected.value?.default_room || selected.value?.rooms?.[p.id] || ''
    done.value = ''
}

function selectAll() {
    chosen.value = tablets.value.filter((t) => t.is_active).map((t) => t.id)
}

function selectOnline() {
    chosen.value = tablets.value.filter((t) => t.is_active && t.online).map((t) => t.id)
}

async function printStickers() {
    const picked = tablets.value.filter((t) => chosen.value.includes(t.id))
    try {
        await printTabletStickers(picked.length ? picked : tablets.value)
    } catch (e) {
        error.value = e.message || 'Printen mislukt.'
    }
}

async function load() {
    error.value = ''
    try {
        const res = await fetchTabletGames()
        games.value = res.games ?? []
        tablets.value = res.tablets ?? []
        pcs.value = res.pcs ?? []
        if (!chosen.value.length) selectOnline()
        if (selectedId.value === null && games.value.length) selectGame(games.value[0])
    } catch (e) {
        error.value = e.message || 'Laden mislukt.'
    }
}

async function launch(toIdle = false) {
    if (sending.value || !chosen.value.length) return
    const game = toIdle ? null : selected.value
    if (!toIdle && selectedId.value === null) return
    if (game?.needs_room && !room.value.trim()) {
        error.value = 'Geef de kamercode in.'
        return
    }
    sending.value = true
    error.value = ''
    done.value = ''
    try {
        const res = await launchTablets({
            game_id: game?.id ?? null,
            room: game?.needs_room ? room.value.trim().toUpperCase() : null,
            device_ids: chosen.value,
            pc_id: game?.per_pc ? pcId.value : null,
        })
        games.value = res.games ?? games.value
        const n = res.launched?.length ?? 0
        done.value = game
            ? `${game.name} gaat binnen enkele seconden open op ${n} tablet${n === 1 ? '' : 's'}.`
            : `${n} tablet${n === 1 ? '' : 's'} gaan terug naar het wachtscherm.`
        emit('launched')
    } catch (e) {
        error.value = e.message || 'Versturen mislukt.'
    } finally {
        sending.value = false
    }
}

function editGame(g) {
    Object.assign(form, { id: g.id, name: g.name, url: g.url, orientation: g.orientation || 'landscape', default_room: g.default_room || '' })
}

function resetForm() {
    Object.assign(form, { id: null, name: '', url: '', orientation: 'landscape', default_room: '' })
}

async function saveGame() {
    sending.value = true
    error.value = ''
    try {
        const payload = { name: form.name.trim(), url: form.url.trim(), orientation: form.orientation, default_room: form.default_room.trim() || null }
        if (form.id) await updateTabletGame(form.id, payload)
        else await createTabletGame(payload)
        resetForm()
        await load()
    } catch (e) {
        error.value = e.message || 'Bewaren mislukt.'
    } finally {
        sending.value = false
    }
}

async function changeArt(task) {
    sending.value = true
    error.value = ''
    try {
        const saved = await task()
        games.value = games.value.map((g) => (g.id === saved.id ? saved : g))
    } catch (e) {
        error.value = e.message || 'Bewaren mislukt.'
    } finally {
        sending.value = false
    }
}

function uploadArt(g, slot, event) {
    const file = event.target.files[0]
    event.target.value = ''
    if (file) changeArt(() => uploadTabletGameArt(g.id, slot, file))
}

function removeArt(g, slot) {
    changeArt(() => deleteTabletGameArt(g.id, slot))
}

async function removeGame(g) {
    if (!window.confirm(`"${g.name}" verwijderen uit de lijst?`)) return
    try {
        await deleteTabletGame(g.id)
        if (selectedId.value === g.id) selectedId.value = null
        await load()
    } catch (e) {
        error.value = e.message || 'Verwijderen mislukt.'
    }
}

watch(() => props.open, (open) => {
    if (!open) return
    done.value = ''
    chosen.value = []
    load()
}, { immediate: true })
</script>

<style scoped>
.input {
    border-radius: 0.75rem;
    border: 1px solid rgb(51 65 85);
    background: rgb(2 6 23);
    padding: 0.6rem 0.9rem;
    font-size: 0.875rem;
    color: white;
    outline: none;
}
.input:focus {
    border-color: rgb(14 165 233);
}
</style>
