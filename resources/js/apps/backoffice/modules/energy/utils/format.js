// Alles in Belgische tijd, ook als de backoffice op een toestel met een andere tijdzone openstaat.
const TIMEZONE = 'Europe/Brussels'

export function today() {
    return new Date().toLocaleDateString('sv-SE', { timeZone: TIMEZONE })
}

export function addDays(date, days) {
    const d = new Date(`${date}T12:00:00Z`)
    d.setUTCDate(d.getUTCDate() + days)
    return d.toISOString().slice(0, 10)
}

export function formatDate(date) {
    return new Date(`${date}T12:00:00Z`).toLocaleDateString('nl-BE', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
}

export function shortDate(date) {
    return new Date(`${date}T12:00:00Z`).toLocaleDateString('nl-BE', { day: 'numeric', month: 'numeric', timeZone: 'UTC' })
}

/** Unix-tijd (seconden) → 14:05 */
export function formatClock(at) {
    return new Date(at * 1000).toLocaleTimeString('nl-BE', { hour: '2-digit', minute: '2-digit', timeZone: TIMEZONE })
}

export function formatMoment(iso) {
    return new Date(iso).toLocaleString('nl-BE', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: TIMEZONE })
}

export function formatPower(watt) {
    if (watt === null || watt === undefined) return '—'
    if (Math.abs(watt) < 1000) return `${Math.round(watt)} W`
    return `${(watt / 1000).toLocaleString('nl-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} kW`
}

export function formatAmount(value, unit) {
    if (value === null || value === undefined) return '—'
    return `${value.toLocaleString('nl-BE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} ${unit}`
}

/** Ronde waarden voor een as die min en max omvat. */
export function niceTicks(min, max, count = 4) {
    const raw = (max - min) / count
    const power = 10 ** Math.floor(Math.log10(raw))
    const step = [1, 2, 2.5, 5, 10].map(f => f * power).find(s => s >= raw)
    const ticks = []
    for (let i = Math.floor(min / step); i <= Math.ceil(max / step); i++) ticks.push(Number((i * step).toFixed(6)))
    return ticks
}
