<template>
    <div
        v-if="energy.visible"
        class="flex shrink-0 items-center gap-3 rounded-2xl border px-4 py-1.5 transition"
        :class="energy.over ? 'border-rose-400 bg-rose-600 text-white' : 'border-slate-700 bg-slate-900/80 text-slate-200'"
        :title="title"
    >
        <ExclamationTriangleIcon v-if="energy.over" class="h-6 w-6 shrink-0" />
        <BoltIcon v-else class="h-6 w-6 shrink-0" :class="energy.power === null ? 'text-slate-500' : 'text-amber-300'" />
        <div class="leading-tight">
            <div class="text-[11px] font-medium" :class="energy.over ? 'text-rose-100' : 'text-slate-400'">
                {{ energy.over ? 'Hoog verbruik' : 'Stroom nu' }}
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

const title = computed(() => {
    if (energy.power === null) return energy.meter?.last_error || 'Er komen nu geen metingen binnen van de energiemeter.'
    return energy.limit === null ? 'Stroomverbruik van dit moment' : `Waarschuwing boven ${formatPower(energy.limit)}`
})

onMounted(() => energy.start())
onBeforeUnmount(() => energy.stop())
</script>
