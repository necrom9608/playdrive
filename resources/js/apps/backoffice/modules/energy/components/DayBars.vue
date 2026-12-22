<template>
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-semibold text-white">{{ title }}</h2>
            <p v-if="hasValues" class="text-sm text-slate-400">
                Totaal <span class="font-semibold text-white">{{ formatAmount(total, unit) }}</span>
            </p>
        </div>
        <p v-if="!hasValues" class="py-10 text-center text-sm text-slate-500">{{ emptyText }}</p>
        <div v-else class="flex gap-2">
            <div class="relative h-44 w-12 shrink-0 text-right text-[11px] text-slate-500">
                <span v-for="tick in ticks" :key="tick" class="absolute right-0 translate-y-1/2" :style="{ bottom: `${(tick / top) * 100}%` }">
                    {{ tick.toLocaleString('nl-BE') }}
                </span>
            </div>
            <div class="min-w-0 flex-1">
                <div class="relative h-44">
                    <div v-for="tick in ticks" :key="tick" class="absolute inset-x-0 border-t" :class="tick === 0 ? 'border-slate-600' : 'border-slate-800'" :style="{ bottom: `${(tick / top) * 100}%` }" />
                    <div class="absolute inset-0 flex">
                        <button
                            v-for="day in slots"
                            :key="day.date"
                            type="button"
                            class="group relative flex h-full min-w-0 flex-1 items-end justify-center px-px outline-none"
                            :aria-label="`${formatDate(day.date)}: ${day.value === null ? 'geen metingen' : formatAmount(day.value, unit)}`"
                            :disabled="day.value === null"
                            @click="$emit('select', day.date)"
                        >
                            <span
                                v-if="day.value !== null"
                                class="block w-full max-w-6 rounded-t transition group-hover:brightness-125 group-focus-visible:ring-2 group-focus-visible:ring-white"
                                :style="{ height: `${(day.value / top) * 100}%`, minHeight: day.value > 0 ? '2px' : 0, background: color, opacity: selected && selected !== day.date ? 0.55 : 1 }"
                            />
                            <span class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-left text-xs shadow-xl group-hover:block group-focus-visible:block" :class="day.edge">
                                <span class="block font-semibold text-white">{{ day.value === null ? 'Geen metingen' : formatAmount(day.value, unit) }}</span>
                                <span class="block text-slate-400">{{ formatDate(day.date) }}</span>
                                <span v-if="day.value !== null && day.coverage < 95" class="block text-amber-200">Onvolledig: {{ day.coverage }}% gemeten</span>
                            </span>
                        </button>
                    </div>
                </div>
                <div class="mt-2 flex text-[11px] text-slate-500">
                    <span v-for="(day, i) in slots" :key="day.date" class="min-w-0 flex-1 overflow-visible whitespace-nowrap text-center">
                        {{ i % labelEvery === 0 ? shortDate(day.date) : '' }}
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { addDays, formatAmount, formatDate, niceTicks, shortDate } from '../utils/format'

const props = defineProps({
    title: { type: String, required: true },
    unit: { type: String, required: true },
    color: { type: String, required: true },
    field: { type: String, required: true },      // import_kwh of gas_m3
    days: { type: Array, required: true },
    from: { type: String, required: true },
    to: { type: String, required: true },
    selected: { type: String, default: '' },
    emptyText: { type: String, default: 'Nog geen metingen in deze periode.' },
})
defineEmits(['select'])

/** Elke dag van de periode een plaats, ook zonder metingen: zo zie je waar er iets ontbreekt. */
const slots = computed(() => {
    const byDate = Object.fromEntries(props.days.map(d => [d.date, d]))
    const list = []
    for (let date = props.from; date <= props.to; date = addDays(date, 1)) {
        list.push({ date, value: byDate[date]?.[props.field] ?? null, coverage: byDate[date]?.coverage ?? 0 })
    }
    return list.map((day, i) => ({ ...day, edge: i < 3 ? 'left-0' : (i >= list.length - 3 ? 'right-0' : '') }))
})
const values = computed(() => slots.value.map(d => d.value).filter(v => v !== null))
const hasValues = computed(() => values.value.length > 0)
const total = computed(() => values.value.reduce((sum, v) => sum + v, 0))
const ticks = computed(() => niceTicks(0, Math.max(1, ...values.value)))
const top = computed(() => ticks.value[ticks.value.length - 1])
const labelEvery = computed(() => Math.max(1, Math.ceil(slots.value.length / 8)))
</script>
