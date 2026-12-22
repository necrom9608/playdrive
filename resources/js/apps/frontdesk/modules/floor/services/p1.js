// HomeWizard P1-meter via de kassa-app (Tauri). Het uitlezen zelf loopt op de achtergrond in de app;
// de frontdesk start het enkel en toont de toestand.
// Rust-kant: desktop/src-tauri/src/commands/p1.rs
async function invoke(command, args) {
    const module = await import('@tauri-apps/api/core')
    return module.invoke(command, args)
}

/** Meter testen → { powerW, importKwh, gasM3 } */
export function readMeter(host) {
    return invoke('p1_read', { host })
}

/** Deze kassa leest vanaf nu de meter uit → status */
export function startReader(host, token) {
    return invoke('p1_start', { host, token })
}

/** → { active, lastReadAt, powerW, lastSentAt, waiting, meterError, sendError } */
export function readerStatus() {
    return invoke('p1_status')
}

/** Naam van deze kassa, zoals ingesteld in de app. */
export async function deviceName() {
    try {
        return (await invoke('load_desktop_config'))?.deviceName || ''
    } catch {
        return ''
    }
}
