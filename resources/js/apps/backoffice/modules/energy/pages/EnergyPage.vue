<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-white">Energie</h1>
                <p class="mt-2 text-slate-400">Verbruik van stroom en gas, elke minuut uitgelezen door de kassa-app.</p>
            </div>
            <button v-if="meter" type="button" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="openSettings">Meter instellen</button>
        </div>

        <div v-if="error" class="rounded-2xl border border-red-800 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ error }}</div>
        <div v-if="!loaded" class="rounded-2xl border border-slate-800 bg-slate-900 p-6 text-sm text-slate-400">Laden...</div>

        <!-- Nog geen meter -->
        <div v-else-if="!meter" class="max-w-2xl rounded-2xl border border-slate-800 bg-slate-900 p-6">
            <h2 class="text-lg font-semibold text-white">HomeWizard P1-meter koppelen</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-slate-300">
                <li>Zet in de HomeWizard-app bij de P1-meter <strong>Lokale API</strong> aan (Instellingen → Meters → je meter).</li>
                <li>Vul hieronder het IP-adres van de meter in. Je vindt het in je router.</li>
                <li>Open op de frontdesk-pc <strong>Zaal → tandwiel → Energiemeter</strong> en kies "Deze kassa laten uitlezen".</li>
            </ol>
            <button type="button" class="mt-5 rounded-xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500" @click="openSettings">IP-adres invullen</button>
        </div>

        <template v-else>
            <div v-if="notice" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">{{ notice }}</div>

            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
                    <p class="text-sm text-slate-400">{{ meter.status === 'ok' ? 'Verbruik nu' : 'Laatst gemeten' }}</p>
                    <p class="mt-1 text-3xl font-bold text-white">{{ formatPower(latest?.power_w) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ latest ? formatMoment(latest.at) : 'Nog geen metingen' }}</p>
                </div>
                <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
                    <p class="text-sm text-slate-400">Stroom vandaag</p>
                    <p class="mt-1 text-3xl font-bold text-white">{{ formatAmount(todayTotals?.import_kwh, 'kWh') }}</p>
                    <p v-if="todayTotals?.export_kwh" class="mt-1 text-xs text-slate-500">{{ formatAmount(todayTotals.export_kwh, 'kWh') }} teruggeleverd</p>
                </div>
                <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
                    <p class="text-sm text-slate-400">Gas vandaag</p>
                    <p class="mt-1 text-3xl font-bold text-white">{{ formatAmount(todayTotals?.gas_m3, 'm³') }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ latest?.gas_at ? `Gasstand van ${formatMoment(latest.gas_at)}` : 'De meter geeft geen gasstand door' }}</p>
                </div>
            </div>

            <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold text-white">Stroom op <span>{{ formatDate(date) }}</span></h2>
                        <p class="text-sm text-slate-400">
                            Gemiddeld vermogen per 5 minuten<template v-if="day?.totals">
                                · {{ formatAmount(day.totals.import_kwh, 'kWh') }}<template v-if="day.totals.gas_m3 !== null"> en {{ formatAmount(day.totals.gas_m3, 'm³') }} gas</template>
                            </template>
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" class="nav-btn" aria-label="Vorige dag" @click="date = addDays(date, -1)">‹</button>
                        <input v-model="date" type="date" required :max="today()" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white outline-none focus:border-blue-500" />
                        <button type="button" class="nav-btn" aria-label="Volgende dag" :disabled="date >= today()" @click="date = addDays(date, 1)">›</button>
                    </div>
                </div>
                <PowerCurve v-if="day?.points.length" :points="day.points" :starts-at="day.starts_at" :ends-at="day.ends_at" :step-seconds="day.step_seconds" />
                <p v-else class="py-16 text-center text-sm text-slate-500">{{ day ? 'Geen metingen op deze dag.' : 'Laden...' }}</p>
            </section>

            <div class="flex flex-wrap items-center gap-3">
                <div class="inline-flex rounded-2xl border border-slate-800 bg-slate-900 p-1">
                    <button
                        v-for="option in periods"
                        :key="option"
                        type="button"
                        class="rounded-xl px-4 py-2 text-sm font-semibold transition"
                        :class="period === option ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-white'"
                        @click="period = option"
                    >
                        {{ option }} dagen
                    </button>
                </div>
                <p class="text-sm text-slate-500">Klik op een dag om het verloop te zien.</p>
            </div>
            <div class="grid gap-4 xl:grid-cols-2">
                <DayBars title="Stroom per dag" unit="kWh" color="#f59e0b" field="import_kwh" :days="days" :from="range.from" :to="range.to" :selected="date" @select="(d) => date = d" />
                <DayBars title="Gas per dag" unit="m³" color="#3b82f6" field="gas_m3" :days="days" :from="range.from" :to="range.to" :selected="date" empty-text="Geen gasmetingen in deze periode." @select="(d) => date = d" />
            </div>

            <details class="rounded-2xl border border-slate-800 bg-slate-900">
                <summary class="cursor-pointer px-5 py-4 text-sm font-semibold text-slate-300">Cijfers per dag</summary>
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-950 text-slate-300">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold">Dag</th>
                            <th class="px-5 py-3 text-right font-semibold">Stroom</th>
                            <th class="px-5 py-3 text-right font-semibold">Gas</th>
                            <th class="px-5 py-3 text-right font-semibold">Gemeten</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in [...days].reverse()" :key="row.date" class="border-t border-slate-800 tabular-nums text-slate-300">
                            <td class="px-5 py-2 text-white">{{ formatDate(row.date) }}</td>
                            <td class="px-5 py-2 text-right">{{ formatAmount(row.import_kwh, 'kWh') }}</td>
                            <td class="px-5 py-2 text-right">{{ formatAmount(row.gas_m3, 'm³') }}</td>
                            <td class="px-5 py-2 text-right" :class="row.coverage < 95 ? 'text-amber-200' : ''">{{ row.coverage }}%</td>
                        </tr>
                    </tbody>
                </table>
            </details>
        </template>

        <ModalDialog :open="settingsOpen" title="Energiemeter" @close="settingsOpen = false">
            <form class="space-y-4" @submit.prevent="save">
                <div>
                    <label for="energy-host" class="mb-1 block text-sm font-medium text-slate-300">IP-adres van de P1-meter</label>
                    <input id="energy-host" v-model.trim="host" type="text" maxlength="255" required class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-white outline-none focus:border-blue-500" placeholder="192.168.1.60" />
                    <p class="mt-1 text-xs text-slate-500">Geef de meter in je router best een vast adres. Wijzigt het toch, pas het dan hier aan; de kassa volgt vanzelf.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="energy-warn" class="mb-1 block text-sm font-medium text-slate-300">Waarschuwing boven (kW)</label>
                        <input id="energy-warn" v-model="warnKw" type="number" min="0.1" max="1000" step="0.1" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-white outline-none focus:border-blue-500" placeholder="Leeg = geen waarschuwing" />
                    </div>
                    <div>
                        <label for="energy-alarm" class="mb-1 block text-sm font-medium text-slate-300">Alarm met geluid boven (kW)</label>
                        <input id="energy-alarm" v-model="alarmKw" type="number" min="0.1" max="1000" step="0.1" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-white outline-none focus:border-blue-500" placeholder="Leeg = geen alarm" />
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                        <p class="text-xs text-slate-500">Beide verschijnen bovenaan de frontdesk.<template v-if="latest"> Laatste meting: {{ formatPower(latest.power_w) }}.</template></p>
                        <button type="button" class="rounded-lg border border-slate-700 px-3 py-2 text-xs font-medium text-slate-300 transition hover:bg-slate-800" @click="testAlarm">Alarmgeluid beluisteren</button>
                    </div>
                </div>
                <div v-if="meter?.reader_name" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-950 px-4 py-3 text-sm text-slate-300">
                    <span>Uitgelezen door <strong class="text-white">{{ meter.reader_name }}</strong></span>
                    <button type="button" class="rounded-lg border border-red-800 px-3 py-2 text-xs font-medium text-red-300 transition hover:bg-red-950/40" @click="release">Loskoppelen</button>
                </div>
                <p v-if="formError" class="text-sm text-red-300">{{ formError }}</p>
                <div class="flex justify-end gap-3">
                    <button type="button" class="rounded-xl border border-slate-700 px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="settingsOpen = false">Annuleren</button>
                    <button type="submit" :disabled="saving" class="rounded-xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-60">{{ saving ? 'Bewaren...' : 'Bewaren' }}</button>
                </div>
            </form>
        </ModalDialog>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import ModalDialog from '../../../components/ModalDialog.vue'
