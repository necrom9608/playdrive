<template>
    <div class="px-4 pt-3 pb-6 space-y-4">
        <button class="flex items-center gap-2 text-sm text-slate-400" @click="router.push('/profiel')">
            <ArrowLeftIcon class="w-4 h-4" />
            Profiel
        </button>
        <h1 class="text-lg font-semibold text-white">Spellen</h1>

        <div v-if="loading" class="glass-card rounded-3xl p-8 flex justify-center">
            <span class="flex items-center gap-2"><span class="loader-dot" /><span class="loader-dot" /><span class="loader-dot" /></span>
        </div>

        <template v-else>
            <p v-if="error" class="rounded-2xl bg-rose-500/10 border border-rose-500/30 px-4 py-3 text-sm text-rose-300">{{ error }}</p>

            <div v-if="games.length === 0" class="glass-card rounded-3xl p-5">
                <p class="text-sm text-slate-300 leading-relaxed">
                    Nog geen spellen. Wissel hieronder een voucher in, of kies in het spel <b class="text-white">Log in met PlayDrive</b> en scan de code.
                </p>
            </div>

            <div v-for="game in games" :key="game.slug" class="glass-card rounded-3xl p-5 space-y-3">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-2xl bg-[#07070f] border border-cyan-300/70 flex items-center justify-center shrink-0">
                        <span class="text-[10px] font-bold tracking-wide text-cyan-300">{{ game.name }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-base font-semibold text-white">{{ game.name }}</p>
                        <span
                            class="inline-flex mt-0.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                            :class="game.owned ? 'bg-emerald-500/12 border-emerald-500/30 text-emerald-300' : 'bg-amber-500/12 border-amber-500/35 text-amber-300'"
                        >
                            {{ game.owned ? 'In je bezit' : 'Demo' }}
                        </span>
                    </div>
                </div>

                <div class="border-t border-slate-800/60 pt-3">
                    <p class="text-xs uppercase tracking-[0.12em] text-slate-400 mb-2">
                        Gekoppelde pc's · {{ game.installs.length }} van {{ game.installs_max }}
                    </p>
                    <p v-if="game.installs.length === 0" class="text-sm text-slate-400">Nog geen pc gekoppeld.</p>
                    <div v-for="pc in game.installs" :key="pc.id" class="flex items-center justify-between gap-3 py-1.5">
                        <div class="min-w-0">
                            <p class="text-sm text-white truncate">{{ pc.name }}</p>
                            <p class="text-xs text-slate-400">{{ seen(pc) }}</p>
                        </div>
                        <button
                            class="shrink-0 px-3 py-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 text-rose-300 text-xs font-medium"
                            :disabled="busy"
                            @click="unlink(pc)"
                        >
                            Ontkoppelen
                        </button>
                    </div>
                </div>
            </div>

            <form class="glass-card rounded-3xl p-5 space-y-2.5" @submit.prevent="redeem">
                <label for="voucher" class="block text-sm font-semibold text-white">Voucher inwisselen</label>
                <div class="flex gap-2.5">
                    <input id="voucher" v-model="voucher" class="member-input flex-1 min-w-0 uppercase" placeholder="PD-XXXX-XXXX" autocomplete="off" />
                    <button type="submit" class="shrink-0 px-4 rounded-2xl bg-blue-500/20 border border-blue-500/45 text-blue-200 text-sm font-semibold" :disabled="busy || !voucher">
                        Inwisselen
                    </button>
                </div>
                <p v-if="voucherMsg" class="text-xs" :class="voucherOk ? 'text-emerald-300' : 'text-rose-300'">{{ voucherMsg }}</p>
            </form>

            <button class="member-btn-ghost w-full text-sm" @click="router.push('/koppel')">Pc koppelen met een code</button>
        </template>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowLeftIcon } from '@heroicons/vue/24/outline'
import { gamesApi } from '../../services/api'

const router = useRouter()

const games = ref([])
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const voucher = ref('')
const voucherMsg = ref('')
const voucherOk = ref(false)

async function load() {
    error.value = ''
    try {
        const { data } = await gamesApi.list()
        games.value = data
    } catch (e) {
        error.value = e?.message ?? 'Laden mislukt.'
    } finally {
        loading.value = false
    }
}

async function unlink(pc) {
    if (!confirm(`"${pc.name}" ontkoppelen? Die pc gaat terug naar de demo tot iemand opnieuw inlogt.`)) return
    busy.value = true
    try {
        await gamesApi.unlink(pc.id)
        await load()
    } catch (e) {
        error.value = e?.message ?? 'Ontkoppelen mislukt.'
    } finally {
        busy.value = false
    }
}

async function redeem() {
    busy.value = true
    voucherMsg.value = ''
    try {
        const res = await gamesApi.redeemVoucher(voucher.value)
        voucherOk.value = true
        voucherMsg.value = res.message
        voucher.value = ''
        await load()
    } catch (e) {
        voucherOk.value = false
        voucherMsg.value = e?.message ?? 'Inwisselen mislukt.'
    } finally {
        busy.value = false
    }
}

function seen(pc) {
    const d = pc.last_seen_at ?? pc.linked_at
    return d ? 'Laatst gebruikt ' + new Date(d).toLocaleDateString('nl-BE', { day: 'numeric', month: 'short' }) : ''
}

onMounted(load)
</script>
