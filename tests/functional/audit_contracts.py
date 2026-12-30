"""Run against a freshly migrated, disposable audit instance with one synthetic admin.

Set AUDIT_DISPOSABLE=1, AUDIT_URL (loopback only), AUDIT_USER and AUDIT_PASSWORD. Requires requests and
beautifulsoup4. This test intentionally writes data.
"""
import io
import json
import os
import sys
import zipfile
from urllib.parse import urlencode, urlsplit

import requests
from bs4 import BeautifulSoup


base = os.environ["AUDIT_URL"].rstrip("/")
if os.getenv("AUDIT_DISPOSABLE") != "1" or urlsplit(base).hostname not in {"localhost", "127.0.0.1"}:
    raise ValueError("Use a disposable loopback instance")
results = []


def check(label, actual):
    results.append(bool(actual))
    print(f"{'PASS' if actual else 'FAIL'} {label}", flush=True)


def form(session, path):
    page = session.get(base + path, timeout=15)
    page.raise_for_status()
    return BeautifulSoup(page.content, "html.parser")


def submit(session, path, page, data):
    token = page.select_one('meta[name="csrf-token"]')["content"]
    version = page.select_one('[name="version_edicion"]')
    if version:
        data = {**data, "version_edicion": version["value"]}
    return session.post(base + path, data={**data, "_csrf": token},
                        allow_redirects=False, timeout=60)


def login():
    session = requests.Session()
    result = submit(session, "/", form(session, "/"), {
        "LoginForm[username]": os.environ["AUDIT_USER"],
        "LoginForm[password]": os.environ["AUDIT_PASSWORD"],
    })
    check("admin login", result.is_redirect)
    return session


a, b = login(), login()
new = "/contratos/nuevo"
first, other = form(a, new), form(b, new)
states = ["En proceso de firmas", "Todas las firmas recabadas"]
check("only valid contract filters", [o["value"] for o in form(a, "/contratos").select(
    'select[name="ContratoSearchs[estado]"] option')] == ["", *states])
check("only valid states on create", [o["value"] for o in first.select("#contrato-estado option")] == states)
code = first.select_one("#contrato-codigo")["value"]
data = {"Contrato[codigo]": code, "Contrato[encargado]": "María",
        "Contrato[nomenclatura]": "Auditoría", "Contrato[fecha_documento]": "2026-01-10",
        "Contrato[costo]": "10.25", "Contrato[estado]": "En proceso de firmas",
        "Firma[0][nombre]": "José"}
for state in ("Firmado", "Cancelado"):
    rejected = submit(a, new, first, {**data, "Contrato[estado]": state})
    error = BeautifulSoup(rejected.content, "html.parser").select_one(".field-contrato-estado .help-block")
    check("reject post " + state, rejected.status_code == 200 and error and error.get_text(strip=True))
check("create contract", submit(a, new, first, data).is_redirect)
second_code = other.select_one("#contrato-codigo")["value"]
collision = submit(b, new, other, {**data, "Contrato[codigo]": second_code})
other_path = urlsplit(collision.headers.get("Location", "")).path
check("second creation saved with a distinct code",
      collision.is_redirect and other_path.startswith("/contratos/CONV-") and other_path != "/contratos/" + code)
detail = "/contratos/" + code
edit = detail + "/editar"
old, fresh = form(b, edit), form(a, edit)
check("only valid states on edit", [o["value"] for o in old.select("#contrato-estado option")] == states)
data["Firma[0][id]"] = old.select_one('[name="Firma[0][id]"]')["value"]
added = submit(a, edit, fresh, {**data, "Firma[1][nombre]": "Ana"})
check("add second signer", urlsplit(added.headers.get("Location", "")).path == detail)
def signer_names(session):
    return [td.get_text(strip=True) for td in form(session, detail).select("#tabla-firmas tbody td:first-child")]


check("new signer visible", "Ana" in signer_names(a))
panel = form(a, "/panel")
check("dashboard totals and individual pending signatures",
      [node.get_text(strip=True) for node in panel.select(".panel-metric strong")] == ["3", "2", "1", "3"]
      and panel.select_one(".panel-metric small").get_text(strip=True) == "en 2 contratos")
check("dashboard distribution", [node.get_text(strip=True) for node in panel.select(".distribution-key strong")] == ["2", "1"])
undated = form(a, panel.select_one(".undated")["href"])
check("dashboard undated filter excludes completed records",
      {node.get_text(strip=True) for node in undated.select("#contratos-grid .contrato-codigo")} == {code, other_path.split("/")[-1]})
