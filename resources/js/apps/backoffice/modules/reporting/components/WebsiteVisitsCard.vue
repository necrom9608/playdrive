<template>
    <section class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl transition-opacity" :class="loading && visits ? 'opacity-60' : ''" :aria-busy="loading">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">Bezoek aan de website</h2>
                <p v-if="hasData" class="mt-1 text-xs text-slate-400">{{ coverage }}</p>
            </div>
            <div v-if="hasData && visits.comparison" class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-300">
                <span v-for="side in sides" :key="side.key" class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-sm" :style="{ background: side.color }"></span>{{ side.label }}</span>
            </div>
        </div>

        <p v-if="!hasData" class="rounded-xl border border-dashed border-slate-700 bg-slate-950/60 px-4 py-8 text-center text-sm text-slate-400" role="status">{{ message }}</p>

        <template v-else>
            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div v-for="fact in facts" :key="fact.label" class="rounded-xl border border-slate-800 bg-slate-950/70 px-4 py-3">
                    <dt class="text-xs text-slate-400">{{ fact.label }}</dt>
                    <dd class="mt-1 text-xl font-semibold text-white tabular-nums">{{ fact.value }}</dd>
                    <dd v-if="fact.compare" class="mt-0.5 text-xs text-slate-400">{{ fact.compare }}</dd>
                </div>
            </dl>

            <div class="mt-6 grid gap-x-10 gap-y-6 xl:grid-cols-2">
                <div>
                    <h3 class="text-sm font-semibold text-white">Waar kwamen bezoekers vandaan?</h3>
                    <ul class="mt-3 flex flex-col gap-3">
                        <li v-for="row in sourceBars" :key="row.key" class="grid items-center gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)]">
                            <span class="text-sm text-slate-200">{{ row.label }}</span>
                            <span class="flex flex-col gap-0.5">
                                <span v-for="bar in row.bars" :key="bar.key" class="flex items-center gap-2.5" :title="bar.description">
                                    <span class="h-3 min-w-0 flex-1"><span class="block h-full rounded-r" :style="{ width: `${bar.width}%`, background: bar.color }"></span></span>
                                    <span class="w-28 shrink-0 text-right text-xs tabular-nums" :class="bar.key === 'primary' ? 'font-semibold text-white' : 'text-slate-400'">
                                        <span class="sr-only">{{ bar.label }}: </span>{{ bar.value }}
                                    </span>
                                </span>
                            </span>
                        </li>
                    </ul>
                    <p v-if="visits.primary.sites.length" class="mt-3 text-xs text-slate-400">Andere websites: {{ visits.primary.sites.map(site => `${site.site} (${formatNumber(site.count)})`).join(', ') }}.</p>
                    <p class="mt-2 text-xs text-slate-400">Google telt gewone zoekresultaten en Google Ads samen.</p>
                </div>

                <div>
                    <h3 class="text-sm font-semibold text-white">Hoe ver raken ze in het reservatieformulier?</h3>
                    <template v-if="funnel.length">
                        <ol class="mt-3 flex flex-col gap-3">
                            <li v-for="step in funnel" :key="step.key" class="grid items-center gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)]">
                                <span class="text-sm text-slate-200">{{ step.label }}</span>
                                <span class="flex items-center gap-2.5">
                                    <span class="h-3 min-w-0 flex-1"><span class="block h-full rounded-r bg-[#0891b2]" :style="{ width: `${Math.min(step.percent, 100)}%` }"></span></span>
                                    <span class="w-28 shrink-0 text-right text-xs font-semibold tabular-nums text-white">{{ formatPercent(step.percent) }} ({{ formatNumber(step.count) }})</span>
                                </span>
                            </li>
                        </ol>
                        <p class="mt-3 text-xs text-slate-400">Van {{ dateRange(visits.funnel.start, visits.funnel.end) }}, in % van wie het formulier opende. De grootste daling toont waar mensen afhaken.</p>
                    </template>
                    <p v-else class="mt-3 rounded-xl border border-dashed border-slate-700 bg-slate-950/60 px-4 py-6 text-sm text-slate-400">
                        Voor deze periode zijn de stappen nog niet geteld. De telling begint de dag nadat de website is bijgewerkt.
                    </p>
                </div>
            </div>

            <details v-if="visits.months.length > 1" class="mt-6 rounded-xl border border-slate-800 bg-slate-950/70" open>
                <summary class="cursor-pointer px-4 py-3 text-sm text-slate-300 hover:text-white">Aantal per maand, {{ primaryLabel }}</summary>
                <div class="overflow-x-auto border-t border-slate-800">
                    <table class="min-w-full text-sm tabular-nums">
                        <thead class="text-xs text-slate-400">
                            <tr>
                                <th scope="col" class="px-4 py-2 text-left font-semibold">Website</th>
                                <th v-for="(month, index) in visits.months" :key="month.month" scope="col" class="px-3 py-2 text-right font-semibold">{{ monthLabels[index] }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800 text-slate-200">
                            <tr v-for="row in monthRows" :key="row.label">
                                <th scope="row" class="min-w-44 px-4 py-2 text-left font-normal">{{ row.label }}</th>
                                <td v-for="month in visits.months" :key="month.month" class="px-3 py-2 text-right">{{ row.value(month) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>

            <p class="mt-4 text-xs text-slate-400">Geteld door de website zelf, zonder cookies en zonder bots. Wie op twee dagen langskomt, telt twee keer.</p>
        </template>
    </section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { fetchWebsiteVisits } from '../../analytics/services/analyticsApi'
import { formatDate, formatNumber, formatPercent } from '../../dashboard/utils/format'
import { axisLabels, dateRange } from '../utils/periods'

const props = defineProps({
    primary: { type: Object, required: true },
    comparison: { type: Object, default: null },
    primaryLabel: { type: String, required: true },
    comparisonLabel: { type: String, default: '' },
})

const MESSAGES = {
    not_configured: 'Nog niet gekoppeld. Vul in Instellingen → Zaakgegevens bij Nieuwsbrief het adres en het token van de website in; de bezoekcijfers gebruiken dezelfde koppeling.',
    refused: 'De website weigert het token. Zet in Instellingen → Zaakgegevens bij Nieuwsbrief hetzelfde token als NIEUWSBRIEF_PLAYDRIVE_TOKEN op de website.',
    outdated: 'De website kent deze koppeling nog niet. Rol eerst de nieuwste versie van de website uit.',
    unreachable: 'De website is nu niet bereikbaar. Probeer het straks opnieuw.',
}

const visits = ref(null)
const loading = ref(false)
const failed = ref(false)

const params = computed(() => ({
    start: props.primary.start,
    end: props.primary.end,
    compare_start: props.comparison?.start,
    compare_end: props.comparison?.end,
}))

let controller = null

async function load() {
    controller?.abort()
    const current = new AbortController()
    controller = current
    loading.value = true

    try {
        const data = await fetchWebsiteVisits(params.value, current.signal)
        if (controller !== current) return
        visits.value = data
        failed.value = false
    } catch {
        if (controller !== current) return
        visits.value = null
        failed.value = true
    } finally {
        if (controller === current) loading.value = false
    }
}

watch(() => JSON.stringify(params.value), load, { immediate: true })
onBeforeUnmount(() => {
    controller?.abort()
    controller = null
})

const hasData = computed(() => visits.value?.status === 'ok' && visits.value.primary.visitors > 0)

const message = computed(() => {
    if (failed.value) return 'De bezoekcijfers konden niet geladen worden. Vernieuw de pagina om het opnieuw te proberen.'
    if (!visits.value) return 'Bezoekcijfers laden…'
    if (visits.value.status !== 'ok') return MESSAGES[visits.value.status]
    return visits.value.since
        ? `Geen bezoek geteld in deze periode. De website telt sinds ${formatDate(visits.value.since)}.`
        : 'De website heeft nog geen volledige dag geteld.'
})

const coverage = computed(() => {
    const since = visits.value.since
    const partial = props.primary.start < since ? `Cijfers vanaf ${formatDate(since)}, toen de website begon te tellen.` : ''
    const noComparison = props.comparison && !visits.value.comparison ? `Er zijn geen volledige cijfers om te vergelijken met ${props.comparisonLabel}.` : ''
    return [partial, noComparison].filter(Boolean).join(' ')
})

const sides = computed(() => [
    { key: 'primary', label: props.primaryLabel, color: '#0891b2', count: visits.value.primary },
    ...(visits.value.comparison ? [{ key: 'comparison', label: props.comparisonLabel, color: '#8b5cf6', count: visits.value.comparison }] : []),
])

const share = (part, whole) => (whole ? (part / whole) * 100 : 0)
const conversion = (count) => (count.form_visitors ? formatPercent(share(count.reservations, count.form_visitors)) : '·')

const facts = computed(() => {
    const { primary, comparison } = visits.value
    const fact = (label, value) => ({ label, value: value(primary), compare: comparison ? `${props.comparisonLabel}: ${value(comparison)}` : '' })
    return [
        fact('Bezoekers', count => formatNumber(count.visitors)),
        fact('Openden het reservatieformulier', count => formatNumber(count.form_visitors)),
        fact('Reservaties via de website', count => formatNumber(count.reservations)),
        fact('Van formulier naar reservatie', conversion),
    ]
})

const sourceBars = computed(() => {
    const count = (side, key) => side.count.sources[key] || 0
    const longest = Math.max(...sides.value.flatMap(side => visits.value.sources.map(row => share(count(side, row.key), side.count.visitors))))

    return visits.value.sources.map(row => ({
        ...row,
        bars: sides.value.map((side) => {
            const percent = share(count(side, row.key), side.count.visitors)
            return {
                key: side.key,
                label: side.label,
                color: side.color,
                width: share(percent, longest),
                value: `${formatPercent(percent)} (${formatNumber(count(side, row.key))})`,
                description: `${row.label}, ${side.label}: ${formatNumber(count(side, row.key))} van ${formatNumber(side.count.visitors)} bezoekers`,
            }
        }),
    }))
})

const funnel = computed(() => {
    const steps = visits.value.funnel?.steps || []
    const opened = steps[0]?.count
    return opened ? steps.map(step => ({ ...step, percent: share(step.count, opened) })) : []
})

const monthLabels = computed(() => axisLabels(visits.value.months.map(month => ({ from: `${month.month}-01` })), 'month'))

const monthRows = computed(() => [
    { label: 'Bezoekers', value: month => formatNumber(month.visitors) },
    ...visits.value.sources.map(row => ({ label: `Van: ${row.label}`, value: month => (month.sources[row.key] ? formatNumber(month.sources[row.key]) : '·') })),
    { label: 'Openden het reservatieformulier', value: month => formatNumber(month.form_visitors) },
    { label: 'Reservaties via de website', value: month => formatNumber(month.reservations) },
])
</script>
