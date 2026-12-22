<template>
    <input
        ref="inputEl"
        type="text"
        autocomplete="off"
        v-bind="$attrs"
        :value="modelValue"
        :aria-expanded="places.length > 1 ? open : undefined"
        :aria-controls="open ? listId : undefined"
        @input="onInput"
        @click="show"
        @blur="open = false"
        @keydown="onKeydown"
    >

    <Teleport to="body">
        <div
            v-if="open"
            :id="listId"
            ref="listEl"
            class="postcode-list"
            :class="{ 'postcode-list--light': theme === 'light' }"
            :style="position"
            role="listbox"
            aria-label="Kies de gemeente"
            @mousedown.prevent
        >
            <button
                v-for="(place, index) in places"
                :key="place"
                type="button"
                tabindex="-1"
                role="option"
                class="postcode-option"
                :class="{ 'is-active': index === activeIndex }"
                :aria-selected="samePlace(place, city)"
                @click="choose(place)"
            >
                <span>{{ place }}</span>
                <span v-if="samePlace(place, city)" aria-hidden="true">✓</span>
            </button>
        </div>
    </Teleport>
</template>

<script setup>
/**
 * Postcodeveld dat de gemeente invult: <PostalCodeInput v-model="form.postal_code" v-model:city="form.city" />
 * Reageert enkel op intikken, zodat een bestaande fiche openen nooit de gemeente wijzigt.
 * Horen er meerdere gemeenten bij de postcode, dan staat de hoofdgemeente ingevuld en opent een keuzelijst.
 */
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import { completePostcode, isBelgium, placesForPostcode, samePlace } from '../utils/postcode'

defineOptions({ inheritAttrs: false })

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    city: { type: String, default: '' },
    country: { type: String, default: '' },
    theme: { type: String, default: 'dark' },
})

const emit = defineEmits(['update:modelValue', 'update:city'])

const listId = useId()
const inputEl = ref(null)
const listEl = ref(null)
const places = ref([])
const open = ref(false)
const activeIndex = ref(-1)
const position = ref({})
let autoFilled = ''

async function onInput(event) {
    const value = event.target.value
    emit('update:modelValue', value)
    open.value = false
    places.value = []

    if (!completePostcode(value) || !isBelgium(props.country)) {
        clearAutoFilled()
        return
    }

    const cityBefore = props.city
    const found = await placesForPostcode(value)

    // Intussen verder getikt, of de gemeente werd al ingevuld (bv. door de browser)
    if (inputEl.value?.value !== value || props.city !== cityBefore) return

    if (!found.length) {
        clearAutoFilled()
        return
    }

    if (!found.some(place => samePlace(place, props.city))) fill(found[0])

    places.value = found
    show()
}

function fill(place) {
    autoFilled = place
    emit('update:city', place)
}

/** Enkel wissen wat we zelf invulden, nooit wat iemand intikte. */
function clearAutoFilled() {
    if (autoFilled && props.city === autoFilled) emit('update:city', '')
    autoFilled = ''
}

async function show() {
    const value = inputEl.value?.value
    if (!isBelgium(props.country)) return

    // Ook bij klik op een al ingevulde postcode: de lijst hoort bij wat er nu staat
    const found = await placesForPostcode(value)
    if (inputEl.value?.value !== value) return
    places.value = found

    if (found.length < 2 || document.activeElement !== inputEl.value) return

    activeIndex.value = -1
    reposition()
    open.value = true
}

function choose(place) {
    fill(place)
    open.value = false
}

function onKeydown(event) {
    if (event.key === 'ArrowDown' && !open.value) {
        show()
        return
    }
    if (!open.value) return

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        const step = event.key === 'ArrowDown' ? 1 : -1
        activeIndex.value = Math.min(Math.max(activeIndex.value + step, 0), places.value.length - 1)
        nextTick(() => listEl.value?.children[activeIndex.value]?.scrollIntoView({ block: 'nearest' }))
    } else if (event.key === 'Enter' && activeIndex.value >= 0) {
        event.preventDefault()
        choose(places.value[activeIndex.value])
    } else if (event.key === 'Escape') {
        event.stopPropagation()
        open.value = false
    }
}

/** Onder het veld, of erboven als daar meer plaats is; los van modals met overflow. */
function reposition() {
    const rect = inputEl.value?.getBoundingClientRect()
    if (!rect) return

    const below = window.innerHeight - rect.bottom - 12
    const above = rect.top - 12
    const upwards = below < 200 && above > below
    const width = Math.max(rect.width, 240)

    position.value = {
        left: `${Math.max(8, Math.min(rect.left, window.innerWidth - width - 8))}px`,
        width: `${width}px`,
        maxHeight: `${Math.min(280, upwards ? above : below)}px`,
        ...(upwards ? { bottom: `${window.innerHeight - rect.top + 4}px` } : { top: `${rect.bottom + 4}px` }),
    }
}

function stopTracking() {
    window.removeEventListener('scroll', reposition, true)
    window.removeEventListener('resize', reposition)
}

watch(open, isOpen => {
    stopTracking()
    if (isOpen) {
        window.addEventListener('scroll', reposition, true)
        window.addEventListener('resize', reposition)
    }
})

onBeforeUnmount(stopTracking)
</script>

<style scoped>
.postcode-list {
    position: fixed;
    z-index: 9999;
    overflow-y: auto;
    box-sizing: border-box;
    padding: 0.25rem;
    border: 1px solid rgb(51 65 85);
    border-radius: 0.75rem;
    background: rgb(15 23 42);
    color: rgb(241 245 249);
    box-shadow: 0 16px 40px rgb(0 0 0 / 0.45);
}
.postcode-option {
    display: flex;
    width: 100%;
    min-height: 44px;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    border: 0;
    border-radius: 0.5rem;
    background: transparent;
    padding: 0.5rem 0.75rem;
    color: inherit;
    font: inherit;
    font-size: 0.875rem;
    text-align: left;
    cursor: pointer;
}
.postcode-option:hover,
.postcode-option.is-active { background: rgb(51 65 85); }
.postcode-list--light {
    border-color: rgb(203 213 225);
    background: white;
    color: rgb(15 23 42);
    box-shadow: 0 16px 40px rgb(15 23 42 / 0.18);
}
.postcode-list--light .postcode-option:hover,
.postcode-list--light .postcode-option.is-active { background: rgb(226 232 240); }
</style>
