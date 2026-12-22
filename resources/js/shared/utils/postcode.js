/**
 * Belgische postcodes → gemeenten (bron: postcodelijst van bpost, 2025, met de fusies van 2025).
 * Per postcode staat de hoofdgemeente vooraan, daarna de deelgemeenten.
 * De lijst wordt pas geladen als iemand een postcode intikt.
 */
let listPromise = null

function loadList() {
    listPromise ??= import('../data/belgianPostcodes.json')
        .then(module => module.default)
        .catch(error => {
            listPromise = null // volgende keer opnieuw proberen
            throw error
        })

    return listPromise
}

/** Volledige Belgische postcode (4 cijfers), anders ''. */
export function completePostcode(value) {
    const code = String(value ?? '').trim()

    return /^[1-9]\d{3}$/.test(code) ? code : ''
}

/** Leeg land telt als België. */
export function isBelgium(country) {
    return ['', 'be', 'bel', 'belgie', 'belgique', 'belgium'].includes(normalize(country))
}

/** Gemeenten bij een postcode; leeg als de postcode niet bestaat of de lijst niet laadt. */
export async function placesForPostcode(value) {
    const code = completePostcode(value)
    if (!code) return []

    try {
        return (await loadList())[code] ?? []
    } catch {
        return []
    }
}

/** Vergelijkt zonder hoofdletters, accenten, spaties en streepjes. */
export function samePlace(a, b) {
    return normalize(a) === normalize(b)
}

function normalize(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[^a-zA-Z0-9]/g, '')
        .toLowerCase()
}
