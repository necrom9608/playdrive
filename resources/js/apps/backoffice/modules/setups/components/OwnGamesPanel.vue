<template>
    <div class="space-y-4">
        <div v-if="error" class="rounded-2xl border border-red-500/30 bg-red-500/10 px-5 py-4 text-sm text-red-200">{{ error }}</div>

        <!-- Server in de zaak en testtoestel -->
        <section v-if="loaded" class="grid gap-4 rounded-3xl border border-slate-800 bg-slate-900/80 px-5 py-4 text-sm lg:grid-cols-2">
            <div>
                <h2 class="font-semibold text-white">Server in de zaak</h2>
                <p v-if="!data.server" class="mt-1 text-slate-400">Heeft nog niets gemeld. De spellen verschijnen hier zodra de server ze klaar heeft.</p>
                <p v-else class="mt-1 flex flex-wrap items-center gap-x-2 text-slate-400">
                    <span class="h-2 w-2 rounded-full" :class="data.server.online ? 'bg-emerald-400' : 'bg-rose-400'" />
                    <span>{{ data.server.online ? 'Bereikbaar' : `Niets meer gehoord sinds ${date(data.server.seen_at)}` }}</span>
                    <span v-if="data.server.disk">· {{ gb(data.server.disk.free) }} vrij</span>
                </p>
            </div>
            <div>
                <h2 class="font-semibold text-white">Testtoestel</h2>
                <p class="mt-1 text-slate-400">Enkel voor spellen die niet vanzelf bijwerken: krijgt een nieuwe versie als eerste, de andere toestellen volgen pas na jouw klik.</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button
                        v-for="d in data.devices"
                        :key="d.id"
                        type="button"
                        :disabled="busy"
                        :aria-pressed="d.test"
                        class="rounded-full border px-3 py-1 text-xs font-semibold transition disabled:opacity-50"
                        :class="d.test ? 'border-amber-500/40 bg-amber-500/10 text-amber-200' : 'border-slate-700 text-slate-400 hover:text-white'"
                        @click="act(() => setOwnGamesTestDevice(d.id, !d.test))"
                    >
                        {{ d.name }}
                    </button>
                </div>
            </div>
        </section>

        <div v-if="loaded && !data.games.length" class="rounded-3xl border border-dashed border-slate-800 px-6 py-12 text-center">
            <PuzzlePieceIcon class="mx-auto h-10 w-10 text-slate-600" />
            <p class="mt-3 text-slate-300">Nog geen eigen spellen.</p>
        </div>

        <article v-for="g in data.games" :key="g.id" class="rounded-3xl border border-slate-800 bg-slate-900/80 p-5 shadow-xl shadow-slate-950/20">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h3 class="text-lg font-semibold text-white">{{ g.name }}</h3>
                    <p class="mt-1 text-sm text-slate-400">
                        <template v-if="!g.latest_build">Nog geen versie klaar.</template>
                        <template v-else-if="g.released_build === null">Build {{ g.latest_build }} staat klaar, nog niet vrijgegeven: enkel op het testtoestel.</template>
                        <template v-else-if="g.latest_build > g.released_build">Alle toestellen: build {{ g.released_build }} · testtoestel: build {{ g.latest_build }}</template>
                        <template v-else>Alle toestellen: build {{ g.released_build }}</template>
                        <template v-if="!g.auto_update && g.released_build !== null"> · vastgezet</template>
                    </p>
                    <p v-if="g.note" class="mt-1 text-sm" :class="g.note_error ? 'text-rose-300' : 'text-slate-500'">Server: {{ g.note }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="mr-2 flex items-center gap-2 text-sm text-slate-300" :class="{ 'opacity-50': busy }">
                        <ToggleSwitch :model-value="g.auto_update" :disabled="busy" @update:model-value="setAuto(g, $event)" />
                        Vanzelf bijwerken
                    </label>
                    <button
                        v-if="g.latest_build && (g.released_build === null || g.latest_build > g.released_build)"
                        type="button"
                        :disabled="busy"
                        class="rounded-xl bg-blue-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50"
                        @click="release(g)"
                    >
                        Build {{ g.latest_build }} naar alle toestellen
                    </button>
                    <button v-if="previous(g)" type="button" :disabled="busy" class="btn" @click="rollback(g)">
                        <ArrowUturnLeftIcon class="h-4 w-4" /> Terug naar build {{ previous(g) }}
                    </button>
                </div>
            </div>

            <ul class="mt-4 grid gap-1.5 sm:grid-cols-2 xl:grid-cols-3">
                <li v-for="s in rows(g)" :key="s.device_id">
                    <label
                        class="flex items-center gap-3 rounded-xl border border-slate-800 px-3 py-2 text-sm"
                        :class="s.possible || s.wanted ? 'cursor-pointer hover:bg-slate-800/60' : 'opacity-50'"
                    >
                        <input
                            type="checkbox"
                            class="h-4 w-4 shrink-0 accent-blue-500"
                            :checked="s.wanted"
                            :disabled="busy || (!s.possible && !s.wanted)"
                            @change="toggle(g, s, $event)"
                        >
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="h-2 w-2 shrink-0 rounded-full" :class="s.device.online ? 'bg-emerald-400' : 'bg-slate-600'" :title="s.device.online ? 'Online' : 'Offline'" />
                                <span class="truncate text-slate-200">{{ s.device.name }}</span>
                                <span v-if="s.device.test" class="shrink-0 rounded-full border border-amber-500/40 px-1.5 text-[10px] font-semibold text-amber-200">test</span>
                            </span>
                            <span class="block text-xs" :class="status(g, s).tone">{{ status(g, s).text }}</span>
                            <span v-if="s.wanted && s.device.ports_open === false" class="block text-xs text-amber-300">Gsm's kunnen nog niet meespelen: zet de poorten open in het beheermenu op het toestel.</span>
                        </span>
                    </label>
                </li>
            </ul>

            <p v-if="rejected(g).length" class="mt-3 text-xs text-slate-500">
                Teruggedraaid:
                <template v-for="b in rejected(g)" :key="b">
                    build {{ b }}
                    <button type="button" :disabled="busy" class="mr-2 text-slate-300 underline hover:text-white" @click="restore(g, b)">{{ g.auto_update ? 'toch weer gebruiken' : 'toch weer testen' }}</button>
                </template>
            </p>
        </article>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowUturnLeftIcon, PuzzlePieceIcon } from '@heroicons/vue/24/outline'
