<template>
    <div
        v-if="energy.visible"
        class="flex shrink-0 items-center gap-3 rounded-2xl border px-4 py-1.5 transition"
        :class="style.box"
        :title="title"
    >
        <ExclamationTriangleIcon v-if="energy.level" class="h-6 w-6 shrink-0" />
        <BoltIcon v-else class="h-6 w-6 shrink-0" :class="energy.power === null ? 'text-slate-500' : 'text-amber-300'" />
        <div class="leading-tight">
            <div class="text-[11px] font-medium" :class="style.label">
                {{ style.text }}
            </div>
            <div class="whitespace-nowrap text-xl font-bold tabular-nums">{{ energy.power === null ? 'Geen meting' : formatPower(energy.power) }}</div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { BoltIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { formatPower, useEnergyStore } from '../stores/energyStore'

const energy = useEnergyStore()

const STYLES = {
    alarm: { text: 'Alarm', box: 'border-rose-400 bg-rose-600 text-white', label: 'text-rose-100' },
    warning: { text: 'Hoog verbruik', box: 'border-amber-300 bg-amber-400 text-slate-950', label: 'text-slate-800' },
    normal: { text: 'Stroom nu', box: 'border-slate-700 bg-slate-900/80 text-slate-200', label: 'text-slate-400' },
}
const style = computed(() => STYLES[energy.level ?? 'normal'])

const title = computed(() => {
    if (energy.power === null) return energy.meter?.last_error || 'Er komen nu geen metingen binnen van de energiemeter.'
    const limits = []
    if (energy.warnLimit !== null) limits.push(`Waarschuwing boven ${formatPower(energy.warnLimit)}`)
    if (energy.alarmLimit !== null) limits.push(`Alarm boven ${formatPower(energy.alarmLimit)}`)
    return limits.join(' · ') || 'Stroomverbruik van dit moment'
})

onMounted(() => energy.start())
onBeforeUnmount(() => energy.stop())
</script>
