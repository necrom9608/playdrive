<template>
    <teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-950/80" @click="$emit('close')" />
            <div class="relative z-10 flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-3xl border border-slate-800 bg-slate-900 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4">
                    <div>
                        <h2 class="text-lg font-semibold text-white">Tablets{{ board.pc.value ? ` · ${board.pc.value.name}` : '' }}</h2>
                        <p class="text-sm text-slate-400">Kies de tablets die de groep krijgt. Stopt het spel, dan gaan ze vanzelf terug naar het wachtscherm.</p>
                    </div>
                    <button type="button" class="rounded-xl p-2 text-slate-400 transition hover:bg-slate-800 hover:text-white" aria-label="Sluiten" @click="$emit('close')">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </div>

                <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-6">
                    <p v-if="error" class="rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-200">{{ error }}</p>

                    <section>
                        <h3 class="title">Tablets</h3>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            <button
                                v-for="t in tablets"
                                :key="t.id"
                                type="button"
                                class="rounded-2xl border px-4 py-3 text-left transition"
                                :class="chosen.includes(t.id) ? 'border-blue-500 bg-blue-500/15' : 'border-slate-700 bg-slate-950 hover:bg-slate-800'"
                                @click="board.toggle(t.id)"
                            >
                                <span class="flex items-center gap-2 text-sm font-semibold text-white">
                                    <span class="truncate">{{ t.name || `Tablet ${t.id}` }}</span>
                                    <span v-if="t.battery !== null" class="ml-auto shrink-0 text-xs font-normal" :class="t.battery <= 20 && !t.charging ? 'text-amber-300' : 'text-slate-500'">{{ t.battery }}%</span>
                                </span>
                                <span class="block truncate text-xs" :class="t.online && !t.game ? 'text-emerald-300' : 'text-slate-500'">{{ board.where(t) }}</span>
                            </button>
                        </div>
                    </section>

                    <section>
                        <h3 class="title">Spel</h3>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="g in games" :key="g.id" type="button" class="pick" :class="{ on: gameId === g.id }" @click="board.selectGame(g.id)">{{ g.name }}</button>
                        </div>
                    </section>

                    <section>
                        <h3 class="title">Op welke pc speel je?</h3>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="p in pcs" :key="p.id" type="button" class="pick" :class="{ on: pcId === p.id, 'opacity-50': !p.online }" @click="board.selectPc(p.id)">{{ p.name || `Pc ${p.id}` }}</button>
                        </div>
                    </section>

                    <section v-if="board.game.value?.needs_room">
                        <h3 class="title">Kamercode</h3>
                        <div class="flex items-center gap-4">
                            <input v-model="room" maxlength="12" autocomplete="off" class="w-40 rounded-2xl border border-slate-700 bg-slate-950 px-4 py-3 font-mono uppercase tracking-widest text-white outline-none focus:border-blue-500" @keydown.enter.prevent="start(false)">
                            <p class="flex-1 text-xs text-slate-500">De code staat op het tv-scherm en wordt onthouden voor de volgende keer.</p>
                        </div>
                    </section>
                </div>

                <div class="flex flex-wrap justify-between gap-2 border-t border-slate-800 px-6 py-4">
                    <button type="button" class="rounded-2xl border border-slate-700 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:bg-slate-800 disabled:opacity-50" :disabled="busy || !chosen.length" @click="start(true)">Naar wachtscherm</button>
                    <button type="button" class="rounded-2xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50" :disabled="busy || !board.ready.value" @click="start(false)">{{ board.game.value?.name || 'Spel' }} op {{ board.count.value }}</button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script setup>
import { watch } from 'vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import { useTabletBoard } from '../../../../../shared/composables/useTabletBoard'
import { fetchFloorTablets, launchFloorTablets } from '../services/floorApi'
import { useFloorStore } from '../stores/useFloorStore'

const props = defineProps({
    open: { type: Boolean, default: false },
    /** Geopend vanaf een speelplek: haar Playscope-pc. */
    pc: { type: Number, default: null },
})
const emit = defineEmits(['close'])

const floor = useFloorStore()
const board = useTabletBoard({ load: fetchFloorTablets, launch: launchFloorTablets })
const { games, tablets, pcs, chosen, gameId, pcId, room, busy, error } = board

watch(() => props.open, async (open) => {
    if (!open) return
    chosen.value = []
    gameId.value = null
    pcId.value = null
    room.value = ''
    if (!await board.load()) return
    if (props.pc) {
        chosen.value = tablets.value.filter((t) => t.pc_id === props.pc).map((t) => t.id)
        board.selectPc(props.pc)
    }
}, { immediate: true })

async function start(idle) {
    const what = idle ? 'Wachtscherm' : board.game.value?.name
    const n = await board.launch({ idle })
    if (!n) return
    floor.toast(`${what} gaat open op ${n} tablet${n === 1 ? '' : 's'}`)
    floor.fetch({ silent: true })
    emit('close')
}
</script>

<style scoped>
.title {
    margin-bottom: 0.5rem;
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: rgb(100 116 139);
}
.pick {
    border-radius: 1rem;
    border: 1px solid rgb(51 65 85);
    background: rgb(2 6 23);
    padding: 0.625rem 1rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: rgb(226 232 240);
}
.pick.on {
    border-color: rgb(59 130 246);
    background: rgb(59 130 246 / 0.15);
    color: white;
}
</style>