check("dashboard empty deadlines", len(panel.select(".deadline-group .panel-empty")) == 2
      and [n.get_text(strip=True) for n in panel.select(".deadline-count")] == ["0", "0", "0"]
      and not panel.select(".deadline-item, .deadline-more"))
empty = form(a, "/panel?prioridad=proximos")
check("dashboard empty filter keeps undated notice", empty.select_one(".undated") is not None
      and empty.select_one(".deadline-group.overdue[hidden]") is not None
      and empty.select_one(".deadline-group.upcoming:not([hidden]) .panel-empty") is not None)
listing = form(a, "/firmas")
links = []
for tr in listing.select("tbody tr"):
    cells = tr.select("td")
    if cells and cells[1].get_text(strip=True) == code:
        selected = submit(a, "/firmas/seleccionar", listing, {"id": tr.select_one('[name="id"]')["value"]})
        location = urlsplit(selected.headers["Location"])
        links.append((location.path + "?" + location.query, cells[2].get_text(strip=True)))
check("two independent signature details", len(links) == 2 and links[0][0] != links[1][0]
      and all(form(a, path).select_one("h1").get_text(strip=True) == "Firma de " + name for path, name in links))
conflict = submit(b, edit, old, {**data, "Contrato[costo]": "12.50"})
check("stale edit reports conflict", urlsplit(conflict.headers.get("Location", "")).path == edit
      and "No se guardaron tus cambios" in form(b, edit).get_text())
check("stale edit preserves other user's signer", "Ana" in signer_names(b))
data["Contrato[fecha_vencimiento]"] = "2026-01-11"
check("explicit removal from current form", submit(a, edit, form(a, edit), data).is_redirect
      and signer_names(a) == ["José"])
for label in ("mark", "unmark"):
    page = form(a, detail)
    url = urlsplit(page.select_one(".btn-estado-firma")["data-url"]).path
    result = submit(a, url, page, {}).json()
    check(label + " signature", result.get("success"))
    expected = "Todas las firmas recabadas" if label == "mark" else "En proceso de firmas"
    if len(page.select(".btn-estado-firma")) == 1:
        check(label + " updates contract state", result.get("contrato_estado") == expected)
        filtered = form(a, "/contratos?" + urlencode({"ContratoSearchs[estado]": expected}))
        check(label + " matches state filter",
              code in [cell.get_text(strip=True) for cell in filtered.select("#contratos-grid .contrato-codigo")])
        panel = form(a, "/panel")
        expected_count = 0 if label == "mark" else 1
        check(label + " updates overdue group and count",
              len(panel.select(".overdue .deadline-item")) == expected_count
              and panel.select_one(".deadline-filters .overdue .deadline-count").get_text(strip=True) == str(expected_count))
report = "/contratos/reportes"
page = form(a, report)
listing = form(a, "/contratos?" + urlencode({"ContratoSearchs[codigo]": code}))
row = next(tr for tr in listing.select("#contratos-grid tbody tr")
           if tr.select_one(".contrato-codigo").get_text(strip=True) == code)
ids = json.dumps([int(row.select_one(".contrato-seleccion")["value"])])
for fmt in ("pdf", "xlsx"):
    res = submit(a, report, page, {"alcance": "seleccion", "ids_json": ids,
                                   "columnas[]": "codigo", "formato": fmt})
    if fmt == "pdf":
        check("PDF generated", res.content.startswith(b"%PDF-"))
    else:
        valid = zipfile.is_zipfile(io.BytesIO(res.content))
        if valid:
            with zipfile.ZipFile(io.BytesIO(res.content)) as workbook:
                valid = code.encode() in workbook.read("xl/sharedStrings.xml")
        check("XLSX contains contract code", valid)
note = submit(a, detail + "/notas", form(a, detail), {"contenido": "Nota sintética"})
check("note persisted", note.is_redirect and "Nota sintética" in form(a, detail).get_text())
check("delete contract", submit(a, detail + "/eliminar", form(a, detail), {}).is_redirect)
check("deleted contract hidden", a.get(base + detail, timeout=15).status_code == 404)
if other_path.startswith("/contratos/CONV-") and other_path != detail:
    check("cleanup second contract", submit(b, other_path + "/eliminar", form(b, other_path), {}).is_redirect)
panel = form(a, "/panel")
check("dashboard hides deleted history and pending signatures",
      not panel.select(".recent-event, .undated, .deadline-item")
      and panel.select_one(".deadline-count").get_text(strip=True) == "0"
      and panel.select(".panel-metric strong")[-1].get_text(strip=True) == "0")
print(f"{sum(results)}/{len(results)} passed")
sys.exit(not all(results))
