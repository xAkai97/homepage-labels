# Development and Testing

This document details the development environment, coding standards, line ending requirements, and automated test suite for the Homepage Label Manager plugin.

## Line Endings

All bash scripts, PHP files, and templates must use Unix line endings (`LF`). 

Windows default line endings (`CRLF`) cause `/bin/bash^M: bad interpreter` execution failures on Unraid. Line ending normalization is strictly enforced via `.gitattributes`:

```gitattributes
* text=auto eol=lf
*.sh text eol=lf
*.page text eol=lf
*.php text eol=lf
*.json text eol=lf
*.xml text eol=lf
*.cfg text eol=lf
*.md text eol=lf
```

If editing on Windows, ensure your editor is configured to use LF line endings.

## Test Suite

The plugin includes a zero-dependency standalone PHP sandbox test suite (88 tests across 6 modular suites) covering XML parsing, preset resolution, URL generation, security boundaries, and template serialization.

Tests execute inside isolated temporary directories without modifying host templates or live Docker services.

### Running All Tests

From PowerShell:
```powershell
powershell -ExecutionPolicy Bypass -File .\tests\run_tests.ps1
```

From bash or standard PHP CLI:
```bash
php tests/run_tests.php
```

### Running Targeted Tests (Filter)

Filter test suites or individual tests by keyword using the `--filter` flag:

```bash
php tests/run_tests.php --filter=xml
php tests/run_tests.php --filter=preset
php tests/run_tests.php --filter=security
php tests/run_tests.php --filter=csrf
```

### Syntax Linting

Verify PHP and Dynamix template syntax across all files:

```powershell
Get-ChildItem -Path src,tests -Include *.php,*.page -Recurse | ForEach-Object { php -l $_.FullName }
```

## Test Suite Structure

Test suites are modularized under `tests/suites/`:

| Suite File | Coverage Domain |
|---|---|
| `01_xml_parser.php` | XML loading, container metadata, label diffing, writing, and sensitive field masking |
| `02_preset_engine.php` | Shipped presets, URL placeholder resolution, IPv6 formatting, and services.yaml export |
| `03_user_templates.php` | Custom template persistence, custom template cloning, Unraid hide Display modes, atomic JSON staging, and conflict resolution (merge/overwrite/replace) |
| `04_dashboard_and_recreates.php` | Container summaries, label validation, and pending recreate state tracking |
| `05_security_and_system.php` | INI configuration serialization, snapshot retention, server-side CSRF enforcement, support bundle redaction & dynamic PLG version, services.yaml path checks, probeHttpConnection() hardening, session lock release, and argument sanitization |
| `06_ui_and_integration.php` | Tabbed navigation routing, native Docker edit hook, split Save & Apply button, native Apply handoff, and overlay modal integration |

## Local Unraid Dev Sync

For instant testing on Unraid without pushing to GitHub or waiting for CDN cache, run `scripts/dev_sync.sh` directly on the Unraid host (via SSH, terminal, or User Scripts):

```bash
bash /mnt/user/<share>/<folder>/homepage-labels/scripts/dev_sync.sh
```

To avoid hardcoding your personal Unraid share or folder layout in scripts, copy `scripts/dev_sync.conf.example` to `scripts/dev_sync.conf` (gitignored) or `/boot/config/plugins/homepage-labels/dev_sync.conf` and set `REPO_ROOT` (or `path`):

```ini
REPO_ROOT="/mnt/user/<share>/<folder>/homepage-labels"
```

You can also pass a custom config file path as the first argument (`dev_sync.sh /path/to/dev_sync.conf`) or via `DEV_SYNC_CONF`. The script copies plugin files into `/usr/local/emhttp/plugins/homepage-labels/` and `homepage-labels.plg` to `/boot/config/plugins/`, restores executable permissions (`chmod +x`) on `docker_exec.sh` and `docker_container_created`, verifies byte-for-byte parity via `cmp -s`, and sends a confirmation notification to the Unraid WebGUI. See [scripts/README.md](../scripts/README.md) for full usage and User Scripts setup.

## Key Invariants

When contributing code, the following architectural rules must be preserved:

1. **CSRF Validation**: State-modifying actions in `apply_labels.php` and `HomepageLabelsSettings.page` must validate CSRF tokens using `hash_equals()` strictly against server-side `$var`/`$_SESSION`/`var.ini` (never `$_COOKIE`) and fail closed.
2. **Template Preservation**: Never alter or remove non-Homepage `<Config>` nodes (ports, volumes, variables, or non-`homepage.*` labels) when updating templates.
3. **Path Sandboxing**: Guard all runtime file path constants with `if (!defined(...))` so test harnesses can safely override them with temporary sandbox paths.
4. **Atomic Writes**: JSON and INI configuration files must be written atomically using temporary files and atomic rename operations.
5. **Secret Masking**: Sensitive fields matching secret naming conventions (case-insensitive `key`, `token`, `secret`, `password`, `passwd`, `pass`, `auth`, `apikey`) must synchronize with XML `Mask="true"` and be redacted across both XML templates and `user_templates` in diagnostic exports.

