# Local Unraid Dev Sync (`dev_sync.sh`)

`scripts/dev_sync.sh` copies your local repository plugin files directly into Unraid's active WebGUI directory for instant testing—without committing, pushing to GitHub, or waiting for CDN caches.

---

## 1. What It Does

When run on the Unraid host, `dev_sync.sh`:
- Copies `src/usr/local/emhttp/plugins/homepage-labels/*` to `/usr/local/emhttp/plugins/homepage-labels/`
- Copies `homepage-labels.plg` to `/boot/config/plugins/homepage-labels.plg`
- Restores executable permissions (`chmod +x`) on:
  - `scripts/docker_exec.sh`
  - `event/docker_container_created`
- Verifies byte-for-byte parity (`cmp -s`) across every synced file and PLG
- Prints a summary to stdout and sends an Unraid WebGUI notification

---

## 2. Quick Run (Unraid Terminal / SSH)

Run directly from Unraid (replace `<share>/<folder>` with your share path):

```bash
bash "/mnt/user/<share>/<folder>/homepage-labels/scripts/dev_sync.sh"
```

Or `cd` into the repository folder first:

```bash
cd "/mnt/user/<share>/<folder>/homepage-labels"
bash scripts/dev_sync.sh
```

---

## 3. Optional Config File (`dev_sync.conf`)

If you run a copy of `dev_sync.sh` from another location or want to override default destination paths, use a `dev_sync.conf` file:

1. Copy `scripts/dev_sync.conf.example` to either:
   - `scripts/dev_sync.conf` (gitignored inside the repo)
   - `/boot/config/plugins/homepage-labels/dev_sync.conf`
2. Edit the file and set your local Unraid repo path:

```ini
REPO_ROOT="/mnt/user/<share>/<folder>/homepage-labels"
# DEST_DIR="/usr/local/emhttp/plugins/homepage-labels"
# BOOT_PLG="/boot/config/plugins/homepage-labels.plg"
```

**Notes:**
- Both `REPO_ROOT="..."` and `path="..."` (pointing either to the repo root or directly to `.../scripts/dev_sync.sh`) are supported.
- **Config lookup order:**
  1. First CLI argument: `bash dev_sync.sh /path/to/custom.conf`
  2. Environment variable: `DEV_SYNC_CONF=/path/to/custom.conf bash dev_sync.sh`
  3. `scripts/dev_sync.conf` (next to `dev_sync.sh`)
  4. `/boot/config/plugins/homepage-labels/dev_sync.conf`
- If no config file is found, `REPO_ROOT` defaults to the parent folder of `scripts/dev_sync.sh`.

---

## 4. One-Click Unraid User Scripts Shortcut

To sync from the Unraid WebGUI in one click:

1. Open **Settings -> User Utilities -> User Scripts**.
2. Click **Add New Script** (e.g., `Homepage Labels Dev Sync`).
3. Set the script contents to:

```bash
#!/bin/bash
bash "/mnt/user/<share>/<folder>/homepage-labels/scripts/dev_sync.sh"
```

4. Click **Run Script** whenever you edit plugin files on the share.

---

## 5. After Syncing & Troubleshooting

- **Hard refresh browser tabs (`Ctrl + F5`)** so Unraid loads updated `.page` JS/CSS.
- Reload the Docker **Add/Edit Container** page if testing `HomepageLabelsHook.page`.
- If bash fails with `/bin/bash^M` or syntax errors, ensure files use Unix `LF` line endings (`\n`, not Windows `CRLF`).
- Run `dev_sync.sh` only on Unraid (not on Windows PowerShell/CMD); files under `/usr/local/emhttp/` live in RAM and reset after reboot unless re-synced or installed via `.plg`.
