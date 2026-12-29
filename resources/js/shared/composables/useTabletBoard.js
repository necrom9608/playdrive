import { computed, ref } from 'vue'

/**
 * Tablets bedienen: gedeeld door de frontdesk (Tablets) en de staff-app.
 * API: App\Domain\Setups\TabletBoard.
 *
 * @param {{ load: () => Promise, launch: (payload) => Promise, display: (payload) => Promise, power: (payload) => Promise }} api
 */
export function useTabletBoard(api) {
    const games = ref([])
    const tablets = ref([])
    const pcs = ref([])
    const chosen = ref([])        // id's van de gekozen tablets
    const gameId = ref(null)
    const pcId = ref(null)
    const room = ref('')
    const loaded = ref(false)
    const busy = ref(false)
    const error = ref('')

    const game = computed(() => games.value.find((g) => g.id === gameId.value) ?? null)
    const pc = computed(() => pcs.value.find((p) => p.id === pcId.value) ?? null)
    const count = computed(() => `${chosen.value.length} tablet${chosen.value.length === 1 ? '' : 's'}`)
    const ready = computed(() => Boolean(game.value && chosen.value.length && (!game.value.needs_room || room.value.trim())))

    function take(res) {
        games.value = res.games ?? []
        tablets.value = res.tablets ?? []
        pcs.value = res.pcs ?? []
        chosen.value = chosen.value.filter((id) => tablets.value.some((t) => t.id === id))
    }

    /** De vaste kamer van de zaak, of anders die van de gekozen pc. */
    function fillRoom() {
        const g = game.value
        room.value = g?.default_room || (g?.per_pc && g.rooms?.[pcId.value]) || ''
    }

    function selectGame(id) {
        gameId.value = id
        fillRoom()
    }

    /** Pc kiezen. Nog geen game gekozen? Dan die er speelt, of die er het laatst op stond. */
    function selectPc(id) {
        pcId.value = id
        if (!gameId.value) {
            const playing = plain(pc.value?.playing)
            const match = games.value.find((g) => playing && (playing.includes(plain(g.name)) || plain(g.name).includes(playing)))
                ?? games.value.find((g) => g.rooms?.[id])
            gameId.value = match?.id ?? null
        }
        fillRoom()
    }

    /** Uitleg onder de kamercode. */
    const roomHint = computed(() => (game.value?.per_pc && game.value.default_room
        ? `Normaal altijd ${game.value.default_room}. Staat er een andere code op de tv, neem dan die.`
        : 'De code staat op de tv en wordt onthouden voor de volgende keer.'))

    function toggle(id) {
        chosen.value = chosen.value.includes(id) ? chosen.value.filter((x) => x !== id) : [...chosen.value, id]
    }

    /**
     * Gescande QR-code: de sticker op een tablet (…/staff/tablets/12), of de code op de tv met de kamer van het spel.
     * @returns {'tablet'|'room'|null}
     */
    function scanned(text) {
        const value = String(text || '').trim()
        error.value = ''
        const sticker = value.match(/\/staff\/tablets\/(\d+)/)
        if (sticker) {
            const id = Number(sticker[1])
            if (!tablets.value.some((t) => t.id === id)) {
                error.value = 'Deze tablet staat niet (meer) in PlayDrive.'
                return null
            }
            if (!chosen.value.includes(id)) chosen.value = [...chosen.value, id]
            return 'tablet'
        }
        for (const g of games.value.filter((x) => x.needs_room)) {
            const code = roomIn(value, g.url)
            if (!code) continue
            gameId.value = g.id
            room.value = code
            const known = !g.default_room && pcs.value.find((p) => g.rooms?.[p.id] === code)
            if (known) pcId.value = known.id
            return 'room'
        }
        error.value = 'Dit is geen sticker van een tablet en geen code van een spel.'
        return null
    }

    async function run(task, fallback) {
        busy.value = true
        error.value = ''
        try {
            return await task()
        } catch (e) {
            error.value = e.message || fallback
            return null
        } finally {
            busy.value = false
        }
    }

    function load() {
        return run(async () => {
            take(await api.load())
            loaded.value = true
            return true
        }, 'Tablets laden mislukt.')
    }

    /** @returns {Promise<number>} aantal tablets, 0 als het niet lukte */
    async function launch({ idle = false } = {}) {
        if (busy.value || !chosen.value.length || (!idle && !ready.value)) return 0
        const g = idle ? null : game.value
        const res = await run(() => api.launch({
            game_id: g?.id ?? null,
            room: g?.needs_room ? room.value.trim().toUpperCase() : null,
            pc_id: g ? pcId.value : null,
            device_ids: chosen.value,
        }), 'Versturen mislukt.')
        if (!res) return 0
        take(res)
        return res.launched?.length ?? 0
    }

    /** Tablets waar helderheid en volume voor gelden: de gekozen, of allemaal. */
    const targets = computed(() => (chosen.value.length ? tablets.value.filter((t) => chosen.value.includes(t.id)) : tablets.value))
    const free = computed(() => tablets.value.filter((t) => t.online && !t.game && !isOff(t)))

    /** { brightness } | { volume } | { auto_dim } voor de gekozen tablets, of allemaal. @returns {Promise<boolean>} */
    async function display(values) {
        const res = await run(() => api.display({ device_ids: chosen.value, ...values }), 'Versturen mislukt.')
        if (res) take(res)
        return Boolean(res)
    }

    /** Uit- of aanzetten: de gekozen tablets, of allemaal. @returns {Promise<number|null>} hoeveel er veranderen */
    async function power(on) {
        const res = await run(() => api.power({ device_ids: chosen.value, on }), 'Versturen mislukt.')
        if (!res) return null
        take(res)
        return res.count
    }

    /** Waar staat deze tablet nu op? */
    function where(t) {
        if (!t.online) return 'offline'
        if (isOff(t)) return offText(t)
        if (!t.game) return 'vrij'
        const at = pcs.value.find((p) => p.id === t.pc_id)?.name
        return at ? `${t.game} · ${at}` : t.game
    }

    return { games, tablets, pcs, chosen, gameId, pcId, room, roomHint, loaded, busy, error, game, pc, count, ready, targets, free, take, load, launch, display, power, selectGame, selectPc, toggle, scanned, where }
}

