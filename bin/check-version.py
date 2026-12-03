"""Checks that a release tag matches the version declared in the plugin.

Usage (from the repository root): python bin/check-version.py v1.4.4

Fails if the plugin header, SS_CF7_VERSION or the readme "Stable tag" differ
from the tag (a leading "v" is ignored), or if the readme has no changelog entry
for that version.
"""
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent

if len(sys.argv) != 2:
    raise SystemExit("usage: python bin/check-version.py <tag>")

tag = sys.argv[1].strip()
version = tag[1:] if tag.startswith("v") else tag
if not re.fullmatch(r"\d+\.\d+\.\d+", version):
    raise SystemExit(f"tag {tag!r} is not a version like v1.2.3")

main = (ROOT / "sheetsync-cf7.php").read_text(encoding="utf-8")
readme = (ROOT / "readme.txt").read_text(encoding="utf-8")

found = {
    "sheetsync-cf7.php, Version header": re.search(r"^\s*\*\s*Version:\s*(\S+)", main, re.M),
    "sheetsync-cf7.php, SS_CF7_VERSION": re.search(r"define\(\s*'SS_CF7_VERSION',\s*'([^']+)'", main),
    "readme.txt, Stable tag": re.search(r"^Stable tag:\s*(\S+)", readme, re.M),
}

errors = []
for where, match in found.items():
    value = match.group(1) if match else None
    if value != version:
        errors.append(f"{where}: {value} (expected {version})")
if not re.search(rf"^= {re.escape(version)} =\s*$", readme, re.M):
    errors.append(f"readme.txt: no changelog entry '= {version} ='")

if errors:
    raise SystemExit("version mismatch for tag " + tag + ":\n  " + "\n  ".join(errors))
print(f"version {version}: plugin header, SS_CF7_VERSION, Stable tag and changelog match")
