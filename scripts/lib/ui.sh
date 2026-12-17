#!/bin/bash
# shared terminal ui helpers for project scripts (colors, spinner, prompts)

# enable colors only for interactive terminal (respect NO_COLOR standard)
if [ -t 1 ] && [ -z "${NO_COLOR:-}" ] && [ "$(tput colors 2>/dev/null || echo 0)" -ge 8 ]; then
    C_RESET=$'\033[0m'
    C_BOLD=$'\033[1m'
    C_DIM=$'\033[2m'
    C_RED=$'\033[0;31m'
    C_GREEN=$'\033[0;32m'
    C_YELLOW=$'\033[0;33m'
    C_BLUE=$'\033[0;34m'
    C_MAGENTA=$'\033[0;35m'
    C_CYAN=$'\033[0;36m'
else
    C_RESET='' C_BOLD='' C_DIM='' C_RED='' C_GREEN='' C_YELLOW='' C_BLUE='' C_MAGENTA='' C_CYAN=''
fi

# status symbols
S_OK="${C_GREEN}✔${C_RESET}"
S_FAIL="${C_RED}✖${C_RESET}"
S_WARN="${C_YELLOW}⚠${C_RESET}"
S_INFO="${C_BLUE}ℹ${C_RESET}"
S_SKIP="${C_DIM}↷${C_RESET}"

# interactive mode = stdin and stdout are terminals and --yes was not passed
UI_ASSUME_YES=${UI_ASSUME_YES:-0}
ui_is_interactive() {
    [ -t 0 ] && [ -t 1 ] && [ "$UI_ASSUME_YES" -eq 0 ]
}

# print banner box with title and subtitle
ui_banner() {
    local title=$1 subtitle=${2:-}
    local width=60 line
    line=$(printf '─%.0s' $(seq 1 $width))
    echo
    echo "${C_CYAN}╭${line}╮${C_RESET}"
    ui_banner_line "${C_BOLD}" "$title" "$width"
    if [ -n "$subtitle" ]; then
        ui_banner_line "${C_DIM}" "$subtitle" "$width"
    fi
    echo "${C_CYAN}╰${line}╯${C_RESET}"
    echo
}

# print one padded banner line (padding computed from character count, not bytes)
ui_banner_line() {
    local style=$1 text=$2 width=$3 padding
    padding=$((width - 2 - ${#text}))
    [ "$padding" -lt 0 ] && padding=0
    printf '%s  %s%s%s%*s%s\n' "${C_CYAN}│${C_RESET}" "$style" "$text" "$C_RESET" "$padding" '' "${C_CYAN}│${C_RESET}"
}

# print section header
ui_section() {
    echo
    echo "${C_BOLD}${C_MAGENTA}▸ $1${C_RESET}"
}

ui_info() { echo "  ${S_INFO} $*"; }
ui_success() { echo "  ${S_OK} $*"; }
ui_warn() { echo "  ${S_WARN} ${C_YELLOW}$*${C_RESET}"; }
ui_error() { echo "  ${S_FAIL} ${C_RED}$*${C_RESET}" >&2; }
ui_skip() { echo "  ${S_SKIP} ${C_DIM}$*${C_RESET}"; }

# ask yes/no question: ui_confirm "question" [default y|n] 
# non-interactive mode returns default answer (or yes when --yes was passed)
ui_confirm() {
    local question=$1 default=${2:-n} hint answer
    if [ "$UI_ASSUME_YES" -eq 1 ]; then
        return 0
    fi
    if ! ui_is_interactive; then
        [ "$default" = "y" ]
        return
    fi
    [ "$default" = "y" ] && hint="Y/n" || hint="y/N"
    while true; do
        read -r -p "  ${C_YELLOW}?${C_RESET} ${C_BOLD}${question}${C_RESET} ${C_DIM}[${hint}]${C_RESET} " answer
        answer=${answer:-$default}
        case "${answer,,}" in
            y|yes|a|ano) return 0 ;;
            n|no|ne) return 1 ;;
            *) echo "    ${C_DIM}please answer y or n${C_RESET}" ;;
        esac
    done
}

# format seconds to human readable duration
ui_duration() {
    local seconds=$1
    if [ "$seconds" -ge 60 ]; then
        printf '%dm %02ds' $((seconds / 60)) $((seconds % 60))
    else
        printf '%ds' "$seconds"
    fi
}

# run command with spinner, output goes to log file (or terminal in verbose mode)
# usage: ui_run "label" command [args...]
UI_VERBOSE=${UI_VERBOSE:-0}
UI_LOG_FILE=${UI_LOG_FILE:-/dev/null}
UI_LAST_DURATION=0
ui_run() {
    local label=$1
    shift
    local start status pid frame=0
    local frames=('⠋' '⠙' '⠹' '⠸' '⠼' '⠴' '⠦' '⠧' '⠇' '⠏')
    start=$(date +%s)
    {
        echo
        echo "===== [$(date '+%Y-%m-%d %H:%M:%S')] $label"
        echo "\$ $*"
    } >> "$UI_LOG_FILE"
    if [ "$UI_VERBOSE" -eq 1 ] || [ ! -t 1 ]; then
        # plain mode: stream command output
        echo "  ${C_BLUE}→${C_RESET} ${label}..."
        "$@" 2>&1 | tee -a "$UI_LOG_FILE" | sed "s/^/    ${C_DIM}│${C_RESET} /"
        status=${PIPESTATUS[0]}
    else
        # spinner mode: hide output into log file
        "$@" >> "$UI_LOG_FILE" 2>&1 < /dev/null &
        pid=$!
        tput civis 2>/dev/null
        while kill -0 "$pid" 2>/dev/null; do
            printf "\r  ${C_CYAN}%s${C_RESET} %s ${C_DIM}(%s)${C_RESET}\033[K" \
                "${frames[frame]}" "$label" "$(ui_duration $(($(date +%s) - start)))"
            frame=$(((frame + 1) % ${#frames[@]}))
            sleep 0.1
        done
        wait "$pid"
        status=$?
        tput cnorm 2>/dev/null
        printf "\r\033[K"
    fi
    UI_LAST_DURATION=$(($(date +%s) - start))
    if [ "$status" -eq 0 ]; then
        echo "  ${S_OK} ${label} ${C_DIM}($(ui_duration "$UI_LAST_DURATION"))${C_RESET}"
    else
        echo "  ${S_FAIL} ${C_RED}${label} failed${C_RESET} ${C_DIM}(exit code ${status})${C_RESET}"
        if [ "$UI_VERBOSE" -eq 0 ] && [ -f "$UI_LOG_FILE" ]; then
            echo "    ${C_DIM}last lines of ${UI_LOG_FILE}:${C_RESET}"
            tail -n 15 "$UI_LOG_FILE" | sed "s/^/    ${C_DIM}│${C_RESET} /"
        fi
    fi
    return "$status"
}

# restore cursor when script is interrupted
ui_cleanup() {
    [ -t 1 ] && tput cnorm 2>/dev/null
    return 0
}
trap ui_cleanup EXIT
trap 'ui_cleanup; echo; ui_error "Interrupted"; exit 130' INT TERM