import { playAlarmOnce, unlockAlarm } from '../../../../../shared/utils/alarmSound'
import DayBars from '../components/DayBars.vue'
import PowerCurve from '../components/PowerCurve.vue'
import { fetchDay, fetchDays, fetchEnergy, releaseReader, saveMeter } from '../services/energyApi'
import { addDays, formatAmount, formatDate, formatMoment, formatPower, today } from '../utils/format'

const REFRESH_MS = 60000
const periods = [7, 30, 90]

const loaded = ref(false)
const error = ref('')
const meter = ref(null)
const latest = ref(null)
const date = ref(today())
const day = ref(null)
const period = ref(30)
const days = ref([])
const range = ref({ from: addDays(today(), -29), to: today() })
const settingsOpen = ref(false)
const host = ref('')
const warnKw = ref('')
const alarmKw = ref('')
const saving = ref(false)
const formError = ref('')
let timer = null

const todayTotals = computed(() => days.value.find(d => d.date === today()) ?? null)

const notice = computed(() => {
    const m = meter.value
    if (!m) return ''
    if (m.status === 'unclaimed') return 'Nog geen kassa leest deze meter uit. Open op de frontdesk-pc Zaal → tandwiel → Energiemeter en kies "Deze kassa laten uitlezen".'
    if (m.status === 'offline') {
        return m.last_seen_at
            ? `Geen metingen meer sinds ${formatMoment(m.last_seen_at)}. Staat ${m.reader_name} aan en is de kassa-app open?`
            : `Wachten op de eerste meting van ${m.reader_name}.`
    }
    if (m.status === 'error') return `${m.reader_name} bereikt de meter niet: ${m.last_error}`
    return ''
})

