import { apiFetch } from '../../../../../shared/services/api'

const base = '/api/backoffice/closing-checklist'
const send = (path, method, body) => apiFetch(`${base}${path}`, { method, body: body ? JSON.stringify(body) : undefined })

export function fetchItems() {
    return apiFetch(`${base}/items`)
}
export function createItem(payload) {
    return send('/items', 'POST', payload)
}
export function updateItem(id, payload) {
    return send(`/items/${id}`, 'PUT', payload)
}
export function deleteItem(id) {
    return send(`/items/${id}`, 'DELETE')
}
export function reorderItems(ids) {
    return send('/items/reorder', 'POST', { items: ids.map(id => ({ id })) })
}
export function addDefaultItems() {
    return send('/items/defaults', 'POST', {})
}
export function fetchRuns(params = {}) {
    const query = new URLSearchParams(Object.entries(params).filter(([, v]) => v)).toString()
    return apiFetch(`${base}/runs${query ? `?${query}` : ''}`)
}
