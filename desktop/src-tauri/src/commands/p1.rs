// HomeWizard P1-meter (stroom en gas) in het lokale netwerk, elke minuut uitgelezen op de achtergrond.
//
// PlayDrive draait in de cloud en kan de meter niet bereiken; de kassa-app wel. Anders dan bij de
// stekkers (dirigera.rs) loopt het uitlezen hier in de app zelf en niet in de frontdesk-pagina: zo gaat
// het door als er niemand ingelogd is of een ander scherm openstaat, ook 's nachts.
//
//   frontdesk (Zaal → tandwiel → Energiemeter)  p1_read   meter testen
//                                               p1_start  deze kassa leest de meter uit (host + token)
//                                               p1_status toestand tonen
//   achtergrond: meter → POST <playdrive>/api/energy/v1/readings (Bearer-token)
//
// API van de meter (lokaal, v1): GET http://<ip>/api/v1/data. In de HomeWizard-app moet bij de meter
// "Lokale API" aanstaan. Velden die de slimme meter niet kent ontbreken in het antwoord.
//
// Geen internet: metingen blijven in het geheugen (max. 24 uur) en gaan mee zodra het weer lukt.

use super::config::{build_base_url, load_desktop_config_from_disk, normalize_desktop_config};
use serde::{Deserialize, Serialize};
use serde_json::Value;
use std::collections::VecDeque;
use std::fs;
use std::path::PathBuf;
use std::sync::Mutex;
use std::time::{Duration, SystemTime, UNIX_EPOCH};
use tauri::{AppHandle, Manager, State};

const INTERVAL_SECS: u64 = 60;
const MAX_BUFFER: usize = 24 * 60;
const MAX_BATCH: usize = 300;

/// Bewaard in de app-configmap. Het token kan enkel metingen doorsturen.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(rename_all = "camelCase")]
pub struct P1Config {
    pub host: String,
    pub token: String,
}

#[derive(Debug, Clone, Serialize, PartialEq)]
pub struct Reading {
    pub at: u64,
    pub power_w: Option<f64>,
    pub import_kwh: Option<f64>,
    pub export_kwh: Option<f64>,
    pub gas_m3: Option<f64>,
    pub gas_at: Option<String>,
}

/// Tweede slot: één ronde tegelijk (p1_start en de achtergrond delen dezelfde wachtrij).
#[derive(Default)]
pub struct P1State(Mutex<Inner>, tauri::async_runtime::Mutex<()>);

#[derive(Default)]
struct Inner {
    config: Option<P1Config>,
    buffer: VecDeque<Reading>,
    last: Option<Reading>,
    last_sent_at: Option<u64>,
    meter_error: Option<String>,
    send_error: Option<String>,
}

#[derive(Debug, Serialize)]
#[serde(rename_all = "camelCase")]
pub struct P1Status {
    /// deze kassa leest de meter uit
    pub active: bool,
    pub last_read_at: Option<u64>,
    pub power_w: Option<f64>,
    pub last_sent_at: Option<u64>,
    /// metingen die nog naar PlayDrive moeten
    pub waiting: usize,
    pub meter_error: Option<String>,
    pub send_error: Option<String>,
}

/// Meting zoals p1_read ze aan de frontdesk geeft.
#[derive(Debug, Serialize)]
#[serde(rename_all = "camelCase")]
pub struct P1Preview {
    pub power_w: Option<f64>,
    pub import_kwh: Option<f64>,
    pub gas_m3: Option<f64>,
}

enum SendError {
    /// token ingetrokken: een andere kassa leest de meter uit
    Revoked,
    /// PlayDrive weigert deze metingen (422): opnieuw sturen helpt niet
    Rejected(String),
    Other(String),
}

fn unix_now() -> u64 {
    SystemTime::now().duration_since(UNIX_EPOCH).map(|d| d.as_secs()).unwrap_or(0)
}

fn client() -> Result<reqwest::Client, String> {
    reqwest::Client::builder()
        .timeout(Duration::from_secs(15))
        .connect_timeout(Duration::from_secs(5))
        .build()
        .map_err(|e| format!("HTTP-client starten mislukt: {e}"))
}

/// Enkel IP-adres of hostnaam (geen schema, poort of pad).
fn data_url(host: &str) -> Result<String, String> {
    let host = host.trim();
    let valid = !host.is_empty()
        && host.len() <= 255
        && host.chars().all(|c| c.is_ascii_alphanumeric() || c == '.' || c == '-');
    if !valid {
        return Err(format!("Ongeldig adres voor de energiemeter: {host}"));
    }
    Ok(format!("http://{host}/api/v1/data"))
}

