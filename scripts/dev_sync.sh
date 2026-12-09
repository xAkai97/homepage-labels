#!/bin/bash
# scripts/dev_sync.sh — Instant local development sync for Unraid
# Copies local repository files directly to Unraid's active emhttp plugin directory,
# verifies file parity and permissions, and displays an Unraid WebGUI notification.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

DEST_DIR="/usr/local/emhttp/plugins/homepage-labels"
BOOT_PLG="/boot/config/plugins/homepage-labels.plg"
NOTIFY_BIN="/usr/local/emhttp/webGui/scripts/notify"

notify_unraid() {
    local importance="$1"
    local subject="$2"
    local description="$3"
    if [ -x "${NOTIFY_BIN}" ]; then
        "${NOTIFY_BIN}" \
            -e "Homepage Labels Dev Sync" \
            -s "${subject}" \
            -d "${description}" \
            -i "${importance}" \
            -l "/Settings/HomepageLabels" >/dev/null 2>&1 || true
    fi
}

fail_sync() {
    local msg="$1"
    echo "✖ Sync FAILED: ${msg}" >&2
    notify_unraid "alert" "Dev Sync Failed" "${msg}"
    exit 1
}

CONFIG_FILE="${1:-${DEV_SYNC_CONF:-}}"
if [ -z "${CONFIG_FILE}" ]; then
    if [ -f "${SCRIPT_DIR}/dev_sync.conf" ]; then
        CONFIG_FILE="${SCRIPT_DIR}/dev_sync.conf"
    elif [ -f "/boot/config/plugins/homepage-labels/dev_sync.conf" ]; then
        CONFIG_FILE="/boot/config/plugins/homepage-labels/dev_sync.conf"
    fi
fi

if [ -n "${CONFIG_FILE}" ]; then
    [ -f "${CONFIG_FILE}" ] || fail_sync "Config file not found: ${CONFIG_FILE}"
    while IFS= read -r raw_line || [ -n "${raw_line}" ]; do
        line="${raw_line%$'\r'}"
        line="${line#"${line%%[![:space:]]*}"}"
        line="${line%"${line##*[![:space:]]}"}"
        [ -z "${line}" ] && continue
        case "${line}" in
            \#*) continue ;;
        esac
        key="${line%%=*}"
        val="${line#*=}"
        [ "${key}" = "${line}" ] && continue
        key="${key%"${key##*[![:space:]]}"}"
        val="${val#"${val%%[![:space:]]*}"}"
        if [ "${#val}" -ge 2 ]; then
            case "${val}" in
                \"*\") val="${val#\"}"; val="${val%\"}" ;;
                \'*\') val="${val#\'}"; val="${val%\'}" ;;
            esac
        fi
        case "${key}" in
            REPO_ROOT|path)
                val="${val%/}"
                case "${val}" in
                    */scripts/dev_sync.sh) REPO_ROOT="${val%/scripts/dev_sync.sh}" ;;
                    *) REPO_ROOT="${val}" ;;
                esac
                ;;
            DEST_DIR) DEST_DIR="${val%/}" ;;
            BOOT_PLG) BOOT_PLG="${val}" ;;
        esac
    done < "${CONFIG_FILE}"
fi

SRC_DIR="${REPO_ROOT}/src/usr/local/emhttp/plugins/homepage-labels"
SRC_PLG="${REPO_ROOT}/homepage-labels.plg"

# Pre-sync checks
[ -d "${SRC_DIR}" ] || fail_sync "Source directory not found: ${SRC_DIR}"
[ -f "${SRC_PLG}" ] || fail_sync "Plugin manifest not found: ${SRC_PLG}"

# Sync files
mkdir -p "${DEST_DIR}"
cp -Rf "${SRC_DIR}/"* "${DEST_DIR}/"
chmod +x "${DEST_DIR}/scripts/docker_exec.sh" "${DEST_DIR}/event/docker_container_created"
cp -f "${SRC_PLG}" "${BOOT_PLG}"

# Post-sync verification
VERIFIED_COUNT=0
while IFS= read -r -d '' src_file; do
    rel_path="${src_file#"${SRC_DIR}/"}"
    dest_file="${DEST_DIR}/${rel_path}"
    if [ ! -f "${dest_file}" ]; then
        fail_sync "Missing destination file: ${dest_file}"
    fi
    if ! cmp -s "${src_file}" "${dest_file}"; then
        fail_sync "Content mismatch after copy: ${rel_path}"
    fi
    VERIFIED_COUNT=$((VERIFIED_COUNT + 1))
done < <(find "${SRC_DIR}" -type f -print0)

if [ "${VERIFIED_COUNT}" -eq 0 ]; then
    fail_sync "No files found under ${SRC_DIR}"
fi

if [ ! -f "${BOOT_PLG}" ] || ! cmp -s "${SRC_PLG}" "${BOOT_PLG}"; then
    fail_sync "Plugin manifest mismatch at ${BOOT_PLG}"
fi

if [ ! -x "${DEST_DIR}/scripts/docker_exec.sh" ] || [ ! -x "${DEST_DIR}/event/docker_container_created" ]; then
    fail_sync "Executable permissions missing on helper scripts in ${DEST_DIR}"
fi

VERSION="$(sed -n 's/.*ENTITY version[[:space:]]*"\([^"]*\)".*/\1/p' "${SRC_PLG}" | head -n 1)"
[ -z "${VERSION}" ] && VERSION="dev"
TIMESTAMP="$(date '+%H:%M:%S')"

echo "==========================================================="
echo " Homepage Labels Dev Sync — Verified OK (v${VERSION})"
echo "==========================================================="
echo "✓ Verified ${VERIFIED_COUNT} plugin file(s) -> ${DEST_DIR}"
echo "✓ Verified homepage-labels.plg -> ${BOOT_PLG}"
echo "✓ Verified executable bits on docker_exec.sh & docker_container_created"
echo "✓ Completed at ${TIMESTAMP}"

notify_unraid "normal" "Plugin Synced (v${VERSION})" "Verified ${VERIFIED_COUNT} files + PLG synced at ${TIMESTAMP}. Click to open Homepage Labels."
