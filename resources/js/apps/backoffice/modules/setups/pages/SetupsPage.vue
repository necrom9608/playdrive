<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-white">Speelplekken</h1>
                <p class="mt-2 text-slate-400">
                    Arcadekasten, LAN-PC's en couch-setups met hun QR-code, plus de toestellen (kiosk, Playscope) die eraan hangen.
                </p>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="button" class="inline-flex items-center gap-2 rounded-2xl border border-slate-700 bg-slate-900 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:bg-slate-800" @click="loadAll(); groupsPanel?.load(); powerPanel?.load(); ownGamesPanel?.load()">
                    <ArrowPathIcon class="h-5 w-5" /> Vernieuwen
                </button>
                <button
                    v-if="tab === 'setups'"
                    type="button"
                    :disabled="autoBanners.busy"
                    title="Banners zoeken voor alle speelplekken: marquee voor arcadekasten, banner van de eerste game voor consoles en VR. Zelf gekozen banners blijven staan."
                    class="inline-flex items-center gap-2 rounded-2xl border border-sky-500/40 bg-sky-500/10 px-4 py-3 text-sm font-semibold text-sky-100 transition hover:bg-sky-500/20 disabled:opacity-70"
                    @click="runAutoBanners"
                >
                    <PhotoIcon class="h-5 w-5" :class="{ 'animate-pulse': autoBanners.busy }" />
                    <template v-if="autoBanners.busy">Banners… {{ autoBanners.done }}/{{ autoBanners.total || '?' }}</template>
                    <template v-else>Banners automatisch</template>
                </button>
                <button v-if="tab === 'setups'" type="button" class="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500" @click="openSetupForm(null)">
                    <PlusIcon class="h-5 w-5" /> Speelplek
                </button>
                <button v-else-if="tab === 'groups'" type="button" class="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500" @click="groupsPanel?.openForm(null)">
                    <PlusIcon class="h-5 w-5" /> Groep
                </button>
                <button v-else-if="tab === 'power'" type="button" class="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500" @click="powerPanel?.openHubForm(null)">
                    <PlusIcon class="h-5 w-5" /> Hub
                </button>
                <button v-else-if="tab === 'devices'" type="button" class="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-500" @click="openDeviceForm(null)">
                    <LinkIcon class="h-5 w-5" /> Toestel koppelen
                </button>
                <button v-if="tab === 'devices' && devices.some((d) => d.type === 'tablet')" type="button" class="inline-flex items-center gap-2 rounded-2xl border border-slate-700 px-4 py-3 text-sm font-semibold text-slate-200 transition hover:bg-slate-800" @click="tabletsOpen = true">
                    <DevicePhoneMobileIcon class="h-5 w-5" /> Tablets
                </button>
            </div>
        </div>

        <div class="inline-flex rounded-2xl border border-slate-800 bg-slate-900 p-1">
            <button
                v-for="t in tabs"
                :key="t.key"
                type="button"
                class="rounded-xl px-4 py-2 text-sm font-semibold transition"
                :class="tab === t.key ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-white'"
                @click="tab = t.key"
            >
                {{ t.label }} <span class="ml-1 text-slate-500">{{ t.count }}</span>
            </button>
        </div>

        <div v-if="error" class="rounded-2xl border border-red-500/30 bg-red-500/10 px-5 py-4 text-sm text-red-200">{{ error }}</div>

        <!-- Speelplekken -->
        <template v-if="tab === 'setups'">
            <div v-if="!setups.length && !loading" class="rounded-3xl border border-dashed border-slate-800 px-6 py-12 text-center">
                <QrCodeIcon class="mx-auto h-10 w-10 text-slate-600" />
                <p class="mt-3 text-slate-300">Nog geen speelplekken.</p>
                <p class="mt-1 text-sm text-slate-500">Voeg je arcadekasten, LAN-PC's en couch-setups toe. Elke speelplek krijgt een eigen QR-code.</p>
            </div>

            <section v-for="group in groupedSetups" :key="group.zone" class="space-y-3">
                <form v-if="zoneEdit.zone === group.zone" class="flex flex-wrap items-center gap-2" @submit.prevent="saveZoneName">
                    <input
                        ref="zoneInput"
                        v-model="zoneEdit.value"
                        maxlength="100"
                        list="setup-zone-names"
                        class="w-64 rounded-xl border border-slate-700 bg-slate-950 px-3 py-1.5 text-sm text-white outline-none focus:border-blue-500"
                        placeholder="Naam van de zone"
                        @keydown.esc="zoneEdit.zone = null"
                    >
                    <datalist id="setup-zone-names"><option v-for="z in zones" :key="z" :value="z" /></datalist>
                    <button type="submit" :disabled="zoneEdit.saving" class="rounded-xl bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50">Opslaan</button>
                    <button type="button" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-1.5 text-sm text-slate-300 transition hover:bg-slate-800" @click="zoneEdit.zone = null">Annuleren</button>
                    <span class="text-xs text-slate-500">Bestaande zone kiezen = samenvoegen</span>
                </form>
                <div v-else class="group/zone flex items-center gap-2">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500">{{ group.zone }}</h2>
                    <button
                        v-if="group.zone !== 'Zonder zone'"
                        type="button"
                        class="rounded-lg p-1 text-slate-600 transition hover:bg-slate-800 hover:text-slate-200"
                        title="Zone hernoemen"
                        @click="startZoneEdit(group.zone)"
                    >
                        <PencilSquareIcon class="h-4 w-4" />
                    </button>
                </div>

                <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                    <article
                        v-for="setup in group.items"
                        :key="setup.id"
                        class="flex flex-col rounded-3xl border bg-slate-900/80 p-5 shadow-xl shadow-slate-950/20"
                        :class="setup.status === 'archived' ? 'border-slate-800 opacity-60' : 'border-slate-800'"
                    >
                        <button
                            v-if="setup.banner_url"
                            type="button"
                            class="-mx-5 -mt-5 mb-4 block h-24 overflow-hidden rounded-t-3xl border-b border-slate-800 bg-slate-950"
                            title="Banner wijzigen"
                            @click="openBanner(setup)"
                        >
                            <img :src="setup.banner_url" alt="" loading="lazy" class="h-full w-full" :class="Number(setup.banner_ratio) > 2.6 ? 'object-contain bg-black' : 'object-cover'" />
                        </button>
                        <div class="flex items-start gap-4">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-slate-700 bg-slate-950">
                                <component :is="typeIcon(setup.type)" class="h-6 w-6 text-sky-300" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-lg font-semibold text-white">{{ setup.name }}</h3>
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                    <span class="text-slate-400">{{ setup.type_label }}</span>
                                    <span v-if="setup.max_players" class="text-slate-500">· max {{ setup.max_players }} spelers</span>
                                    <span v-if="setup.status === 'maintenance'" class="rounded-full border border-amber-500/40 bg-amber-500/10 px-2 py-0.5 font-semibold text-amber-200">Onderhoud</span>
                                    <span v-else-if="setup.status === 'archived'" class="rounded-full border border-slate-700 bg-slate-800 px-2 py-0.5 font-semibold text-slate-300">Gearchiveerd</span>
                                    <span v-else-if="setup.in_use" class="rounded-full border border-emerald-500/40 bg-emerald-500/10 px-2 py-0.5 font-semibold text-emerald-200">Bezet</span>
                                </div>
                            </div>
                        </div>

                        <p v-if="setup.in_use && setup.current_game" class="mt-3 text-sm text-emerald-200/80">Speelt nu: {{ setup.current_game }}</p>

                        <div v-if="setup.games.length" class="mt-4 flex flex-wrap gap-1.5">
                            <span v-for="g in setup.games.slice(0, 6)" :key="g" class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-slate-300">{{ g }}</span>
                            <span v-if="setup.games.length > 6" class="px-1 py-1 text-xs text-slate-500">+{{ setup.games.length - 6 }}</span>
                        </div>

                        <div v-if="setup.devices.length" class="mt-4 space-y-1">
                            <div v-for="d in setup.devices" :key="d.id" class="flex items-center gap-2 text-xs text-slate-400">
                                <span class="h-2 w-2 rounded-full" :class="d.online ? 'bg-emerald-400' : 'bg-slate-600'" />
                                {{ d.name || 'Toestel' }}
                            </div>
                        </div>

                        <div class="mt-auto flex flex-wrap gap-2 pt-5">
                            <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="openQr(setup)">
                                <QrCodeIcon class="h-4 w-4" /> QR-code
                            </button>
                            <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="openSetupForm(setup)">
                                <PencilSquareIcon class="h-4 w-4" /> Bewerken
                            </button>
                            <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="openBanner(setup)">
                                <PhotoIcon class="h-4 w-4" /> Banner
                            </button>
                        </div>
                    </article>
                </div>
            </section>
        </template>

        <!-- Groepen (rotatie) -->
        <DeviceGroupsPanel v-else-if="tab === 'groups'" ref="groupsPanel" @count="(n) => (groupCount = n)" />

        <!-- Stroom (slimme stekkers, IKEA DIRIGERA) -->
        <PowerPanel v-else-if="tab === 'power'" ref="powerPanel" @count="(n) => (powerCount = n)" @setups-changed="loadAll({ silent: true })" />

        <!-- Eigen spellen (TubeGames, ORBLES, ...): welk spel op welk toestel -->
        <OwnGamesPanel v-else-if="tab === 'own-games'" ref="ownGamesPanel" @count="(n) => (ownGameCount = n)" />

        <!-- Toestellen -->
        <template v-else>
            <!-- Beheerpincode: kioskmodus van Playscope verlaten (Ctrl+Alt+P of Select + Start 3 s op het toestel) -->
            <section class="flex flex-wrap items-center gap-4 rounded-3xl border border-slate-800 bg-slate-900/80 px-5 py-4">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border border-slate-700 bg-slate-950">
                    <LockClosedIcon class="h-5 w-5 text-amber-300" />
                </div>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold text-white">Beheerpincode</h2>
                    <p class="text-sm text-slate-400">
                        <template v-if="adminPin.isSet">
                            Ingesteld<span v-if="adminPin.updatedAt"> op {{ formatDate(adminPin.updatedAt) }}</span>.
                        </template>
                        <template v-else>Nog niet ingesteld: op gekoppelde Playscope-PC's kan de kioskmodus dan niet verlaten worden.</template>
                        Op het toestel: <span class="font-mono text-slate-300">Ctrl+Alt+P</span> of <span class="text-slate-300">Select + Start 3 s</span>.
                    </p>
                    <p v-if="adminPin.error" class="mt-1 text-sm text-red-300">{{ adminPin.error }}</p>
                    <p v-else-if="adminPin.saved" class="mt-1 text-sm text-emerald-300">{{ adminPin.saved }}</p>
                </div>

                <form v-if="adminPin.editing" class="flex flex-wrap items-center gap-2" @submit.prevent="saveAdminPin">
                    <input
                        v-model="adminPin.value"
                        type="password"
                        inputmode="numeric"
                        autocomplete="new-password"
                        maxlength="8"
                        placeholder="4 tot 8 cijfers"
                        class="w-40 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-white placeholder:font-sans placeholder:text-slate-500 focus:border-blue-500 focus:outline-none"
                        @input="adminPin.value = adminPin.value.replace(/\D/g, '')"
                    >
                    <button type="submit" :disabled="adminPin.saving || adminPin.value.length < 4" class="rounded-xl bg-blue-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50">Opslaan</button>
                    <button type="button" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="adminPin.editing = false">Annuleren</button>
                </form>
                <div v-else class="flex flex-wrap gap-2">
                    <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="editAdminPin">
                        <PencilSquareIcon class="h-4 w-4" /> {{ adminPin.isSet ? 'Wijzigen' : 'Instellen' }}
                    </button>
                    <button v-if="adminPin.isSet" type="button" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-400 transition hover:bg-slate-800 hover:text-red-300" @click="clearAdminPin">Wissen</button>
                </div>
            </section>

            <!-- Playscope installeren op een nieuwe pc -->
            <section v-if="playscopeVersion" class="rounded-3xl border border-slate-800 bg-slate-900/80 px-5 py-4 text-sm text-slate-400">
                <span class="font-semibold text-white">Playscope v{{ playscopeVersion }}</span> · nieuwe pc (Bazzite, als de gewone gebruiker):
                <code class="mt-2 block select-all overflow-x-auto rounded-xl border border-slate-800 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200">{{ installCommand }}</code>
                <span class="mt-3 block">Windows (bv. racers met TeknoParrot), in PowerShell als de gewone gebruiker:</span>
                <code class="mt-2 block select-all overflow-x-auto rounded-xl border border-slate-800 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200">{{ installCommandWindows }}</code>
                <span class="mt-2 block text-xs text-slate-500">Gekoppelde pc's werken zichzelf bij op een rustig moment (geen game bezig).</span>
            </section>

            <div v-if="!devices.length && !loading" class="rounded-3xl border border-dashed border-slate-800 px-6 py-12 text-center">
                <ComputerDesktopIcon class="mx-auto h-10 w-10 text-slate-600" />
                <p class="mt-3 text-slate-300">Nog geen toestellen gekoppeld.</p>
                <p class="mt-1 text-sm text-slate-500">Open <span class="font-mono text-slate-300">/kiosk</span>, Playscope of de Playscope-tablet op het toestel en geef hier de code in die op het scherm verschijnt (of scan de QR-code met de staff-app).</p>
            </div>

            <div v-else class="overflow-hidden rounded-3xl border border-slate-800 bg-slate-900/80">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Toestel</th>
                            <th class="px-5 py-3 font-semibold">Type</th>
                            <th class="hidden px-5 py-3 font-semibold md:table-cell">Speelplek</th>
                            <th class="hidden px-5 py-3 font-semibold lg:table-cell">Status</th>
                            <th class="hidden px-5 py-3 font-semibold lg:table-cell">Laatst gezien</th>
                            <th class="px-5 py-3" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        <tr v-for="d in devices" :key="d.id" :class="!d.is_active ? 'opacity-50' : ''">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="d.online ? 'bg-emerald-400' : 'bg-slate-600'" :title="d.online ? 'Online' : 'Offline'" />
                                    <div class="min-w-0">
                                        <div class="font-semibold text-white">{{ d.name || `Toestel #${d.id}` }}<span v-if="d.device_group_id" class="ml-2 rounded-full border border-sky-500/40 bg-sky-500/10 px-2 py-0.5 text-xs font-semibold text-sky-200">rotatie</span></div>
                                        <div class="truncate text-xs text-slate-500">{{ [d.hostname, d.platform, d.app_version && `v${d.app_version}`].filter(Boolean).join(' · ') || '—' }}</div>
                                        <div v-if="d.type === 'playscope' && playscopeVersion && d.app_version && d.app_version !== playscopeVersion" class="text-xs text-amber-300">
                                            Update naar v{{ playscopeVersion }} volgt vanzelf
                                        </div>
                                        <div v-if="d.type === 'tablet' && tabletVersion && d.app_version && d.app_version !== tabletVersion" class="text-xs text-amber-300">
                                            Update naar v{{ tabletVersion }} volgt vanzelf
                                        </div>
                                        <div v-if="d.type === 'tablet' && Number.isInteger(d.telemetry?.battery)" class="text-xs" :class="d.telemetry.battery <= 20 && !d.telemetry.charging ? 'text-amber-300' : 'text-slate-500'">
                                            Batterij {{ d.telemetry.battery }}%{{ d.telemetry.charging ? ' · laadt' : '' }}
                                        </div>
                                        <div v-if="d.checks?.input_group === false" class="text-xs text-amber-300" title="Games sluiten niet af bij inactiviteit. Zie Bediening.">
                                            Groep "input" ontbreekt — zie Bediening
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4 text-slate-300">{{ d.type_label }}</td>
                            <td class="hidden px-5 py-4 text-slate-300 md:table-cell">{{ d.setup_name || '—' }}</td>
                            <td class="hidden px-5 py-4 lg:table-cell">
                                <span v-if="!d.is_active" class="text-slate-400">Uitgeschakeld</span>
                                <span v-else-if="d.type === 'tablet'" class="block max-w-xs truncate font-mono text-xs text-slate-300" :title="d.state?.url">{{ d.state?.url || 'Wachtscherm' }}</span>
                                <span v-else-if="d.state?.status === 'playing'" class="text-emerald-300">Speelt{{ d.state.game ? `: ${d.state.game}` : '' }}</span>
                                <span v-else-if="d.state?.status === 'attract'" class="text-slate-300">Attract mode</span>
                                <span v-else-if="d.state?.status" class="text-slate-300">{{ d.state.status }}</span>
                                <span v-else class="text-slate-500">—</span>
                            </td>
                            <td class="hidden px-5 py-4 text-slate-400 lg:table-cell">{{ formatDate(d.last_seen_at) }}</td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex flex-wrap justify-end gap-2">
                                    <button v-if="d.controllable && d.is_active" type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="openControl(d)">
                                        <CommandLineIcon class="h-4 w-4" /> Bediening
                                    </button>
                                    <button type="button" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 transition hover:bg-slate-800" @click="openDeviceForm(d)">
                                        <PencilSquareIcon class="h-4 w-4" /> Bewerken
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <SetupFormModal
            :open="setupForm.open"
            :saving="saving"
            :error="setupForm.error"
            :setup="setupForm.setup"
            :types="types"
            :statuses="statuses"
            :zones="zones"
            @close="setupForm.open = false"
            @submit="saveSetup"
            @delete="removeSetup"
        />

        <DeviceFormModal
            :open="deviceForm.open"
            :saving="saving"
            :error="deviceForm.error"
            :device="deviceForm.device"
            :setups="activeSetups"
            @close="deviceForm.open = false"
            @submit="saveDevice"
            @delete="removeDevice"
        />

        <TabletsModal :open="tabletsOpen" @close="tabletsOpen = false" @launched="loadAll({ silent: true })" />

        <DeviceControlModal
            :open="control.open"
            :device="control.device"
            @close="control.open = false"
            @updated="(d) => (devices = devices.map((x) => (x.id === d.id ? d : x)))"
        />

        <BannerPickerModal
            :open="bannerPicker.open"
            :name="bannerPicker.setup?.name || ''"
            :endpoint="bannerPicker.setup ? `/api/backoffice/setups/${bannerPicker.setup.id}/banner` : '/api/backoffice/setups/0/banner'"
            :banner="bannerPicker.setup || {}"
            :default-query="bannerPicker.setup?.games?.[0] || bannerPicker.setup?.name || ''"
            :show-mame="bannerPicker.setup?.type === 'arcade' || bannerPicker.setup?.type === 'pinball'"
            @close="bannerPicker.open = false"
            @updated="onBannerUpdated"
        />

        <SetupQrModal
            :open="qr.open"
            :setup="qr.setup"
            :tenant-name="tenantName"
            @close="qr.open = false"
            @regenerate="regenerateQr"
        />
    </div>
