"""Run the regression suite against a new, isolated Docker Compose project."""
import os
from pathlib import Path
import secrets
import subprocess
import sys
import tarfile
import tempfile


ROOT = Path(__file__).resolve().parents[1]
PROJECT = "contratos-test-" + secrets.token_hex(6)
ENV = dict(os.environ, AUDIT_KEY=secrets.token_hex(16), AUDIT_USER="auditadmin",
           AUDIT_PASSWORD=secrets.token_hex(16), AUDIT_DISPOSABLE="1")


def compose(*args, **kwargs):
    return subprocess.run(["docker", "compose", "-p", PROJECT, "-f", "tests/compose.yaml", *args],
                          cwd=ROOT, env=ENV, check=True, **kwargs)


def php(*args, **kwargs):
    compose("exec", "-T", "php", *args, **kwargs)


def sql(statement):
    return compose("exec", "-T", "db", "sh", "-c",
                   'mariadb -N -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"',
                   input=statement, text=True, stdout=subprocess.PIPE).stdout.strip()


def migrate_contract_states():
    php("php", "yii", "migrate/to", "m261009_000001", "--interactive=0")
    php("php", "yii", "user/create-admin", ENV["AUDIT_USER"], "audit@example.invalid", ENV["AUDIT_PASSWORD"])
    sql("""
        INSERT INTO contratos (codigo, encargado, nomenclatura, fecha_documento, estado, created_at, updated_at)
        VALUES ('TEST-C', 'Ana', 'Prueba', '2020-01-01', 'Cancelado', 1, 1),
               ('TEST-F', 'Ana', 'Prueba', '2020-01-01', 'Firmado', 1, 1),
               ('TEST-V', 'Ana', 'Prueba', '2020-01-01', 'Todas las firmas recabadas', 1, 1);
        INSERT INTO firmas (contrato_id, nombre, estado, created_at, referencia_publica)
            SELECT id, 'Ana', 'firmado', 1, LPAD(HEX(id), 24, 'f') FROM contratos;
        INSERT INTO contrato_nota (contrato_id, user_id, contenido, created_at)
            SELECT id, (SELECT MIN(id) FROM user), 'Nota de prueba', 1 FROM contratos;
    """)
    php("php", "yii", "migrate", "--interactive=0")
    rows = sql("""
        SELECT c.codigo, c.status_registro, f.status_registro, f.estado, n.status_registro,
               (SELECT COUNT(*) FROM contrato_actividad WHERE contrato_id=c.id AND accion='eliminado')
        FROM contratos c JOIN firmas f ON f.contrato_id=c.id JOIN contrato_nota n ON n.contrato_id=c.id
        ORDER BY c.codigo;
    """)
    assert rows.splitlines() == [
        "TEST-C\teliminado\teliminado\tfirmado\teliminado\t1",
        "TEST-F\teliminado\teliminado\tfirmado\teliminado\t1",
        "TEST-V\tactivo\tactivo\tfirmado\tactivo\t0",
    ], rows
    print("PASS migration: retired states, logical cascade, audit history and valid signed contract")


def main():
    if not (ROOT / "vendor/autoload.php").exists():
        sys.exit("Instala primero las dependencias con Composer (incluyendo require-dev).")
    try:
        compose("up", "-d", "--wait")
        # Copy an explicit set: no private .env, backups, host logs or persistent volumes.
        with tempfile.TemporaryFile() as stream:
            with tarfile.open(fileobj=stream, mode="w") as archive:
                for name in ("assets", "commands", "components", "config", "controllers", "migrations",
                             "models", "tests", "views", "web", "widgets", "yii", "vendor",
                             "composer.json", "composer.lock", "phpstan.neon", "phpcs.xml.dist"):
                    archive.add(ROOT / name, arcname=name,
                                filter=lambda item: None if item.name == "web/assets" else item)
            stream.seek(0)
            php("tar", "xf", "-", stdin=stream)
        php("mkdir", "-p", "web/assets", "runtime")
        php("chown", "-R", "www-data:www-data", "runtime", "web/assets")
        php("composer", "validate")
        php("composer", "static", "--", "--no-progress")
        migrate_contract_states()
        php("composer", "test:rules")
        address = compose("port", "php", "80", capture_output=True, text=True).stdout.strip()
        ENV["AUDIT_URL"] = "http://" + address
        for test in ("audit_contracts", "audit_reports", "navigation"):
            if test == "audit_reports":
                php("php", "tests/integration/seed_reports.php")
            subprocess.run([sys.executable, f"tests/functional/{test}.py"], cwd=ROOT, env=ENV, check=True)
        if "--browser" in sys.argv:
            subprocess.run([sys.executable, "tests/functional/navigation_browser.py"], cwd=ROOT, env=ENV, check=True)
    finally:
        compose("down", "--volumes")


if __name__ == "__main__":
    main()
