#!/bin/bash
# install application dependencies, build frontend assets and prepare storage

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
${C_BOLD}Usage:${C_RESET} scripts/install.sh [options]

Install backend & frontend dependencies (via docker), build assets and fix var/ permissions.

${C_BOLD}Options:${C_RESET}
  -y, --yes        non-interactive mode, answer yes to all questions
  -f, --force      reinstall all parts even if already installed
  -v, --verbose    show full output of every step
  -h, --help       show this help
EOF
}

# parse arguments
FORCE=0
for arg in "$@"; do
    case "$arg" in
        -y|--yes) UI_ASSUME_YES=1 ;;
        -f|--force) FORCE=1 ;;
        -v|--verbose) UI_VERBOSE=1 ;;
        -h|--help) usage; exit 0 ;;
        *) ui_error "Unknown option: $arg"; usage; exit 1 ;;
    esac
done

# log file for commands output
UI_LOG_FILE=$(mktemp "${TMPDIR:-/tmp}/admin-suite-install.XXXXXX.log")

# use sudo only when not running as root
SUDO=""
if [ "$(id -u)" -ne 0 ]; then
    SUDO="sudo"
fi

# step results for final summary
SUMMARY=()
FAILED=0
add_summary() {
    SUMMARY+=("$1|$2|$3")
}

# decide if step should run: missing target or user wants reinstall
should_install() {
    local target=$1 name=$2
    if [ ! -e "$target" ]; then
        return 0
    fi
    if [ "$FORCE" -eq 1 ]; then
        ui_info "${name} already installed, reinstalling (--force)"
        return 0
    fi
    if ui_is_interactive && ui_confirm "${name} already installed (${target}). Reinstall?" n; then
        return 0
    fi
    return 1
}

# run step and record result
run_step() {
    local name=$1
    shift
    if ui_run "$name" "$@"; then
        add_summary ok "$name" "$(ui_duration "$UI_LAST_DURATION")"
        return 0
    fi
    add_summary fail "$name" "$(ui_duration "$UI_LAST_DURATION")"
    FAILED=1
    return 1
}

ui_banner "Admin Suite · Installer" "dependencies · assets · permissions"
START_TIME=$(date +%s)

# ---------------------------------------------------------------------------
ui_section "Checking requirements"

if ! command -v docker >/dev/null 2>&1; then
    ui_error "docker is not installed (https://docs.docker.com/engine/install/)"
    exit 1
fi
ui_success "docker ${C_DIM}$(docker --version | awk '{print $3}' | tr -d ',')${C_RESET}"

if ! docker compose version >/dev/null 2>&1; then
    ui_error "docker compose plugin is not installed"
    exit 1
fi
ui_success "docker compose ${C_DIM}$(docker compose version --short 2>/dev/null)${C_RESET}"

if ! docker info >/dev/null 2>&1; then
    ui_error "docker daemon is not running or current user has no access to it"
    exit 1
fi
ui_success "docker daemon is running"

if [ -f .env ]; then
    APP_ENV_VALUE=$(grep -E '^APP_ENV=' .env | tail -n1 | cut -d= -f2)
    ui_success ".env found ${C_DIM}(APP_ENV=${APP_ENV_VALUE:-unknown})${C_RESET}"
else
    ui_warn ".env file not found"
fi

# ---------------------------------------------------------------------------
ui_section "Installation plan"

print_plan_item() {
    local target=$1 name=$2
    if [ -e "$target" ] && [ "$FORCE" -eq 0 ]; then
        echo "  ${C_GREEN}●${C_RESET} ${name} ${C_DIM}— installed${C_RESET}"
    else
        echo "  ${C_YELLOW}○${C_RESET} ${name} ${C_DIM}— will be installed${C_RESET}"
    fi
}
print_plan_item "vendor/" "Backend dependencies (composer)"
print_plan_item "node_modules/" "Frontend dependencies (npm)"
print_plan_item "public/assets/" "Frontend assets build (webpack encore)"
echo "  ${C_YELLOW}○${C_RESET} Storage permissions for var/ ${C_DIM}— requires sudo${C_RESET}"