</template>

<script setup>
import { computed, markRaw, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import {
    ArrowPathIcon,
    CommandLineIcon,
    ComputerDesktopIcon,
    CubeTransparentIcon,
    LinkIcon,
    LockClosedIcon,
    PencilSquareIcon,
    DevicePhoneMobileIcon,
    PhotoIcon,
    PlusIcon,
    PuzzlePieceIcon,
    QrCodeIcon,
    RocketLaunchIcon,
    TvIcon,
} from '@heroicons/vue/24/outline'
import SetupFormModal from '../components/SetupFormModal.vue'
import DeviceFormModal from '../components/DeviceFormModal.vue'
import DeviceControlModal from '../components/DeviceControlModal.vue'
import TabletsModal from '../components/TabletsModal.vue'
import SetupQrModal from '../components/SetupQrModal.vue'
import DeviceGroupsPanel from '../components/DeviceGroupsPanel.vue'
import PowerPanel from '../components/PowerPanel.vue'
import OwnGamesPanel from '../components/OwnGamesPanel.vue'
import BannerPickerModal from '../../../components/BannerPickerModal.vue'
import {
    claimVenueDevice,
    autoSetupBanners,
    createSetup,
    deleteSetup,
    deleteVenueDevice,
    fetchSetups,
    fetchVenueDevices,
    regenerateSetupQr,
    renameSetupZone,
    updateSetup,
    updateDeviceAdminPin,
    updateVenueDevice,
} from '../services/setupApi'

const TYPE_ICONS = {
    arcade: markRaw(RocketLaunchIcon),
    pc: markRaw(ComputerDesktopIcon),
    console: markRaw(TvIcon),
    vr: markRaw(CubeTransparentIcon),
    pinball: markRaw(PuzzlePieceIcon),
    other: markRaw(PuzzlePieceIcon),
}

const tenantName = window.PlayDrive?.tenantName || ''

const tab = ref('setups')
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const setups = ref([])
const devices = ref([])
const types = ref([])
const statuses = ref([])

const setupForm = reactive({ open: false, setup: null, error: '' })
const deviceForm = reactive({ open: false, device: null, error: '' })
const qr = reactive({ open: false, setup: null })
const control = reactive({ open: false, device: null })
const tabletsOpen = ref(false)
const playscopeVersion = ref(null)
const tabletVersion = ref(null)
const groupsPanel = ref(null)
const groupCount = ref(null)
const powerPanel = ref(null)
const powerCount = ref(null)
const ownGamesPanel = ref(null)
const ownGameCount = ref(null)
const installCommand = `curl -fsSL ${window.location.origin}/api/playscope/install.sh | bash`
const installCommandWindows = `irm ${window.location.origin}/api/playscope/install.ps1 | iex`
const adminPin = reactive({ isSet: false, updatedAt: null, editing: false, value: '', saving: false, error: '', saved: '' })

let refreshTimer = null

const tabs = computed(() => [
    { key: 'setups', label: 'Speelplekken', count: setups.value.filter(s => s.status !== 'archived').length },
    { key: 'devices', label: 'Toestellen', count: devices.value.length },
    { key: 'own-games', label: 'Eigen spellen', count: ownGameCount.value ?? '' },
    { key: 'groups', label: 'Groepen', count: groupCount.value ?? '' },
    { key: 'power', label: 'Stroom', count: powerCount.value ?? '' },
])

const zoneEdit = reactive({ zone: null, value: '', saving: false })
const zoneInput = ref(null)

function startZoneEdit(zone) {
    zoneEdit.zone = zone
    zoneEdit.value = zone
    window.setTimeout(() => {
        const el = Array.isArray(zoneInput.value) ? zoneInput.value[0] : zoneInput.value
        el?.focus()
        el?.select()
    }, 0)
}

async function saveZoneName() {
    const from = zoneEdit.zone
    const to = zoneEdit.value.trim()
    if (!from || to === from) {
        zoneEdit.zone = null
        return
    }
    zoneEdit.saving = true
    try {
        await renameSetupZone(from, to)
        zoneEdit.zone = null
        await loadAll({ silent: true })
    } catch (e) {
        error.value = e.message || 'Zone hernoemen mislukt.'
    } finally {
        zoneEdit.saving = false
    }
}

const zones = computed(() => [...new Set(setups.value.map(s => s.zone).filter(Boolean))].sort())

const activeSetups = computed(() => setups.value.filter(s => s.status !== 'archived'))

const groupedSetups = computed(() => {
    const groups = new Map()
    for (const s of setups.value) {
        const zone = s.zone || 'Zonder zone'
        if (!groups.has(zone)) groups.set(zone, [])
        groups.get(zone).push(s)
    }
    return [...groups.entries()]
        .sort(([a], [b]) => (a === 'Zonder zone') - (b === 'Zonder zone') || a.localeCompare(b, 'nl'))
        .map(([zone, items]) => ({ zone, items }))
})

function typeIcon(type) {
    return TYPE_ICONS[type] || TYPE_ICONS.other
}

function formatDate(value) {
    if (!value) return 'Nog nooit'
    return new Date(value).toLocaleString('nl-BE', { dateStyle: 'short', timeStyle: 'short' })
}

async function loadAll({ silent = false } = {}) {
    if (!silent) loading.value = true
    error.value = ''
    try {
        const [setupData, deviceData] = await Promise.all([fetchSetups(), fetchVenueDevices()])
        setups.value = setupData.setups ?? []
        types.value = setupData.types ?? []
        statuses.value = setupData.statuses ?? []
        devices.value = deviceData.devices ?? []
        playscopeVersion.value = deviceData.playscope_version ?? null
        tabletVersion.value = deviceData.tablet_version ?? null
        adminPin.isSet = Boolean(deviceData.admin_pin?.is_set)
        adminPin.updatedAt = deviceData.admin_pin?.updated_at ?? null
        if (qr.setup) {
            qr.setup = setups.value.find(s => s.id === qr.setup.id) ?? qr.setup
        }
    } catch (e) {
        if (!silent) error.value = e.message || 'Laden mislukt.'
    } finally {
        loading.value = false
    }
}

function openSetupForm(setup) {
    setupForm.setup = setup
    setupForm.error = ''
    setupForm.open = true
}

async function saveSetup(payload) {
    saving.value = true
    setupForm.error = ''
    try {
        if (setupForm.setup?.id) {
            await updateSetup(setupForm.setup.id, payload)
        } else {
            await createSetup(payload)
        }
        setupForm.open = false
        await loadAll({ silent: true })
    } catch (e) {
        setupForm.error = e.message || 'Opslaan mislukt.'
    } finally {
        saving.value = false
    }
}

async function removeSetup() {
    const setup = setupForm.setup
    if (!setup?.id) return
    if (!window.confirm(`"${setup.name}" verwijderen? De QR-code werkt daarna niet meer. Tip: zet hem op "Gearchiveerd" als je de historiek wil bewaren.`)) return
    saving.value = true
    try {
        await deleteSetup(setup.id)
        setupForm.open = false
        await loadAll({ silent: true })
    } catch (e) {
        setupForm.error = e.message || 'Verwijderen mislukt.'
    } finally {
        saving.value = false
    }
}

// Banner voor Frontdesk → Zaal: marquee van een arcadekast, foto van een couch-setup, ...
const bannerPicker = reactive({ open: false, setup: null })

// "Banners automatisch": in stukjes van 3 (elke kast kan een paar seconden zoeken).
const autoBanners = reactive({ busy: false, done: 0, total: 0, summary: '' })

async function runAutoBanners() {
    const force = setups.value.some(s => s.banner_stored && !s.banner_manual)
        && window.confirm('Ook automatisch gevonden banners opnieuw zoeken?\n\nOK = alles opnieuw · Annuleren = enkel speelplekken zonder banner.\nZelf gekozen of geüploade banners blijven altijd staan.')
    autoBanners.busy = true
    autoBanners.done = 0
    autoBanners.total = 0
    const totals = {}
    let afterId = 0
    error.value = ''
    try {
        for (;;) {
            const res = await autoSetupBanners({ force, after_id: afterId })
            const fresh = new Map((res.setups ?? []).map(s => [s.id, s]))
            setups.value = setups.value.map(s => (fresh.has(s.id) ? { ...s, ...fresh.get(s.id) } : s))
            for (const [k, n] of Object.entries(res.statuses ?? {})) totals[k] = (totals[k] ?? 0) + n
            autoBanners.done += res.processed ?? 0
            autoBanners.total = autoBanners.done + (res.remaining ?? 0)
            afterId = res.last_id ?? afterId
            if (!res.remaining || !res.processed) break
        }
        const found = totals.ok ?? 0
        const missing = totals.not_found ?? 0
        if (!autoBanners.done) window.alert('Alle speelplekken hebben al een banner.')
        else window.alert(`${found} banner(s) gevonden${missing ? `, ${missing} zonder resultaat (upload die zelf via "Banner")` : ''}.`)
    } catch (e) {
        error.value = e.message || 'Banners zoeken mislukt.'
    } finally {
        autoBanners.busy = false
    }
}

function openBanner(setup) {
    bannerPicker.setup = setup
    bannerPicker.open = true
}

function onBannerUpdated(payload) {
    const id = bannerPicker.setup?.id
    if (!id) return
    setups.value = setups.value.map(s => (s.id === id ? { ...s, ...payload } : s))
    bannerPicker.setup = setups.value.find(s => s.id === id) ?? bannerPicker.setup
}

function openQr(setup) {
    qr.setup = setup
    qr.open = true
}

async function regenerateQr() {
    if (!qr.setup) return
    if (!window.confirm('Nieuwe QR-code maken? De huidige (geprinte) code werkt daarna niet meer.')) return
    try {
        qr.setup = await regenerateSetupQr(qr.setup.id)
        await loadAll({ silent: true })
    } catch (e) {
        error.value = e.message || 'Nieuwe code maken mislukt.'
    }
}

function openControl(device) {
    control.device = device
    control.open = true
}

function openDeviceForm(device) {
    deviceForm.device = device
    deviceForm.error = ''
    deviceForm.open = true
}

async function saveDevice(payload) {
    saving.value = true
    deviceForm.error = ''
    try {
        if (deviceForm.device?.id) {
            await updateVenueDevice(deviceForm.device.id, payload)
        } else {
            await claimVenueDevice(payload)
        }
        deviceForm.open = false
        tab.value = 'devices'
        await loadAll({ silent: true })
    } catch (e) {
        deviceForm.error = e.message || 'Opslaan mislukt.'
    } finally {
        saving.value = false
    }
}

async function removeDevice() {
    const device = deviceForm.device
    if (!device?.id) return
    if (!window.confirm(`"${device.name}" ontkoppelen? Het toestel toont daarna opnieuw een koppelcode.`)) return
    saving.value = true
    try {
        await deleteVenueDevice(device.id)
        deviceForm.open = false
        await loadAll({ silent: true })
    } catch (e) {
        deviceForm.error = e.message || 'Ontkoppelen mislukt.'
    } finally {
        saving.value = false
    }
}

function editAdminPin() {
    adminPin.value = ''
    adminPin.error = ''
    adminPin.saved = ''
    adminPin.editing = true
}

async function storeAdminPin(pin) {
    adminPin.saving = true
    adminPin.error = ''
    adminPin.saved = ''
    try {
        const res = await updateDeviceAdminPin(pin)
        adminPin.isSet = Boolean(res.is_set)
        adminPin.updatedAt = res.updated_at ?? null
        adminPin.editing = false
        adminPin.value = ''
        adminPin.saved = pin ? 'Opgeslagen. De toestellen krijgen de nieuwe code binnen een minuut.' : 'Pincode gewist.'
    } catch (e) {
        adminPin.error = e.message || 'Opslaan mislukt.'
    } finally {
        adminPin.saving = false
    }
}

function saveAdminPin() {
    if (!/^\d{4,8}$/.test(adminPin.value)) {
        adminPin.error = 'De pincode bestaat uit 4 tot 8 cijfers.'
        return
    }
    storeAdminPin(adminPin.value)
}

function clearAdminPin() {
    if (!window.confirm('Beheerpincode wissen? Op gekoppelde Playscope-PC\'s kan de kioskmodus dan niet meer verlaten worden.')) return
    storeAdminPin(null)
}

onMounted(() => {
    loadAll()
    // Online-status en "bezet" up-to-date houden.
    refreshTimer = window.setInterval(() => {
        if (!setupForm.open && !deviceForm.open && !control.open) loadAll({ silent: true })
    }, 30000)
})

onBeforeUnmount(() => {
    window.clearInterval(refreshTimer)
})
</script>
