#!/bin/bash
set -euo pipefail

app_dir=/var/www/fspbx
old_unit=event_guard.service
old_file="/etc/systemd/system/$old_unit"
new_unit=fspbx-sip-firewall.service

old_running=false
if systemctl is-active --quiet "$old_unit"; then
    old_running=true
    systemctl stop "$old_unit"
fi

if ! bash "$app_dir/install/install-sip-firewall.sh"; then
    if [[ "$old_running" == true ]]; then
        systemctl disable --now "$new_unit" || true
        systemctl start "$old_unit"
    fi
    echo "Could not activate FS PBX SIP Firewall. Check journalctl -u $new_unit." >&2
    exit 1
fi

if systemctl is-enabled --quiet "$old_unit"; then
    systemctl disable "$old_unit"
fi

legacy_dir="$app_dir/public/app/event_guard"
if [[ -d "$legacy_dir" && "$(realpath "$legacy_dir")" == "$legacy_dir" ]]; then
    # Older releases also shipped the PHP pages. Remove only known files and empty directories.
    (
        cd "$legacy_dir"
        find . -depth -type f \( -path './app_config.php' -o -path './app_menu.php' \
            -o -path './app_languages.php' -o -path './event_guard_log_edit.php' -o -path './event_guard_logs.php' \
            -o -path './resources/classes/event_guard.php' -o -path './resources/service/event_guard.php' \
            -o -path './resources/service/debian.service' \) -delete
        find ./ -depth -type d -empty \( -path './resources/classes' -o -path './resources/service' -o -path './resources' \) -delete
    )
    rmdir --ignore-fail-on-non-empty "$legacy_dir"
fi

rm -f "$old_file"
systemctl daemon-reload
