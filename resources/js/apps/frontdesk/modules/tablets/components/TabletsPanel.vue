<template>
    <aside class="flex min-h-0 w-[400px] shrink-0 flex-col rounded-3xl border border-slate-800 bg-slate-900 shadow-xl">
        <div class="flex items-start gap-3 border-b border-slate-800 p-5">
            <div class="min-w-0 flex-1">
                <h2 class="truncate text-lg font-semibold text-white">{{ title }}</h2>
                <p class="mt-0.5 line-clamp-2 text-sm text-slate-400">{{ subtitle }}</p>
            </div>
            <button v-if="chosen.length" type="button" class="rounded-xl px-3 py-2 text-sm font-semibold text-slate-300 transition hover:bg-slate-800 hover:text-white" @click="$emit('clear')">Wissen</button>
        </div>

        <div class="min-h-0 flex-1 space-y-7 overflow-y-auto p-5">
            <!-- Spel -->
            <section>
                <h3 class="section-title">{{ chosen.length ? 'Kies een spel' : 'Kies een spel voor alle vrije tablets' }}</h3>
                <div class="grid grid-cols-2 gap-2.5">
                    <button
                        v-for="g in games"
                        :key="g.id"
                        type="button"
                        :aria-pressed="gameId === g.id"
                        class="flex flex-col overflow-hidden rounded-2xl border-2 bg-slate-950 text-left transition"
                        :class="gameId === g.id ? 'border-blue-500' : 'border-slate-700 hover:border-slate-500'"
                        @click="pickGame(g)"
                    >
                        <GameArt :game="g" class="h-24 w-full" />
                        <span class="px-3 py-2 text-[13px] text-slate-300">{{ busyText(g) }}</span>
                    </button>
                </div>
                <p v-if="!games.length" class="text-sm text-slate-400">Voeg games toe in de backoffice (Speelplekken, Tablets bedienen).</p>
            </section>

            <!-- Starten -->
            <p v-if="pc && !chosen.length" class="rounded-2xl border border-sky-400/30 bg-sky-400/10 px-4 py-3 text-sm text-sky-100">
                Kies links de tablets voor <span class="font-semibold">{{ pc.name }}</span>.
            </p>
            <section v-if="chosen.length && game" class="space-y-3">
                <div>
                    <h3 class="section-title">Op welke pc speelt de groep?</h3>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="p in pcs"
                            :key="p.id"
                            type="button"
                            :aria-pressed="pcId === p.id"
                            :title="p.online ? '' : 'Deze pc staat uit'"
                            class="min-h-11 rounded-2xl border px-4 text-sm font-semibold transition"
                            :class="[pcId === p.id ? 'border-blue-500 bg-blue-500/15 text-white' : 'border-slate-700 bg-slate-950 text-slate-200 hover:bg-slate-800', p.online ? '' : 'opacity-50']"
                            @click="board.selectPc(p.id)"
                        >{{ p.name || `Pc ${p.id}` }}</button>
                    </div>
                </div>
                <div v-if="game.needs_room">
                    <label class="flex items-center gap-3 text-sm text-slate-300">
                        Kamercode
                        <input v-model="room" maxlength="12" autocomplete="off" class="min-h-11 w-36 rounded-2xl border border-slate-700 bg-slate-950 px-4 font-mono uppercase tracking-widest text-white outline-none focus:border-blue-500" @keydown.enter.prevent="start(false)">
                    </label>
                    <p class="mt-2 text-xs text-slate-500">{{ board.roomHint.value }}</p>
                </div>
                <button type="button" class="min-h-13 w-full rounded-2xl bg-blue-600 px-5 text-base font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50" :disabled="busy || !board.ready.value" @click="start(false)">
                    {{ game.name }} op {{ board.count.value }}
                </button>
            </section>
            <button v-if="chosen.length" type="button" class="btn w-full justify-center" :disabled="busy" @click="start(true)">Naar wachtscherm</button>

            <!-- Scherm en geluid -->
            <section class="space-y-4">
                <TabletSlider
                    :label="chosen.length ? 'Helderheid' : 'Helderheid van alle tablets'"
                    :min="5"
                    :values="targets.map((t) => t.brightness)"
                    :presets="BRIGHTNESS_PRESETS"
                    @set="(brightness, undo) => display({ brightness }, undo)"
                />
                <button type="button" role="switch" :aria-checked="autoDim" class="flex w-full items-center gap-3 text-left text-sm text-slate-200" @click="display({ auto_dim: !autoDim })">
                    <span class="flex-1">Vanzelf dimmen op het wachtscherm</span>
                    <span class="flex h-7 w-12 items-center rounded-full p-1 transition" :class="autoDim ? 'justify-end bg-blue-600' : 'justify-start bg-slate-700'"><span class="h-5 w-5 rounded-full bg-white" /></span>
                </button>
                <TabletSlider
                    :label="chosen.length ? 'Volume' : 'Volume van alle tablets'"
                    :values="targets.map((t) => t.volume)"
                    @set="(volume, undo) => display({ volume }, undo)"
                />
                <p v-if="note" class="text-[13px] text-amber-300">{{ note }}</p>
            </section>

            <!-- Aan en uit -->
            <section>
                <h3 class="section-title">Aan en uit</h3>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" class="btn justify-center" :disabled="busy || targets.every((t) => t.off)" @click="power(false)"><MoonIcon class="h-5 w-5" /> {{ chosen.length ? 'Uitzetten' : 'Alles uitzetten' }}</button>
                    <button type="button" class="btn justify-center" :disabled="busy || !targets.some((t) => t.off)" @click="power(true)"><SunIcon class="h-5 w-5" /> {{ chosen.length ? 'Aanzetten' : 'Alles aanzetten' }}</button>
                </div>
                <p v-if="slow" class="mt-3 text-[13px] text-slate-400">{{ slow }}</p>
            </section>

            <!-- Bediening -->
            <section v-if="chosen.length">
                <h3 class="section-title">Bediening</h3>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn" @click="command('identify', 'Naam verschijnt')"><IdentificationIcon class="h-5 w-5" /> Toon naam</button>
                    <button type="button" class="btn" :aria-expanded="messageOpen" :class="messageOpen ? 'bg-slate-800!' : ''" @click="messageOpen = !messageOpen"><ChatBubbleOvalLeftEllipsisIcon class="h-5 w-5" /> Bericht</button>
                    <button type="button" class="btn" @click="command('reload', 'Pagina herladen')"><ArrowPathIcon class="h-5 w-5" /> Pagina herladen</button>
                    <button type="button" class="btn border-rose-500/40! text-rose-200!" @click="reboot"><PowerIcon class="h-5 w-5" /> Herstarten</button>
                </div>
                <form v-if="messageOpen" class="mt-3 space-y-2 rounded-2xl border border-slate-800 bg-slate-950 p-3" @submit.prevent="sendMessage">
                    <input v-model="message.text" maxlength="200" aria-label="Bericht op de tablets" class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2.5 text-sm text-white outline-none focus:border-blue-500" placeholder="bv. Nog 5 minuten, dan sluiten we">
                    <div class="flex items-center gap-2">
                        <select v-model.number="message.seconds" aria-label="Hoe lang" class="rounded-xl border border-slate-700 bg-slate-900 px-3 py-2.5 text-sm text-white outline-none">
                            <option :value="10">10 s</option>
                            <option :value="15">15 s</option>
                            <option :value="30">30 s</option>
                            <option :value="60">1 min</option>
                        </select>
                        <button type="submit" :disabled="!message.text.trim()" class="ml-auto rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Versturen</button>
                    </div>
                </form>
            </section>

            <!-- Eén tablet -->
            <section v-if="one">
                <h3 class="section-title">Over deze tablet</h3>
                <dl class="grid grid-cols-[110px_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-sm">
                    <template v-for="[label, value] in details" :key="label">
                        <dt class="text-slate-400">{{ label }}</dt>
                        <dd class="break-words text-slate-100">{{ value }}</dd>
                    </template>
                </dl>
            </section>

            <!-- Vraagt aandacht -->
            <section v-if="!chosen.length && attention.length">
                <h3 class="section-title">Vraagt aandacht</h3>
                <button v-for="t in attention" :key="t.id" type="button" class="flex min-h-11 w-full items-center justify-between gap-3 rounded-xl px-2 text-left text-sm text-amber-300 transition hover:bg-slate-800" @click="board.toggle(t.id)">
                    <strong class="font-semibold">{{ nameOf(t) }}</strong>
                    <span>{{ t.online ? `Batterij ${t.battery}%` : tabletStatus(t) }}</span>
                </button>
            </section>
        </div>

        <FloorPinDialog :open="pinOpen" title="Tablets herstarten" @close="pinOpen = false" @confirm="(pin) => { pinOpen = false; command('reboot', 'Herstarten', { pin }) }" />
    </aside>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { ArrowPathIcon, ChatBubbleOvalLeftEllipsisIcon, IdentificationIcon, MoonIcon, PowerIcon, SunIcon } from '@heroicons/vue/24/outline'
