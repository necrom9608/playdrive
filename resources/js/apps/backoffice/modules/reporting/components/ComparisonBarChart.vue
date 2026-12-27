<template>
    <section class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">{{ title }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ GRANULARITY_LABEL[granularity] }}<template v-if="canDrill"> · klik op een maand om ze te openen</template></p>
            </div>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-300">
                <span v-if="comparisonLabel" class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-sm" :style="{ background: COMPARE_COLOR }"></span>{{ comparisonLabel }}</span>
                <span class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-sm" :style="{ background: PRIMARY_COLOR }"></span>{{ primaryLabel }}</span>
            </div>
        </div>

        <div ref="container" class="relative" @mouseleave="active = null">
            <svg v-if="width" :width="width" :height="HEIGHT" class="block" role="group" :aria-label="`${title}. Gebruik de pijltjestoetsen om de staven te overlopen.`">
                <g v-for="tick in scale.ticks" :key="tick">
                    <line :x1="LEFT" :x2="width" :y1="y(tick)" :y2="y(tick)" :stroke="tick === 0 ? '#475569' : '#1e293b'" stroke-width="1" />
                    <text :x="LEFT - 8" :y="y(tick) + 4" text-anchor="end" font-size="11" fill="#94a3b8">{{ formatAxis(tick) }}</text>
                </g>

                <g
                    v-for="(group, index) in groups"
                    :key="index"
                    :ref="el => { groupEls[index] = el }"
                    :tabindex="index === focusIndex ? 0 : -1"
                    :role="group.month ? 'button' : 'img'"
                    :aria-label="group.description"
                    class="bar-group outline-none"
                    :class="group.month ? 'cursor-pointer' : ''"
                    @mouseenter="active = index"
                    @focus="active = focusIndex = index"
                    @blur="active = null"
                    @click="open(group)"
                    @keydown="onKey($event, index)"
                >
                    <rect class="hit" :x="LEFT + index * band" :y="TOP" :width="band" :height="PLOT" rx="4" :fill="active === index ? 'rgba(148,163,184,.12)' : 'transparent'" />
                    <rect v-for="bar in group.bars" :key="bar.side" :x="bar.x" :y="bar.y" :width="barWidth" :height="bar.height" :rx="Math.min(3, barWidth / 3)" :fill="bar.color" />
                    <text v-if="index % labelStep === 0" :x="LEFT + (index + 0.5) * band" :y="HEIGHT - 8" text-anchor="middle" font-size="11" :fill="active === index ? '#fff' : '#94a3b8'">{{ labels[index] }}</text>
                </g>
            </svg>

            <div
                v-if="activeGroup"
                ref="tooltip"
                class="pointer-events-none absolute top-0 z-10 w-60 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-xs shadow-2xl"
                :style="{ left: `${tooltipLeft}px` }"
            >
                <div v-for="row in activeGroup.rows" :key="row.side" class="flex items-start justify-between gap-3 py-0.5">
                    <span class="flex items-start gap-2 text-slate-300"><span class="mt-1 h-2 w-2 shrink-0 rounded-sm" :style="{ background: row.color }"></span>{{ row.range }}</span>
                    <span class="shrink-0 font-semibold text-white tabular-nums">{{ row.value }}</span>
                </div>
                <p v-if="activeGroup.delta !== null" class="mt-1 border-t border-slate-800 pt-1.5 text-right font-semibold" :class="activeGroup.delta >= 0 ? 'text-emerald-400' : 'text-orange-400'">{{ signed(activeGroup.delta) }}</p>
            </div>
        </div>

        <details class="mt-4 rounded-xl border border-slate-800 bg-slate-950/70">
            <summary class="cursor-pointer px-4 py-3 text-sm text-slate-300 hover:text-white">Cijfers in een tabel</summary>
            <div class="overflow-x-auto border-t border-slate-800">
                <table class="min-w-full text-sm tabular-nums">
                    <thead class="text-xs text-slate-400">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold">Periode</th>
                            <th class="px-4 py-2 text-right font-semibold">{{ primaryLabel }}</th>
                            <template v-if="comparisonLabel">
                                <th class="px-4 py-2 text-left font-semibold">Vergeleken met</th>
                                <th class="px-4 py-2 text-right font-semibold">{{ comparisonLabel }}</th>
                                <th class="px-4 py-2 text-right font-semibold">Verschil</th>
                            </template>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800 text-slate-200">
                        <tr v-for="(group, index) in groups" :key="index">
                            <td class="whitespace-nowrap px-4 py-2">{{ dateRange(buckets[index].from, buckets[index].to) || '—' }}</td>
                            <td class="px-4 py-2 text-right font-semibold text-white">{{ display(group.primary) }}</td>
                            <template v-if="comparisonLabel">
                                <td class="whitespace-nowrap px-4 py-2 text-slate-400">{{ dateRange(buckets[index].compare_from, buckets[index].compare_to) || '—' }}</td>
                                <td class="px-4 py-2 text-right">{{ display(group.comparison) }}</td>
                                <td class="px-4 py-2 text-right">{{ group.delta === null ? '—' : signed(group.delta) }}</td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </section>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { formatCurrency, formatNumber, formatPercent } from '../../dashboard/utils/format'
import { axisLabels, dateRange, deltaPercent } from '../utils/periods'

const PRIMARY_COLOR = '#0891b2'
const COMPARE_COLOR = '#8b5cf6'
const HEIGHT = 340
const TOP = 12
const PLOT = 296
const LEFT = 64
const TOOLTIP_WIDTH = 240
const GRANULARITY_LABEL = { day: 'Per dag', week: 'Per week (blokken van 7 dagen vanaf de eerste dag)', month: 'Per maand' }
const LABEL_WIDTH = { day: 34, week: 48, month: 46 }

