use chrono::NaiveDate;
use cuarto_top::*;
fn date(s: &str) -> NaiveDate {
    s.parse().unwrap()
}
#[test]
fn leap_birthday() {
    let born = date("1984-02-29");
    assert_eq!(celebrate(born, 2025), date("2025-02-28"));
    assert_eq!(celebrate(born, 2024), date("2024-02-29"));
}
#[test]
fn untrusted_date_falls_back() {
    let now = date("2025-03-03");
    for q in [
        "",
        "fecha[]=x",
        "fecha=2025-02-29",
        "fecha=2024-1-1",
        "fecha=2025-10-10&fecha=x",
        "fecha=2026-01-02%00",
        "fecha=0000-00-00",
        "fecha=%3Cscript%3E",
    ] {
        assert_eq!(selected(q, now), now, "{q}");
    }
    assert_eq!(selected("fecha=2024-02-29", now), date("2024-02-29"));
}
#[test]
fn dst_boundaries() {
    for (day, hours) in [("2025-09-07", 23), ("2025-04-05", 25), ("2025-06-01", 24)] {
        let (a, b) = bounds(date(day));
        assert_eq!((b - a).num_hours(), hours);
    }
}
#[test]
fn untrusted_text() {
    assert_eq!(escape("<i>'\"&"), "&lt;i&gt;&#39;&quot;&amp;");
}
#[test]
fn links() {
    for link in [
        "javascript:alert(1)",
        "file:///home",
        "//invalid",
        "https://user:pass@example.org",
        "data:text/plain,xx",
    ] {
        assert!(safe_link(link).is_none());
    }
    assert!(safe_link("https://example.pjud/path").unwrap().1);
    assert!(!safe_link("https://example.pjud.cl").unwrap().1);
}
#[test]
fn storage_paths() {
    for path in [
        "../.env",
        "%2e%2e/private",
        "a\\b",
        "x?y",
        "a//b",
        "x\n",
        "a/./b",
        "",
    ] {
        assert!(document(path).is_none(), "{path}");
    }
    assert_eq!(
        document("/doc/uno dos.docx").unwrap(),
        ("/storage/doc/uno%20dos.docx".into(), "Word".into())
    );
}
#[test]
fn exact_case_number() {
    for value in ["136/2025", "136 2025", "136—2025", "136–2025", "136-2025"] {
        assert_eq!(case_number(value), Some((136, 2025)));
    }
    for value in ["-2025", "1234567-2025", "1-202", "1-2025x", "1--2025"] {
        assert_eq!(case_number(value), None);
    }
}
#[test]
fn restrict_list_parameters() {
    let q = ListQuery::new(
        "sortField=rut&sortDirection=unknown&perPage=500&page=0&search=%25_",
        "nombre_completo",
        &["nombre_completo"],
        false,
    );
    assert_eq!(
        (q.field, q.desc, q.size, q.page),
        ("nombre_completo", false, 10, 1)
    );
    assert_eq!(q.pattern(), r"%\%\_%");
}
