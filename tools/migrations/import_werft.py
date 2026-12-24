"""One-time import of the December SQLite workbench into an empty AlDente host."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import sqlite3
import subprocess
from tempfile import TemporaryDirectory

HOST = Path(__file__).resolve().parents[2] / "workbench"
OLD_USER = r"Werft\Studio\User"
NEW_USER = r"Maduser\Aldente\Studio\User"


def owner(model, actor):
    return hashlib.sha256(f"{model}\0{actor}".encode()).hexdigest()


def copy_file(source, target):
    if source.is_symlink() or target.exists():
        raise ValueError(f"Unsafe or duplicate result {source}")
    shutil.copyfile(source, target)
    if source.read_bytes() != target.read_bytes():
        raise ValueError(f"File verification failed for {source}")


def import_database(source, dest):
    db = dest / "database/database.sqlite"
    db.parent.mkdir()
    db.touch()
    subprocess.run(
        ["php", "artisan", "migrate", "--force", "--quiet"], cwd=HOST,
        env={**os.environ, "DB_DATABASE": str(db), "DB_CONNECTION": "sqlite",
             "DB_URL": "", "LARAVEL_STORAGE_PATH": str(dest / "storage")},
        check=True,
    )
    old_file = source / "database/database.sqlite"
    with sqlite3.connect(db, uri=True) as conn:
        conn.execute("ATTACH DATABASE ? AS old", (old_file.as_uri() + "?mode=ro",))
        conn.execute("PRAGMA foreign_keys=ON")
        conn.execute("BEGIN")
        for name in ["users", "personal_access_tokens", "werft_workspaces",
                     "werft_runs", "werft_keys", "werft_results", "werft_pdf_previews"]:
            target = name.replace("werft_", "aldente_")
            old = [c[1] for c in conn.execute(f"PRAGMA old.table_info({name})")]
            new = [c[1] for c in conn.execute(f"PRAGMA main.table_info({target})")]
            if old != new or not old:
                raise ValueError(f"Unexpected table layout for {name}")
            conn.execute(f"INSERT INTO main.{target} SELECT * FROM old.{name}")
        if conn.execute("SELECT 1 FROM aldente_runs WHERE status NOT IN "
                        "('completed','completed_with_errors','failed','cancelled')").fetchone():
            raise ValueError("Finish or cancel all runs before importing")
        if conn.execute("SELECT 1 FROM aldente_results WHERE recovery='embedded'").fetchone():
            raise ValueError("Embedded PNG metadata needs a separate conversion")
        users = list(conn.execute("SELECT id FROM users"))
        for (actor,) in users:
            old, new = owner(OLD_USER, actor), owner(NEW_USER, actor)
            for table in ["workspaces", "runs", "keys", "results"]:
                conn.execute(f"UPDATE aldente_{table} SET owner=? WHERE owner=?", (new, old))
            records = conn.execute("SELECT id,path,recovery FROM aldente_results WHERE owner=?", (new,)).fetchall()
            for key, path, recovery in records:
                relative = Path(path).relative_to("werft/results")
                if ".." in relative.parts:
                    raise ValueError("Unexpected result path")
                # The first workbench stored UUID filenames directly under results/.
                if relative.parent != Path("."):
                    relative = relative.relative_to(old)
                source_file = source / "storage/app/private" / path
                target_path = Path("aldente/results") / new / relative
                target_file = dest / "storage/app/private" / target_path
                target_file.parent.mkdir(parents=True, exist_ok=True)
                copy_file(source_file, target_file)
                if recovery == "sidecar":
                    copy_file(source_file.with_suffix(".workflow.json"),
                              target_file.with_suffix(".aldente.json"))
                conn.execute("UPDATE aldente_results SET path=? WHERE id=?", (str(target_path), key))
        valid = {owner(NEW_USER, actor) for (actor,) in users}
        for table in ["workspaces", "runs", "keys", "results"]:
            if any(row[0] not in valid for row in conn.execute(f"SELECT owner FROM aldente_{table}")):
                raise ValueError(f"Unknown owner in {table}")
        for key, abilities in conn.execute("SELECT id,abilities FROM personal_access_tokens"):
            updated = [scope.replace("werft:", "aldente:", 1) for scope in json.loads(abilities)]
            conn.execute("UPDATE personal_access_tokens SET abilities=?,tokenable_type=?,"
                         "name=replace(name,'werft-mcp:', 'aldente-mcp:') WHERE id=? AND tokenable_type=?",
                         (json.dumps(updated), NEW_USER, key, OLD_USER))
        for path, recovery in conn.execute("SELECT path,recovery FROM aldente_results"):
            result = dest / "storage/app/private" / path
            if not result.is_file() or (recovery == "sidecar" and not result.with_suffix(".aldente.json").is_file()):
                raise ValueError(f"Missing file or sidecar for {path}")
        if conn.execute("PRAGMA foreign_key_check").fetchall():
            raise ValueError("Invalid database relations")


def stage(source, dest):
    env = (source / ".env").read_text()
    if "AUTH_MODEL=" + OLD_USER not in env or "DB_CONNECTION=sqlite" not in env:
        raise ValueError("Expected the original SQLite workbench")
    env = env.replace("AUTH_MODEL=" + OLD_USER, "AUTH_MODEL=" + NEW_USER)
    env = env.replace('APP_NAME="Werft Studio"', 'APP_NAME="AlDente Studio"')
    (dest / ".env").write_text(re.sub("^WERFT_", "ALDENTE_", env, flags=re.MULTILINE))
    (dest / "nodes").mkdir()
    for node in (source / "nodes").glob("*.php"):
        target = dest / "nodes" / node.name
        code = node.read_text().replace(r"Werft\Graph\UI", r"Maduser\Aldente\UI")
        code = code.replace("Werft\\", "Maduser\\Aldente\\")
        target.write_text(code)
        subprocess.run(["php", "-l", str(target)], check=True, stdout=subprocess.DEVNULL)
    import_database(source, dest)
    (dest / "storage").mkdir(exist_ok=True)
    mcp = source / "storage/mcp"
    if mcp.exists():
        shutil.copytree(mcp, dest / "storage/mcp")
    scratch = source / "storage/werft-query.sqlite"
    if scratch.exists():
        with sqlite3.connect(scratch.as_uri() + "?mode=ro", uri=True) as old, \
             sqlite3.connect(dest / "storage/aldente-query.sqlite") as new:
            old.backup(new)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="Trusted original standalone directory")
    parser.add_argument("--check", action="store_true", help="Stage and verify without installing")
    args = parser.parse_args()
    os.umask(0o077)
    with TemporaryDirectory(dir=HOST, prefix=".import-") as tmp:
        dest = Path(tmp)
        stage(args.source.resolve(), dest)
        if not args.check:
            entries = [Path(s) for s in (".env", "database/database.sqlite", "nodes",
                       "storage/app/private/aldente", "storage/mcp", "storage/aldente-query.sqlite")]
            for path in entries:
                if (HOST / path).exists() or (HOST / path).is_symlink():
                    raise FileExistsError(HOST / path)
            for path in entries:
                if (dest / path).exists():
                    (HOST / path).parent.mkdir(parents=True, exist_ok=True)
                    (dest / path).rename(HOST / path)
        print("Verified staged import." if args.check else "Imported workbench.")


if __name__ == "__main__":
    main()