/// Antwoord van de meter omzetten; None als er geen stroomgegevens in zitten.
fn parse_reading(body: &Value, at: u64) -> Option<Reading> {
    let num = |key: &str| body.get(key).and_then(Value::as_f64);
    // Oudere firmware geeft enkel de tarieven (dag/nacht) en geen totaal.
    let total = |key: &str, tariffs: &str| {
        num(key).or_else(|| {
            let parts: Vec<f64> = (1..=4).filter_map(|t| num(&format!("{tariffs}_t{t}_kwh"))).collect();
            if parts.is_empty() { None } else { Some(parts.iter().sum()) }
        })
    };

    let power_w = num("active_power_w");
    let import_kwh = total("total_power_import_kwh", "total_power_import");
    if power_w.is_none() && import_kwh.is_none() {
        return None;
    }

    // Gas: de lijst "external" is de nieuwe plaats, total_gas_m3 verdwijnt op termijn. Na een
    // meterwissel kunnen er twee gasmeters in staan: de recentste telt.
    let stamp = |v: Option<&Value>| match v {
        Some(Value::Number(n)) => Some(format!("{:0>12}", n.to_string())),
        Some(Value::String(s)) => Some(s.clone()),
        _ => None,
    };
    let external = body
        .get("external")
        .and_then(Value::as_array)
        .into_iter()
        .flatten()
        .filter(|m| m.get("type").and_then(Value::as_str) == Some("gas_meter"))
        .filter_map(|m| Some((m.get("value")?.as_f64()?, stamp(m.get("timestamp")))))
        .max_by(|a, b| a.1.cmp(&b.1));
    let (gas_m3, gas_at) = match external {
        Some((value, at)) => (Some(value), at),
        None => (num("total_gas_m3"), stamp(body.get("gas_timestamp"))),
    };

    Some(Reading {
        at,
        power_w,
        import_kwh,
        export_kwh: total("total_power_export_kwh", "total_power_export"),
        gas_at: if gas_m3.is_some() { gas_at } else { None },
        gas_m3,
    })
}

async fn read_meter(http: &reqwest::Client, host: &str) -> Result<Reading, String> {
    let response = http.get(data_url(host)?).send().await.map_err(|e| {
        if e.is_timeout() || e.is_connect() {
            format!("Energiemeter {host} niet bereikbaar. Zit hij in hetzelfde netwerk als de kassa?")
        } else {
            format!("Energiemeter {host}: {e}")
        }
    })?;

    let status = response.status();
    if status == reqwest::StatusCode::FORBIDDEN {
        return Err("De meter weigert de toegang. Zet \"Lokale API\" aan in de HomeWizard-app (Instellingen → Meters → de P1-meter).".into());
    }
    if !status.is_success() {
        return Err(format!("Energiemeter {host}: uitlezen mislukt ({status})."));
    }

    let body: Value = response.json().await.map_err(|e| format!("Onverwacht antwoord van {host}: {e}"))?;
    parse_reading(&body, unix_now()).ok_or_else(|| format!("{host} geeft geen stroomgegevens. Is dit de P1-meter?"))
}

/// → adres van de meter volgens de backoffice
async fn send(
    http: &reqwest::Client,
    url: &str,
    token: &str,
    readings: &[Reading],
    error: Option<&str>,
) -> Result<Option<String>, SendError> {
    let response = http
        .post(url)
        .bearer_auth(token)
        .header("Accept", "application/json")
        .json(&serde_json::json!({ "readings": readings, "error": error }))
        .send()
        .await
        .map_err(|e| SendError::Other(format!("PlayDrive niet bereikbaar: {e}")))?;

    let status = response.status();
    if status == reqwest::StatusCode::UNAUTHORIZED {
        return Err(SendError::Revoked);
    }
    if status == reqwest::StatusCode::UNPROCESSABLE_ENTITY {
        return Err(SendError::Rejected(format!("PlayDrive weigerde de metingen ({status}).")));
    }
    if !status.is_success() {
        return Err(SendError::Other(format!("PlayDrive gaf een fout ({status}).")));
    }

    let body: Value = response.json().await.unwrap_or(Value::Null);
    Ok(body.get("host").and_then(Value::as_str).map(String::from))
}

