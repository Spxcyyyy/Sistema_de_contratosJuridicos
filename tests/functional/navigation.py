"""Exercise return links on the isolated database populated by seed_reports.php."""
import json
import os
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit

import requests
from bs4 import BeautifulSoup


base = os.environ["AUDIT_URL"].rstrip("/")
if os.getenv("AUDIT_DISPOSABLE") != "1" or urlsplit(base).hostname not in {"localhost", "127.0.0.1"}:
    raise ValueError("Use a disposable loopback instance")
password = os.environ["AUDIT_PASSWORD"]


def page(session, path):
    response = session.get(urljoin(base, path), timeout=15)
    response.raise_for_status()
    return BeautifulSoup(response.content, "html.parser")


def submit(session, source, path, data):
    csrf = source.select_one('meta[name="csrf-token"]')["content"]
    response = session.post(urljoin(base, path), data={"_csrf": csrf, **data}, timeout=15)
    response.raise_for_status()
    return response.url, BeautifulSoup(response.content, "html.parser")


def login(user):
    session = requests.Session()
    submit(session, page(session, "/"), "/", {"LoginForm[username]": user, "LoginForm[password]": password})
    return session


def destination(actual, expected):
    a, b = [urlsplit(urljoin(base, value)) for value in (actual, expected)]
    assert (a.netloc, a.path, parse_qs(a.query)) == (b.netloc, b.path, parse_qs(b.query)), (a, b)


def back(document, expected):
    destination(document.select_one("a.btn-back")["href"], expected)
    for cancel in document.select(".form-actions a"):
        destination(cancel["href"], expected)


admin = login(os.environ["AUDIT_USER"])
users = "/usuarios?UserSearchs%5Bstatus%5D=10&sort=username&page=1"
for role in ("juridicos", "recabador"):
    new = page(admin, users).select_one('.user-index a[href*="/usuarios/nuevo"]')["href"]
    create = page(admin, new)
    back(create, users)
    _, detail = submit(admin, create, new, {"User[username]": role, "User[password]": password,
                                            "User[role]": role, "User[email]": role + "@example.invalid"})
    back(detail, users)
user_links = page(admin, users).select(".user-index tbody tr:first-child a:not([data-method])")
assert len(user_links) == 2
for link in user_links:
    back(page(admin, link["href"]), users)
print("PASS users: filtered list, creation, detail and edit")

new = page(admin, "/panel").select_one('.shortcuts a[href*="/contratos/nuevo"]')["href"]
create = page(admin, new)
back(create, "/panel")
fields = {"Contrato[encargado]": "Ana", "Contrato[nomenclatura]": "Navegación",
          "Contrato[fecha_documento]": "2020-01-01", "Contrato[fecha_vencimiento]": "2020-02-01"}
fields.update({f"Firma[{i}][nombre]": "Persona " + chr(65 + i) for i in range(23)})
created_url, detail = submit(admin, create, new, fields)
back(detail, "/panel")
contract = urlsplit(created_url).path
code = contract.split("/")[-1]
back(page(admin, contract), "/contratos")
back(page(admin, contract + "?origen=firma&vista=caducada"), "/contratos")
print("PASS dashboard creation, direct URL and expired selection")

