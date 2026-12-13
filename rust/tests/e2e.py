"""Run against isolated local PHP and Rust processes with synthetic data."""

import os, time, subprocess
from pathlib import Path
from urllib.parse import urlsplit
from contextlib import ExitStack
from urllib.request import urlopen
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
PHP = "http://127.0.0.1:8812"
BRIDGE = "http://127.0.0.1:8813"
RUST = "http://127.0.0.1:8811"
checks = {
    "/guiastelefonicas": (["Contacto Demo", "guia@example.test"], ["RUT-RESERVA"]),
    "/buscadorsentencias": (["Materia Demo", "Otra materia"], []),
    "/cumpleanos": (
        ["Febrero &lt;b&gt;demo&lt;/b&gt;", "Diciembre"],
        ["1984", "hidden@example.test", "Eliminado"],
    ),
    "/ttypp?fecha=2025-09-07": (
        ["RIT-DEMO", "Legado"],
        ["LimitePrevio", "SiguienteDia", "Eliminado", "Preferente"],
    ),
    "/doc": (
        ["Ficha Demo", "Word"],
        ["Privado", "interno.pdf", "Inactivo", "Eliminado", "Manual Demo"],
    ),
    "/proc": (["Manual Demo", "PDF"], ["Ficha Demo"]),
    "/acc": (["Sistema Demo", "Solo red PJUD"], ["Inactivo"]),
}


def stop(process):
    process.terminate()
    process.wait(timeout=10)


def start(stack, args, cwd, url):
    env = os.environ.copy()
    if url == RUST:
        env = {
            k: v
            for k, v in env.items()
            if k in ("PATH", "HOME", "APP_KEY", "TOP_READ_URL")
        }
        env["APP_URL"] = RUST
    if url == BRIDGE:
        env["TOP_RUST_READS"] = ",".join(path.split("?")[0][1:] for path in checks)
    proc = subprocess.Popen(args, cwd=cwd, env=env)
    stack.callback(stop, proc)
    for _ in range(60):
        if proc.poll() is not None:
            raise RuntimeError("El servidor terminó antes de la prueba")
        try:
            with urlopen(url + "/up", timeout=1) as res:
                if res.status == 200:
                    return
        except OSError:
            time.sleep(0.2)
    raise RuntimeError("Servidor no disponible")


with ExitStack() as stack:
    start(stack, ["php", "-S", "127.0.0.1:8812", "-t", "public"], ROOT, PHP)
    start(
        stack,
        ["target/debug/cuarto-top", "serve", "--host", "127.0.0.1", "--port", "8811"],
        ROOT / "rust",
        RUST,
    )
    start(stack, ["php", "-S", "127.0.0.1:8813", "-t", "public"], ROOT, BRIDGE)
    driver = stack.enter_context(sync_playwright())
    browser = driver.chromium.launch(executable_path=os.environ.get("CHROMIUM"))
    stack.callback(browser.close)
    page = browser.new_page()
    page.set_default_timeout(4000)

    def assets(route):
        path = urlsplit(route.request.url).path
        if route.request.url.startswith(RUST + "/") and path.startswith(
            ("/css/", "/img/", "/fonts/")
        ):
            response = page.request.get(PHP + path)
            assert response.ok, path
            route.fulfill(response=response)
        elif route.request.url.startswith((RUST + "/", PHP + "/")):
            route.continue_()
        else:
            route.abort()

    page.route(
        "**/*",
        assets,
    )
    for path, (expected, excluded) in checks.items():
        for host in (PHP, RUST, BRIDGE):
            response = page.request.get(host + path)
            assert response.status == 200, (host, path, response.status)
            html = response.text()
            for item in expected:
                assert item in html, (host, path, item)
            for item in excluded:
                assert item not in html, (host, path, item)
            assert response.headers["x-content-type-options"] == "nosniff"
            if host == BRIDGE:
                assert response.headers.get("x-top-renderer") == "rust", path
                assert "no-store" in response.headers["cache-control"]
            if host == RUST:
                assert "no-store" in response.headers["cache-control"]
                assert page.goto(host + path).ok
                if path == "/cumpleanos":
                    assert page.locator("#Image1").evaluate(
                        "img => img.naturalWidth > 0"
                    )
                    assert (
                        page.locator("#Table1").evaluate(
                            "t => getComputedStyle(t).borderRadius"
                        )
                        == "25px"
                    )
        print("Paridad de contenido", path, flush=True)
    page.goto(RUST + "/ttypp?fecha=2025-09-07")
    assert page.locator("tbody tr").count() == 2, page.locator("tbody").inner_text()
    assert page.locator("tbody tr").first.inner_text().startswith("RIT-DEMO")
    page.locator("summary").first.click()
    assert page.get_by_text("Juez <b>demo</b>").is_visible()
    page.get_by_text("Siguiente ›").click()
    assert page.locator("input").input_value() == "2025-09-08"
    for path, query in [
        ("/acc", "Sistema Demo"),
        ("/doc", "Ficha Demo"),
        ("/proc", "Manual Demo"),
    ]:
        page.goto(RUST + path)
        search = page.get_by_role("searchbox")
        search.fill("sin-coincidencias-001")
        assert page.locator("li:visible").count() == 0
        search.fill(query)
        assert page.locator("li:visible").count() == 1
    page.goto(RUST + "/buscadorsentencias")
    page.get_by_role("searchbox").fill("136/2025")
    page.get_by_role("button", name="Buscar").click()
    assert page.locator("tbody tr").count() == 1
    assert "Materia Demo" in page.locator("tbody").inner_text()
    page.goto(RUST + "/guiastelefonicas?sortField=rut&perPage=500&modo=full")
    assert page.locator("select[name=sortField]").input_value() == "nombre_completo"
    assert page.locator("select[name=perPage]").input_value() == "10"
    assert "RUT-RESERVA" not in page.content()
    page.get_by_role("searchbox").fill("RUT-RESERVA")
    page.get_by_role("button", name="Buscar").click()
    assert page.locator("tbody tr").count() == 0
    for path in ["/turno", "/seguridad/roles", "/backoffice/ttypp", "/storage/secreto"]:
        assert page.request.get(RUST + path).status == 404, path
    assert page.request.post(RUST + "/doc").status in (404, 405)
    assert page.request.get(RUST + "/ttypp?fecha[]=nula").status == 200
    page.set_viewport_size({"width": 390, "height": 844})
    for path in checks:
        assert page.goto(RUST + path).ok
        assert page.evaluate(
            "document.documentElement.scrollWidth<=window.innerWidth"
        ), path
    print("OK navegación, filtros, límites de acceso y métodos")
