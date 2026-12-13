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

pub fn case_number(value: &str) -> Option<(u32, u32)> {
    let mut normalized = String::new();
    let mut separator = false;
    for c in value.trim().chars() {
        if c.is_whitespace() || matches!(c, '/' | '—' | '–') {
            if !separator {
                normalized.push('-');
            }
            separator = true;
        } else {
            normalized.push(c);
            separator = false;
        }
    }
    let (rit, year) = normalized.split_once('-')?;
    if !(1..=6).contains(&rit.len())
        || year.len() != 4
        || !rit.bytes().chain(year.bytes()).all(|b| b.is_ascii_digit())
    {
        return None;
    }
    Some((rit.parse().ok()?, year.parse().ok()?))
}

pub struct ListQuery {
    pub field: &'static str,
    pub desc: bool,
    pub size: u32,
    pub page: u32,
    pub search: String,
    pub filter: String,
}
impl ListQuery {
    pub fn new(raw: &str, default: &'static str, columns: &[&'static str], desc: bool) -> Self {
        let params: std::collections::HashMap<_, _> =
            form_urlencoded::parse(raw.as_bytes()).collect();
        let get = |key: &str| params.get(key).map(|s| s.as_ref()).unwrap_or("");
        let field = columns
            .iter()
            .copied()
            .find(|c| *c == get("sortField"))
            .unwrap_or(default);
        let size = get("perPage")
            .parse()
            .ok()
            .filter(|n| matches!(n, 10 | 25 | 50 | 100))
            .unwrap_or(10);
        let page = get("page").parse::<u32>().unwrap_or(1).clamp(1, 1_000_000);
        let search = get("search").chars().take(100).collect();
        let filter = get(if default == "fecha_decision" {
            "filtroInstancia"
        } else {
            "filtroInstitucion"
        })
        .to_owned();
        let desc = match get("sortDirection") {
            "asc" => false,
            "desc" => true,
            _ => desc,
        };
        Self {
            field,
            desc,
            size,
            page,
            search,
            filter,
        }
    }
    pub fn pattern(&self) -> String {
        format!(
            "%{}%",
            self.search
                .replace('\\', "\\\\")
                .replace('%', "\\%")
                .replace('_', "\\_")
        )
    }
}
