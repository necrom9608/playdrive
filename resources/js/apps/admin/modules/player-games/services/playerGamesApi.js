import { apiFetch } from '../../../../../shared/services/api'

export function fetchPlayerGames() {
    return apiFetch('/admin/api/player-games')
}

export function fetchOwners(game, q = '') {
    return apiFetch(`/admin/api/player-games/${game}/owners` + (q ? `?q=${encodeURIComponent(q)}` : ''))
}

export function grantGame(game, email, note) {
    return apiFetch(`/admin/api/player-games/${game}/owners`, {
        method: 'POST',
        body: JSON.stringify({ email, note }),
    })
}

export function revokeGame(game, accountId) {
    return apiFetch(`/admin/api/player-games/${game}/owners/${accountId}`, { method: 'DELETE' })
}

export function fetchVouchers(game) {
    return apiFetch(`/admin/api/player-games/${game}/vouchers`)
}

export function createVouchers(game, count, note) {
    return apiFetch(`/admin/api/player-games/${game}/vouchers`, {
        method: 'POST',
        body: JSON.stringify({ count, note }),
    })
}

export function revokeVoucher(id) {
    return apiFetch(`/admin/api/player-games/vouchers/${id}/revoke`, { method: 'POST' })
}
