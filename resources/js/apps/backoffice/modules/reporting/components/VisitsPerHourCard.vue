<template>
    <section class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl transition-opacity" :class="loading && report ? 'opacity-60' : ''" :aria-busy="loading">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">Drukte per uur van de dag</h2>
                <p v-if="group" class="mt-1 text-xs text-slate-400">{{ periodLabel }}, gemiddeld per open dag ({{ days(group.days) }})</p>
            </div>
            <div v-if="groups.length > 1" class="flex flex-wrap gap-0.5 rounded-xl border border-slate-800 bg-slate-950/70 p-[3px]" role="group" aria-label="Welke dagen tonen">
                <button
                    v-for="option in groups"
                    :key="option.key"
                    type="button"
                    class="min-h-9 rounded-lg px-3.5 text-[13px] font-medium transition"
                    :class="group.key === option.key ? 'bg-slate-700/70 font-semibold text-white' : 'text-slate-400 hover:text-white'"
                    :aria-pressed="group.key === option.key"
                    @click="selected = option.key"
                >{{ option.label }}</button>
            </div>
        </div>

        <p v-if="!group" class="rounded-xl border border-dashed border-slate-700 bg-slate-950/60 px-4 py-8 text-center text-sm text-slate-400" role="status">{{ message }}</p>

        <template v-else>
            <template v-if="group.morning">
                <dl class="grid gap-3 sm:grid-cols-3">
                    <div v-for="fact in facts" :key="fact.label" class="rounded-xl border border-slate-800 bg-slate-950/70 px-4 py-3">
                        <dt class="text-xs text-slate-400">{{ fact.label }}</dt>
                        <dd class="mt-1 text-xl font-semibold text-white tabular-nums">{{ fact.value }}</dd>
                        <dd class="mt-0.5 text-xs text-slate-400">{{ fact.compare }}</dd>
                    </div>
                </dl>
                <p class="mt-2 text-xs text-slate-400">Gemiddeld per dag die al vóór {{ split }} openging ({{ days(group.morning.days) }}).</p>
            </template>

            <div class="mt-5 overflow-x-auto">
                <table class="w-full min-w-[40rem] text-sm tabular-nums">
                    <thead class="text-xs text-slate-400">
                        <tr>
                            <th scope="col" class="w-24 py-2 pr-4 text-left font-semibold">Uur</th>
                            <th scope="col" class="py-2 pr-6 text-left font-semibold">Bezoekers die toekwamen</th>
                            <th scope="col" class="py-2 pr-6 text-left font-semibold">Omzet van wie toekwam</th>
                            <th scope="col" class="w-24 py-2 text-right font-semibold">Aanwezig</th>
                            <th scope="col" class="w-24 py-2 text-right font-semibold">Open dagen</th>
                        </tr>
                    </thead>
                    <tbody class="text-slate-200">
                        <tr v-for="row in rows" :key="row.hour">
                            <th scope="row" class="whitespace-nowrap py-1.5 pr-4 text-left font-normal">{{ row.hour }}–{{ row.hour + 1 }} u</th>
                            <td v-for="bar in row.bars" :key="bar.key" class="py-1.5 pr-6">
                                <span class="flex items-center gap-2.5">
                                    <span class="h-3 min-w-0 flex-1"><span class="block h-full rounded-r bg-[#0891b2]" :style="{ width: `${bar.width}%` }"></span></span>
                                    <span class="w-14 shrink-0 text-right font-semibold text-white">{{ bar.value }}</span>
                                </span>
                            </td>
                            <td class="py-1.5 text-right">{{ formatNumber(row.present) }}</td>
                            <td class="py-1.5 text-right text-slate-400">{{ formatNumber(row.days) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="report.mornings.length" class="mt-6 rounded-xl border border-slate-800 bg-slate-950/70">
                <h3 class="px-4 py-3 text-sm font-semibold text-white">Voor- en namiddag per vakantie</h3>
                <div class="overflow-x-auto border-t border-slate-800">
                    <table class="min-w-full text-sm tabular-nums">
                        <thead class="text-xs text-slate-400">
                            <tr>
                                <th scope="col" rowspan="2" class="px-4 py-2 text-left align-bottom font-semibold">Vakantie</th>
                                <th scope="col" rowspan="2" class="px-4 py-2 text-right align-bottom font-semibold">Open voormiddagen</th>
                                <th scope="col" rowspan="2" class="px-4 py-2 text-right align-bottom font-semibold">Waarvan zonder bezoekers</th>
                                <th scope="colgroup" colspan="2" class="px-4 pb-0 pt-2 text-right font-semibold">Bezoekers per dag</th>
                                <th scope="colgroup" colspan="2" class="px-4 pb-0 pt-2 text-right font-semibold">Omzet per dag</th>
                            </tr>
                            <tr>
                                <template v-for="block in 2" :key="block">
                                    <th scope="col" class="whitespace-nowrap px-4 py-2 text-right font-normal">vóór {{ split }}</th>
                                    <th scope="col" class="whitespace-nowrap px-4 py-2 text-right font-normal">vanaf {{ split }}</th>
                                </template>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800 border-t border-slate-800 text-slate-200">
                            <tr v-for="row in report.mornings" :key="row.label">
                                <th scope="row" class="whitespace-nowrap px-4 py-2 text-left font-normal">{{ row.label }}</th>
                                <td class="px-4 py-2 text-right">{{ formatNumber(row.days) }}</td>
                                <td class="px-4 py-2 text-right">{{ formatNumber(row.empty_days) }}</td>
                                <td class="px-4 py-2 text-right font-semibold text-white">{{ formatNumber(row.visitors) }}</td>
                                <td class="px-4 py-2 text-right">{{ formatNumber(row.afternoon_visitors) }}</td>
                                <td class="px-4 py-2 text-right font-semibold text-white">{{ money(row.revenue) }}</td>
                                <td class="px-4 py-2 text-right">{{ money(row.afternoon_revenue) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4 flex flex-col gap-1 text-xs text-slate-400">
                <p>Klanten betalen als ze vertrekken. Daarom telt de omzet van een reservatie bij het uur waarop die groep toekwam. Losse verkoop telt bij het uur van betalen.</p>
                <p v-if="missesRevenue">Omzet per uur is er pas vanaf {{ formatDate(report.revenue_from) }}. Van de oude Loyverse-verkopen is niet bekend wanneer de klant toekwam.</p>
                <p>Elk uur is gemiddeld over de dagen die toen open waren, volgens de openingsuren zoals ze nu ingesteld staan. Dagen zonder één bezoeker of bon tellen als gesloten. Vandaag telt nog niet mee.</p>
                <p v-if="report.outside.visitors || report.outside.revenue">Niet meegeteld: {{ formatNumber(report.outside.visitors) }} bezoekers en {{ money(report.outside.revenue) }} buiten de openingsuren, zoals privégroepen.</p>
            </div>
        </template>
    </section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { fetchVisitsPerHour } from '../../analytics/services/analyticsApi'
import { formatCurrency, formatDate, formatNumber } from '../../dashboard/utils/format'

const props = defineProps({
    period: { type: Object, required: true },
    periodLabel: { type: String, required: true },
})

const report = ref(null)
const loading = ref(false)
const failed = ref(false)
const selected = ref('holiday')

let controller = null

async function load() {
    controller?.abort()
    const current = new AbortController()
    controller = current
    loading.value = true

    try {
        const data = await fetchVisitsPerHour({ start: props.period.start, end: props.period.end }, current.signal)
        if (controller !== current) return
        report.value = data
        failed.value = false
    } catch {
        if (controller !== current) return
        report.value = null
        failed.value = true
    } finally {
        if (controller === current) loading.value = false
    }
}

watch(() => `${props.period.start} ${props.period.end}`, load, { immediate: true })
onBeforeUnmount(() => {
    controller?.abort()
    controller = null
})

const money = value => formatCurrency(value, { round: true })
const days = count => `${formatNumber(count)} ${count === 1 ? 'dag' : 'dagen'}`

const message = computed(() => {
    if (failed.value) return 'De cijfers per uur konden niet geladen worden. Vernieuw de pagina om het opnieuw te proberen.'
    return report.value ? 'Geen open dagen met bezoekers in deze periode. Vandaag telt pas morgen mee.' : 'Cijfers per uur laden…'
})

/** Enkel keuzes waarvoor er dagen zijn; "Alle dagen" heeft pas zin als er twee soorten zijn. */
const groups = computed(() => {
    const [holiday, other, all] = report.value?.groups ?? []
    return holiday?.days && other.days ? [holiday, other, all] : [holiday, other].filter(option => option?.days)
})
const group = computed(() => groups.value.find(option => option.key === selected.value) ?? groups.value[0])

const split = computed(() => `${report.value.afternoon_hour} uur`)
const missesRevenue = computed(() => report.value.revenue_from && props.period.start < report.value.revenue_from)

const facts = computed(() => {
    const { morning } = group.value
    return [
        { label: `Bezoekers die vóór ${split.value} toekwamen`, value: formatNumber(morning.visitors), compare: `Vanaf ${split.value}: ${formatNumber(morning.afternoon_visitors)}` },
        { label: `Omzet van wie vóór ${split.value} toekwam`, value: money(morning.revenue), compare: `Vanaf ${split.value}: ${money(morning.afternoon_revenue)}` },
        { label: 'Voormiddagen zonder bezoekers', value: formatNumber(morning.empty_days), compare: `Van ${formatNumber(morning.days)} open voormiddagen` },
    ]
})

const rows = computed(() => {
    const { hours } = group.value
    const bar = (key, format) => {
        const longest = Math.max(...hours.map(row => row[key] ?? 0))
        return row => ({ key, value: format(row[key]), width: longest > 0 ? (Math.max(0, row[key] ?? 0) / longest) * 100 : 0 })
    }
    const bars = [bar('visitors', formatNumber), bar('revenue', money)]
    return hours.map(row => ({ ...row, bars: bars.map(build => build(row)) }))
})
</script>
