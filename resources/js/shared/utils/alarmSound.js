// Alarmgeluid (tweetonige sirene) via Web Audio: geen geluidsbestand nodig.
// Browsers laten pas geluid toe na een klik of toets op de pagina; tot dan is alarmBlocked() true.
const TONES = [880, 660]
const TONE_SECONDS = 0.35
const ROUND_TONES = 4
const VOLUME = 0.4
const REPEAT_MS = 2500

let context = null
let timer = null
let playing = []
let onStateChange = null

function audio() {
    const AudioContextClass = window.AudioContext || window.webkitAudioContext
    if (!context && AudioContextClass) {
        context = new AudioContextClass()
        context.onstatechange = () => {
            // Geluid mag nu pas, terwijl het alarm al loopt: meteen laten klinken.
            if (timer) playAlarmOnce()
            onStateChange?.()
        }
    }
    return context
}

/** Oproepen bij een klik of toets: daarna mag het alarm op elk moment klinken. */
export async function unlockAlarm() {
    try {
        await audio()?.resume()
    } catch {
        // Geen geluidsuitgang: het alarm blijft zichtbaar.
    }
}

export function alarmBlocked() {
    return context?.state !== 'running'
}

/** Verwittigen als geluid mag of net niet meer mag (zie alarmBlocked); null = stoppen. */
export function watchAlarmState(callback) {
    onStateChange = callback
}

/** Eén ronde van het alarm. */
export function playAlarmOnce() {
    // Niet inplannen zolang geluid geblokkeerd is: anders klinken alle gemiste rondes later tegelijk.
    if (alarmBlocked()) return

    for (let i = 0; i < ROUND_TONES; i++) {
        const start = context.currentTime + i * TONE_SECONDS
        const end = start + TONE_SECONDS
        const oscillator = context.createOscillator()
        const gain = context.createGain()
        oscillator.type = 'square'
        oscillator.frequency.value = TONES[i % TONES.length]
        // Kort in- en uitfaden, anders tikt het bij elke toon.
        gain.gain.setValueAtTime(0, start)
        gain.gain.linearRampToValueAtTime(VOLUME, start + 0.02)
        gain.gain.setValueAtTime(VOLUME, end - 0.03)
        gain.gain.linearRampToValueAtTime(0, end)
        oscillator.connect(gain).connect(context.destination)
        oscillator.start(start)
        oscillator.stop(end)
        playing.push(oscillator)
        oscillator.onended = () => { playing = playing.filter(o => o !== oscillator) }
    }
}

/** Herhalen tot stopAlarm(). */
export function startAlarm() {
    if (timer) return
    playAlarmOnce()
    timer = window.setInterval(playAlarmOnce, REPEAT_MS)
}

export function stopAlarm() {
    window.clearInterval(timer)
    timer = null
    playing.forEach(o => o.stop())
    playing = []
}