fn config_path(app: &AppHandle) -> Result<PathBuf, String> {
    app.path()
        .app_config_dir()
        .map(|dir| dir.join("p1-meter.json"))
        .map_err(|e| format!("App config directory niet beschikbaar: {e}"))
}

fn save_config(app: &AppHandle, config: &P1Config) -> Result<(), String> {
    let path = config_path(app)?;
    if let Some(parent) = path.parent() {
        fs::create_dir_all(parent).map_err(|e| format!("Config map aanmaken mislukt: {e}"))?;
    }
    let text = serde_json::to_string_pretty(config).map_err(|e| e.to_string())?;
    fs::write(&path, text).map_err(|e| format!("Instelling van de energiemeter bewaren mislukt: {e}"))
}

fn load_config(app: &AppHandle) -> Option<P1Config> {
    let text = fs::read_to_string(config_path(app).ok()?).ok()?;
    serde_json::from_str(&text).ok()
}

fn ingest_url(app: &AppHandle) -> Result<String, String> {
    let config = load_desktop_config_from_disk(app)?.ok_or("Deze kassa is nog niet ingesteld.")?;
    let base = build_base_url(&normalize_desktop_config(config))?;
    Ok(format!("{}/api/energy/v1/readings", base.as_str().trim_end_matches('/')))
}

/// Eén ronde: meter uitlezen en alles wat klaarstaat doorsturen.
async fn tick(app: &AppHandle, http: &reqwest::Client) {
    let state = app.state::<P1State>();
    let _busy = state.1.lock().await;
    let Some(config) = state.0.lock().unwrap().config.clone() else { return };

    let result = read_meter(http, &config.host).await;
    {
        let mut inner = state.0.lock().unwrap();
        // Ondertussen aan een andere kassa of met een nieuw token gekoppeld: deze ronde vervalt.
        if inner.config.as_ref().map(|c| &c.token) != Some(&config.token) {
            return;
        }
        match result {
            Ok(reading) => {
                inner.last = Some(reading.clone());
                inner.meter_error = None;
                inner.buffer.push_back(reading);
                while inner.buffer.len() > MAX_BUFFER {
                    inner.buffer.pop_front();
                }
            }
            Err(e) => inner.meter_error = Some(e),
        }
    }

    let url = match ingest_url(app) {
        Ok(url) => url,
        Err(e) => {
            state.0.lock().unwrap().send_error = Some(e);
            return;
        }
    };

    // Ook zonder nieuwe meting contact maken: zo ziet de backoffice dat de meter onbereikbaar is.
    loop {
        let (batch, error) = {
            let inner = state.0.lock().unwrap();
            let batch: Vec<Reading> = inner.buffer.iter().take(MAX_BATCH).cloned().collect();
            (batch, inner.meter_error.clone())
        };
        let outcome = send(http, &url, &config.token, &batch, error.as_deref()).await;

        let mut inner = state.0.lock().unwrap();
        if inner.config.as_ref().map(|c| &c.token) != Some(&config.token) {
            return;
        }
        match outcome {
            Ok(host) => {
                inner.buffer.drain(..batch.len());
                inner.last_sent_at = Some(unix_now());
                inner.send_error = None;
                if let Some(host) = host.filter(|h| *h != config.host && data_url(h).is_ok()) {
                    let updated = P1Config { host, token: config.token.clone() };
                    if let Err(e) = save_config(app, &updated) {
                        eprintln!("[p1] {e}");
                    }
                    inner.config = Some(updated);
                }
                if inner.buffer.is_empty() {
                    return;
                }
            }
            Err(SendError::Revoked) => {
                if let Ok(path) = config_path(app) {
                    let _ = fs::remove_file(path);
                }
                *inner = Inner {
                    send_error: Some("Deze kassa leest de energiemeter niet meer uit (losgekoppeld of overgenomen).".into()),
                    ..Inner::default()
                };
                return;
            }
            Err(SendError::Rejected(e)) => {
                inner.buffer.drain(..batch.len());
                inner.send_error = Some(e);
                return;
            }
            Err(SendError::Other(e)) => {
                inner.send_error = Some(e);
                return;
            }
        }
    }
}

