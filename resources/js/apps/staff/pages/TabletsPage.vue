<template>
  <div class="space-y-4 sm:space-y-5">
    <section class="rounded-[28px] border border-white/8 bg-slate-950/55 p-5 shadow-[0_18px_45px_rgba(2,6,23,0.28)] backdrop-blur-xl sm:p-6">
      <!-- Klaar -->
      <div v-if="done" class="space-y-4 text-center">
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-300">
          <CheckIcon class="h-9 w-9" />
        </div>
        <p class="text-lg font-semibold text-white">{{ done }}</p>
        <p class="text-sm text-slate-400">Binnen enkele seconden staat het op het scherm.</p>
        <button type="button" class="main" @click="reset">Nog tablets kiezen</button>
      </div>

      <div v-else class="space-y-6">
        <p v-if="error" class="rounded-2xl border border-red-800 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ error }}</p>

        <div>
          <div class="mb-2 flex items-center justify-between gap-3">
            <h2 class="title mb-0!">Tablets</h2>
            <button v-if="tablets.length" type="button" class="min-h-11 px-2 text-sm font-semibold text-cyan-300" @click="chosen = all ? [] : tablets.map((t) => t.id)">{{ all ? 'Keuze wissen' : 'Alle kiezen' }}</button>
          </div>
          <button type="button" class="main flex items-center justify-center gap-2" @click="scan">
            <CameraIcon class="h-5 w-5" />
            {{ chosen.length ? 'Nog een tablet scannen' : 'Sticker op de tablet scannen' }}
          </button>
          <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
            <button v-for="t in tablets" :key="t.id" type="button" class="pick" :class="{ on: chosen.includes(t.id) }" @click="board.toggle(t.id)">
              <span class="flex items-center gap-2 font-semibold">
                <span class="truncate">{{ t.name || `Tablet ${t.id}` }}</span>
                <span v-if="t.battery !== null" class="ml-auto text-xs font-normal" :class="t.battery <= 20 && !t.charging ? 'text-amber-300' : 'text-slate-500'">{{ t.battery }}%</span>
              </span>
              <span class="block truncate text-xs" :class="t.online && !t.game && !isOff(t) ? 'text-emerald-300' : 'text-slate-500'">{{ board.where(t) }}</span>
            </button>
          </div>
          <p v-if="board.loaded.value && !tablets.length" class="mt-3 text-sm text-slate-400">Er zijn nog geen tablets gekoppeld.</p>
        </div>

        <template v-if="chosen.length">
          <div>
            <h2 class="title">Spel</h2>
            <div class="grid grid-cols-2 gap-2">
              <button v-for="g in games" :key="g.id" type="button" class="game" :class="{ on: gameId === g.id }" :aria-pressed="gameId === g.id" @click="board.selectGame(g.id)">
                <GameArt :game="g" class="h-24 w-full" />
              </button>
            </div>
          </div>

          <div>
            <h2 class="title">Op welke pc speel je?</h2>
            <div class="grid grid-cols-2 gap-2">
              <button v-for="p in pcs" :key="p.id" type="button" class="pick font-semibold" :class="{ on: pcId === p.id, 'opacity-50': !p.online }" @click="board.selectPc(p.id)">{{ p.name || `Pc ${p.id}` }}</button>
            </div>
          </div>

          <div v-if="board.game.value?.needs_room">
            <h2 class="title">Kamercode</h2>
            <div class="flex gap-2">
              <input
                v-model="room"
                type="text"
                maxlength="12"
                autocomplete="off"
                autocapitalize="characters"
                aria-label="Kamercode"
                class="min-w-0 flex-1 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3 text-center font-mono text-xl uppercase tracking-[0.35em] text-white focus:border-cyan-400/50 focus:outline-none"
              />
              <button type="button" class="flex items-center gap-2 rounded-2xl border border-white/10 bg-white/[0.06] px-4 text-sm font-semibold text-white" @click="scan">
                <CameraIcon class="h-5 w-5" /> Van de tv
              </button>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ board.roomHint.value }}</p>
          </div>

          <div class="space-y-2">
            <button type="button" class="main" :disabled="busy || !board.ready.value" @click="start(false)">{{ board.game.value?.name || 'Spel' }} op {{ board.count.value }}</button>
            <button type="button" class="w-full rounded-2xl border border-white/10 bg-white/[0.06] px-4 py-3 text-sm font-semibold text-white disabled:opacity-40" :disabled="busy" @click="start(true)">Naar wachtscherm</button>
          </div>
        </template>

        <div v-if="tablets.length" class="border-t border-white/8 pt-5" style="--tablet-accent: rgb(34 211 238)">
          <TabletSlider
            :label="chosen.length ? `Helderheid van ${board.count.value}` : 'Helderheid van alle tablets'"
            :min="5"
            :values="board.targets.value.map((t) => t.brightness)"
            :presets="BRIGHTNESS_PRESETS"
            @set="light"
          />
          <p v-if="note" class="mt-3 text-xs text-amber-300">{{ note }}</p>
          <div class="mt-5 grid grid-cols-2 gap-2">
            <button type="button" class="side" :disabled="busy || board.targets.value.every((t) => t.off)" @click="power(false)">{{ chosen.length ? 'Uitzetten' : 'Alles uitzetten' }}</button>
            <button type="button" class="side" :disabled="busy || !board.targets.value.some((t) => t.off)" @click="power(true)">{{ chosen.length ? 'Aanzetten' : 'Alles aanzetten' }}</button>
          </div>
          <p v-if="slow" class="mt-3 text-xs text-slate-400">{{ slow }}</p>
        </div>
      </div>
    </section>

    <ScanQrModal
      v-model:open="scanOpen"
      title="Scan een QR-code"
      description="De sticker op een tablet, of de code op het tv-scherm."
      @confirmed="board.scanned"
    />
  </div>
