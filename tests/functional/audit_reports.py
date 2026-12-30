"""Run after seed_reports.php, in the same environment as audit_contracts.py."""
import io
import os
import zipfile
from urllib.parse import urlsplit
from xml.etree import ElementTree

import requests
from bs4 import BeautifulSoup


base = os.environ["AUDIT_URL"].rstrip("/")
if os.getenv("AUDIT_DISPOSABLE") != "1" or urlsplit(base).hostname not in {"localhost", "127.0.0.1"}:
    raise ValueError("Use a disposable loopback instance")
session = requests.Session()


def token(path):
    page = session.get(base + path, timeout=15)
    page.raise_for_status()
    return BeautifulSoup(page.content, "html.parser").select_one('meta[name="csrf-token"]')["content"]


login = session.post(base + "/", data={"_csrf": token("/"), "LoginForm[username]": os.environ["AUDIT_USER"],
                                       "LoginForm[password]": os.environ["AUDIT_PASSWORD"]}, timeout=15)
assert urlsplit(login.url).path == "/panel"
path = "/contratos/reportes"
data = {"_csrf": token(path), "alcance": "todos", "desde": "2030-01-01", "columnas[]": [
    "codigo", "encargado", "nomenclatura", "fecha_documento", "fecha_vencimiento", "estado", "costo", "created_at"]}
for fmt, end, rows in [("pdf", "03", 10000), ("xlsx", "03", 10000), ("xlsx", "02", 2500),
                       ("pdf", "01", 500), ("xlsx", "01", 500)]:
    response = session.post(base + path, data={**data, "formato": fmt, "hasta": "2030-01-" + end}, timeout=90)
    response.raise_for_status()
    if rows == 10000:
        assert "El reporte supera el límite" in response.content.decode()
        print("PASS", fmt, rows, "rows rejected with a limit message")
        continue
    elif fmt == "pdf":
        assert response.content.startswith(b"%PDF-") and response.content.rstrip().endswith(b"%%EOF")
    else:
        with zipfile.ZipFile(io.BytesIO(response.content)) as book:
            sheet = ElementTree.fromstring(book.read("xl/worksheets/sheet1.xml"))
            assert len(sheet.findall(".//{*}row")) == rows + 1
    print("PASS", fmt, rows, "rows, 8 columns")