import GameArt from '../../../../../shared/components/tablets/GameArt.vue'
import TabletSlider from '../../../../../shared/components/tablets/TabletSlider.vue'
import { BRIGHTNESS_PRESETS, isOff, needsAttention, oldAppNote, slowNote } from '../../../../../shared/composables/useTabletBoard'
import FloorPinDialog from '../../floor/components/FloorPinDialog.vue'
import { commandFloorTablets } from '../../floor/services/floorApi'
import { useFloorStore } from '../../floor/stores/useFloorStore'
import { countTablets, seenAt, tabletStatus, wifiQuality } from '../utils/tabletText'

const props = defineProps({
    /** useTabletBoard() van de pagina */
    board: { type: Object, required: true },
    pinSet: { type: Boolean, default: false },
})
const emit = defineEmits(['clear'])

const board = props.board
const { games, tablets, pcs, chosen, gameId, pcId, room, busy, game, pc, targets } = board
const floor = useFloorStore()   // enkel voor de meldingen onderaan

const messageOpen = ref(false)
const message = reactive({ text: '', seconds: 15 })
const pinOpen = ref(false)

const nameOf = (t) => t.name || `Tablet ${t.id}`
const pcName = (t) => pcs.value.find((p) => p.id === t.pc_id)?.name ?? ''
const one = computed(() => (chosen.value.length === 1 ? targets.value[0] ?? null : null))
const title = computed(() => (one.value ? nameOf(one.value) : chosen.value.length ? `${countTablets(chosen.value.length)} gekozen` : 'Alle tablets'))
const subtitle = computed(() => (one.value ? tabletStatus(one.value, pcName(one.value))
    : chosen.value.length ? targets.value.map(nameOf).join(', ') : 'Niets gekozen, dus dit geldt voor allemaal.'))
