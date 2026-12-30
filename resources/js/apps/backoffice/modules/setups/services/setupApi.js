import { apiFetch } from '../../../../../shared/services/api'

const BASE = '/api/backoffice'

// ── Speelplekken ────────────────────────────────────────────────────────────
export function fetchSetups() {
    return apiFetch(`${BASE}/setups`)
}
export function createSetup(payload) {
    return apiFetch(`${BASE}/setups`, { method: 'POST', body: JSON.stringify(payload) })
}
/** Banners automatisch zoeken voor een stukje speelplekken → {processed, remaining, last_id, statuses, setups} */
export function autoSetupBanners(payload = {}) {
    return apiFetch(`${BASE}/setups/auto-banners`, { method: 'POST', body: JSON.stringify(payload) })
}
export function updateSetup(id, payload) {
    return apiFetch(`${BASE}/setups/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
/** Zone hernoemen voor alle speelplekken erin; bestaande naam = samenvoegen. Lege naam = zonder zone. */
export function renameSetupZone(from, to) {
    return apiFetch(`${BASE}/setups/zones/rename`, { method: 'POST', body: JSON.stringify({ from, to }) })
}
export function reorderSetups(items) {
    return apiFetch(`${BASE}/setups/reorder`, { method: 'POST', body: JSON.stringify({ items }) })
}
export function regenerateSetupQr(id) {
    return apiFetch(`${BASE}/setups/${id}/regenerate-qr`, { method: 'POST' })
}
export function deleteSetup(id) {
    return apiFetch(`${BASE}/setups/${id}`, { method: 'DELETE' })
}

// ── Toestellen (kiosk, Playscope) ───────────────────────────────────────────
export function fetchVenueDevices() {
    return apiFetch(`${BASE}/venue-devices`)
}
export function claimVenueDevice(payload) {
    return apiFetch(`${BASE}/venue-devices/claim`, { method: 'POST', body: JSON.stringify(payload) })
}
export function updateVenueDevice(id, payload) {
    return apiFetch(`${BASE}/venue-devices/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function deleteVenueDevice(id) {
    return apiFetch(`${BASE}/venue-devices/${id}`, { method: 'DELETE' })
}
// Instellingen van een Playscope-toestel: { idle_minutes } (0 = uit, null = standaard 10)
export function updateVenueDeviceSettings(id, payload) {
    return apiFetch(`${BASE}/venue-devices/${id}/settings`, { method: 'PUT', body: JSON.stringify(payload) })
}
// Bediening op afstand (Playscope): opdrachten en hun status
export function fetchDeviceCommands(id) {
    return apiFetch(`${BASE}/venue-devices/${id}/commands`)
}
export function sendDeviceCommand(id, payload) {
    return apiFetch(`${BASE}/venue-devices/${id}/commands`, { method: 'POST', body: JSON.stringify(payload) })
}
// ── Playscope-tablets: games en alle tablets tegelijk ───────────────────────
export function fetchTabletGames() {
    return apiFetch(`${BASE}/tablet-games`)
}
export function createTabletGame(payload) {
    return apiFetch(`${BASE}/tablet-games`, { method: 'POST', body: JSON.stringify(payload) })
}
export function updateTabletGame(id, payload) {
    return apiFetch(`${BASE}/tablet-games/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function deleteTabletGame(id) {
    return apiFetch(`${BASE}/tablet-games/${id}`, { method: 'DELETE' })
}
/** Beeld van een tabletgame: slot = logo | background → de game */
export function uploadTabletGameArt(id, slot, file) {
    const body = new FormData()
    body.append('file', file)
    return apiFetch(`${BASE}/tablet-games/${id}/artwork/${slot}`, { method: 'POST', body })
}
export function deleteTabletGameArt(id, slot) {
    return apiFetch(`${BASE}/tablet-games/${id}/artwork/${slot}`, { method: 'DELETE' })
}
/** { game_id (null = wachtscherm), room, device_ids, pc_id } → { launched: [{device_id, name, seat, url}], games } */
export function launchTablets(payload) {
    return apiFetch(`${BASE}/tablet-games/launch`, { method: 'POST', body: JSON.stringify(payload) })
}
// Beheerpincode (Playscope: kioskmodus verlaten). pin = null wist de code.
export function updateDeviceAdminPin(pin) {
    return apiFetch(`${BASE}/venue-devices/admin-pin`, { method: 'PUT', body: JSON.stringify({ pin }) })
}

// ── Groepen met automatische rotatie (Playscope, bv. racers met TeknoParrot) ──
export function fetchDeviceGroups() {
    return apiFetch(`${BASE}/device-groups`)
}
export function createDeviceGroup(payload) {
    return apiFetch(`${BASE}/device-groups`, { method: 'POST', body: JSON.stringify(payload) })
}
export function updateDeviceGroup(id, payload) {
    return apiFetch(`${BASE}/device-groups/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function deleteDeviceGroup(id) {
    return apiFetch(`${BASE}/device-groups/${id}`, { method: 'DELETE' })
}
// Nu wisselen: naar game_id (moet in de afspeellijst staan) of de volgende
export function nextDeviceGroupGame(id, gameId = null) {
    return apiFetch(`${BASE}/device-groups/${id}/next`, { method: 'POST', body: JSON.stringify({ game_id: gameId }) })
}
export function pauseDeviceGroup(id, paused) {
    return apiFetch(`${BASE}/device-groups/${id}/pause`, { method: 'POST', body: JSON.stringify({ paused }) })
}

// ── Stroom (IKEA DIRIGERA): hubs, opstartgolven, stekker ↔ speelplek ────────
// Koppelen van een hub en de stekkers uitlezen gebeurt aan de kassa (Zaal → tandwiel).
export function fetchPower() {
    return apiFetch(`${BASE}/power`)
}
export function createPowerHub(payload) {
    return apiFetch(`${BASE}/power/hubs`, { method: 'POST', body: JSON.stringify(payload) })
}
export function updatePowerHub(id, payload) {
    return apiFetch(`${BASE}/power/hubs/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function unpairPowerHub(id) {
    return apiFetch(`${BASE}/power/hubs/${id}/unpair`, { method: 'POST' })
}
export function deletePowerHub(id) {
    return apiFetch(`${BASE}/power/hubs/${id}`, { method: 'DELETE' })
}
/** Speelplek aanmaken (of op naam koppelen) voor elke stekker zonder speelplek → {created, linked} */
export function createSetupsForPlugs(plugIds = null) {
    return apiFetch(`${BASE}/power/plugs/create-setups`, { method: 'POST', body: JSON.stringify(plugIds ? { plug_ids: plugIds } : {}) })
}
/** Stekkers over 3 golven verdelen volgens type speelplek → {counts: [pc, kasten, rest], waves} */
export function autoAssignPowerWaves() {
    return apiFetch(`${BASE}/power/plugs/auto-waves`, { method: 'POST' })
}
// { setup_id, power_wave_id, wave_order }
export function updatePowerPlug(id, payload) {
    return apiFetch(`${BASE}/power/plugs/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function deletePowerPlug(id) {
    return apiFetch(`${BASE}/power/plugs/${id}`, { method: 'DELETE' })
}
// { name, stagger_seconds, delay_after_seconds } → { waves }
export function createPowerWave(payload) {
    return apiFetch(`${BASE}/power/waves`, { method: 'POST', body: JSON.stringify(payload) })
}
export function updatePowerWave(id, payload) {
    return apiFetch(`${BASE}/power/waves/${id}`, { method: 'PUT', body: JSON.stringify(payload) })
}
export function deletePowerWave(id) {
    return apiFetch(`${BASE}/power/waves/${id}`, { method: 'DELETE' })
}
export function reorderPowerWaves(ids) {
    return apiFetch(`${BASE}/power/waves/reorder`, { method: 'POST', body: JSON.stringify({ ids }) })
}

// ── Eigen spellen (TubeGames, ORBLES, ...) op de toestellen ─────────────────
// Elke oproep geeft het volledige overzicht terug: { server, devices, games }
export function fetchOwnGames() {
    return apiFetch(`${BASE}/own-games`)
}
export function setOwnGameDevice(gameId, deviceId, wanted) {
    return apiFetch(`${BASE}/own-games/${gameId}/devices/${deviceId}`, { method: 'PUT', body: JSON.stringify({ wanted }) })
}
/** auto: nieuwe versies vanzelf naar alle aangevinkte toestellen; uit = vastgezet op de huidige versie */
export function setOwnGameAutoUpdate(gameId, auto) {
    return apiFetch(`${BASE}/own-games/${gameId}/auto-update`, { method: 'PUT', body: JSON.stringify({ auto }) })
}
export function setOwnGamesTestDevice(deviceId, test) {
    return apiFetch(`${BASE}/own-games/test-devices/${deviceId}`, { method: 'PUT', body: JSON.stringify({ test }) })
}
/** action: release (naar alle toestellen) | rollback (terug naar deze versie) | restore (toch weer gebruiken) */
export function ownGameBuild(gameId, action, build) {
    return apiFetch(`${BASE}/own-games/${gameId}/${action}`, { method: 'POST', body: JSON.stringify({ build }) })
}
