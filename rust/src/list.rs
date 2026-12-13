use super::*;
use sqlx::{MySql, QueryBuilder};
const CONTACTS: [&str; 5] = [
    "nombre_completo",
    "institucion",
    "telefono1",
    "telefono2",
    "email",
];
const CASES: [&str; 9] = [
    "rit",
    "ano",
    "ruc",
    "nombre_partes",
    "materia",
    "fecha_decision",
    "glosa_decision",
    "juez",
    "instancia",
];
const INSTITUTIONS: [&str; 11] = [
    "4toTOPSTGO",
    "Gendarmeria",
    "Fiscalia",
    "CAPJ",
    "Zonal STGO",
    "Defensoria",
    "Min. Interior",
    "C.D. Estado",
    "Defensores Privados",
    "PDI/Carabineros",
    "SML",
];
fn option(value: &str, label: &str, current: &str) -> String {
    format!(
        "<option value=\"{}\"{}>{}</option>",
        escape(value),
        if value == current { " selected" } else { "" },
        escape(label)
    )
}
pub async fn show(req: Request, cases: bool) -> Result<String, sqlx::Error> {
    let db = pool().ok_or(sqlx::Error::PoolClosed)?;
    let (title, key, default, columns, source, labels): (_, _, _, &[&str], _, &[&str]) = if cases {
        (
            "Buscador de sentencias",
            "filtroInstancia",
            "fecha_decision",
            &CASES,
            "buscadorsentencias WHERE 1=1",
            &[
                "RIT",
                "Año",
                "RUC",
                "Partes",
                "Materia",
                "Fecha",
                "Decisión",
                "Juez",
                "Instancia",
            ],
        )
    } else {
        (
            "Guías telefónicas",
            "filtroInstitucion",
            "nombre_completo",
            &CONTACTS,
            "guias WHERE deleted_at IS NULL",
            &["Nombre", "Institución", "Teléfono 1", "Teléfono 2", "Email"],
        )
    };
    let mut q = ListQuery::new(
        req.uri().query().unwrap_or_default(),
        default,
        columns,
        cases,
    );
    let choices: Vec<(String, String)> = if cases {
        q.search = q.search.trim().into();
        sqlx::query_scalar::<_,String>("SELECT DISTINCT instancia FROM buscadorsentencias WHERE instancia IS NOT NULL AND instancia<>'' ORDER BY instancia").fetch_all(db).await?.into_iter().map(|s|(s.clone(),s)).collect()
    } else {
        INSTITUTIONS
            .iter()
            .enumerate()
            .map(|(i, label)| ((i + 1).to_string(), label.to_string()))
            .collect()
    };
    if !choices.iter().any(|(v, _)| v == &q.filter) {
        q.filter.clear();
    }
    // Solo las constantes anteriores pueden proporcionar identificadores SQL.
    let projection = columns
        .iter()
        .map(|name| match *name {
            "fecha_decision" => "DATE_FORMAT(fecha_decision,'%d-%m-%Y')".into(),
            "rit" | "ano" => format!("CAST({name} AS CHAR)"),
            _ => name.to_string(),
        })
        .collect::<Vec<_>>()
        .join(",");
    let mut sql = QueryBuilder::<MySql>::new(format!(
        "SELECT {projection}, COUNT(*) OVER() FROM {source}"
    ));
    if !q.filter.is_empty() {
        sql.push(if cases {
            " AND instancia="
        } else {
            " AND institucion="
        })
        .push_bind(&q.filter);
    }
    if let Some((rit, year)) = case_number(&q.search).filter(|_| cases) {
        sql.push(" AND rit=")
            .push_bind(rit)
            .push(" AND ano=")
            .push_bind(year);
    } else if !q.search.is_empty() {
        sql.push(" AND (");
        for (i, column) in columns
            .iter()
            .filter(|c| **c != "fecha_decision")
            .enumerate()
        {
            if i != 0 {
                sql.push(" OR ");
            }
            sql.push(*column).push(" LIKE ").push_bind(q.pattern());
        }
        sql.push(")");
    }
    let direction = if q.desc { "desc" } else { "asc" };
    sql.push(" ORDER BY ")
        .push(q.field)
        .push(" ")
        .push(direction)
        .push(",id LIMIT ")
        .push_bind(q.size)
        .push(" OFFSET ")
        .push_bind((q.page - 1) * q.size);
    let rows = sql.build().fetch_all(db).await?;
    let total = rows
        .first()
        .map(|r| r.try_get::<i64, _>(columns.len()))
        .transpose()?
        .unwrap_or(0);
    let mut html = format!(
        r#"<h1>{title}</h1><form><label>Buscar <input type="search" maxlength="100" name="search" value="{}"></label><label>{} <select name="{key}"><option value="">Todas</option>"#,
        escape(&q.search),
        if cases { "Instancia" } else { "Institución" }
    );
    for (v, label) in &choices {
        html.push_str(&option(v, label, &q.filter));
    }
    html.push_str("</select></label><label>Mostrar <select name=perPage>");
    for n in ["10", "25", "50", "100"] {
        html.push_str(&option(n, n, &q.size.to_string()));
    }
    html.push_str("</select></label><label>Ordenar por <select name=sortField>");
    for (field, label) in columns.iter().zip(labels) {
        html.push_str(&option(field, label, q.field));
    }
    html.push_str(&format!("</select></label><label>Orden <select name=sortDirection>{}{}</select></label><button>Buscar</button><a href=\"{}\">Limpiar filtros</a></form><p>{total} resultados</p><section><table><thead><tr>",option("asc","Ascendente",direction),option("desc","Descendente",direction),if cases{"/buscadorsentencias"}else{"/guiastelefonicas"}));
    for label in labels {
        html.push_str(&format!("<th>{label}</th>"));
    }
    html.push_str("</tr></thead><tbody>");
    for row in rows {
        html.push_str("<tr>");
        for (i, field) in columns.iter().enumerate() {
            let v = row.try_get::<Option<String>, _>(i)?.unwrap_or_default();
            let text = escape(&v);
            let cell = match *field {
                "institucion" => choices
                    .iter()
                    .find(|(k, _)| k == &v)
                    .map(|(_, label)| escape(label))
                    .unwrap_or_else(|| "—".into()),
                "telefono1" | "telefono2" if !v.is_empty() => format!(
                    "<a href=\"tel:{}\">{text}</a>",
                    text.replace(char::is_whitespace, "")
                ),
                "email" if !v.is_empty() => format!("<a href=\"mailto:{text}\">{text}</a>"),
                _ => text,
            };
            html.push_str(&format!("<td>{cell}</td>"));
        }
        html.push_str("</tr>");
    }
    html.push_str("</tbody></table></section><nav>");
    let params = form_urlencoded::Serializer::new(String::new())
        .append_pair("search", &q.search)
        .append_pair(key, &q.filter)
        .append_pair("sortField", q.field)
        .append_pair("sortDirection", direction)
        .append_pair("perPage", &q.size.to_string())
        .finish();
    for (page, label) in [(q.page - 1, "Anterior"), (q.page + 1, "Siguiente")] {
        if page > 0 && (page < q.page || i64::from(q.page * q.size) < total) {
            html.push_str(&format!(
                "<a href=\"?{}&amp;page={page}\">{label}</a> ",
                escape(&params)
            ));
        }
    }
    Ok(html + "</nav>")
}
