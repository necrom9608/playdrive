<template>
    <div class="flex flex-col gap-4">
        <header class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-cyan-300">Backoffice · Rapportering</p>
                    <h1 class="mt-1 text-2xl font-bold text-white first-letter:uppercase">{{ primaryTitle || 'Rapportering' }}</h1>
                </div>
                <p class="flex items-center gap-2 text-xs text-slate-400" role="status">
                    <span class="h-2 w-2 rounded-full" :class="loading ? 'animate-pulse bg-cyan-400' : error ? 'bg-orange-400' : 'bg-emerald-400'"></span>
                    {{ loading ? 'Cijfers laden…' : error ? 'Niet bijgewerkt' : 'Bijgewerkt' }}
                </p>
            </div>

            <PeriodPicker v-if="compareMode !== 'holiday'" v-model="period" :shown="report?.primary_period" />
            <div v-else class="flex flex-wrap items-end gap-3">
                <label :class="FIELD">Schoolvakantie
                    <select v-model="holiday.key" :class="SELECT">
                        <option v-for="option in holidayKeys" :key="option.key" :value="option.key">{{ option.label }}</option>
                    </select>
                </label>
                <label :class="FIELD">Jaar
                    <select v-model.number="holiday.year" :class="SELECT"><option v-for="year in holidayYears" :key="year" :value="year">{{ year }}</option></select>
                </label>
                <label :class="FIELD">Vergelijken met
                    <select v-model.number="holiday.compareYear" :class="SELECT"><option v-for="year in holidayYears" :key="year" :value="year">{{ year }}</option></select>
                </label>
            </div>

            <div class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-800 pt-4">
                <label :class="FIELD">Vergelijken met
                    <select v-model="compareMode" :class="SELECT">
                        <option value="same_period_last_year">Zelfde periode vorig jaar</option>
                        <option value="previous_period">Vorige periode</option>
                        <option value="none">Niet vergelijken</option>
                        <option value="custom">Zelf gekozen periode</option>
                        <option value="holiday">Schoolvakanties</option>
                    </select>
                </label>
                <template v-if="compareMode === 'custom'">
                    <label :class="FIELD">Vergelijk van <input v-model="customCompare.start" type="date" :class="SELECT"></label>
                    <label :class="FIELD">tot en met <input v-model="customCompare.end" type="date" :class="SELECT"></label>
                </template>
                <label :class="FIELD">Bron
                    <select v-model="source" :class="SELECT">
                        <option value="">Alles</option>
                        <option value="loyverse">Loyverse import</option>
                        <option value="walk_in">Losse verkoop</option>
                        <option value="reservation">Reservatie</option>
                    </select>
                </label>
                <label :class="FIELD">Betaalmethode
                    <select v-model="paymentMethod" :class="SELECT">
                        <option value="">Alles</option>
                        <option value="cash">Cash</option>
                        <option value="card">Kaart</option>
                        <option value="bancontact">Bancontact</option>
                    </select>
                </label>
            </div>
        </header>

        <div v-if="error" class="rounded-2xl border border-orange-500/30 bg-orange-500/10 px-6 py-5 text-sm text-orange-200" role="alert">{{ error }}</div>

        <div v-if="!report && !error" class="rounded-2xl border border-slate-800 bg-slate-900/90 px-6 py-16 text-center text-sm text-slate-400 shadow-xl">Rapport laden...</div>

        <div v-if="report" class="flex flex-col gap-4 transition-opacity" :class="loading || error ? 'opacity-60' : ''" :aria-busy="loading">
            <p v-if="report.primary_period.is_cut" class="rounded-xl border border-cyan-500/30 bg-cyan-500/10 px-4 py-3 text-sm text-cyan-100">
                Deze periode loopt nog. De cijfers gaan van {{ report.primary_period.label }}<template v-if="report.comparison_period">, vergeleken met {{ report.comparison_period.label }}</template>.
            </p>
            <p v-else-if="!report.comparison_period && missingComparison" class="rounded-xl border border-slate-700 bg-slate-900/90 px-4 py-3 text-sm text-slate-300">{{ missingComparison }}</p>

            <div class="grid grid-cols-[repeat(auto-fit,minmax(210px,1fr))] gap-4">
                <DashboardKpiCard v-for="kpi in kpis" :key="kpi.label" :label="kpi.label" :value="kpi.value" :delta="kpi.delta" :subtext="kpi.subtext" />
            </div>

            <div class="flex gap-0.5 self-start rounded-xl border border-slate-800 bg-slate-900/90 p-[3px]" role="group" aria-label="Tonen in de grafiek">
                <button
                    v-for="option in METRICS"
                    :key="option.key"
                    type="button"
                    class="min-h-9 rounded-lg px-3.5 text-[13px] font-medium transition"
                    :class="metric === option.key ? 'bg-slate-700/70 font-semibold text-white' : 'text-slate-400 hover:text-white'"
                    :aria-pressed="metric === option.key"
                    @click="metric = option.key"
                >{{ option.label }}</button>
            </div>

            <ComparisonBarChart
                :title="METRICS.find(option => option.key === metric).label"
                :buckets="report.chart.buckets"
                :granularity="report.chart.granularity"
                :metric="metric"
                :primary-label="primaryTitle"
                :comparison-label="comparisonTitle"
                @open-month="openMonth"
            />

            <VisitsPerHourCard :period="report.primary_period" :period-label="primaryTitle" />

            <CustomerSourcesCard :sources="report.customer_sources" :revenue="report.customer_source_revenue" :primary-label="primaryTitle" :comparison-label="comparisonTitle" />

            <WebsiteVisitsCard :primary="report.primary_period" :comparison="report.comparison_period" :primary-label="primaryTitle" :comparison-label="comparisonTitle" />

            <div class="grid gap-4 xl:grid-cols-3">
                <BreakdownTableCard
                    title="Categorieën"
                    subtitle="Omzet en aantallen in de gekozen periode."
                    :rows="report.category_breakdown"
                    :columns="[
                        { key: 'revenue', label: 'Omzet', type: 'currency' },
                        { key: 'quantity', label: 'Aantal', type: 'number' },
                    ]"
                    first-column-label="Categorie"
                />

                <BreakdownTableCard
                    title="Topproducten"
                    subtitle="Beste verkopers in de gekozen periode."
                    :rows="report.top_products"
                    :columns="[
                        { key: 'category', label: 'Categorie', type: 'text' },
                        { key: 'quantity', label: 'Aantal', type: 'number' },
                        { key: 'revenue', label: 'Omzet', type: 'currency' },
                    ]"
                    first-column-label="Product"
                />

                <section class="rounded-3xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl">
                    <h3 class="text-lg font-semibold text-white">Reservaties & bronmix</h3>
                    <p class="mt-1 text-sm text-slate-400">Reservaties en omzet per bron in de gekozen periode.</p>

                    <dl class="mt-4 grid grid-cols-2 gap-3">
                        <div v-for="item in reservationFacts" :key="item.label" class="rounded-2xl border border-slate-800 bg-slate-950/70 px-4 py-3">
                            <dt class="text-xs text-slate-400">{{ item.label }}</dt>
                            <dd class="mt-1 text-xl font-semibold text-white tabular-nums">{{ item.value }}</dd>
                        </div>
                    </dl>

                    <ul class="mt-4 space-y-3">
                        <li v-for="item in report.source_breakdown" :key="item.key" class="flex items-center justify-between gap-3 rounded-2xl border border-slate-800 bg-slate-950/70 px-4 py-3">
                            <div>
                                <p class="font-semibold text-white">{{ item.label }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ formatNumber(item.count) }} orders</p>
                            </div>
                            <span class="font-semibold text-cyan-300 tabular-nums">{{ formatCurrency(item.revenue) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import BreakdownTableCard from '../../analytics/components/BreakdownTableCard.vue'
import { fetchReporting } from '../../analytics/services/analyticsApi'
import DashboardKpiCard from '../../dashboard/components/DashboardKpiCard.vue'
import { formatCurrency, formatNumber } from '../../dashboard/utils/format'
import ComparisonBarChart from '../components/ComparisonBarChart.vue'
import CustomerSourcesCard from '../components/CustomerSourcesCard.vue'
import PeriodPicker from '../components/PeriodPicker.vue'
import VisitsPerHourCard from '../components/VisitsPerHourCard.vue'
import WebsiteVisitsCard from '../components/WebsiteVisitsCard.vue'
import { currentYear, deltaPercent, isUsableDate, periodTitle } from '../utils/periods'

const FIELD = 'flex flex-col gap-1.5 text-xs text-slate-400'
const SELECT = 'min-h-10 rounded-lg border border-slate-800 bg-slate-950/70 px-2.5 text-[13px] text-white'
const METRICS = [
    { key: 'revenue', label: 'Omzet' },
    { key: 'orders', label: 'Aantal orders' },
    { key: 'avg_order_value', label: 'Gemiddeld ticket' },
    { key: 'items', label: 'Items' },
]

const period = ref({ type: 'year', year: currentYear(), number: null, start_date: '', end_date: '' })
const compareMode = ref('same_period_last_year')
const customCompare = reactive({ start: '', end: '' })
const holiday = reactive({ key: 'easter', year: currentYear(), compareYear: currentYear() - 1 })
const source = ref('')
const paymentMethod = ref('')
const metric = ref('revenue')

const report = ref(null)
const loading = ref(false)
const error = ref('')

/** Aanvraag voor de huidige keuze, of null zolang een datum nog niet volledig is ingevuld. */
const params = computed(() => {
    const filters = { source: source.value || undefined, payment_method: paymentMethod.value || undefined }

    if (compareMode.value === 'holiday') {
        return { period: 'holiday', holiday_key: holiday.key, holiday_year: holiday.year, holiday_compare_year: holiday.compareYear, ...filters }
    }

    const { type, year, number, start_date, end_date } = period.value
    const request = { period: type, compare_mode: compareMode.value, ...filters }

    if (type === 'range') {
        if (!isUsableDate(start_date) || !isUsableDate(end_date)) return null
        Object.assign(request, { start_date, end_date })
    } else {
        Object.assign(request, { year, number: number ?? undefined })
    }

    if (compareMode.value === 'custom' && isUsableDate(customCompare.start) && isUsableDate(customCompare.end)) {
        Object.assign(request, { compare_start_date: customCompare.start, compare_end_date: customCompare.end })
    }

    return request
})

let controller = null

async function load() {
    controller?.abort()
    if (!params.value) {
        loading.value = false
        return
    }

    // Bij snel klikken telt enkel de laatste keuze; oudere antwoorden worden genegeerd.
    const current = new AbortController()
    controller = current
    loading.value = true

    try {
        const data = await fetchReporting(params.value, current.signal)
        if (controller !== current) return
        report.value = data
        error.value = ''
    } catch (e) {
        if (controller !== current) return
        error.value = e.response?.status === 422 && e.response.data?.message
            ? e.response.data.message
            : 'De cijfers konden niet geladen worden. Kies de periode opnieuw of vernieuw de pagina.'
    } finally {
        if (controller === current) loading.value = false
    }
}

watch(() => JSON.stringify(params.value), load, { immediate: true })
onBeforeUnmount(() => {
    controller?.abort()
    controller = null
})

function openMonth(month) {
    const [year, number] = month.split('-').map(Number)
    if (compareMode.value === 'holiday') compareMode.value = 'same_period_last_year'
    period.value = { ...period.value, type: 'month', year, number }
}

const primaryTitle = computed(() => periodTitle(report.value?.primary_period?.type, report.value?.primary_period))
const comparisonTitle = computed(() => {
    const compare = report.value?.comparison_period
    // Een zelf gekozen vergelijking is geen kalenderjaar/-maand, dus de datums tonen.
    return periodTitle(compareMode.value === 'custom' ? 'range' : report.value?.primary_period?.type, compare)
})

const missingComparison = computed(() => {
    if (compareMode.value === 'custom') return 'Kies een begin- en einddatum om mee te vergelijken.'
    if (compareMode.value === 'holiday') return 'Voor deze schoolvakantie zijn in het andere jaar geen datums bekend.'
    return ''
})

const kpis = computed(() => {
    const { primary, comparison } = report.value.summary
    const kpi = (label, key, format) => ({
        label,
        value: format(primary[key]),
        delta: comparison ? deltaPercent(primary[key], comparison[key]) : null,
        subtext: comparison ? `${comparisonTitle.value}: ${format(comparison[key])}` : '',
    })

    return [
        kpi('Omzet', 'revenue', formatCurrency),
        kpi('Aantal orders', 'order_count', formatNumber),
        kpi('Gemiddeld ticket', 'avg_order_value', formatCurrency),
        kpi('Items', 'item_quantity', formatNumber),
    ]
})

const reservationFacts = computed(() => {
    const overview = report.value.reservation_overview
    return [
        { label: 'Reservaties', value: formatNumber(overview.reservation_count) },
        { label: 'Bezoekers', value: formatNumber(overview.visitor_count) },
        { label: 'No-shows', value: formatNumber(overview.no_show_count) },
        { label: 'Gem. groepsgrootte', value: formatNumber(overview.average_group_size) },
    ]
})

const holidayOptions = computed(() => report.value?.holiday_options || [])
const holidayKeys = computed(() => [...new Map(holidayOptions.value.map(item => [item.key, { key: item.key, label: item.label.replace(/\s\d{4}$/, '') }])).values()])
const holidayYears = computed(() => [...new Set(holidayOptions.value.map(item => item.year))].sort((a, b) => b - a))
</script>
