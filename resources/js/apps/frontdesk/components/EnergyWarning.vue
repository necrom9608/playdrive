<template>
    <div v-if="energy.level === 'alarm'" role="alert" class="flex items-center gap-4 border-b border-rose-400 bg-rose-600 px-4 py-4 text-white">
        <ExclamationTriangleIcon class="h-10 w-10 shrink-0 animate-pulse" />
        <div class="flex-1">
            <p class="text-xl font-bold">Alarm: {{ formatPower(energy.power) }}. De stroom kan uitvallen!</p>
            <p class="text-base">Zet meteen toestellen uit tot het verbruik onder {{ formatPower(energy.alarmLimit) }} zakt.</p>
            <p v-if="energy.sounding && soundBlocked" class="mt-1 text-sm">Tik op het scherm om het alarmgeluid aan te zetten.</p>
        </div>
        <button v-if="energy.sounding" type="button" class="rounded-xl border border-white/60 px-4 py-2 text-sm font-semibold transition hover:bg-white/15" @click="energy.alarmMuted = true">Geluid uit</button>
    </div>
    <div v-else-if="energy.showWarning" role="alert" class="flex items-center gap-4 border-b border-amber-300 bg-amber-400 px-4 py-3 text-slate-950">
        <ExclamationTriangleIcon class="h-7 w-7 shrink-0" />
        <p class="flex-1 text-base">
            <strong>Hoog stroomverbruik: {{ formatPower(energy.power) }}.</strong>
            De grens is {{ formatPower(energy.warnLimit) }}. Kijk na of er iets onnodig aanstaat.
        </p>
        <button type="button" class="rounded-xl border border-slate-950/50 px-4 py-2 text-sm font-semibold transition hover:bg-slate-950/10" @click="energy.warningDismissed = true">Begrepen</button>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { alarmBlocked, startAlarm, stopAlarm, unlockAlarm, watchAlarmState } from '../../../shared/utils/alarmSound'
import { formatPower, useEnergyStore } from '../stores/energyStore'

const energy = useEnergyStore()
const soundBlocked = ref(true)

watch(() => energy.sounding, (sounding) => {
    if (sounding) startAlarm()
    else stopAlarm()
}, { immediate: true })

onMounted(() => {
    // Elke tik houdt het geluid klaar voor een later alarm.
    window.addEventListener('pointerdown', unlockAlarm)
    window.addEventListener('keydown', unlockAlarm)
    watchAlarmState(() => { soundBlocked.value = alarmBlocked() })
    soundBlocked.value = alarmBlocked()
    unlockAlarm()
})
onBeforeUnmount(() => {
    window.removeEventListener('pointerdown', unlockAlarm)
    window.removeEventListener('keydown', unlockAlarm)
    watchAlarmState(null)
    stopAlarm()
})
</script>
