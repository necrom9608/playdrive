<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-3xl font-bold text-white">Spellen</h1>
            <p class="mt-2 text-slate-400">
                Wie welk spel bezit en vouchers. Spelers loggen in het spel in met hun PlayDrive-account (code op het scherm, bevestigen in de member app).
            </p>
        </div>

        <div v-if="error" class="rounded-2xl border border-red-800 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ error }}</div>

        <!-- Spel kiezen -->
        <div class="flex flex-wrap gap-3">
            <button
                v-for="g in games"
                :key="g.slug"
                type="button"
                class="rounded-2xl border px-5 py-3 text-left transition"
                :class="g.slug === game ? 'border-cyan-500 bg-cyan-500/10' : 'border-slate-800 bg-slate-900 hover:bg-slate-800'"
                @click="selectGame(g.slug)"
            >
                <div class="font-semibold text-white">{{ g.name }}</div>
                <div class="mt-1 text-xs text-slate-400">
                    {{ g.owners }} eigenaars · {{ g.installs }} pc's · {{ g.vouchers_open }} open vouchers · max {{ g.max_installs }} pc's per account
                </div>
            </button>
        </div>

        <template v-if="game">
            <!-- Eigenaars -->
            <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 space-y-4">
                <h2 class="text-lg font-semibold text-white">Eigenaars</h2>

                <form class="flex flex-wrap gap-3" @submit.prevent="grant">
                    <label class="sr-only" for="grant-email">E-mailadres</label>
                    <input id="grant-email" v-model="grantEmail" type="email" required placeholder="E-mailadres van het PlayDrive-account"
                        class="min-w-[260px] flex-1 rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white" />
                    <label class="sr-only" for="grant-note">Notitie</label>
                    <input id="grant-note" v-model="grantNote" placeholder="Notitie (bv. tester, Game-INN)"
                        class="min-w-[200px] flex-1 rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white" />
                    <button type="submit" :disabled="busy" class="rounded-xl bg-cyan-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-cyan-500 disabled:opacity-60">
                        Spel geven
                    </button>
                </form>
                <p v-if="grantMsg" class="text-sm" :class="grantOk ? 'text-emerald-300' : 'text-rose-300'">{{ grantMsg }}</p>

                <input v-model="ownerQuery" placeholder="Zoeken op naam of e-mail" aria-label="Eigenaars zoeken"
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2.5 text-sm text-white" @input="searchOwners" />

                <div v-if="owners.length === 0" class="text-sm text-slate-400">Nog niemand.</div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-950 text-slate-300">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Naam</th>
                                <th class="px-4 py-3 text-left font-semibold">E-mail</th>
                                <th class="px-4 py-3 text-left font-semibold">Via</th>
                                <th class="px-4 py-3 text-left font-semibold">Sinds</th>
                                <th class="px-4 py-3 text-left font-semibold">Pc's</th>
                                <th class="px-4 py-3 text-right font-semibold">Acties</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in owners" :key="o.account_id" class="border-t border-slate-800">
                                <td class="px-4 py-3 font-medium text-white">{{ o.name }}</td>
                                <td class="px-4 py-3 text-slate-400">{{ o.email }}</td>
                                <td class="px-4 py-3 text-slate-400">{{ sourceLabel(o) }}</td>
                                <td class="px-4 py-3 text-slate-400">{{ date(o.since) }}</td>
                                <td class="px-4 py-3 text-slate-400">{{ o.installs }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button type="button" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-200 transition hover:bg-rose-500/20"
                                        @click="revoke(o)">Afnemen</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Vouchers -->
            <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-semibold text-white">Vouchers</h2>
                    <button type="button" class="rounded-xl border border-slate-700 px-3 py-2 text-xs font-medium text-slate-300 transition hover:bg-slate-800"
                        :disabled="openVouchers.length === 0" @click="copyOpen">
                        {{ copied ? 'Gekopieerd' : `Open codes kopiëren (${openVouchers.length})` }}
                    </button>
                </div>

                <form class="flex flex-wrap gap-3" @submit.prevent="makeVouchers">
                    <label class="sr-only" for="v-count">Aantal</label>
                    <input id="v-count" v-model.number="voucherCount" type="number" min="1" max="200" required
                        class="w-28 rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white" />
                    <label class="sr-only" for="v-note">Notitie</label>
                    <input id="v-note" v-model="voucherNote" placeholder="Notitie (bv. goodiebags december)"
                        class="min-w-[220px] flex-1 rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm text-white" />
                    <button type="submit" :disabled="busy" class="rounded-xl bg-cyan-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-cyan-500 disabled:opacity-60">
                        Vouchers maken
                    </button>
                </form>

                <div v-if="vouchers.length === 0" class="text-sm text-slate-400">Nog geen vouchers.</div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-950 text-slate-300">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Code</th>
                                <th class="px-4 py-3 text-left font-semibold">Notitie</th>
                                <th class="px-4 py-3 text-left font-semibold">Status</th>
                                <th class="px-4 py-3 text-left font-semibold">Aangemaakt</th>
                                <th class="px-4 py-3 text-right font-semibold">Acties</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="v in vouchers" :key="v.id" class="border-t border-slate-800">
                                <td class="px-4 py-3 font-mono font-semibold text-white">{{ v.code }}</td>
                                <td class="px-4 py-3 text-slate-400">{{ v.note || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusClass(v.status)">
                                        {{ statusLabel(v) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-400">{{ date(v.created_at) }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button v-if="v.status === 'open'" type="button"
                                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-200 transition hover:bg-rose-500/20"
                                        @click="revokeV(v)">Intrekken</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import {
    createVouchers, fetchOwners, fetchPlayerGames, fetchVouchers, grantGame, revokeGame, revokeVoucher,
} from '../services/playerGamesApi'

const games = ref([])
const game = ref('')
const owners = ref([])
const vouchers = ref([])
const error = ref('')
const busy = ref(false)

const grantEmail = ref('')
const grantNote = ref('')
const grantMsg = ref('')
const grantOk = ref(false)
const ownerQuery = ref('')

const voucherCount = ref(10)
const voucherNote = ref('')
const copied = ref(false)

const openVouchers = computed(() => vouchers.value.filter(v => v.status === 'open'))

async function loadGames() {
    try {
        const { data } = await fetchPlayerGames()
        games.value = data
        if (!game.value && data.length) await selectGame(data[0].slug)
    } catch (e) {
        error.value = e?.message || 'Kon spellen niet laden.'
    }
}

async function selectGame(slug) {
    game.value = slug
    await Promise.all([loadOwners(), loadVouchers()])
}

async function loadOwners() {
    const { data } = await fetchOwners(game.value, ownerQuery.value)
    owners.value = data
}

async function loadVouchers() {
    const { data } = await fetchVouchers(game.value)
    vouchers.value = data
}

let searchTimer = null
function searchOwners() {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(loadOwners, 250)
}

async function grant() {
    busy.value = true
    grantMsg.value = ''
    try {
        const res = await grantGame(game.value, grantEmail.value, grantNote.value || null)
        grantOk.value = true
        grantMsg.value = res.message
        grantEmail.value = ''
        grantNote.value = ''
        await Promise.all([loadOwners(), loadGames()])
    } catch (e) {
        grantOk.value = false
        grantMsg.value = e?.data?.message || e?.message || 'Mislukt.'
    } finally {
        busy.value = false
    }
}

async function revoke(o) {
    if (!confirm(`${o.name} verliest het spel. Zijn pc's gaan terug naar de demo. Doorgaan?`)) return
    await revokeGame(game.value, o.account_id)
    await Promise.all([loadOwners(), loadGames()])
}

async function makeVouchers() {
    busy.value = true
    try {
        await createVouchers(game.value, voucherCount.value, voucherNote.value || null)
        voucherNote.value = ''
        await Promise.all([loadVouchers(), loadGames()])
    } catch (e) {
        error.value = e?.data?.message || e?.message || 'Vouchers maken mislukt.'
    } finally {
        busy.value = false
    }
}

async function revokeV(v) {
    if (!confirm(`Voucher ${v.code} intrekken?`)) return
    await revokeVoucher(v.id)
    await Promise.all([loadVouchers(), loadGames()])
}

async function copyOpen() {
    await navigator.clipboard.writeText(openVouchers.value.map(v => v.code).join('\n'))
    copied.value = true
    setTimeout(() => { copied.value = false }, 2000)
}

function date(iso) {
    return iso ? new Date(iso).toLocaleDateString('nl-BE', { day: 'numeric', month: 'short', year: 'numeric' }) : '—'
}

function sourceLabel(o) {
    if (o.source === 'voucher') return `Voucher ${o.source_ref ?? ''}`.trim()
    if (o.source === 'purchase') return 'Aankoop'
    return o.note ? `Manueel · ${o.note}` : 'Manueel'
}

function statusLabel(v) {
    if (v.status === 'redeemed') return `Ingewisseld${v.redeemed_by ? ' door ' + v.redeemed_by : ''}`
    if (v.status === 'revoked') return 'Ingetrokken'
    return 'Open'
}

function statusClass(status) {
    if (status === 'redeemed') return 'bg-emerald-500/15 text-emerald-300'
    if (status === 'revoked') return 'bg-slate-700 text-slate-300'
    return 'bg-cyan-500/15 text-cyan-300'
}

onMounted(loadGames)
</script>