import ToggleSwitch from '../../../components/ToggleSwitch.vue'
import { fetchOwnGames, ownGameBuild, setOwnGameAutoUpdate, setOwnGameDevice, setOwnGamesTestDevice } from '../services/setupApi'

const emit = defineEmits(['count'])

const data = ref({ server: null, devices: [], games: [] })
const loaded = ref(false)
const busy = ref(false)
const error = ref('')
let timer = null

function show(res) {
    data.value = res
    error.value = ''
    emit('count', res.games.length)
}

async function load() {
    if (busy.value) return
    try {
        const res = await fetchOwnGames()
        if (!busy.value) show(res)
    } catch (e) {
        error.value = e.message || 'Laden mislukt.'
    } finally {
        loaded.value = true
    }
}

async function act(fn) {
    busy.value = true
    try {
        show(await fn())
    } catch (e) {
        error.value = e.message || 'Mislukt.'
    } finally {
        busy.value = false
    }
}

const rows = (g) => g.devices.map((s) => ({ ...s, device: data.value.devices.find((d) => d.id === s.device_id) ?? {} }))
const rejected = (g) => g.builds.filter((b) => b.rejected).map((b) => b.build)

/** Waar "Terug naar" heen gaat: de nieuwste bruikbare versie onder de huidige nieuwste. */
function previous(g) {
    return g.builds.filter((b) => !b.rejected && b.build < g.latest_build).map((b) => b.build)[0] ?? null
}

