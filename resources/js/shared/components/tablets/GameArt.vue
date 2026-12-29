<template>
    <span class="relative flex items-center justify-center overflow-hidden bg-slate-800">
        <img v-if="game?.background_url" :src="game.background_url" alt="" class="absolute inset-0 h-full w-full object-cover opacity-60">
        <img v-if="game?.logo_url" :src="game.logo_url" :alt="game.name" class="relative max-h-[82%] max-w-[86%] object-contain">
        <!-- Zonder logo: de naam in grote letters, op de breedte van het vak -->
        <svg v-else class="relative h-full w-full" viewBox="0 0 100 50" role="img" :aria-label="name">
            <text x="50" y="26" text-anchor="middle" dominant-baseline="middle" fill="#f8fafc" font-weight="700" :font-size="size" style="paint-order: stroke; stroke: rgb(2 6 23 / 0.55); stroke-width: 2px">{{ name }}</text>
        </svg>
    </span>
</template>

<script setup>
// Beeld van een tabletgame: achtergrond met het logo erop (backoffice → Tablets bedienen → Games beheren).
import { computed } from 'vue'

const props = defineProps({
    game: { type: Object, default: null },   // { name, logo_url, background_url }
})

const name = computed(() => props.game?.name || 'Andere pagina')
const size = computed(() => Math.min(20, 142 / Math.max(5, name.value.length)))
</script>
