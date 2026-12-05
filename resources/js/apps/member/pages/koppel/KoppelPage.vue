<template>
    <div class="px-4 pt-3 pb-6 space-y-4">
        <h1 class="text-lg font-semibold text-white">Pc koppelen</h1>

        <!-- Geen code: zelf intikken -->
        <form v-if="!code" class="glass-card rounded-3xl p-5 space-y-4" @submit.prevent="openTyped">
            <p class="text-sm text-slate-300 leading-relaxed">
                Typ de code die het spel op het grote scherm toont.
            </p>
            <input
                v-model="typed"
                class="member-input text-center text-2xl font-semibold tracking-[0.3em] uppercase"
                placeholder="K7P-4QX"
                autocomplete="off"
                autocapitalize="characters"
                maxlength="8"
                aria-label="Code van het scherm"
            />
            <button type="submit" class="member-btn-primary w-full" :disabled="typedClean.length !== 6">Verder</button>
        </form>

        <!-- Laden -->
        <div v-else-if="state === 'loading'" class="glass-card rounded-3xl p-8 flex justify-center">
            <span class="flex items-center gap-2"><span class="loader-dot" /><span class="loader-dot" /><span class="loader-dot" /></span>
        </div>

        <!-- Code onbekend of verlopen -->
        <div v-else-if="state === 'missing'" class="glass-card rounded-3xl p-5 space-y-4">
            <p class="text-sm text-slate-200">{{ error }}</p>
            <button class="member-btn-ghost w-full text-sm" @click="router.replace('/koppel')">Code intikken</button>
        </div>

        <!-- Gekoppeld -->
        <div v-else-if="state === 'done'" class="glass-card rounded-3xl p-6 text-center space-y-3">
            <div class="mx-auto w-14 h-14 rounded-full bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center">
                <CheckIcon class="w-7 h-7 text-emerald-300" />
            </div>
            <p class="text-base font-semibold text-white">Gekoppeld!</p>
            <p class="text-sm text-slate-300 leading-relaxed">
                Kijk naar het grote scherm: {{ info.game.name }} is ingelogd met jouw account<span v-if="!doneOwned">, nog in demo</span>.
            </p>
            <button class="member-btn-ghost w-full text-sm" @click="router.replace('/profiel/spellen')">Mijn spellen</button>
        </div>

        <!-- Geannuleerd -->
        <div v-else-if="state === 'cancelled'" class="glass-card rounded-3xl p-5 space-y-4">
            <p class="text-sm text-slate-200">Niet gekoppeld. Het scherm toont het binnen enkele seconden.</p>
            <button class="member-btn-ghost w-full text-sm" @click="router.replace('/mijn')">Naar Mijn PlayDrive</button>
        </div>

        <!-- Bevestigen -->
        <template v-else-if="info">
            <div class="glass-card rounded-3xl p-5 space-y-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-14 h-14 rounded-2xl bg-[#07070f] border border-cyan-300/70 flex items-center justify-center shrink-0">
                        <span class="text-[11px] font-bold tracking-wide text-cyan-300">{{ info.game.name }}</span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-white truncate">{{ info.game.name }} · {{ info.device_name }}</p>
                        <p v-if="info.owned" class="text-xs text-slate-400">wil inloggen met jouw account</p>
                        <span v-else class="inline-flex mt-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500/12 border border-amber-500/35 text-amber-300">
                            Nog niet in je bezit
                        </span>
                    </div>
                </div>
                <div class="border-t border-slate-800/60 pt-4">
                    <p class="text-xs text-slate-400">Staat deze code op het grote scherm?</p>
                    <p class="mt-1 text-3xl font-bold tracking-[0.25em] text-white">{{ info.display }}</p>
                </div>
                <p v-if="!info.owned" class="text-sm text-slate-300 leading-relaxed">
                    Koppel je toch, dan blijft de pc in demo. Met een voucher ontgrendel je de volledige versie meteen.
                </p>
            </div>

            <div v-if="info.owned" class="glass-card rounded-3xl px-5 py-4 space-y-3">
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-300">Account</span>
                    <span class="font-semibold text-white">{{ accountName }}</span>
                </div>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-300">{{ info.game.name }}</span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-500/12 border border-emerald-500/30 text-emerald-300">
                        <CheckIcon class="w-3 h-3" /> In je bezit
                    </span>
                </div>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-slate-300">Gekoppelde pc's</span>
                    <span class="text-white">{{ info.already ? info.installs : info.installs + 1 }} van {{ info.installs_max }}</span>
                </div>
            </div>

            <!-- Voucher inwisselen als je het spel nog niet hebt -->
            <form v-else class="glass-card rounded-3xl p-5 space-y-2.5" @submit.prevent="redeem">
                <label for="voucher" class="block text-sm font-semibold text-white">Voucher inwisselen</label>
                <div class="flex gap-2.5">
                    <input id="voucher" v-model="voucher" class="member-input flex-1 min-w-0 uppercase" placeholder="PD-XXXX-XXXX" autocomplete="off" />
                    <button type="submit" class="shrink-0 px-4 rounded-2xl bg-blue-500/20 border border-blue-500/45 text-blue-200 text-sm font-semibold" :disabled="busy || !voucher">
                        Inwisselen
                    </button>
                </div>
                <p v-if="voucherMsg" class="text-xs" :class="voucherOk ? 'text-emerald-300' : 'text-rose-300'">{{ voucherMsg }}</p>
            </form>

            <!-- Te veel pc's: eerst één ontkoppelen -->
            <div v-if="full.length" class="glass-card rounded-3xl p-5 space-y-3">
                <p class="text-sm text-amber-200">{{ error }}</p>
                <div v-for="pc in full" :key="pc.id" class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm text-white truncate">{{ pc.name }}</p>
                        <p class="text-xs text-slate-400">{{ seen(pc) }}</p>
                    </div>
                    <button class="shrink-0 px-3 py-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 text-rose-300 text-xs font-medium" :disabled="busy" @click="unlinkAndRetry(pc)">
                        Ontkoppelen
                    </button>
                </div>
            </div>

            <p v-else-if="error" class="rounded-2xl bg-rose-500/10 border border-rose-500/30 px-4 py-3 text-sm text-rose-300">{{ error }}</p>

            <button class="member-btn-primary w-full" :disabled="busy || full.length > 0" @click="confirm">
                {{ info.owned ? 'Koppelen' : 'Koppelen in demo' }}
            </button>
            <button class="member-btn-ghost w-full text-sm" :disabled="busy" @click="cancel">Annuleren</button>
            <p class="text-xs text-center text-slate-500">Ontkoppelen kan altijd via Profiel › Spellen</p>
        </template>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CheckIcon } from '@heroicons/vue/24/outline'
