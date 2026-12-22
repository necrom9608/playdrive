<template>
    <div class="rounded-2xl border border-slate-800 bg-slate-950 p-4">
        <div class="flex items-center gap-3">
            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="dot" />
            <div class="min-w-0 flex-1">
                <div class="font-semibold text-white">Energiemeter</div>
                <div class="text-xs text-slate-500">{{ subtitle }}</div>
            </div>
            <button
                v-if="meter && available && !outdated"
                type="button"
                :disabled="busy"
                class="rounded-xl border px-3 py-2 text-sm font-semibold transition disabled:opacity-50"
                :class="status?.active ? 'border-slate-700 text-slate-300 hover:bg-slate-800' : 'border-blue-500 bg-blue-600 text-white hover:bg-blue-500'"
                @click="claim"
            >
                {{ busy ? 'Bezig…' : (status?.active ? 'Opnieuw koppelen' : 'Deze kassa laten uitlezen') }}
            </button>
        </div>
        <p v-if="outdated" class="mt-2 text-sm text-amber-200">Deze versie van de kassa-app kent de energiemeter nog niet. Installeer de nieuwe versie.</p>
        <p v-if="problem" class="mt-2 text-sm text-rose-300">{{ problem }}</p>
        <p v-else-if="success" class="mt-2 text-sm text-emerald-200">{{ success }}</p>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { claimEnergyMeter, fetchEnergyMeter } from '../services/floorApi'
import { dirigeraAvailable, errorText, isMissingCommand } from '../services/dirigera'
import { deviceName, readMeter, readerStatus, startReader } from '../services/p1'
import { formatWatts } from '../utils/floorState'

const available = dirigeraAvailable()
const loaded = ref(false)
const meter = ref(null)
const status = ref(null)
const outdated = ref(false)
const busy = ref(false)
const error = ref('')
const success = ref('')
let timer = null

const problem = computed(() => error.value || status.value?.meterError || status.value?.sendError || '')

const subtitle = computed(() => {
    if (!loaded.value) return 'Laden…'
    if (!meter.value) return 'Nog niet ingesteld. Vul het IP-adres in via de backoffice (Energie).'
    if (status.value?.active) {
        const now = status.value.powerW === null ? '' : ` · nu ${formatWatts(status.value.powerW)}`
        return `${meter.value.host} · deze kassa leest de meter uit${now}`
    }
    if (meter.value.reader_name) return `${meter.value.host} · uitgelezen door ${meter.value.reader_name}`
    return `${meter.value.host} · nog door geen kassa uitgelezen${available ? '' : ' (koppelen kan enkel in de kassa-app)'}`
})

const dot = computed(() => {
    if (problem.value) return 'bg-rose-400'
    if (status.value?.active || meter.value?.status === 'ok') return 'bg-emerald-400'
    return 'bg-slate-600'
})

async function refreshStatus() {
    if (!available || outdated.value || busy.value) return
    try {
        status.value = await readerStatus()
    } catch (e) {
        if (isMissingCommand(e)) outdated.value = true
        else error.value = errorText(e)
    }
}

async function load() {
    try {
        meter.value = (await fetchEnergyMeter()).meter
        loaded.value = true
    } catch (e) {
        error.value = errorText(e)
    }
}

async function claim() {
    const other = meter.value.reader_name
    if (other && !status.value?.active && !window.confirm(`${other} leest de meter nu uit. Overnemen met deze kassa?`)) return
    busy.value = true
    error.value = ''
    success.value = ''
    try {
        // Eerst testen: pas overnemen als deze kassa de meter echt bereikt.
        const reading = await readMeter(meter.value.host)
        const claimed = await claimEnergyMeter(await deviceName())
        meter.value = claimed.meter
        status.value = await startReader(claimed.meter.host, claimed.token)
        if (!status.value.meterError && !status.value.sendError) {
            success.value = `Gelukt. ${reading.gasM3 === null ? 'De meter geeft stroom door, maar geen gas.' : 'De meter geeft stroom en gas door.'}`
        }
    } catch (e) {
        error.value = errorText(e)
    } finally {
        busy.value = false
    }
}

onMounted(() => {
    load()
    refreshStatus()
    timer = window.setInterval(refreshStatus, 10000)
})
onBeforeUnmount(() => window.clearInterval(timer))
</script>
