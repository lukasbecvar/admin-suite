#!/bin/bash
# remove installed dependencies, build artifacts, cache and docker services data

# re-run with bash when invoked via sh
if [ -z "${BASH_VERSION:-}" ]; then
    exec bash "$0" "$@"
fi

set -uo pipefail

# move to project root directory
PROJECT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
cd "$PROJECT_DIR" || exit 1

# shellcheck source=lib/ui.sh
source "$PROJECT_DIR/scripts/lib/ui.sh"

# print usage help
usage() {
    cat <<EOF
${C_BOLD}Usage:${C_RESET} scripts/clear.sh [options]

Remove dependencies, build artifacts, cache and docker services data.
Without terminal (e.g. CI/deploy) all items are removed without questions.

${C_BOLD}Options:${C_RESET}
  -y, --yes        non-interactive mode, remove everything without questions
  -k, --keep-db    keep docker services data (.docker/services/, database)
  -h, --help       show this help
EOF
}

# parse arguments
KEEP_DB=0
for arg in "$@"; do
    case "$arg" in
        -y|--yes) UI_ASSUME_YES=1 ;;
        -k|--keep-db) KEEP_DB=1 ;;
        -h|--help) usage; exit 0 ;;
        *) ui_error "Unknown option: $arg"; usage; exit 1 ;;
    esac
done

# use sudo only when not running as root
SUDO=""
if [ "$(id -u)" -ne 0 ]; then
    SUDO="sudo"
fi

# items to remove: path|description
ITEMS=(
    "var/|cache & logs"
    "vendor/|composer packages"
    "composer.lock|composer lock file"
    "node_modules/|npm packages"
    "public/assets/|built frontend assets"
    "public/bundles/|symfony bundles assets"
    "package-lock.json|npm lock file"
)
DB_ITEM=".docker/services/|docker services data (MySQL database, logs)"

# get human readable size of path
item_size() {
    $SUDO du -sh "$1" 2>/dev/null | cut -f1
}

ui_banner "Admin Suite · Cleaner" "dependencies · build artifacts · cache"

# ---------------------------------------------------------------------------
ui_section "Scanning project"

TO_REMOVE=()
for item in "${ITEMS[@]}" "$DB_ITEM"; do
    IFS='|' read -r path description <<< "$item"
    if [ -e "$path" ]; then
        printf "  ${C_YELLOW}●${C_RESET} %-20s ${C_DIM}%-44s${C_RESET} %s\n" "$path" "$description" "$(item_size "$path")"
        TO_REMOVE+=("$path")
    else
        printf "  ${C_DIM}○ %-20s %-44s not found${C_RESET}\n" "$path" "$description"
    fi
done

if [ "${#TO_REMOVE[@]}" -eq 0 ]; then
    echo
    ui_success "Nothing to remove, project is already clean"
    exit 0
fi

# ---------------------------------------------------------------------------
ui_section "Confirmation"

# docker services data contains database, ask separately (default no)
REMOVE_DB=0
if [ -e ".docker/services/" ] && [ "$KEEP_DB" -eq 0 ]; then
    if ui_is_interactive; then
        ui_warn "${C_BOLD}.docker/services/${C_RESET}${C_YELLOW} contains your local MySQL database data!"
        ui_confirm "Remove docker services data (database) too?" n && REMOVE_DB=1
    else
        REMOVE_DB=1
    fi
fi

# build final list
FINAL=()
for path in "${TO_REMOVE[@]}"; do
    if [ "$path" = ".docker/services/" ] && [ "$REMOVE_DB" -eq 0 ]; then
        continue
    fi
    FINAL+=("$path")
done

if [ "${#FINAL[@]}" -eq 0 ]; then
    ui_info "Nothing selected for removal"
    exit 0
fi

if ! ui_confirm "Remove ${#FINAL[@]} item(s)?" y; then
    ui_warn "Cleaning cancelled"
    exit 0
fi

# stop running containers before removing their data
if [ "$REMOVE_DB" -eq 1 ] && command -v docker >/dev/null 2>&1 \
    && [ -n "$(docker compose ps -q 2>/dev/null)" ]; then
    ui_run "Stopping running docker containers" docker compose down --remove-orphans
fi

# authenticate sudo before spinner hides password prompt
if [ -n "$SUDO" ] && ! sudo -n true 2>/dev/null; then
    ui_info "sudo password is required (some files are owned by root/www-data)"
    sudo -v || { ui_error "sudo authentication failed"; exit 1; }
fi

# ---------------------------------------------------------------------------
ui_section "Removing"

FAILED=0
for path in "${FINAL[@]}"; do
    $SUDO rm -rf -- "$path" 2>/dev/null
    if [ ! -e "$path" ]; then
        ui_success "Removed ${C_BOLD}${path}${C_RESET}"
    else
        ui_error "Failed to remove ${path}"
        FAILED=1
    fi
done

if [ -e ".docker/services/" ] && [ "$REMOVE_DB" -eq 0 ]; then
    ui_skip "Kept .docker/services/ (database data)"
fi

echo
if [ "$FAILED" -eq 0 ]; then
    echo "  ${C_GREEN}${C_BOLD}Project cleaned successfully${C_RESET}"
    echo "  ${C_DIM}run ${C_RESET}${C_CYAN}bash scripts/install.sh${C_RESET}${C_DIM} to install dependencies again${C_RESET}"
    echo
    exit 0
fi

echo "  ${C_RED}${C_BOLD}Cleaning finished with errors${C_RESET}"
echo
exit 1
