<template>
    <section class="rounded-xl border border-slate-800 bg-slate-950/70">
        <div class="px-4 py-3">
            <h3 class="text-sm font-semibold text-white">Wat brachten ze op?</h3>
            <p class="mt-1 text-sm text-slate-300">
                Via sociale media: <span class="font-semibold text-white">{{ formatCurrency(revenue.social.revenue) }}</span> van {{ formatNumber(revenue.social.paid) }} reservaties met een betaalde bon.
                <template v-if="revenue.social_later_visits.paid">
                    Dezelfde mensen kwamen later nog {{ formatNumber(revenue.social_later_visits.paid) }} keer terug, voor {{ formatCurrency(revenue.social_later_visits.revenue) }} extra.
                </template>
            </p>
        </div>

        <div class="overflow-x-auto border-t border-slate-800">
            <table class="min-w-full text-sm tabular-nums">
                <thead class="text-xs text-slate-400">
                    <tr>
                        <th scope="col" class="px-4 py-2 text-left font-semibold">Gevonden via</th>
                        <th v-for="column in COLUMNS" :key="column.key" scope="col" class="whitespace-nowrap px-4 py-2 text-right font-semibold">{{ column.label }}</th>
                    </tr>
                </thead>
                <tbody v-for="block in blocks" :key="block.title" class="divide-y divide-slate-800 border-t border-slate-800 text-slate-200">
                    <tr>
                        <th scope="rowgroup" :colspan="COLUMNS.length + 1" class="px-4 pb-2 pt-3 text-left text-xs font-normal text-slate-400">{{ block.title }}</th>
                    </tr>
                    <tr v-for="row in block.rows" :key="row.key" :class="row.key === 'total' ? 'font-semibold text-white' : ''">
                        <th scope="row" class="min-w-44 px-4 py-2 text-left" :class="row.key === 'total' ? '' : 'font-normal'">{{ row.label }}</th>
                        <td v-for="column in COLUMNS" :key="column.key" class="whitespace-nowrap px-4 py-2 text-right">{{ column.format(row[column.key]) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="border-t border-slate-800 px-4 py-3 text-xs text-slate-400">
            Omzet inclusief btw, na terugbetaling, van de bonnen die aan een reservatie hangen. Gemiddelde en mediaan gelden per reservatie met een betaalde bon.
            Losse verkoop en de oude Loyverse-verkopen zitten er niet in, want die hangen niet aan een reservatie. Terugkerende klanten worden herkend aan hun e-mailadres.
        </p>
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { formatCurrency, formatNumber } from '../../dashboard/utils/format'

const props = defineProps({
    revenue: { type: Object, required: true },
})

const COLUMNS = [
    { key: 'reservations', label: 'Reservaties', format: formatNumber },
    { key: 'paid', label: 'Met betaalde bon', format: formatNumber },
    { key: 'revenue', label: 'Omzet', format: formatCurrency },
    { key: 'average', label: 'Gemiddeld', format: formatCurrency },
    { key: 'median', label: 'Mediaan', format: formatCurrency },
]

const blocks = computed(() => [
    { title: 'Elke reservatie één keer geteld', rows: [...props.revenue.groups, { key: 'total', label: 'Alle reservaties', ...props.revenue.total }] },
    { title: 'Per kanaal: wie er meer dan één koos, telt bij elk kanaal mee, dus niet optellen', rows: props.revenue.channels },
])
</script>