/// Bij het opstarten van de app: verder uitlezen als deze kassa de meter al had.
pub fn spawn_reader(app: AppHandle) {
    app.state::<P1State>().0.lock().unwrap().config = load_config(&app);

    tauri::async_runtime::spawn(async move {
        let http = match client() {
            Ok(http) => http,
            Err(e) => {
                eprintln!("[p1] {e}");
                app.state::<P1State>().0.lock().unwrap().meter_error = Some(e);
                return;
            }
        };
        loop {
            tick(&app, &http).await;
            // Gelijk met de klok, zodat er per minuut precies één meting is.
            tokio::time::sleep(Duration::from_secs(INTERVAL_SECS - unix_now() % INTERVAL_SECS)).await;
        }
    });
}

#[tauri::command]
pub async fn p1_read(host: String) -> Result<P1Preview, String> {
    let r = read_meter(&client()?, host.trim()).await?;
    Ok(P1Preview { power_w: r.power_w, import_kwh: r.import_kwh, gas_m3: r.gas_m3 })
}

/// Deze kassa leest vanaf nu de meter uit; meteen een eerste ronde.
#[tauri::command]
pub async fn p1_start(app: AppHandle, host: String, token: String) -> Result<P1Status, String> {
    data_url(&host)?;
    let config = P1Config { host: host.trim().to_string(), token: token.trim().to_string() };
    if config.token.is_empty() {
        return Err("Token ontbreekt.".into());
    }
    save_config(&app, &config)?;
    *app.state::<P1State>().0.lock().unwrap() = Inner { config: Some(config), ..Inner::default() };

    tick(&app, &client()?).await;
    Ok(p1_status(app.state::<P1State>()))
}

#[tauri::command]
pub fn p1_status(state: State<'_, P1State>) -> P1Status {
    let inner = state.0.lock().unwrap();
    P1Status {
        active: inner.config.is_some(),
        last_read_at: inner.last.as_ref().map(|r| r.at),
        power_w: inner.last.as_ref().and_then(|r| r.power_w),
        last_sent_at: inner.last_sent_at,
        waiting: inner.buffer.len(),
        meter_error: inner.meter_error.clone(),
        send_error: inner.send_error.clone(),
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    #[test]
    fn host_validation() {
        assert_eq!(data_url(" 192.168.1.60 ").unwrap(), "http://192.168.1.60/api/v1/data");
        assert!(data_url("http://1.2.3.4").is_err());
        assert!(data_url("1.2.3.4/x").is_err());
        assert!(data_url("").is_err());
    }

    #[test]
    fn reads_power_totals_and_latest_external_gas_meter() {
        let r = parse_reading(&json!({
            "active_power_w": -543.2,
            "total_power_import_kwh": 13779.338,
            "total_power_import_t1_kwh": 10830.511,
            "total_power_export_kwh": 12.5,
            "total_gas_m3": 1.0,
            "gas_timestamp": 210606140010u64,
            "external": [
                { "unique_id": "old", "type": "gas_meter", "timestamp": 230101000000u64, "value": 5.0, "unit": "m3" },
                { "unique_id": "new", "type": "gas_meter", "timestamp": 261222115500u64, "value": 2569.646, "unit": "m3" },
                { "unique_id": "w", "type": "water_meter", "timestamp": 261222120000u64, "value": 9.0, "unit": "m3" }
            ]
        }), 42).unwrap();
        assert_eq!(r.at, 42);
        assert_eq!(r.power_w, Some(-543.2));
        assert_eq!(r.import_kwh, Some(13779.338));
        assert_eq!(r.export_kwh, Some(12.5));
        assert_eq!(r.gas_m3, Some(2569.646));
        assert_eq!(r.gas_at.as_deref(), Some("261222115500"));
    }

    #[test]
    fn falls_back_to_tariffs_and_old_gas_fields() {
        let r = parse_reading(&json!({
            "total_power_import_t1_kwh": 10.5, "total_power_import_t2_kwh": 20.25,
            "total_gas_m3": 7.5, "gas_timestamp": 261222115500u64
        }), 1).unwrap();
        assert_eq!(r.import_kwh, Some(30.75));
        assert_eq!(r.export_kwh, None);
        assert_eq!(r.gas_m3, Some(7.5));
        assert_eq!(r.gas_at.as_deref(), Some("261222115500"));
    }

    #[test]
    fn works_without_gas_and_rejects_other_devices() {
        let r = parse_reading(&json!({ "active_power_w": 100 }), 1).unwrap();
        assert_eq!((r.gas_m3, r.gas_at), (None, None));
        assert!(parse_reading(&json!({ "wifi_ssid": "x" }), 1).is_none());
    }
}