/** Uitgezet vanuit PlayDrive, of nog niet helemaal wakker? Met een oude app blijft het wachtscherm gewoon aan. */
export function isOff(t) {
    return t.asleep || (t.off && t.has_display)
}

/** off = wat gevraagd is, asleep = wat de tablet zelf meldt. */
export function offText(t) {
    if (!t.off) return 'Gaat aan…'
    return t.asleep ? 'Uit' : 'Gaat uit…'
}

/** Uitleg voor slapende tablets die niet aan de lader hangen, of ''. */
export function slowNote(tablets) {
    const slow = tablets.filter((t) => t.online && t.asleep && !t.charging)
    if (!slow.length) return ''
    const who = slow.length === 1 ? `${slow[0].name || `Tablet ${slow[0].id}`} hangt` : `${slow.length} tablets hangen`
    return `${who} niet aan de lader. Aanzetten kan daar tot 10 minuten duren. Sneller: druk op de aan/uit-knop en tik op het scherm.`
}

/** Batterij bijna leeg en niet aan de lader? */
export function lowBattery(t) {
    return t.online && t.battery !== null && t.battery <= 20 && !t.charging
}

export function needsAttention(t) {
    return !t.online || lowBattery(t)
}

/** Hoe helder staat het scherm nu, in procent? Op het wachtscherm kan het gedimd zijn. */
export function screenLevel(t) {
    return (!t.game && t.idle_brightness) || t.brightness
}

export const BRIGHTNESS_PRESETS = [
    { value: 20, label: 'Gedimd' },
    { value: 60, label: 'Normaal' },
    { value: 100, label: 'Vol' },
]

/** Melding onder de regelaar voor tablets die nog geen helderheid en volume kennen, of ''. */
export function oldAppNote(tablets) {
    const old = tablets.filter((t) => !t.has_display)
    if (!old.length) return ''
    if (old.length === 1) return `${old[0].name || `Tablet ${old[0].id}`} heeft nog de oude app en volgt pas na zijn update.`
    return old.length === tablets.length
        ? 'Deze tablets hebben nog de oude app. Ze volgen na hun update.'
        : `${old.length} tablets hebben nog de oude app en volgen pas na hun update.`
}

function plain(name) {
    return String(name || '').toLowerCase().replace(/[^a-z0-9]/g, '')
}

/** Kamercode in een gescand adres, volgens het url-sjabloon van de game (https://…/{room}?wait). */
function roomIn(text, template) {
    try {
        const url = new URL(text)
        const model = new URL(template.replaceAll('{room}', 'ROOM').replace(/\{\w+\}/g, 'x'))
        if (url.host !== model.host) return ''
        const at = model.pathname.split('/').indexOf('ROOM')
        const inQuery = [...model.searchParams].find(([, v]) => v === 'ROOM')?.[0]
        const code = at > 0 ? url.pathname.split('/')[at] : inQuery ? url.searchParams.get(inQuery) : ''
        return /^[A-Za-z0-9]{2,12}$/.test(code || '') ? code.toUpperCase() : ''
    } catch {
        return ''
    }
}
