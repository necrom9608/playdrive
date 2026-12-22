import { apiFetch } from '../../../../../shared/services/api'

const base = '/api/backoffice/energy'

export function fetchEnergy() {
    return apiFetch(base)
}
// { host, warn_above_w, alarm_above_w }
export function saveMeter(payload) {
    return apiFetch(`${base}/meter`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function releaseReader() {
    return apiFetch(`${base}/meter/reader`, { method: 'DELETE' })
}
export function fetchDay(date) {
    return apiFetch(`${base}/day?${new URLSearchParams({ date })}`)
}
export function fetchDays(from, to) {
    return apiFetch(`${base}/days?${new URLSearchParams({ from, to })}`)
}
