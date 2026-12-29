<template>
    <div class="flex h-full min-h-0 gap-4">
        <div class="flex min-h-0 min-w-0 flex-1 flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-white">Tablets</h1>
                    <p class="text-sm text-slate-400">Tik op een of meer tablets en kies rechts wat ze moeten doen.</p>
                </div>
                <div v-if="tablets.length" class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-2xl border border-slate-800 bg-slate-900 p-1">
                        <button
                            v-for="f in filters"
                            :key="f.key"
                            type="button"
                            :aria-pressed="filter === f.key"
                            class="rounded-xl px-3 py-2 text-sm font-semibold transition"
                            :class="filter === f.key ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-white'"
                            @click="filter = f.key"
                        >{{ f.label }} {{ tablets.filter(f.test).length }}</button>
                    </div>
                    <button v-if="chosen.length" type="button" class="head-btn" @click="clear">Keuze wissen</button>
                    <button v-else type="button" class="head-btn" :disabled="!board.free.value.length" @click="chosen = board.free.value.map((t) => t.id)">Alle vrije kiezen</button>
                    <button type="button" class="head-btn" :disabled="!shown.length || shown.every((t) => chosen.includes(t.id))" @click="chosen = shown.map((t) => t.id)">Alle kiezen</button>
                </div>
            </div>

            <div v-if="error" role="alert" class="rounded-2xl border border-rose-500/30 bg-rose-500/10 px-5 py-3 text-sm text-rose-200">{{ error }}</div>

            <div class="min-h-0 flex-1 space-y-7 overflow-y-auto p-0.5 pr-1">
                <div v-if="!loaded && !error" class="py-16 text-center text-slate-500">Laden…</div>
                <div v-else-if="loaded && !tablets.length" class="rounded-3xl border border-dashed border-slate-800 px-6 py-12 text-center">
                    <DeviceTabletIcon class="mx-auto h-10 w-10 text-slate-600" />
                    <p class="mt-3 text-slate-300">Nog geen tablets.</p>
                    <p class="mt-1 text-sm text-slate-500">Koppel ze met de staff-app of in de backoffice (Speelplekken, Toestellen).</p>
                </div>
                <p v-else-if="loaded && !groups.length" class="py-16 text-center text-slate-500">Geen tablets in deze lijst.</p>

                <section v-for="g in groups" :key="g.key">
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        <GameArt v-if="g.playing" :game="g.game ?? { name: g.name }" class="h-14 w-28 shrink-0 rounded-xl" />
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[17px] font-semibold text-white">{{ g.title }}</h2>
                            <p class="text-sm text-slate-400">{{ g.sub }}</p>
                        </div>
                        <button v-if="g.playing && g.tablets.length > 1" type="button" class="head-btn" @click="pickGroup(g)">Hele groep kiezen</button>
                    </div>
                    <div class="grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-3">
                        <TabletTile
                            v-for="t in g.tablets"
                            :key="t.id"
                            :tablet="t"
                            :game="gameOf(t)"
                            :pc-name="pcName(t.pc_id)"
                            :selected="chosen.includes(t.id)"
                            @click="toggle(t.id)"
                        />
                    </div>
                </section>
            </div>
        </div>

        <TabletsPanel v-if="tablets.length" :board="board" :pin-set="Boolean(store.data?.admin_pin_set)" @clear="clear" />
        <FloorToasts />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { DeviceTabletIcon } from '@heroicons/vue/24/outline'
import GameArt from '../../../../../shared/components/tablets/GameArt.vue'
import { isOff, needsAttention, useTabletBoard } from '../../../../../shared/composables/useTabletBoard'
import FloorToasts from '../../floor/components/FloorToasts.vue'
import { displayFloorTablets, launchFloorTablets, powerFloorTablets } from '../../floor/services/floorApi'
import TabletTile from '../components/TabletTile.vue'
import TabletsPanel from '../components/TabletsPanel.vue'
import { useTabletsStore } from '../stores/useTabletsStore'
import { countTablets } from '../utils/tabletText'