contracts = "/contratos?" + urlencode({"ContratoSearchs[codigo]": "CARGA-", "sort": "codigo", "pagina": 2})
signatures = "/firmas?" + urlencode({"FirmaSearchs[codigoContrato]": code, "sort": "nombre", "pagina": 2})
history = "/contratos/actividad?page=2"
for role, session in (("admin", admin), ("juridicos", login("juridicos")), ("recabador", login("recabador"))):
    listing = page(session, contracts)
    row = listing.select_one("#contratos-grid tbody tr")
    view = row.select_one("a[href]")["href"]
    back(page(session, view), contracts)
    if role == "recabador":
        assert session.get(base + "/panel", timeout=15).status_code == 403
        back(page(session, contract + "?origen=panel"), "/contratos")
        assert session.get(base + "/firmas", timeout=15).status_code == 403
        detail = page(session, view)
        _, after = submit(session, detail, detail.select_one(".nota-composer-form")["action"], {"contenido": "Nota de recabador"})
        back(after, contracts)
        print("PASS recabador: filtered list, note and role fallback")
        continue
    for selector in ('a[href*="/editar"]', 'a[href*="/contratos/nuevo"]', 'a[href*="/contratos/reportes"]'):
        back(page(session, listing.select_one(".contrato-index " + selector)["href"]), contracts)
    _, preview = submit(session, listing, listing.select_one("#reporte-seleccion-form")["action"], {
        "alcance": "seleccion", "paso": "preparar", "ids_json": json.dumps([row.select_one(".contrato-seleccion")["value"]])})
    back(preview, contracts)
    destination(preview.select_one(".contrato-reporte form a")["href"], contracts)
    _, invalid = submit(session, preview, preview.select_one(".contrato-reporte form")["action"], {"alcance": "todos"})
    back(invalid, contracts)
    panel = page(session, "/panel")
    back(page(session, panel.select_one(".deadline-item")["href"]), "/panel")
    assert len(panel.select(".recent-event")) == 5
    back(page(session, panel.select_one(".recent-event")["href"]), "/panel")
    report = panel.select_one('.shortcuts a[href*="/contratos/reportes"]')["href"]
    back(page(session, report), "/panel")
    assert [n.get_text(strip=True) for n in panel.select(".deadline-count")] == ["15", "7", "8"]
    assert panel.select_one('.deadline-filters [aria-pressed="true"]')["value"] == "todos"
    for group, expected in (("vencidos", {code} | {f"CARGA-{i}" for i in range(1, 7)}),
                            ("proximos", {f"CARGA-{i}" for i in range(7, 15)})):
        selector = f'.deadline-group[data-grupo="{group}"]:not([hidden])'
        assert len(panel.select(selector + " .deadline-item:not([hidden])")) == 3
        complete = page(session, panel.select_one(selector + " .deadline-more")["href"])
        assert {c.get_text(strip=True) for c in complete.select("#contratos-grid .contrato-codigo")} == expected
        target = "/panel?prioridad=" + group
        filtered = page(session, target)
        assert len(filtered.select(".deadline-group:not([hidden])")) == 1
        rows = filtered.select(selector + " .deadline-item:not([hidden])")
        assert len(rows) == 5
        back(page(session, rows[-1]["href"]), target)
        back(page(session, filtered.select_one('.shortcuts a[href*="/contratos/nuevo"]')["href"]), target)
    assert page(session, "/panel?prioridad=otra").select_one('[value="todos"][aria-pressed="true"]')
    back(page(session, page(session, history).select_one(".actividad-meta a")["href"]), history)
    print("PASS", role, "contracts, forms, report selection, validation, dashboard and history")

    grid = page(session, signatures)
    tabs = []
    for form in grid.select("tbody form")[:2]:
        url, signature = submit(session, grid, form["action"], {i["name"]: i["value"] for i in form.select("input[name]")})
        back(signature, signatures)
        link = signature.select_one('.firma-view a[href*="/contratos/"]')["href"]
        assert urlsplit(link).path == contract
        tabs.append((url, link))
    assert len(tabs) == 2 and tabs[0][0] != tabs[1][0]
    for expected, link in tabs:
        detail = page(session, link)
        back(detail, expected)
        for _ in range(2):
            changed = session.post(urljoin(base, detail.select_one(".btn-estado-firma")["data-url"]),
                                   data={"_csrf": detail.select_one('meta[name="csrf-token"]')["content"]}, timeout=15)
            assert changed.json()["success"]
            detail = page(session, link)
            back(detail, expected)
        next_page = detail.select_one('.seguimiento-panel a[href*="actividad-page"]')["href"]
        detail = page(session, next_page)
        back(detail, expected)
        if role == "admin":
            after_url, after = submit(session, detail, detail.select_one(".nota-composer-form")["action"],
                                      {"contenido": "Nota de navegación"})
            destination(after_url, next_page)
            back(after, expected)
        back(page(session, expected), signatures)
    print("PASS", role, "two independent signatures, changes, reload, history pagination and return")
