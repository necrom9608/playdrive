import { defineStore } from 'pinia'
import { fetchFloorTablets } from '../../floor/services/floorApi'
import { needsAttention } from '../../../../../shared/composables/useTabletBoard'

const TICK_MS = 5000          // op de tab Tablets
const BACKGROUND_MS = 60000   // elders, voor de teller op de tab

let timer = null
let last = 0
let turn = 0                  // een antwoord dat vóór een wijziging gevraagd werd, telt niet meer

export const useTabletsStore = defineStore('frontdeskTablets', {
    state: () => ({
        data: null,           // { games, tablets, pcs, admin_pin_set }
        live: false,          // staat de tab Tablets open?
    }),

    getters: {
        attention: (state) => (state.data?.tablets ?? []).filter(needsAttention),
    },

    actions: {
        async load() {
            last = Date.now()
            const mine = ++turn
            const data = await fetchFloorTablets()
            if (mine === turn) this.data = data
            return this.data ?? data
        },

        /** Antwoord op een opdracht: nieuwer dan elk antwoord dat nog onderweg is. */
        set(data) {
            turn++
            this.data = data
            return data
        },

        start() {
            this.stop()
            this.load().catch(() => {})
            timer = window.setInterval(() => {
                if (document.hidden || (!this.live && Date.now() - last < BACKGROUND_MS)) return
                this.load().catch(() => {})
            }, TICK_MS)
        },

        stop() {
            window.clearInterval(timer)
            timer = null
        },
    },
})
