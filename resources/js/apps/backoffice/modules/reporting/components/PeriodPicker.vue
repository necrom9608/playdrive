<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex items-center rounded-xl border border-slate-800 bg-slate-950/70 p-[3px]" role="group" aria-label="Jaar">
                <button type="button" class="grid h-9 w-9 place-items-center rounded-lg text-slate-300 hover:bg-slate-800 hover:text-white disabled:cursor-not-allowed disabled:opacity-30" aria-label="Vorig jaar" :disabled="period.year <= FIRST_YEAR" @click="moveYear(-1)"><ChevronLeftIcon class="h-5 w-5" /></button>
                <span class="w-14 text-center text-base font-bold text-white tabular-nums" aria-live="polite">{{ period.year }}</span>
                <button type="button" class="grid h-9 w-9 place-items-center rounded-lg text-slate-300 hover:bg-slate-800 hover:text-white disabled:cursor-not-allowed disabled:opacity-30" aria-label="Volgend jaar" :disabled="period.year >= currentYear()" @click="moveYear(1)"><ChevronRightIcon class="h-5 w-5" /></button>
            </div>

            <button type="button" :class="buttonClass('year')" :aria-pressed="isActive('year')" @click="choose('year')">Heel {{ period.year }}</button>

            <button
                v-for="quarter in 4"
                :key="quarter"
                type="button"
                :class="buttonClass('quarter', quarter)"
                :aria-pressed="isActive('quarter', quarter)"
                :aria-label="`Kwartaal ${quarter} ${period.year}`"
                :disabled="isFuture(period.year, 'quarter', quarter)"
                @click="choose('quarter', quarter)"
            >K{{ quarter }}</button>

            <button type="button" :class="buttonClass('range')" :aria-pressed="isActive('range')" @click="chooseRange">Vrije periode</button>

            <div v-if="period.type === 'range'" class="flex flex-wrap items-center gap-2 text-[13px] text-slate-400">
                <label class="flex items-center gap-2">van <input v-model="period.start_date" type="date" :min="`${FIRST_YEAR}-01-01`" :class="INPUT"></label>
                <label class="flex items-center gap-2">tot en met <input v-model="period.end_date" type="date" :min="`${FIRST_YEAR}-01-01`" :class="INPUT"></label>
            </div>
        </div>

        <div class="grid grid-cols-4 gap-2 sm:grid-cols-6 xl:grid-cols-12">
            <button
                v-for="month in MONTHS"
                :key="month.number"
                type="button"
                :class="buttonClass('month', month.number)"
                :aria-pressed="isActive('month', month.number)"
                :aria-label="`${month.name} ${period.year}`"
                :disabled="isFuture(period.year, 'month', month.number)"
                @click="choose('month', month.number)"
            >{{ month.label }}</button>
        </div>
    </div>
</template>

<script setup>
import { ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/20/solid'
import { FIRST_YEAR, MONTHS, currentYear, isFuture } from '../utils/periods'

const INPUT = 'min-h-10 rounded-lg border border-slate-800 bg-slate-950/70 px-2.5 text-[13px] text-white'

const period = defineModel({ type: Object, required: true })
const props = defineProps({
    /** Getoonde periode (begin en einde), als startpunt voor een vrije periode. */
    shown: { type: Object, default: null },
})

const isActive = (type, number = null) => period.value.type === type && (number === null || period.value.number === number)

function buttonClass(type, number = null) {
    return [
        'min-h-10 rounded-lg border px-3.5 text-[13px] font-medium transition disabled:cursor-not-allowed disabled:opacity-30',
        isActive(type, number)
            ? 'border-cyan-600 bg-cyan-600/20 font-semibold text-white'
            : 'border-slate-800 bg-slate-950/70 text-slate-300 enabled:hover:border-slate-600 enabled:hover:text-white',
    ]
}

function choose(type, number = null) {
    period.value = { ...period.value, type, number }
}

function chooseRange() {
    if (period.value.type === 'range') return
    period.value = {
        ...period.value,
        type: 'range',
        number: null,
        start_date: props.shown?.start || `${period.value.year}-01-01`,
        end_date: props.shown?.end || `${period.value.year}-12-31`,
    }
}

/** Zelfde maand of kwartaal in het andere jaar; bestaat dat nog niet, dan het hele jaar. */
function moveYear(step) {
    const year = period.value.year + step
    const { type, number } = period.value
    const keep = ['month', 'quarter'].includes(type) && !isFuture(year, type, number)
    period.value = { ...period.value, year, type: keep ? type : 'year', number: keep ? number : null }
}
</script>
