use chrono::{Datelike, NaiveDate, NaiveDateTime, TimeZone};
use chrono_tz::America::Santiago;
use url::Url;

pub fn celebrate(born: NaiveDate, year: i32) -> NaiveDate {
    born.with_year(year)
        .unwrap_or_else(|| NaiveDate::from_ymd_opt(year, 2, 28).unwrap())
}

pub fn selected(query: &str, today: NaiveDate) -> NaiveDate {
    let mut dates = form_urlencoded::parse(query.as_bytes())
        .filter(|(key, _)| key == "fecha" || key.starts_with("fecha["));
    let Some((key, value)) = dates.next() else {
        return today;
    };
    if key != "fecha" || dates.next().is_some() || value.len() != 10 {
        return today;
    }
    value
        .parse::<NaiveDate>()
        .ok()
        .filter(|d| d.to_string() == value && (1000..=9999).contains(&d.year()))
        .unwrap_or(today)
}

// El salto de septiembre en Santiago puede suprimir la medianoche.
pub fn bounds(day: NaiveDate) -> (NaiveDateTime, NaiveDateTime) {
    let start = |d: NaiveDate| {
        (0..24)
            .find_map(|h| {
                Santiago
                    .from_local_datetime(&d.and_hms_opt(h, 0, 0)?)
                    .earliest()
            })
            .unwrap()
            .naive_utc()
    };
    (start(day), start(day.succ_opt().unwrap()))
}

pub fn escape(text: &str) -> String {
    text.replace('&', "&amp;")
        .replace('<', "&lt;")
        .replace('>', "&gt;")
        .replace('"', "&quot;")
        .replace('\'', "&#39;")
}

pub fn safe_link(raw: &str) -> Option<(Url, bool)> {
    let url = Url::parse(raw).ok()?;
    if !matches!(url.scheme(), "http" | "https")
        || !url.username().is_empty()
        || url.password().is_some()
    {
        return None;
    }
    let internal = url.host_str()?.ends_with(".pjud");
    Some((url, internal))
}

pub fn document(raw: &str) -> Option<(String, String)> {
    let path = raw.trim_start_matches('/');
    if path.contains(['%', '?', '#', '\\'])
        || path.chars().any(char::is_control)
        || path.split('/').any(|p| matches!(p, "" | "." | ".."))
    {
        return None;
    }
    let ext = std::path::Path::new(path)
        .extension()
        .and_then(|e| e.to_str())
        .unwrap_or_default()
        .to_ascii_lowercase();
    let label = match ext.as_str() {
        "doc" | "docx" | "odt" => "Word".into(),
        "xls" | "xlsx" | "ods" | "csv" => "Excel".into(),
        "ppt" | "pptx" => "PowerPoint".into(),
        "jpg" | "jpeg" | "png" | "webp" => "Imagen".into(),
        _ => ext.to_uppercase(),
    };
    let mut url = Url::parse("https://local.invalid/storage/").ok()?;
    url.path_segments_mut()
        .ok()?
        .pop_if_empty()
        .extend(path.split('/'));
    Some((url.path().into(), label))
}
