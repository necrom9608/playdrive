import { apiFetch } from '../../../../../shared/services/api'
import { frontdeskConfig } from '../../../config/frontdeskConfig'

const url = (path) => frontdeskConfig.buildApiUrl(path)
const post = (path, body = {}) => apiFetch(url(path), { method: 'POST', body: JSON.stringify(body) })

// ── Zaal ────────────────────────────────────────────────────────────────────
export function fetchFloor() {
    return apiFetch(url('/floor'))
}
export function fetchDeviceGames(deviceId) {
    return apiFetch(url(`/floor/devices/${deviceId}/games`))
}
// { command, payload?, game_id?, pin? }
export function sendDeviceCommand(deviceId, body) {
    return post(`/floor/devices/${deviceId}/commands`, body)
}
export function fetchCommand(commandId) {
    return apiFetch(url(`/floor/commands/${commandId}`))
}
export function setSetupStatus(setupId, status) {
    return post(`/floor/setups/${setupId}/status`, { status })
}
export function switchGroup(groupId, gameId = null) {
    return post(`/floor/groups/${groupId}/switch`, { game_id: gameId })
}
export function pauseGroup(groupId, paused) {
    return post(`/floor/groups/${groupId}/pause`, { paused })
}
// → { games, tablets, pcs, admin_pin_set }
export function fetchFloorTablets() {
    return apiFetch(url('/floor/tablets'))
}
// { game_id (null = wachtscherm), room, device_ids, pc_id } → { launched, games, tablets, pcs }
export function launchFloorTablets(body) {
    return post('/floor/tablets/launch', body)
}
// { device_ids (leeg = alle), brightness?, volume?, auto_dim? } → { games, tablets, pcs }
export function displayFloorTablets(body) {
    return post('/floor/tablets/display', body)
}
// { device_ids, command: identify | message | reload | reboot, payload?, pin? } → { count }
export function commandFloorTablets(body) {
    return post('/floor/tablets/commands', body)
}
// { device_ids (leeg = alle), on } → { count, games, tablets, pcs }
export function powerFloorTablets(body) {
    return post('/floor/tablets/power', body)
}
export function shutdownPcs() {
    return post('/floor/shutdown-pcs')
}

// ── Stroom (DIRIGERA) ───────────────────────────────────────────────────────
export function fetchPower() {
    return apiFetch(url('/floor/power'))
}
export function storeHubToken(hubId, token) {
    return post(`/floor/power/hubs/${hubId}/token`, { token })
}
// { devices: [...] } of { error }
export function syncHub(hubId, body) {
    return post(`/floor/power/hubs/${hubId}/sync`, body)
}

// ── Energiemeter (HomeWizard P1) ────────────────────────────────────────────
export function fetchEnergyMeter() {
    return apiFetch(url('/energy/meter'))
}
// → { meter, token }: het token is enkel hier zichtbaar en gaat naar de kassa-app
export function claimEnergyMeter(readerName) {
    return post('/energy/meter/claim', { reader_name: readerName })
}

// ── Zaal sluiten: afsluit-checklist ─────────────────────────────────────────
export function openClosingChecklist() {
    return post('/closing-checklist/open')
}
export function setClosingCheck(runId, checkId, checked) {
    return post(`/closing-checklist/${runId}/checks/${checkId}`, { checked })
}
export function completeClosingChecklist(runId, notes) {
    return post(`/closing-checklist/${runId}/complete`, { notes })
}
