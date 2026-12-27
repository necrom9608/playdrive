import { todayIso } from '../../dashboard/utils/format'

export const FIRST_YEAR = 2022

const pad = (n) => String(n).padStart(2, '0')
const parse = (iso) => {
    const [y, m, d] = iso.split('-').map(Number)
    return new Date(y, m - 1, d)
}
const intl = (options) => new Intl.DateTimeFormat('nl-BE', options)
const monthLong = intl({ month: 'long' })
const monthShort = intl({ month: 'short' })
const dayMonth = intl({ day: 'numeric', month: 'short' })
const full = intl({ weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' })

export const MONTHS = Array.from({ length: 12 }, (_, i) => ({
    number: i + 1,
    label: shortMonth(new Date(2024, i, 1)),
    name: monthLong.format(new Date(2024, i, 1)),
}))

export const currentYear = () => Number(todayIso().slice(0, 4))

/** Is de eerste dag van deze maand of dit kwartaal nog niet aangebroken? */
export const isFuture = (year, period, number) => `${year}-${pad(period === 'quarter' ? number * 3 - 2 : number)}-01` > todayIso()

/** Volledig ingevulde datum; tijdens het typen geeft een datumveld ook jaren als 0002 door. */
export const isUsableDate = (value) => /^20\d\d-\d\d-\d\d$/.test(value || '')

function shortMonth(date) {
    return monthShort.format(date).replace(/\.$/, '')
}

/** "2026", "K1 2026", "maart 2026" of "10 feb 2026 – 10 mrt 2026" */
export function periodTitle(type, period) {
    if (!period) return ''
    if (period.name) return period.name // bv. "Paasvakantie 2026"

    const start = parse(period.start)
    if (type === 'year') return String(start.getFullYear())
    if (type === 'quarter') return `K${Math.floor(start.getMonth() / 3) + 1} ${start.getFullYear()}`
    if (type === 'month') return `${monthLong.format(start)} ${start.getFullYear()}`
    return dateRange(period.start, period.end)
}

/** "za 28 maart 2026" of "1 – 7 jan 2026" */
export function dateRange(from, to) {
    if (!from) return ''
    const a = parse(from)
    const b = parse(to || from)
    if (from === (to || from)) return full.format(a)
    if (a.getFullYear() !== b.getFullYear()) return `${dayMonth.format(a)} ${a.getFullYear()} – ${dayMonth.format(b)} ${b.getFullYear()}`
    const start = a.getMonth() === b.getMonth() ? a.getDate() : dayMonth.format(a)
    return `${start} – ${dayMonth.format(b)} ${b.getFullYear()}`
}

/** Korte labels onder de staven; dag en maand enkel samen als dat nodig is. */
export function axisLabels(buckets, granularity) {
    const dates = buckets.map(b => parse(b.from || b.compare_from))
    const own = buckets.filter(b => b.from)
    const spansYears = new Set(own.map(b => b.from.slice(0, 4))).size > 1
    const spansMonths = new Set(own.map(b => b.from.slice(0, 7))).size > 1

    return dates.map((date) => {
        if (granularity === 'month') return spansYears ? `${shortMonth(date)} ’${String(date.getFullYear()).slice(2)}` : shortMonth(date)
        if (granularity === 'week') return `${date.getDate()} ${shortMonth(date)}`
        return spansMonths ? `${date.getDate()}/${date.getMonth() + 1}` : String(date.getDate())
    })
}

/** Verschil in %, of null als er niets is om mee te vergelijken. */
export function deltaPercent(value, compare) {
    if (value === null || value === undefined || !Number(compare)) return null
    return ((value - compare) / Math.abs(compare)) * 100
}
