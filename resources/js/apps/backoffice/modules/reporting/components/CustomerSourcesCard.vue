<template>
    <section class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">Hoe vonden klanten ons?</h2>
                <p class="mt-1 text-xs text-slate-400">{{ summary }}</p>
            </div>
            <div v-if="sources.comparison && sources.rows.length" class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-300">
                <span v-for="side in sides" :key="side.key" class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-sm" :style="{ background: side.color }"></span>{{ side.label }}</span>
            </div>
        </div>

        <p v-if="!sources.rows.length" class="rounded-xl border border-dashed border-slate-700 bg-slate-950/60 px-4 py-8 text-center text-sm text-slate-400">
            Bij de reservaties in deze periode is niet ingevuld hoe klanten jullie vonden.
        </p>

        <template v-else>
            <ul class="flex flex-col gap-3">
                <li v-for="row in bars" :key="row.key" class="grid items-center gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,15rem)_minmax(0,1fr)]">
                    <span class="text-sm text-slate-200">{{ row.label }}</span>
                    <span class="flex flex-col gap-0.5">
                        <span v-for="bar in row.bars" :key="bar.key" class="flex items-center gap-2.5" :title="bar.description">
                            <span class="h-3 min-w-0 flex-1">
                                <span class="block h-full rounded-r" :style="{ width: `${bar.width}%`, background: bar.color }"></span>
                            </span>
                            <span class="w-28 shrink-0 text-right text-xs tabular-nums" :class="bar.key === 'primary' ? 'font-semibold text-white' : 'text-slate-400'">
                                <span class="sr-only">{{ bar.label }}: </span>{{ bar.value }}
                            </span>
                        </span>
                    </span>
                </li>
            </ul>
            <p v-if="hasSocial" class="mt-4 rounded-xl border border-slate-800 bg-slate-950/70 px-4 py-3 text-sm text-slate-300">
                <span class="font-semibold text-white">Alle sociale media samen: {{ socialTotals }}.</span>
                Gebruik dit cijfer om periodes te vergelijken: een deel van 2026 is Facebook en Instagram niet apart gevraagd.
            </p>
            <p v-if="returningTotals" class="mt-3 rounded-xl border border-slate-800 bg-slate-950/70 px-4 py-3 text-sm text-slate-300">
                <span class="font-semibold text-white">Al eens geweest: {{ returningTotals }}.</span>
                Dit telt apart en niet mee in de percentages hierboven. Het vorige systeem (tot voorjaar 2026) vroeg dit niet.
            </p>
            <p class="mt-4 text-xs text-slate-400">Percentage van de reservaties waarbij een kanaal is opgegeven. Klanten mogen er meer dan één kiezen, dus samen kan het meer dan 100% zijn.</p>

            <CustomerSourceRevenue v-if="revenue.total.paid" class="mt-4" :revenue="revenue" />

            <details v-if="sources.months.length > 1" class="mt-4 rounded-xl border border-slate-800 bg-slate-950/70" open>
                <summary class="cursor-pointer px-4 py-3 text-sm text-slate-300 hover:text-white">Aantal per maand, {{ primaryLabel }}</summary>
                <div class="overflow-x-auto border-t border-slate-800">
                    <table class="min-w-full text-sm tabular-nums">
                        <thead class="text-xs text-slate-400">
                            <tr>
                                <th scope="col" class="px-4 py-2 text-left font-semibold">Gevonden via</th>
                                <th v-for="(month, index) in sources.months" :key="month.month" scope="col" class="px-3 py-2 text-right font-semibold">{{ monthLabels[index] }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800 text-slate-200">
                            <tr v-for="row in sources.rows" :key="row.key">
                                <th scope="row" class="min-w-44 px-4 py-2 text-left font-normal">{{ row.label }}</th>
                                <td v-for="month in sources.months" :key="month.month" class="px-3 py-2 text-right" :style="{ background: tint(month.sources[row.key]) }">{{ month.sources[row.key] || '·' }}</td>
                            </tr>
                            <tr v-if="hasSocial" class="font-semibold text-white">
                                <th scope="row" class="px-4 py-2 text-left">Alle sociale media samen</th>
                                <td v-for="month in sources.months" :key="month.month" class="px-3 py-2 text-right">{{ formatNumber(month.social) }}</td>
                            </tr>
                            <tr v-if="hasSocial" class="text-slate-300">
                                <th scope="row" class="px-4 py-2 text-left font-normal">Aandeel sociale media</th>
                                <td v-for="month in sources.months" :key="month.month" class="px-3 py-2 text-right">{{ month.answered ? `${Math.round(share(month.social, month.answered))}%` : '·' }}</td>
                            </tr>
                            <tr v-if="revenue.social.paid" class="text-slate-300">
                                <th scope="row" class="px-4 py-2 text-left font-normal">Omzet via sociale media</th>
                                <td v-for="month in sources.months" :key="month.month" class="whitespace-nowrap px-3 py-2 text-right">{{ revenue.social_by_month[month.month] ? formatCurrency(revenue.social_by_month[month.month], { round: true }) : '·' }}</td>
                            </tr>
                            <tr class="text-slate-400">
                                <th scope="row" class="px-4 py-2 text-left font-normal">Met een kanaal</th>
                                <td v-for="month in sources.months" :key="month.month" class="px-3 py-2 text-right">{{ formatNumber(month.answered) }}</td>
                            </tr>
                            <tr v-if="sources.primary.returning" class="text-slate-400">
                                <th scope="row" class="px-4 py-2 text-left font-normal">Al eens geweest</th>
                                <td v-for="month in sources.months" :key="month.month" class="px-3 py-2 text-right">{{ month.returning || '·' }}</td>
                            </tr>
                            <tr class="text-slate-400">
                                <th scope="row" class="px-4 py-2 text-left font-normal">Alle reservaties</th>
                                <td v-for="month in sources.months" :key="month.month" class="px-3 py-2 text-right">{{ formatNumber(month.total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </template>
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { formatCurrency, formatNumber, formatPercent } from '../../dashboard/utils/format'
import { axisLabels } from '../utils/periods'
import CustomerSourceRevenue from './CustomerSourceRevenue.vue'

const props = defineProps({
    sources: { type: Object, required: true },
    revenue: { type: Object, required: true },
    primaryLabel: { type: String, required: true },
    comparisonLabel: { type: String, default: '' },
})

const sides = computed(() => [
    { key: 'primary', label: props.primaryLabel, color: '#0891b2', count: props.sources.primary },
    ...(props.sources.comparison ? [{ key: 'comparison', label: props.comparisonLabel, color: '#8b5cf6', count: props.sources.comparison }] : []),
])

const share = (part, whole) => (whole ? (part / whole) * 100 : 0)

const summary = computed(() => {
    const { total, answered } = props.sources.primary
    if (!total) return 'Geen reservaties in deze periode.'
    return `Bij ${formatNumber(answered)} van de ${formatNumber(total)} reservaties is een kanaal opgegeven (${formatPercent(share(answered, total))})`
})

const bars = computed(() => {
    const longest = Math.max(...sides.value.flatMap(side => props.sources.rows.map(row => share(side.count.sources[row.key], side.count.answered))))

    return props.sources.rows.map(row => ({
        ...row,
        bars: sides.value.map((side) => {
            const count = side.count.sources[row.key]
            const percent = share(count, side.count.answered)
            return {
                key: side.key,
                label: side.label,
                color: side.color,
                width: share(percent, longest),
                value: side.count.answered ? `${formatPercent(percent)} (${formatNumber(count)})` : 'geen antwoorden',
                description: `${row.label}, ${side.label}: ${formatNumber(count)} van ${formatNumber(side.count.answered)} reservaties met een kanaal`,
            }
        }),
    }))
})

const hasSocial = computed(() => sides.value.some(side => side.count.social > 0))

const socialTotals = computed(() => sides.value
    .map(({ label, count }) => `${label} ${count.answered ? `${formatPercent(share(count.social, count.answered))} (${formatNumber(count.social)})` : 'geen antwoorden'}`)
    .join(', '))

const returningTotals = computed(() => sides.value
    .filter(side => side.count.returning)
    .map(({ label, count }) => `${label} ${formatNumber(count.returning)} van ${formatNumber(count.total)} reservaties`)
    .join(', '))

const monthLabels = computed(() => axisLabels(props.sources.months.map(month => ({ from: `${month.month}-01` })), 'month'))

const busiest = computed(() => Math.max(1, ...props.sources.months.flatMap(month => props.sources.rows.map(row => month.sources[row.key]))))

/** Hoe meer klanten, hoe sterker de achtergrond. */
const tint = (count) => (count ? `rgba(8, 145, 178, ${0.12 + 0.48 * (count / busiest.value)})` : 'transparent')
</script>