const props = defineProps({
    title: { type: String, required: true },
    buckets: { type: Array, required: true },
    granularity: { type: String, required: true },
    metric: { type: String, required: true },
    primaryLabel: { type: String, required: true },
    comparisonLabel: { type: String, default: '' },
})
const emit = defineEmits(['open-month'])

const container = ref(null)
const width = ref(0)
const active = ref(null)
const focusIndex = ref(0)
const groupEls = []
let observer = null

onMounted(() => {
    observer = new ResizeObserver(([entry]) => { width.value = Math.floor(entry.contentRect.width) })
    observer.observe(container.value)
})
onBeforeUnmount(() => observer?.disconnect())
watch(() => props.buckets, () => {
    active.value = null
    focusIndex.value = 0
})

const isMoney = computed(() => ['revenue', 'avg_order_value'].includes(props.metric))
const format = value => (isMoney.value ? formatCurrency(value) : formatNumber(value))
const formatAxis = value => (isMoney.value ? formatCurrency(value, { round: scale.value.step >= 1 }) : formatNumber(value))
const display = value => (value === null ? '—' : format(value))
const signed = delta => `${delta >= 0 ? '+' : '−'}${formatPercent(Math.abs(delta))}`

const labels = computed(() => axisLabels(props.buckets, props.granularity))
const canDrill = computed(() => props.granularity === 'month')

// Ronde schaal; onder nul enkel als er dagen met meer terugbetaald dan verkocht zijn.
const scale = computed(() => {
    const values = props.buckets.flatMap(b => [b.primary?.[props.metric] ?? 0, b.comparison?.[props.metric] ?? 0])
    const max = Math.max(0, ...values)
    const min = Math.min(0, ...values)
    const rough = (max - min || 1) / 5
    const magnitude = 10 ** Math.floor(Math.log10(rough))
    let step = [1, 2, 2.5, 5, 10].map(f => f * magnitude).find(s => s >= rough)
    if (!isMoney.value) step = Math.max(1, Math.ceil(step))
    const from = Math.floor(min / step)
    const to = Math.max(1, Math.ceil(max / step))
    return { step, min: from * step, max: to * step, ticks: Array.from({ length: to - from + 1 }, (_, i) => (from + i) * step) }
})
const y = value => TOP + PLOT * (1 - (value - scale.value.min) / (scale.value.max - scale.value.min))

const band = computed(() => Math.max(0, width.value - LEFT) / Math.max(1, props.buckets.length))
const sides = computed(() => (props.comparisonLabel ? 2 : 1))
const gap = computed(() => (sides.value === 2 ? Math.min(3, band.value * 0.06) : 0))
const barWidth = computed(() => Math.max(1, Math.min(34, (band.value * 0.76 - gap.value) / sides.value)))
const labelStep = computed(() => Math.max(1, Math.ceil(LABEL_WIDTH[props.granularity] / Math.max(1, band.value))))

const groups = computed(() => props.buckets.map((bucket, index) => {
    const primary = bucket.primary?.[props.metric] ?? null
    const comparison = bucket.comparison?.[props.metric] ?? null
    const total = barWidth.value * sides.value + gap.value
    const left = LEFT + (index + 0.5) * band.value - total / 2
    const bar = (side, value, x, color) => ({ side, x, color, y: Math.min(y(value), y(0)), height: value ? Math.max(1, Math.abs(y(value) - y(0))) : 0 })

    const bars = []
    if (sides.value === 2 && comparison !== null) bars.push(bar('comparison', comparison, left, COMPARE_COLOR))
    if (primary !== null) bars.push(bar('primary', primary, left + (sides.value - 1) * (barWidth.value + gap.value), PRIMARY_COLOR))

    const rows = []
    if (bucket.compare_from && props.comparisonLabel) rows.push({ side: 'comparison', color: COMPARE_COLOR, range: dateRange(bucket.compare_from, bucket.compare_to), value: display(comparison) })
    if (bucket.from) rows.push({ side: 'primary', color: PRIMARY_COLOR, range: dateRange(bucket.from, bucket.to), value: primary === null ? 'nog niet voorbij' : format(primary) })

    const delta = deltaPercent(primary, comparison)
    return {
        primary,
        comparison,
        bars,
        rows,
        delta,
        month: canDrill.value && primary !== null ? bucket.from.slice(0, 7) : null,
        description: rows.map(r => `${r.range}: ${r.value}`).join(', ') + (delta === null ? '' : `, verschil ${signed(delta)}`),
    }
}))

const activeGroup = computed(() => (active.value === null ? null : groups.value[active.value] || null))
// Naast de staaf, aan de kant waar plaats is, zodat de staaf zelf zichtbaar blijft.
const tooltipLeft = computed(() => {
    const right = LEFT + (active.value + 1) * band.value + 8
    const left = LEFT + active.value * band.value - TOOLTIP_WIDTH - 8
    return right + TOOLTIP_WIDTH <= width.value ? right : Math.max(0, left)
})

function open(group) {
    if (group.month) emit('open-month', group.month)
}

function onKey(event, index) {
    const last = groups.value.length - 1
    const target = { ArrowRight: Math.min(last, index + 1), ArrowLeft: Math.max(0, index - 1), Home: 0, End: last }[event.key]
    if (target !== undefined) {
        event.preventDefault()
        groupEls[target]?.focus()
    } else if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault()
        open(groups.value[index])
    }
}
</script>

<style scoped>
.bar-group:focus-visible .hit {
    stroke: #67e8f9;
    stroke-width: 2;
}
</style>
