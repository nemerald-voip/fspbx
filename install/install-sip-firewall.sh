#!/bin/bash
set -euo pipefail

app_dir=/var/www/fspbx
unit=fspbx-sip-firewall.service
source_unit="$app_dir/install/$unit"
installed_unit="/etc/systemd/system/$unit"

if ! cmp -s "$source_unit" "$installed_unit"; then
    install -m 0644 "$source_unit" "$installed_unit"
fi
systemctl daemon-reload
# Type=notify waits until the subscription and firewall rules are ready.
systemctl restart "$unit"
systemctl enable "$unit"
