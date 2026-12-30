"""Optional Chrome check after seed_reports.php. Requires Playwright and local Chrome."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright


base = os.environ["AUDIT_URL"].rstrip("/")
if os.getenv("AUDIT_DISPOSABLE") != "1" or urlsplit(base).hostname not in {"localhost", "127.0.0.1"}:
    raise ValueError("Use a disposable loopback instance")


def same_location(page, target):
    current, expected = urlsplit(page.url), urlsplit(target)
    assert current.path == expected.path and parse_qs(current.query) == parse_qs(expected.query), (current, expected)


with sync_playwright() as engine:
    browser = engine.chromium.launch(channel="chrome")
    context = browser.new_context()
    context.set_default_timeout(10000)
    errors = []
    context.on("page", lambda p: p.on("pageerror", lambda e: errors.append(str(e))))
    first = context.new_page()
    first.goto(base)
    first.fill("#loginform-username", os.environ["AUDIT_USER"])
    first.fill("#loginform-password", os.environ["AUDIT_PASSWORD"])
    first.locator("button[type=submit]").first.click()
    first.wait_for_url("**/panel")
    grid = base + "/firmas?FirmaSearchs%5BcodigoContrato%5D=CARGA-1&sort=nombre&pagina=2"
    tabs = []
    for index, tab in enumerate([first, context.new_page()]):
        tab.goto(grid)
        tab.locator(".firma-index tbody button").nth(index).click()
        tab.wait_for_url("**/firmas/detalle?*")
        tabs.append((tab, tab.url))
        tab.get_by_text("Ver contrato", exact=True).click()
        tab.wait_for_url("**/contratos/CARGA-1?*")
    assert tabs[0][1] != tabs[1][1]
    for tab, expected in tabs:
        tab.reload()
        tab.locator(".contrato-view .btn-back").click()
        same_location(tab, expected)
        tab.locator(".firma-view .btn-back").click()
        same_location(tab, grid)
    print("PASS Chrome: independent signature tabs and return to page 2")

    listing = base + "/contratos?ContratoSearchs%5Bcodigo%5D=CARGA-&sort=codigo&pagina=2"
    first.goto(listing)
    first.locator(".contrato-seleccion").first.check()
    first.locator("#reporte-seleccion-boton").click()
    first.get_by_text("Cambiar selección", exact=True).click()
    same_location(first, listing)
    expect(first.locator(".contrato-seleccion").first).to_be_checked()
    first.locator("#contratos-grid tbody a").first.click()
    first.locator(".contrato-view .btn-back").click()
    same_location(first, listing)
    expect(first.locator(".contrato-seleccion").first).to_be_checked()
    assert not errors, errors
    print("PASS Chrome: selection preserved after report and contract detail")
    browser.close()
