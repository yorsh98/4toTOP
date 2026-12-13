mod list;
use chrono::{Datelike, Utc};
use chrono_tz::America::Santiago;
use cuarto_top::*;
use laravel::{
    Application,
    http::{Next, middleware},
    prelude::*,
};
use sqlx::{MySqlPool, Row, mysql::MySqlPoolOptions};
use std::{process::ExitCode, sync::OnceLock, time::Duration};
static DB: OnceLock<MySqlPool> = OnceLock::new();
fn pool() -> Option<&'static MySqlPool> {
    if let Some(p) = DB.get() {
        return Some(p);
    }
    let p = MySqlPoolOptions::new()
        .max_connections(5)
        .acquire_timeout(Duration::from_secs(4))
        .connect_lazy(&std::env::var("TOP_READ_URL").ok()?)
        .ok()?;
    Some(DB.get_or_init(|| p))
}
#[middleware]
async fn headers(request: Request, next: Next) -> Response {
    let secure = request.is_secure();
    let mut r = next.run(request).await;
    for (key, value) in [
        ("cache-control", "private, no-store"),
        ("x-frame-options", "SAMEORIGIN"),
        ("x-content-type-options", "nosniff"),
        ("referrer-policy", "strict-origin-when-cross-origin"),
        (
            "permissions-policy",
            "camera=(), microphone=(), geolocation=()",
        ),
        (
            "content-security-policy",
            "base-uri 'self'; frame-ancestors 'self'; form-action 'self'; object-src 'none'",
        ),
        ("cross-origin-resource-policy", "same-origin"),
        ("cross-origin-opener-policy", "same-origin"),
        (
            "cross-origin-embedder-policy",
            if std::env::var("TOP_COEP").as_deref() == Ok("1") {
                "require-corp"
            } else {
                "unsafe-none"
            },
        ),
    ] {
        r = r.with_header(key, value);
    }
    if secure {
        r = r.with_header("strict-transport-security", "max-age=31536000");
    }
    r
}
fn render(title: &str, body: Result<String, sqlx::Error>) -> Response {
    let Ok(content) = body else {
        return Response::new("Servicio temporalmente no disponible").with_status(503);
    };
    let css = if title == "Nuestros Cumpleañeros" {
        r#"<link rel="stylesheet" href="/css/cumpleanos.css">"#
    } else {
        include_str!("style.html")
    };
    Response::new(format!(r#"<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{title}</title>{css}</head><body><a class="back" href="/">‹ Atrás</a><main id="container">{content}</main></body></html>"#)).with_header("content-type","text/html; charset=utf-8")
}
const MONTHS: [&str; 12] = [
    "enero",
    "febrero",
    "marzo",
    "abril",
    "mayo",
    "junio",
    "julio",
    "agosto",
    "septiembre",
    "octubre",
    "noviembre",
    "diciembre",
];
fn today() -> chrono::NaiveDate {
    Utc::now().with_timezone(&Santiago).date_naive()
}
async fn birthdays() -> Result<String, sqlx::Error> {
    let now = today();
    let mut people=sqlx::query_as::<_,(String,chrono::NaiveDate)>("SELECT nombre,fecha_cumpleanos FROM funcionarios WHERE deleted_at IS NULL AND fecha_cumpleanos IS NOT NULL ORDER BY fecha_cumpleanos,nombre").fetch_all(pool().ok_or(sqlx::Error::PoolClosed)?).await?;
    people.sort_by_key(|(_, date)| celebrate(*date, now.year()));
    let mut html = String::from(
        r#"<div><img src="/img/cumpleanos/cumpleanos.png" id="Image1" alt="Cumpleaños"></div><table id="Table1"><thead><tr><th>NOMBRE</th><th>FECHA</th></tr></thead><tbody>"#,
    );
    for (name, born) in people {
        let day = celebrate(born, now.year());
        let class = if day == now { " class=\"today\"" } else { "" };
        html.push_str(&format!(
            "<tr{class}><td>{}</td><td>{:02} de {}</td></tr>",
            escape(&name),
            day.day(),
            MONTHS[day.month0() as usize]
        ));
    }
    Ok(html + "</tbody></table>")
}
async fn ttypp(request: Request) -> Result<String, sqlx::Error> {
    let now = today();
    let day = selected(request.uri().query().unwrap_or_default(), now);
    let (start, end) = bounds(day);
    let rows=sqlx::query("SELECT rit,ruc,tipo_audiencia,numero_dias,cantidad,modalidad,sala,encargada_ti_mp,encargada_ti_d,encargada_zoom,acta,jueces FROM ttypp_registros WHERE deleted_at IS NULL AND (fecha_asignacion=? OR (fecha_asignacion IS NULL AND created_at>=? AND created_at<?)) ORDER BY id DESC")
        .bind(day).bind(start).bind(end).fetch_all(pool().ok_or(sqlx::Error::PoolClosed)?).await?;
    let mut html = format!(
        r#"<h1>TTyPP</h1><p>Unidad de Testigos y Peritos</p><form><a href="?fecha={}">‹ Anterior</a><label>Fecha <input type="date" name="fecha" value="{day}"></label><button>Ver</button><a href="?fecha={now}">Hoy</a><a href="?fecha={}">Siguiente ›</a></form><section><table><caption>{} {} de {} de {}</caption><thead><tr><th>RIT</th><th>RUC</th><th>Tipo audiencia</th><th>Días</th><th>Cant.</th><th>Modalidad</th><th>Sala</th><th>Detalle</th></tr></thead><tbody>"#,
        day.pred_opt().unwrap(),
        day.succ_opt().unwrap(),
        [
            "Lunes",
            "Martes",
            "Miércoles",
            "Jueves",
            "Viernes",
            "Sábado",
            "Domingo"
        ][day.weekday().num_days_from_monday() as usize],
        day.day(),
        MONTHS[day.month0() as usize],
        day.year()
    );
    if rows.is_empty() {
        html.push_str("<tr><td colspan=\"8\">Sin registros para esta fecha.</td></tr>");
    }
    for row in rows {
        html.push_str("<tr>");
        let mut values = Vec::new();
        for i in 0..12 {
            let text = row.try_get::<Option<String>, _>(i)?.unwrap_or_default();
            values.push(if text.trim().is_empty() || text == "-" {
                "—".into()
            } else {
                escape(&text)
            });
        }
        for val in &values[..7] {
            html.push_str(&format!("<td>{val}</td>"));
        }
        html.push_str("<td><details><summary>Ver detalle</summary><dl>");
        for (label, val) in [
            "Encargada TI MP",
            "Encargada TI D",
            "Encargada Zoom",
            "Acta",
            "Jueces",
        ]
        .iter()
        .zip(&values[7..])
        {
            html.push_str(&format!("<dt>{label}</dt><dd>{val}</dd>"));
        }
        html.push_str("</dl></details></td></tr>");
    }
    Ok(html + "</tbody></table></section>")
}
async fn links() -> Result<String, sqlx::Error> {
    let rows = sqlx::query_as::<_, (String, String, String)>(
        "SELECT grupo,nombre,url FROM accesos_directos WHERE activo=1 ORDER BY orden,id",
    )
    .fetch_all(pool().ok_or(sqlx::Error::PoolClosed)?)
    .await?;
    let mut groups: Vec<(String, Vec<String>)> = vec![];
    for (group, name, raw) in rows {
        let Some((url, internal)) = safe_link(&raw) else {
            continue;
        };
        let badge = if internal {
            r#" · <span class="fo-badge--net">Solo red PJUD</span>"#
        } else {
            ""
        };
        let item = format!(
            r#"<li><a target="_blank" rel="noopener noreferrer" href="{}">{}</a> · {}{badge}</li>"#,
            escape(url.as_str()),
            escape(&name),
            escape(url.host_str().unwrap_or_default())
        );
        if let Some((_, items)) = groups.iter_mut().find(|(g, _)| g == &group) {
            items.push(item)
        } else {
            groups.push((group, vec![item]))
        }
    }
    let mut html = String::from("<h1>Accesos directos</h1>");
    if !groups.is_empty() {
        html.push_str(&filter(
            groups.iter().map(|g| g.1.len()).sum(),
            "Buscar un sistema o sitio",
            "acceso",
        ));
    }
    if groups.is_empty() {
        html.push_str("<p>Aún no hay accesos publicados.</p>");
    }
    for (group, items) in groups {
        html.push_str(&format!(
            "<section><h2>{} ({})</h2><ul>{}</ul></section>",
            escape(&group),
            items.len(),
            items.join("")
        ));
    }
    Ok(html)
}
fn main() -> ExitCode {
    Application::configure()
        .with_routing(|routing, _| {
            routing
                .routes(|route| {
                    route.get("/cumpleanos", async || {
                        render("Nuestros Cumpleañeros", birthdays().await)
                    });
                    route.get("/ttypp", async |req: Request| {
                        render("TTyPP", ttypp(req).await)
                    });
                    route.get("/doc", async || {
                        render("Documentos", documents("documento", "Documentos").await)
                    });
                    route.get("/proc", async || {
                        render(
                            "Procedimientos del tribunal",
                            documents("procedimiento", "Procedimientos del tribunal").await,
                        )
                    });
                    route.get("/guiastelefonicas", async |req: Request| {
                        render("Guías telefónicas", list::show(req, false).await)
                    });
                    route.get("/buscadorsentencias", async |req: Request| {
                        render("Buscador de sentencias", list::show(req, true).await)
                    });
                    route.get("/acc", async || render("Accesos directos", links().await));
                })
                .health("/up");
        })
        .with_middleware(|m, _| {
            m.append(headers);
        })
        .run()
}

fn filter(count: usize, label: &str, noun: &str) -> String {
    format!(
        r#"<div data-fo-filter-bar><label>{label} <input type="search"></label> <span aria-live="polite"><b data-fo-filter-count>{count}</b> {noun}{}</span></div>{}"#,
        if count == 1 { "" } else { "s" },
        include_str!("filter.html")
    )
}
async fn documents(category: &str, title: &str) -> Result<String, sqlx::Error> {
    let rows=sqlx::query_as::<_,(String,String)>("SELECT nombre,archivo FROM documentos WHERE categoria=? AND activo=1 AND publico=1 AND deleted_at IS NULL ORDER BY orden,id").bind(category).fetch_all(pool().ok_or(sqlx::Error::PoolClosed)?).await?;
    let items: Vec<_> = rows
        .into_iter()
        .filter_map(|(name, path)| {
            let (uri, label) = document(&path)?;
            Some(format!(
                r#"<li><a href="{}" target="_blank" rel="noopener noreferrer">{}</a> · {}</li>"#,
                escape(&uri),
                escape(&name),
                escape(&label)
            ))
        })
        .collect();
    if items.is_empty() {
        return Ok(format!(
            "<h1>{title}</h1><p>Aún no hay {category}s públicos. Se publican desde el backoffice, en Documentos.</p>"
        ));
    }
    Ok(format!(
        "<h1>{title}</h1>{}<section><ul>{}</ul></section>",
        filter(items.len(), &format!("Filtrar {category}s"), category),
        items.join("")
    ))
}
