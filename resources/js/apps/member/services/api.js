import { Preferences } from '@capacitor/preferences'

const BASE_URL = import.meta.env.VITE_MEMBER_API_URL ?? '/member-api/v1'

// Storage abstraction — Capacitor Preferences op native, localStorage als fallback in browser
export const storage = {
    async get(key) {
        try {
            const { value } = await Preferences.get({ key })
            return value
        } catch {
            return localStorage.getItem(key)
        }
    },
    async set(key, value) {
        try {
            await Preferences.set({ key, value })
        } catch {
            localStorage.setItem(key, value)
        }
    },
    async remove(key) {
        try {
            await Preferences.remove({ key })
        } catch {
            localStorage.removeItem(key)
        }
    },
}

async function getToken() {
    return await storage.get('member_token')
}

export async function memberApi(path, options = {}) {
    const token = await getToken()

    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(options.headers ?? {}),
    }

    const response = await fetch(`${BASE_URL}${path}`, {
        ...options,
        headers,
        body: options.body ? JSON.stringify(options.body) : undefined,
    })

    const data = response.headers.get('content-type')?.includes('application/json')
        ? await response.json()
        : {}

    if (!response.ok) {
        const error = new Error(data.message ?? 'Er is een fout opgetreden.')
        error.status = response.status
        error.data = data
        throw error
    }

    return data
}

export const api = {
    get:    (path, opts)       => memberApi(path, { method: 'GET', ...opts }),
    post:   (path, body, opts) => memberApi(path, { method: 'POST', body, ...opts }),
    put:    (path, body, opts) => memberApi(path, { method: 'PUT', body, ...opts }),
    patch:  (path, body, opts) => memberApi(path, { method: 'PATCH', body, ...opts }),
    delete: (path, opts)       => memberApi(path, { method: 'DELETE', ...opts }),
}

// Reservaties
export const reservationApi = {
    list:   (params = {}) => api.get('/reservations' + (params.include_cancelled ? '?include_cancelled=1' : '')),
    get:    (id)          => api.get(`/reservations/${id}`),
    update: (id, data)    => api.patch(`/reservations/${id}`, data),
    cancel: (id)          => api.post(`/reservations/${id}/cancel`),
}

// Arcade-scores (Asphyxia) — altijd per venue
const qs = (params) => {
    const s = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '')).toString()
    return s ? `?${s}` : ''
}
export const arcadeApi = {
    summary: (venue)                  => api.get('/arcade' + qs({ venue })),
    scores:  (venue, game, sort)      => api.get('/arcade/scores' + qs({ venue, game, sort })),
    plays:   (venue, game, page = 1)  => api.get('/arcade/plays' + qs({ venue, game, page })),
    charts:  (venue, game)            => api.get('/arcade/ranking' + qs({ venue, game })),
    ranking: (venue, game, song_id, chart) => api.get('/arcade/ranking' + qs({ venue, game, song_id, chart })),
    link:    (venue, code, pin)       => api.post('/arcade/link', { venue, code, pin }),
    unlink:  (venue, id)              => api.delete(`/arcade/players/${id}` + qs({ venue })),
    seen:    (venue)                  => api.post('/arcade/dethrones/seen', { venue }),
}

// Spellen (ORBLES, ...): pc koppelen met de code van het scherm, je pc's, vouchers
export const gamesApi = {
    list:          ()     => api.get('/games'),
    link:          (code) => api.get(`/games/link/${encodeURIComponent(code)}`),
    confirm:       (code) => api.post(`/games/link/${encodeURIComponent(code)}/confirm`),
    cancel:        (code) => api.post(`/games/link/${encodeURIComponent(code)}/cancel`),
    unlink:        (id)   => api.delete(`/games/installs/${id}`),
    redeemVoucher: (code) => api.post('/games/vouchers/redeem', { code }),
}
