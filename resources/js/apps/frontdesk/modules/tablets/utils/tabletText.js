import { isOff, offText } from '../../../../../shared/composables/useTabletBoard'

/** 1, 'tablet' → "1 tablet", 3 → "3 tablets" */
export const countTablets = (n) => `${n} tablet${n === 1 ? '' : 's'}`

/** "15:42", of "28 dec 15:42" als het niet vandaag was. */
export function seenAt(iso) {
    if (!iso) return ''
    const d = new Date(iso)
    const time = d.toLocaleTimeString('nl-BE', { hour: '2-digit', minute: '2-digit' })
    return d.toDateString() === new Date().toDateString()
        ? time
        : `${d.toLocaleDateString('nl-BE', { day: 'numeric', month: 'short' })} ${time}`
}

export function tabletStatus(t, pcName = '') {
    if (!t.online) return t.last_seen_at ? `Offline sinds ${seenAt(t.last_seen_at)}` : 'Offline'
    if (isOff(t)) return offText(t) === 'Uit' && t.charging ? 'Uit, aan de lader' : offText(t)
    if (t.game) return pcName ? `Speelt op ${pcName}` : t.game
    if (t.update) return 'Vrij, update klaar'
    return t.charging ? 'Vrij, aan de lader' : 'Vrij'
}

/** Wifi-signaal in dBm → { bars: 1..3, text }, of null als het onbekend is. */
export function wifiQuality(rssi) {
    if (rssi === null || rssi === undefined) return null
    if (rssi >= -65) return { bars: 3, text: 'Wifi goed' }
    return rssi >= -75 ? { bars: 2, text: 'Wifi matig' } : { bars: 1, text: 'Wifi zwak' }
}