import { gamesApi } from '../../services/api'
import { useAuthStore } from '../../stores/useAuthStore'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const code = computed(() => String(route.params.code ?? '').toUpperCase())
const typed = ref('')
const typedClean = computed(() => typed.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))

const state = ref('loading')
const info = ref(null)
const error = ref('')
const busy = ref(false)
const full = ref([])
const doneOwned = ref(false)
const voucher = ref('')
const voucherMsg = ref('')
const voucherOk = ref(false)

const accountName = computed(() => `${auth.account?.first_name ?? ''} ${auth.account?.last_name ?? ''}`.trim())

function openTyped() {
    if (typedClean.value.length === 6) router.replace(`/koppel/${typedClean.value}`)
}

async function load() {
    if (!code.value) return
    state.value = 'loading'
    error.value = ''
    full.value = []
    try {
        const { data } = await gamesApi.link(code.value)
        info.value = data
        state.value = 'ready'
    } catch (e) {
        error.value = e?.message ?? 'Code niet gevonden of verlopen.'
        state.value = 'missing'
    }
}

async function confirm() {
    busy.value = true
    error.value = ''
    try {
        const { data } = await gamesApi.confirm(code.value)
        doneOwned.value = !!data?.owned
        state.value = 'done'
    } catch (e) {
        if (e?.status === 409 && e?.data?.installs) {
            full.value = e.data.installs
            error.value = e.message
        } else if (e?.status === 404) {
            error.value = e.message
            state.value = 'missing'
        } else {
            error.value = e?.message ?? 'Koppelen mislukt.'
        }
    } finally {
        busy.value = false
    }
}

async function unlinkAndRetry(pc) {
    busy.value = true
    try {
        await gamesApi.unlink(pc.id)
        full.value = []
        error.value = ''
    } catch (e) {
        error.value = e?.message ?? 'Ontkoppelen mislukt.'
    } finally {
        busy.value = false
    }
    if (!full.value.length) await confirm()
}

async function cancel() {
    busy.value = true
    try {
        await gamesApi.cancel(code.value)
    } catch {
        // code was al verlopen: niets te annuleren
    } finally {
        busy.value = false
        state.value = 'cancelled'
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
        const { data } = await gamesApi.link(code.value)
        info.value = data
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

watch(code, load, { immediate: true })
</script>