echo
if ! ui_confirm "Continue with installation?" y; then
    ui_warn "Installation cancelled"
    exit 0
fi

# ---------------------------------------------------------------------------
ui_section "Backend"

if should_install "vendor/" "Backend dependencies"; then
    run_step "Installing composer packages" docker compose run --rm composer composer install --ignore-platform-reqs --no-interaction --no-progress
else
    ui_skip "Backend dependencies already installed"
    add_summary skip "Installing composer packages" "-"
fi

# ---------------------------------------------------------------------------
ui_section "Frontend"

FRONTEND_DEPS_OK=1
if should_install "node_modules/" "Frontend dependencies"; then
    run_step "Installing npm packages" docker compose run --rm node npm install --loglevel=error --no-fund --no-audit || FRONTEND_DEPS_OK=0
else
    ui_skip "Frontend dependencies already installed"
    add_summary skip "Installing npm packages" "-"
fi

if [ "$FRONTEND_DEPS_OK" -eq 0 ]; then
    ui_skip "Skipping assets build (npm install failed)"
    add_summary skip "Building frontend assets" "-"
elif should_install "public/assets/" "Frontend assets"; then
    run_step "Building frontend assets" docker compose run --rm node npm run build
else
    ui_skip "Frontend assets already built"
    add_summary skip "Building frontend assets" "-"
fi

# ---------------------------------------------------------------------------
ui_section "Storage permissions"

SUDO_OK=1
if [ -n "$SUDO" ] && ! sudo -n true 2>/dev/null; then
    ui_info "sudo password is required to change owner of var/ to www-data"
    if ! sudo -v; then
        ui_error "sudo authentication failed"
        add_summary fail "Setting permissions for var/" "-"
        FAILED=1
        SUDO_OK=0
    fi
fi
if [ "$SUDO_OK" -eq 1 ]; then
    run_step "Setting permissions for var/" \
        bash -c "$SUDO mkdir -p var/ && $SUDO chmod -R 777 var/ && $SUDO chown -R www-data:www-data var/"
fi

# ---------------------------------------------------------------------------
ui_section "Summary"

for item in "${SUMMARY[@]}"; do
    IFS='|' read -r status name duration <<< "$item"
    case "$status" in
        ok) printf "  %s %-40s ${C_DIM}%s${C_RESET}\n" "$S_OK" "$name" "$duration" ;;
        fail) printf "  %s ${C_RED}%-40s${C_RESET} ${C_DIM}%s${C_RESET}\n" "$S_FAIL" "$name" "$duration" ;;
        skip) printf "  %s ${C_DIM}%-40s skipped${C_RESET}\n" "$S_SKIP" "$name" ;;
    esac
done

TOTAL=$(ui_duration $(($(date +%s) - START_TIME)))
echo
if [ "$FAILED" -eq 0 ]; then
    echo "  ${C_GREEN}${C_BOLD}Installation completed successfully${C_RESET} ${C_DIM}in ${TOTAL}${C_RESET}"
    echo "  ${C_DIM}log: ${UI_LOG_FILE}${C_RESET}"
    echo
    echo "  ${C_BOLD}Next steps:${C_RESET}"
    echo "    ${C_CYAN}docker compose up --build${C_RESET}   ${C_DIM}start development containers${C_RESET}"
    echo "    ${C_CYAN}bash scripts/migrate.sh${C_RESET}     ${C_DIM}create database & run migrations${C_RESET}"
    echo
    exit 0
fi

echo "  ${C_RED}${C_BOLD}Installation finished with errors${C_RESET} ${C_DIM}in ${TOTAL}${C_RESET}"
echo "  ${C_DIM}full log: ${UI_LOG_FILE}${C_RESET}"
echo
exit 1