</template>

<script setup>
// Tablets op een game zetten. De QR-sticker op een tablet bevat <PlayDrive>/staff/tablets/<id>: met de gewone
// camera opent hij meteen deze pagina met die tablet gekozen. API: /api/staff/tablets (StaffTabletController).
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CameraIcon, CheckIcon } from '@heroicons/vue/24/outline'
import { apiFetch } from '../../../shared/services/api'
import ScanQrModal from '../../../shared/components/scanners/ScanQrModal.vue'
import GameArt from '../../../shared/components/tablets/GameArt.vue'
import TabletSlider from '../../../shared/components/tablets/TabletSlider.vue'
import { BRIGHTNESS_PRESETS, isOff, oldAppNote, slowNote, useTabletBoard } from '../../../shared/composables/useTabletBoard'

const route = useRoute()
const router = useRouter()
const post = (path, payload) => apiFetch(`/api/staff/tablets/${path}`, { method: 'POST', body: JSON.stringify(payload) })
const board = useTabletBoard({
  load: () => apiFetch('/api/staff/tablets'),
  launch: (payload) => post('launch', payload),
  display: (payload) => post('display', payload),
  power: (payload) => post('power', payload),
})
const { games, tablets, pcs, chosen, gameId, pcId, room, busy, error } = board
const scanOpen = ref(false)
const done = ref('')
const note = computed(() => oldAppNote(board.targets.value))
const slow = computed(() => slowNote(board.targets.value))
const all = computed(() => chosen.value.length === tablets.value.length)

function scan() {
  scanOpen.value = true
}

async function start(idle) {
  const what = idle ? 'Het wachtscherm' : board.game.value?.name
  const n = await board.launch({ idle })
  if (n) done.value = `${what} gaat open op ${n} tablet${n === 1 ? '' : 's'}`
}

async function power(on) {
  const playing = board.targets.value.filter((t) => t.online && t.game).length
  if (!on && playing && !window.confirm(`${playing === 1 ? 'Er speelt nog 1 tablet' : `Er spelen nog ${playing} tablets`}. Toch uitzetten?`)) return
  const n = await board.power(on)
  if (n !== null) done.value = `${n} tablet${n === 1 ? ' gaat' : 's gaan'} ${on ? 'aan' : 'uit'}`
}

async function light(brightness, undo) {
  if (!await board.display({ brightness })) undo()
}

function reset() {
  done.value = ''
  chosen.value = []
  if (route.params.id) router.replace({ name: 'staff.tablets' })
}

function fromRoute() {
  if (route.params.id && board.loaded.value) board.scanned(`/staff/tablets/${route.params.id}`)
}

onMounted(async () => {
  if (await board.load()) fromRoute()
})
watch(() => route.params.id, fromRoute)
</script>

<style scoped>
.title {
  margin-bottom: 0.5rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: rgb(203 213 225);
}
.main {
  width: 100%;
  border-radius: 1rem;
  background: rgb(6 182 212);
  padding: 0.875rem 1rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: rgb(2 6 23);
}
.side {
  min-height: 2.75rem;
  border-radius: 1rem;
  border: 1px solid rgb(255 255 255 / 0.1);
  background: rgb(255 255 255 / 0.06);
  padding: 0.625rem 1rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: white;
}
.side:disabled,
.main:disabled {
  opacity: 0.4;
}
.pick {
  min-width: 0;
  min-height: 3.25rem;
  border-radius: 1rem;
  border: 1px solid rgb(255 255 255 / 0.1);
  background: rgb(255 255 255 / 0.04);
  padding: 0.625rem 0.875rem;
  text-align: left;
  font-size: 0.875rem;
  color: white;
}
.game {
  overflow: hidden;
  border-radius: 1rem;
  border: 2px solid rgb(255 255 255 / 0.1);
}
.game.on {
  border-color: rgb(34 211 238);
}
.pick.on {
  border-color: rgb(34 211 238 / 0.6);
  background: rgb(6 182 212 / 0.18);
}
</style>