const route = useRoute()
const router = useRouter()
const store = useTabletsStore()
const board = useTabletBoard({
    load: () => store.load(),
    launch: async (body) => store.set(await launchFloorTablets(body)),
    display: async (body) => store.set(await displayFloorTablets(body)),
    power: async (body) => store.set(await powerFloorTablets(body)),
})
const { games, tablets, pcs, chosen, gameId, pcId, room, loaded, error } = board

const filter = ref('all')
const filters = [
    { key: 'all', label: 'Alles', test: () => true },
    { key: 'playing', label: 'Spelen', test: (t) => t.online && t.game && !isOff(t) },
    { key: 'free', label: 'Vrij', test: (t) => t.online && !t.game && !isOff(t) },
    { key: 'off', label: 'Uit', test: (t) => t.online && isOff(t) },
    { key: 'attention', label: 'Aandacht', test: needsAttention },
]

const gameOf = (t) => games.value.find((g) => g.id === t.game_id) ?? null
const pcName = (id) => pcs.value.find((p) => p.id === id)?.name ?? ''

/** De tablets van het gekozen filter: "Alle kiezen" neemt wat je ziet. */
const shown = computed(() => tablets.value.filter(filters.find((f) => f.key === filter.value).test))

/** Per game en pc bij elkaar, dan de vrije, dan wie uit staat, dan wat niet bereikbaar is. */
const groups = computed(() => {
    const list = shown.value
    const playing = new Map()
    for (const t of list.filter((x) => x.online && x.game && !isOff(x))) {
        const key = `${t.game_id ?? t.game}|${t.pc_id}`
        if (!playing.has(key)) playing.set(key, [])
        playing.get(key).push(t)
    }
    const out = [...playing].map(([key, items]) => {
        const [first] = items
        const pc = pcName(first.pc_id)
        return {
            key, playing: true, tablets: items, game: gameOf(first), name: first.game, pcId: first.pc_id,
            title: pc ? `${first.game} op ${pc}` : first.game,
            sub: `${countTablets(items.length)}, ${gameOf(first)?.orientation === 'portrait' ? 'staand' : 'liggend'}`,
        }
    })
    const free = list.filter((t) => t.online && !t.game && !isOff(t))
    const off = list.filter((t) => t.online && isOff(t))
    const away = list.filter((t) => !t.online)
    if (free.length) out.push({ key: 'free', title: 'Vrij', sub: 'Op het wachtscherm, klaar voor een groep', tablets: free })
    if (off.length) out.push({ key: 'off', title: 'Uit', sub: 'Het scherm is uit en de tablet slaapt', tablets: off })
    if (away.length) out.push({ key: 'away', title: 'Niet bereikbaar', sub: 'Batterij leeg, uitgeschakeld of zonder wifi', tablets: away })
    return out
})

function toggle(id) {
    board.toggle(id)
    if (!chosen.value.length) clear()
}

function clear() {
    chosen.value = []
    gameId.value = null
    pcId.value = null
    room.value = ''
}

function pickGroup(g) {
    clear()
    chosen.value = g.tablets.map((t) => t.id)
    pcId.value = g.pcId
    if (g.game) board.selectGame(g.game.id)
}

// Elke verse lijst van PlayDrive (om de 5 s) tonen, zonder de keuze te verliezen.
watch(() => store.data, (data) => {
    if (!data) return
    board.take(data)
    loaded.value = true
}, { immediate: true })

onMounted(async () => {
    store.live = true
    await board.load()
    // Vanuit het paneel van een pc in de Zaal: die pc en zijn tablets staan al klaar.
    const pc = Number(route.query.pc)
    if (pc && pcs.value.some((p) => p.id === pc)) {
        chosen.value = tablets.value.filter((t) => t.pc_id === pc).map((t) => t.id)
        board.selectPc(pc)
    }
    if (route.query.pc) router.replace({ name: 'frontdesk.tablets' })
})
onBeforeUnmount(() => { store.live = false })
</script>

<style scoped>
.head-btn {
    min-height: 2.75rem;
    border-radius: 1rem;
    border: 1px solid rgb(51 65 85);
    background: rgb(15 23 42);
    padding: 0.5rem 0.875rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: rgb(226 232 240);
    transition: background-color 0.15s;
}
.head-btn:hover:not(:disabled) {
    background: rgb(30 41 59);
}
.head-btn:disabled {
    opacity: 0.45;
}
</style>
