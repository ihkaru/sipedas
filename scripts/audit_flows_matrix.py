#!/usr/bin/env python3
"""
Deterministic Docs-as-Code coverage linter for docs/flows/01-persistence-crud-matrix.md.

Verifies zero orphan entities:
1. Every Eloquent Model in app/Models/ appears in the persistence matrix.
2. Every Filament Resource (*Resource.php) in app/Filament/Resources/ appears in the matrix.
3. Every non-auth Filament Page in app/Filament/Pages/ appears in the matrix or wireflows.
4. Every referenced WF-XX file exists in docs/flows/wireflows/.

Exit codes:
  0 = 100% coverage verified
  1 = missing coverage or broken wireflow reference
"""

from __future__ import annotations

import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
MATRIX_PATH = ROOT / "docs" / "flows" / "01-persistence-crud-matrix.md"
WIREFLOWS_DIR = ROOT / "docs" / "flows" / "wireflows"


def main() -> int:
    if not MATRIX_PATH.exists():
        print(f"ERROR: Matrix file not found: {MATRIX_PATH}", file=sys.stderr)
        return 1

    matrix_text = MATRIX_PATH.read_text(encoding="utf-8")
    all_flow_text = matrix_text + "\n" + "\n".join(
        p.read_text(encoding="utf-8") for p in sorted(WIREFLOWS_DIR.glob("*.md"))
    )

    missing_models: list[str] = []
    models_dir = ROOT / "app" / "Models"
    for p in sorted(models_dir.rglob("*.php")):
        rel = p.relative_to(models_dir).with_suffix("")
        short_name = rel.as_posix().replace("/", "\\")
        base_name = p.stem
        if short_name not in matrix_text and f"`{base_name}`" not in matrix_text:
            missing_models.append(short_name)

    missing_resources: list[str] = []
    resources_dir = ROOT / "app" / "Filament" / "Resources"
    for p in sorted(resources_dir.rglob("*Resource.php")):
        res_name = p.stem
        if res_name not in all_flow_text:
            missing_resources.append(p.relative_to(resources_dir).as_posix())

    missing_pages: list[str] = []
    pages_dir = ROOT / "app" / "Filament" / "Pages"
    for p in sorted(pages_dir.glob("*.php")):
        page_name = p.stem
        if page_name not in all_flow_text:
            missing_pages.append(p.relative_to(pages_dir).as_posix())

    wf_refs = sorted(set(re.findall(r"\bWF-(\d{2})\b", matrix_text)))
    existing_wf_nums = {
        m.group(1)
        for p in WIREFLOWS_DIR.glob("wf-*.md")
        if (m := re.match(r"wf-(\d{2})-", p.name))
    }
    missing_wf = [f"WF-{n}" for n in wf_refs if n not in existing_wf_nums]

    ok = not (missing_models or missing_resources or missing_pages or missing_wf)
    print(f"Models missing: {len(missing_models)}")
    for item in missing_models:
        print(f"  - model: {item}")
    print(f"Filament Resources missing: {len(missing_resources)}")
    for item in missing_resources:
        print(f"  - resource: {item}")
    print(f"Filament Pages missing: {len(missing_pages)}")
    for item in missing_pages:
        print(f"  - page: {item}")
    print(f"Wireflow IDs missing file: {len(missing_wf)}")
    for item in missing_wf:
        print(f"  - wireflow: {item}")

    if ok:
        print("OK: 100% Models, Filament Resources, Pages, and Wireflow IDs covered.")
        return 0
    return 1


if __name__ == "__main__":
    sys.exit(main())
