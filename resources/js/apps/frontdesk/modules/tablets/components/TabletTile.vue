<template>
    <button
        type="button"
        :aria-pressed="selected"
        class="flex flex-col overflow-hidden rounded-3xl border bg-slate-900 text-left transition"
        :class="selected ? 'border-blue-500 ring-1 ring-blue-500' : low ? 'border-amber-700 hover:border-amber-500' : 'border-slate-800 hover:border-slate-600'"
    >
        <span aria-hidden="true" class="relative flex h-32 w-full items-center justify-center border-b border-slate-800 bg-slate-950">
            <span
                class="flex overflow-hidden rounded-lg border-4 border-slate-700 bg-black"
                :class="portrait ? 'h-28 w-[4.5rem]' : 'h-24 w-[9.5rem]'"
            >
                <span v-if="tablet.online && !off" class="flex h-full w-full" :style="{ opacity: light }">
                    <GameArt v-if="tablet.game" :game="game ?? { name: tablet.game }" class="h-full w-full" />
                    <span v-else class="flex h-full w-full items-center justify-center bg-gray-900">
                        <img :src="waitEmblem" alt="" class="h-12 w-12 object-contain">
                    </span>
                </span>
            </span>
            <span v-if="selected" class="absolute right-2.5 top-2.5 flex h-7 w-7 items-center justify-center rounded-full bg-blue-600 text-white">
                <CheckIcon class="h-4 w-4 stroke-[3]" />
            </span>
        </span>

        <span class="flex w-full flex-col gap-0.5 px-4 pb-3 pt-2.5">
            <span class="flex items-center gap-2">
                <strong class="min-w-0 flex-1 truncate text-[15px] font-semibold text-white">{{ tablet.name || `Tablet ${tablet.id}` }}</strong>
                <template v-if="tablet.online">
                    <svg v-if="wifi" width="18" height="14" viewBox="0 0 18 14" role="img" :aria-label="wifi.text" class="shrink-0">
                        <title>{{ wifi.text }}</title>
                        <rect v-for="n in 3" :key="n" :x="(n - 1) * 7" :y="14 - n * 4.6" width="4" :height="n * 4.6" rx="1" :class="wifi.bars >= n ? (wifi.bars === 1 ? 'fill-amber-300' : 'fill-slate-300') : 'fill-slate-700'" />
                    </svg>
                    <span v-if="tablet.battery !== null" class="inline-flex shrink-0 items-center gap-0.5 text-sm font-semibold" :class="low ? 'text-amber-300' : 'text-slate-300'">
                        <BoltIcon v-if="tablet.charging" class="h-3.5 w-3.5 text-emerald-300" aria-label="Aan de lader" />{{ tablet.battery }}%
                    </span>
                </template>
            </span>
            <span class="flex items-center justify-between gap-2 text-[13px]">
                <span class="min-w-0 truncate" :class="low ? 'text-amber-300' : !tablet.online || off ? 'text-slate-400' : tablet.game ? 'text-emerald-200' : 'text-slate-300'">{{ status }}</span>
                <span v-if="tablet.online && !off && level !== null" class="inline-flex shrink-0 items-center gap-1 text-slate-300" title="Helderheid">
                    <SunIcon class="h-4 w-4" />{{ level }}%
                </span>
            </span>
        </span>
    </button>
</template>

<script setup>
import { computed } from 'vue'
import { BoltIcon, CheckIcon, SunIcon } from '@heroicons/vue/24/outline'
import GameArt from '../../../../../shared/components/tablets/GameArt.vue'
import { isOff, lowBattery, screenLevel } from '../../../../../shared/composables/useTabletBoard'
import { tabletStatus, wifiQuality } from '../utils/tabletText'

// Het embleem van het wachtscherm. Als variabele: Vite zoekt vaste paden in de template op bij het bouwen.
const waitEmblem = '/images/skins/gameinn/emblem.webp'

const props = defineProps({
    tablet: { type: Object, required: true },
    game: { type: Object, default: null },
    pcName: { type: String, default: '' },
    selected: { type: Boolean, default: false },
})

const off = computed(() => isOff(props.tablet))
const low = computed(() => lowBattery(props.tablet))
const portrait = computed(() => props.tablet.online && props.game?.orientation === 'portrait')
const level = computed(() => screenLevel(props.tablet))
const light = computed(() => 0.25 + 0.75 * (level.value ?? 100) / 100)
const wifi = computed(() => wifiQuality(props.tablet.wifi_rssi))
const status = computed(() => (low.value ? 'Batterij bijna leeg' : tabletStatus(props.tablet, props.pcName)))
</script>
