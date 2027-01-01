#!/bin/bash
# execute command on the docker host (outside of the container)
# usage: admin-suite-host [-u user] [-D working_directory] command [arguments...]
set -eu

user=root
directory=/
while getopts 'u:D:' option; do
    case "$option" in
        u) user="$OPTARG" ;;
        D) directory="$OPTARG" ;;
        *) exit 2 ;;
    esac
done
shift $((OPTIND - 1))

# enter namespaces of the host init process (requires "pid: host" and "privileged: true")
# shellcheck disable=SC2016
exec nsenter --target 1 --mount --uts --ipc --net -- /bin/sh -c '
    user=$1
    directory=$2
    shift 2

    # build clean environment for the target user
    HOME=$(getent passwd "$user" | cut -d: -f6)
    HOME=${HOME:-/}
    USER=$user
    LOGNAME=$user
    LANG=${LANG:-C.UTF-8}
    PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/snap/bin
    export HOME USER LOGNAME LANG PATH
    unset SUDO_COMMAND SUDO_USER SUDO_UID SUDO_GID SUDO_HOME MAIL

    cd "$directory" 2>/dev/null || cd /

    if [ "$user" = root ]; then
        exec "$@"
    fi
    exec runuser -u "$user" -- "$@"
' admin-suite-host "$user" "$directory" "$@"
