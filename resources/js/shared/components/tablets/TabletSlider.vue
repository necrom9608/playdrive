<template>
    <div>
        <div class="flex items-baseline justify-between gap-3">
            <label :for="id" class="text-sm font-semibold text-slate-300">{{ label }}</label>
            <strong class="text-lg text-white">{{ text }}</strong>
        </div>
        <input
            :id="id"
            type="range"
            :min="min"
            max="100"
            step="5"
            :value="shown"
            :disabled="disabled"
            class="range block h-9 w-full disabled:opacity-40"
            @input="draft = Number($event.target.value)"
            @change="send(Number($event.target.value))"
        >
        <div v-if="presets.length" class="mt-1 grid grid-cols-3 gap-2">
            <button
                v-for="p in presets"
                :key="p.value"
                type="button"
                :disabled="disabled"
                class="preset min-h-11 rounded-2xl border border-slate-700 bg-slate-950 px-3 text-sm font-semibold text-slate-200 transition disabled:opacity-40"
                :class="{ on: same && shown === p.value }"
                @click="send(p.value)"
            >{{ p.label }}</button>
        </div>
    </div>
</template>

<script setup>
// Schuifregelaar voor helderheid of volume van een of meer tablets. Stuurt pas als je loslaat.
import { computed, ref, useId, watch } from 'vue'

const props = defineProps({
    label: { type: String, required: true },
    /** De huidige stand van elke tablet waar dit voor geldt, in procent (null = onbekend). */
    values: { type: Array, default: () => [] },
    min: { type: Number, default: 0 },
    presets: { type: Array, default: () => [] },
    disabled: { type: Boolean, default: false },
})
const emit = defineEmits(['set'])

const id = useId()
const draft = ref(null)
const known = computed(() => props.values.filter((v) => v !== null && v !== undefined))
const same = computed(() => draft.value !== null || new Set(known.value).size === 1)
const shown = computed(() => draft.value
    ?? (known.value.length ? Math.round(known.value.reduce((a, b) => a + b, 0) / known.value.length / 5) * 5 : 60))
const text = computed(() => {
    if (draft.value !== null) return `${draft.value}%`
    if (!known.value.length) return 'Nog niet gekend'
    return same.value ? `${known.value[0]}%` : 'Verschilt'
})

// Andere tablets gekozen, of het antwoord van PlayDrive is er: terug naar de echte stand.
watch(() => props.values.join(), () => { draft.value = null })

function send(value) {
    draft.value = value
    emit('set', value, () => { draft.value = null })
}
</script>

<style scoped>
/* De staff-app zet --tablet-accent op haar eigen kleur. */
.range {
    accent-color: var(--tablet-accent, #3b82f6);
    color-scheme: dark;
}
.preset:hover {
    background: rgb(30 41 59);
}
.preset.on {
    border-color: var(--tablet-accent, #3b82f6);
    color: white;
}
</style>
