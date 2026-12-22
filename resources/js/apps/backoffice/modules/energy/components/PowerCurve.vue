<template>
    <div ref="box" class="relative select-none" @pointermove="onMove" @pointerleave="hover = null">
        <svg :viewBox="`0 0 ${width} ${HEIGHT}`" :width="width" :height="HEIGHT" class="block" role="img" aria-label="Vermogen doorheen de dag">
            <g v-for="tick in yTicks" :key="tick">
                <line :x1="LEFT" :x2="width - RIGHT" :y1="y(tick)" :y2="y(tick)" :stroke="tick === 0 ? '#475569' : '#1e293b'" stroke-width="1" />
                <text :x="LEFT - 8" :y="y(tick) + 4" text-anchor="end" class="fill-slate-500 text-[11px]">{{ formatKw(tick) }}</text>
            </g>
            <text v-for="hour in hours" :key="hour.at" :x="x(hour.at)" :y="HEIGHT - 6" text-anchor="middle" class="fill-slate-500 text-[11px]">{{ hour.label }}</text>

            <g v-for="(segment, i) in segments" :key="i">
                <path :d="areaPath(segment)" fill="#f59e0b" fill-opacity="0.12" />
                <path :d="linePath(segment)" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
            </g>

            <g v-if="hover">
                <line :x1="x(hover.at)" :x2="x(hover.at)" :y1="TOP" :y2="HEIGHT - BOTTOM" stroke="#64748b" stroke-width="1" />
                <circle :cx="x(hover.at)" :cy="y(hover.power_w)" r="5" fill="#f59e0b" stroke="#0f172a" stroke-width="2" />
            </g>
        </svg>
        <div
            v-if="hover"
            class="pointer-events-none absolute top-0 -translate-x-1/2 whitespace-nowrap rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs shadow-xl"
            :style="{ left: `${Math.min(Math.max(x(hover.at), 60), width - 60)}px` }"
        >
            <div class="font-semibold text-white">{{ formatPower(hover.power_w) }}</div>
            <div class="text-slate-400">{{ formatClock(hover.at) }}</div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { formatClock, formatPower, niceTicks } from '../utils/format'

const props = defineProps({
    // [{ at (unix s), power_w }] oplopend; ontbrekende stappen = geen metingen
    points: { type: Array, required: true },
    startsAt: { type: Number, required: true },
    endsAt: { type: Number, required: true },
    stepSeconds: { type: Number, required: true },
})

const HEIGHT = 260
const TOP = 10
const BOTTOM = 26
const LEFT = 52
const RIGHT = 14

const box = ref(null)
const width = ref(800)
const hover = ref(null)
let observer = null

const yTicks = computed(() => {
    const values = props.points.map(p => p.power_w)
    return niceTicks(Math.min(0, ...values), Math.max(1000, ...values))
})

/** Lijn onderbreken waar metingen ontbreken, in plaats van er een rechte door te trekken. */
const segments = computed(() => {
    const result = []
    let previous = null
    for (const point of props.points) {
        if (!previous || point.at - previous.at > props.stepSeconds) result.push([])
        result[result.length - 1].push(point)
        previous = point
    }
    return result
})

const hours = computed(() => {
    const every = width.value < 520 ? 6 : 3
    const list = []
    for (let at = props.startsAt; at <= props.endsAt; at += 3600) {
        const hour = at === props.endsAt ? 24 : Number(formatClock(at).slice(0, 2))
        // Bij het einde van het zomeruur komt 02:00 twee keer voor; 0 en 24 staan aan de randen.
        if (hour % every === 0) list.push({ at, label: `${hour}u` })
    }
    return list
})

function x(at) {
    return LEFT + ((at - props.startsAt) / (props.endsAt - props.startsAt)) * (width.value - LEFT - RIGHT)
}
function y(watt) {
    const min = yTicks.value[0]
    const max = yTicks.value[yTicks.value.length - 1]
    return TOP + ((max - watt) / (max - min)) * (HEIGHT - TOP - BOTTOM)
}
function linePath(segment) {
    // Eén los punt: een kort streepje, anders is het onzichtbaar.
    if (segment.length === 1) return `M${x(segment[0].at)} ${y(segment[0].power_w)}h0.01`
    return segment.map((p, i) => `${i ? 'L' : 'M'}${x(p.at).toFixed(1)} ${y(p.power_w).toFixed(1)}`).join('')
}
function areaPath(segment) {
    const base = y(0).toFixed(1)
    return `${linePath(segment)}L${x(segment[segment.length - 1].at).toFixed(1)} ${base}L${x(segment[0].at).toFixed(1)} ${base}Z`
}
function formatKw(watt) {
    return `${(watt / 1000).toLocaleString('nl-BE', { maximumFractionDigits: 2 })} kW`
}

function onMove(event) {
    if (!props.points.length) return
    const px = event.clientX - box.value.getBoundingClientRect().left
    hover.value = props.points.reduce((best, p) => (Math.abs(x(p.at) - px) < Math.abs(x(best.at) - px) ? p : best))
}

onMounted(() => {
    observer = new ResizeObserver(([entry]) => { width.value = Math.max(280, Math.round(entry.contentRect.width)) })
    observer.observe(box.value)
})
onBeforeUnmount(() => observer?.disconnect())
</script>
