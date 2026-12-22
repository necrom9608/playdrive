import { defineStore } from 'pinia'
import { fetchEnergyMeter } from '../modules/floor/services/floorApi'
import { readMeter, readerStatus } from '../modules/floor/services/p1'
import { isTauriRuntime } from '../../../shared/runtime/environment'

const POLL_MS = 20000
const LIVE_POLL_MS = 5000
// Pas opnieuw waarschuwen als het verbruik duidelijk onder de grens zakte, niet bij elke schommeling errond.
const REARM_FACTOR = 0.95

let timer = null
let liveTimer = null
let liveBusy = false

/** 850 → "850 W", 6240 → "6,2 kW" */
export function formatPower(watt) {
    if (Math.abs(watt) < 1000) return `${Math.round(watt)} W`
    return `${(watt / 1000).toLocaleString('nl-BE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} kW`
}

/**
 * Stroomverbruik nu, voor de vaste weergave bovenaan de frontdesk, de waarschuwing en het alarm.
 *
 * Komt van PlayDrive, dus het werkt op elke kassa en in de browser, maar loopt tot ruim een minuut
 * achter. De kassa die de meter uitleest vraagt hem daarom ook zelf om de 5 seconden op: bij een
 * dreigende stroompanne telt elke seconde.
 */
export const useEnergyStore = defineStore('frontdeskEnergy', {
    state: () => ({
        meter: null,
        latest: null,             // { at, power_w }
        livePower: null,          // rechtstreeks van de meter, enkel op de kassa die hem uitleest
        warningDismissed: false,  // waarschuwing weggeklikt; komt terug na een nieuwe overschrijding
        alarmMuted: false,        // geluid uitgezet; het alarm zelf blijft staan tot het verbruik daalt
    }),

    getters: {
        /** Enkel tonen als er een meter is die door een kassa uitgelezen wordt. */
        visible: (state) => Boolean(state.meter) && state.meter.status !== 'unclaimed',
        /** Vermogen nu, of null als er geen recente meting is. */
        power: (state) => state.livePower ?? (state.meter?.status === 'ok' ? state.latest?.power_w ?? null : null),
        warnLimit: (state) => state.meter?.warn_above_w ?? null,
        alarmLimit: (state) => state.meter?.alarm_above_w ?? null,
        /** 'alarm', 'warning' of null */
        level() {
            if (this.power === null) return null
            if (this.alarmLimit !== null && this.power > this.alarmLimit) return 'alarm'
            if (this.warnLimit !== null && this.power > this.warnLimit) return 'warning'
            return null
        },
        showWarning() {
            return this.level === 'warning' && !this.warningDismissed
        },
        sounding() {
            return this.level === 'alarm' && !this.alarmMuted
        },
    },

    actions: {
        async load() {
            try {
                const data = await fetchEnergyMeter()
                this.meter = data.meter
                this.latest = data.latest
            } catch {
                // Geen verbinding: liever geen cijfer dan een oud cijfer.
                this.latest = null
            }
            this.rearm()
        },

        async loadLive() {
            if (liveBusy) return
            liveBusy = true
            try {
                const { active } = await readerStatus()
                this.livePower = active && this.meter ? (await readMeter(this.meter.host)).powerW : null
            } catch {
                // Oudere kassa-app of meter even onbereikbaar: verder met de meting van PlayDrive.
                this.livePower = null
            } finally {
                liveBusy = false
            }
            this.rearm()
        },

        rearm() {
            if (this.power === null) return
            if (this.alarmLimit === null || this.power <= this.alarmLimit * REARM_FACTOR) this.alarmMuted = false
            if (this.warnLimit === null || this.power <= this.warnLimit * REARM_FACTOR) this.warningDismissed = false
        },

        start() {
            this.stop()
            this.load()
            timer = window.setInterval(() => this.load(), POLL_MS)
            if (isTauriRuntime()) liveTimer = window.setInterval(() => this.loadLive(), LIVE_POLL_MS)
        },

        stop() {
            window.clearInterval(timer)
            window.clearInterval(liveTimer)
            timer = null
            liveTimer = null
        },
    },
})