async function toggle(g, s, event) {
    const wanted = event.target.checked
    if (!wanted && !window.confirm(`${g.name} van ${s.device.name} verwijderen?\n\nHet spel wordt gewist zodra er niemand speelt. Instellingen en scores van het spel blijven bewaard.`)) {
        event.target.checked = true
        return
    }
    await act(() => setOwnGameDevice(g.id, s.device_id, wanted))
    event.target.checked = Boolean(data.value.games.find((x) => x.id === g.id)?.devices.find((x) => x.device_id === s.device_id)?.wanted)
}

function setAuto(g, auto) {
    if (auto && g.latest_build > (g.released_build ?? 0)
        && !window.confirm(`${g.name} vanzelf bijwerken? Build ${g.latest_build} gaat dan meteen naar alle aangevinkte toestellen.`)) return
    act(() => setOwnGameAutoUpdate(g.id, auto))
}

function restore(g, build) {
    if (g.auto_update && !window.confirm(`${g.name} build ${build} weer naar alle aangevinkte toestellen sturen?`)) return
    act(() => ownGameBuild(g.id, 'restore', build))
}

function release(g) {
    if (!window.confirm(`${g.name} build ${g.latest_build} naar alle aangevinkte toestellen sturen?`)) return
    act(() => ownGameBuild(g.id, 'release', g.latest_build))
}

function rollback(g) {
    const build = previous(g)
    if (!window.confirm(`${g.name} terugzetten naar build ${build}? ${g.auto_update ? 'Build ' + g.latest_build + ' wordt overgeslagen; de volgende nieuwe versie komt weer vanzelf.' : 'Nieuwere versies worden overgeslagen, ook op het testtoestel.'}`)) return
    act(() => ownGameBuild(g.id, 'rollback', build))
}

function status(g, s) {
    const muted = 'text-slate-500'
    if (!s.possible && !s.wanted) return { text: s.device.platform === 'windows' ? 'Geen Windows-versie' : 'Geen Linux-versie', tone: muted }
    if (!s.wanted && !s.removing) return { text: 'Niet aangevinkt', tone: muted }
    if (!s.device.supported) return { text: 'Wacht op een nieuwe versie van Playscope', tone: 'text-amber-300' }
    if (s.state === 'error') return { text: s.message || 'Mislukt, wordt opnieuw geprobeerd', tone: 'text-rose-300' }
    if (s.removing) return { text: 'Wordt verwijderd zodra er niemand speelt', tone: 'text-sky-300' }
    if (s.state === 'downloading') return { text: `Build ${s.target_build ?? ''} wordt gedownload${s.progress !== null ? ` · ${s.progress}%` : ''}`, tone: 'text-sky-300' }
    if (s.installed_build && s.installed_build === s.target_build) return { text: `Build ${s.installed_build} geïnstalleerd`, tone: 'text-emerald-300' }
    if (s.target_build) {
        const next = s.message || (s.state === 'installing' ? 'wordt geïnstalleerd' : 'volgt vanzelf')
        return { text: `${s.installed_build ? `Build ${s.installed_build} · ` : ''}build ${s.target_build} ${next}`, tone: 'text-sky-300' }
    }
    if (s.installed_build) return { text: `Build ${s.installed_build} geïnstalleerd`, tone: 'text-emerald-300' }
    return { text: g.latest_build ? 'Wacht tot een versie vrijgegeven is' : 'Wacht op een versie', tone: muted }
}

const gb = (n) => `${Math.round(n / 1e9)} GB`
const date = (v) => new Date(v).toLocaleString('nl-BE', { dateStyle: 'short', timeStyle: 'short' })

defineExpose({ load })

onMounted(() => {
    load()
    timer = window.setInterval(load, 5000)
})
onBeforeUnmount(() => window.clearInterval(timer))
</script>

<style scoped>
.btn {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    border-radius: 0.75rem;
    border: 1px solid rgb(51 65 85);
    background: rgb(2 6 23);
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    color: rgb(226 232 240);
    transition: background 0.15s;
}
.btn:hover:not(:disabled) {
    background: rgb(30 41 59);
}
.btn:disabled {
    opacity: 0.5;
}
</style>
