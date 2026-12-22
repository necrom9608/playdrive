<template>
    <div v-if="energy.showWarning" role="alert" class="flex items-center gap-4 border-b border-rose-400 bg-rose-600 px-4 py-3 text-white">
        <ExclamationTriangleIcon class="h-7 w-7 shrink-0" />
        <p class="flex-1 text-base">
            <strong>Hoog stroomverbruik: {{ formatPower(energy.power) }}.</strong>
            De grens is {{ formatPower(energy.limit) }}. Kijk na of er iets onnodig aanstaat.
        </p>
        <button type="button" class="rounded-xl border border-white/60 px-4 py-2 text-sm font-semibold transition hover:bg-white/15" @click="energy.dismissed = true">Begrepen</button>
    </div>
</template>

<script setup>
import { ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { formatPower, useEnergyStore } from '../stores/energyStore'

const energy = useEnergyStore()
</script>