const attention = computed(() => tablets.value.filter(needsAttention))
const autoDim = computed(() => targets.value.length > 0 && targets.value.every((t) => t.auto_dim))
const note = computed(() => oldAppNote(targets.value))
const slow = computed(() => slowNote(targets.value))

const details = computed(() => {
    const t = one.value
    const wifi = wifiQuality(t.wifi_rssi)
    return [
        ['Batterij', t.battery === null ? 'Niet gekend' : `${t.battery}%${t.charging ? ', aan de lader' : ''}`],
        ['Wifi', wifi ? `${wifi.text.slice(5).replace(/^./, (c) => c.toUpperCase())} (${t.wifi_rssi} dBm)` : 'Niet gekend'],
        ['Toont', isOff(t) ? 'Niets, het scherm is uit' : t.game ?? 'Wachtscherm'],
        ['App', `${t.app_version ?? 'Niet gekend'}${t.update ? `, ${t.update} staat klaar` : ''}`],
        ['Laatst gezien', t.last_seen_at ? seenAt(t.last_seen_at) : 'Nog nooit'],
    ]
})

function busyText(g) {
    const n = tablets.value.filter((t) => t.online && t.game_id === g.id).length
    return n ? `${countTablets(n)} bezig` : 'Niemand speelt'
}

/** Nog niets gekozen? Dan voor alle vrije tablets. */
function pickGame(g) {
    if (!chosen.value.length) {
        const free = board.free.value.map((t) => t.id)
        if (!free.length) {
            floor.toast('Er zijn geen vrije tablets. Tik links de tablets aan die je wil gebruiken.', 'error')
            return
        }
        chosen.value = free
    }
    board.selectGame(g.id)
}

async function start(idle) {
    const what = idle ? 'Wachtscherm' : game.value?.name
    const n = await board.launch({ idle })
    if (!n) return
    floor.toast(`${what} gaat open op ${countTablets(n)}`)
    emit('clear')
}

async function display(values, undo) {
    if (!await board.display(values)) undo?.()   // de fout staat bovenaan de pagina
}

/** Uitzetten kan altijd terug, dus enkel vragen als er nog iemand speelt. */
async function power(on) {
    const playing = targets.value.filter((t) => t.online && t.game).length
    if (!on && playing && !window.confirm(`${playing === 1 ? 'Er speelt nog 1 tablet' : `Er spelen nog ${playing} tablets`}. Toch uitzetten?`)) return
    const n = await board.power(on)
    if (n === null) return
    floor.toast(`${countTablets(n)} ${n === 1 ? 'gaat' : 'gaan'} ${on ? 'aan' : 'uit'}`)
    emit('clear')
}

async function command(name, label, extra = {}) {
    try {
        const { count } = await commandFloorTablets({ device_ids: chosen.value, command: name, ...extra })
        floor.toast(`${label} op ${countTablets(count)}`)
        return true
    } catch (e) {
        floor.toast(e.message || 'Versturen mislukt.', 'error')
        return false
    }
}

async function sendMessage() {
    if (await command('message', 'Bericht', { payload: { text: message.text.trim(), seconds: message.seconds } })) {
        message.text = ''
        messageOpen.value = false
    }
}

function reboot() {
    if (props.pinSet) pinOpen.value = true
    else if (window.confirm(`${title.value}: herstarten?`)) command('reboot', 'Herstarten')
}
</script>

<style scoped>
.section-title {
    margin-bottom: 0.625rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: rgb(148 163 184);
}
.btn {
    display: inline-flex;
    min-height: 2.75rem;
    align-items: center;
    gap: 0.5rem;
    border-radius: 1rem;
    border: 1px solid rgb(51 65 85);
    background: rgb(2 6 23);
    padding: 0.5rem 0.875rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: rgb(226 232 240);
    transition: background-color 0.15s;
}
.btn:hover:not(:disabled) {
    background: rgb(30 41 59);
}
.btn:disabled {
    opacity: 0.5;
}
</style>