async function guard(fn) {
    try {
        await fn()
        error.value = ''
    } catch (e) {
        error.value = e.message || 'Laden mislukt.'
    }
}

async function loadSummary() {
    const data = await fetchEnergy()
    meter.value = data.meter
    latest.value = data.latest
    loaded.value = true
}

async function loadDay() {
    const wanted = date.value
    if (!wanted) return
    const data = await fetchDay(wanted)
    if (wanted === date.value) day.value = data
}

async function loadDays() {
    const next = { from: addDays(today(), 1 - period.value), to: today() }
    const data = await fetchDays(next.from, next.to)
    if (next.from !== addDays(today(), 1 - period.value)) return // intussen een andere periode gekozen
    range.value = next
    days.value = data.days
}

function refresh() {
    return guard(() => Promise.all([
        loadSummary(),
        loadDays(),
        // Een voorbije dag verandert niet meer.
        date.value === today() || !day.value ? loadDay() : null,
    ]))
}

const toKw = (watt) => (watt ? watt / 1000 : '')
const toWatt = (kw) => (kw ? Math.round(kw * 1000) : null)

async function testAlarm() {
    await unlockAlarm()
    playAlarmOnce()
}

function openSettings() {
    host.value = meter.value?.host ?? ''
    // Nieuwe meter: voorstel invullen. Bij een bestaande meter betekent leeg dat er geen grens is.
    warnKw.value = meter.value ? toKw(meter.value.warn_above_w) : 15
    alarmKw.value = meter.value ? toKw(meter.value.alarm_above_w) : 16
    formError.value = ''
    settingsOpen.value = true
}

async function save() {
    saving.value = true
    formError.value = ''
    try {
        meter.value = (await saveMeter({
            host: host.value,
            warn_above_w: toWatt(warnKw.value),
            alarm_above_w: toWatt(alarmKw.value),
        })).meter
        settingsOpen.value = false
    } catch (e) {
        formError.value = e.message || 'Bewaren mislukt.'
    } finally {
        saving.value = false
    }
}

async function release() {
    if (!window.confirm('Deze kassa loskoppelen? Er komen dan geen metingen meer binnen tot je opnieuw een kassa kiest. De bestaande metingen blijven bewaard.')) return
    formError.value = ''
    try {
        meter.value = (await releaseReader()).meter
    } catch (e) {
        formError.value = e.message || 'Loskoppelen mislukt.'
    }
}

watch(date, () => {
    day.value = null
    guard(loadDay)
})
watch(period, () => guard(loadDays))

onMounted(() => {
    refresh()
    timer = window.setInterval(() => { if (!document.hidden) refresh() }, REFRESH_MS)
})
onBeforeUnmount(() => window.clearInterval(timer))
</script>

<style scoped>
.nav-btn {
    border-radius: 0.75rem;
    border: 1px solid rgb(51 65 85);
    padding: 0.375rem 0.75rem;
    font-size: 1.125rem;
    line-height: 1.5rem;
    color: rgb(203 213 225);
}
.nav-btn:hover:not(:disabled) {
    background: rgb(30 41 59);
}
.nav-btn:disabled {
    opacity: 0.4;
}
</style>
