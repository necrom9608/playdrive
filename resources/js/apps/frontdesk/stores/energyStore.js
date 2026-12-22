import { defineStore } from 'pinia'
import { fetchEnergyMeter } from '../modules/floor/services/floorApi'

const POLL_MS = 20000
// Pas opnieuw waarschuwen als het verbruik duidelijk onder de grens zakte, niet bij elke schommeling errond.
const REARM_FACTOR = 0.95

let timer = null

/** 850 → "850 W", 6240 → "6,2 kW" */
export function formatPower(watt) {
    if (Math.abs(watt) < 1000) return `${Math.round(watt)} W`
    return `${(watt / 1000).toLocaleString('nl-BE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} kW`
}

/**
 * Stroomverbruik nu, voor de vaste weergave bovenaan de frontdesk en de waarschuwing.
 * Komt van PlayDrive (niet rechtstreeks van de meter), dus het werkt op elke kassa en in de browser.
 */
export const useEnergyStore = defineStore('frontdeskEnergy', {
    state: () => ({
        meter: null,
        latest: null,      // { at, power_w }
        dismissed: false,  // waarschuwing weggeklikt; komt terug na een nieuwe overschrijding
    }),

    getters: {
        /** Enkel tonen als er een meter is die door een kassa uitgelezen wordt. */
        visible: (state) => Boolean(state.meter) && state.meter.status !== 'unclaimed',
        /** Vermogen nu, of null als er geen recente meting is. */
        power: (state) => (state.meter?.status === 'ok' ? state.latest?.power_w ?? null : null),
        limit: (state) => state.meter?.warn_above_w ?? null,
        over() {
            return this.power !== null && this.limit !== null && this.power > this.limit
        },
        showWarning() {
            return this.over && !this.dismissed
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
            if (this.power !== null && (this.limit === null || this.power <= this.limit * REARM_FACTOR)) {
                this.dismissed = false
            }
        },

        start() {
            this.stop()
            this.load()
            timer = window.setInterval(() => this.load(), POLL_MS)
        },

        stop() {
            window.clearInterval(timer)
            timer = null
        },
    },
})
