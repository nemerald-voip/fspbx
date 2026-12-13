"""Install FS PBX's HTTP-only Fail2Ban policy or migrate the shipped legacy jails."""

import argparse
import hashlib
import os
import re
import subprocess
import sys
import tempfile
import time
from configparser import ConfigParser
from pathlib import Path


SOURCE = Path(__file__).resolve().parent
FAIL2BAN = Path("/etc/fail2ban")
SITE = Path("/etc/nginx/sites-available/fspbx.conf")
JAIL = "fspbx-http-volume"
LEGACY = {
    # maxretry, bantime, findtime, sha256 of the filter shipped by install_fail2ban.sh
    "nginx-404": (30, 3600, 60, "023b6337b954a9b2ce034bda54914c3e1f772f1cbf77aa97beedfe1bc2e848a2"),
    "nginx-dos": (300, 86400, 60, "b8b3d76d0a19136cfb90ec189fcc0e0f508e47a98742743bfc9d9da51f09b901"),
    "nginx-badbots": (5, 86400, 300, "fb54eb96c8029e42099662c78342f4693b15947a25117badc3a35a6ec65eef4d"),
}
SECTION = re.compile(r"^[ \t]*\[([^]\n]+)\][^\n]*\n.*?(?=^[ \t]*\[|\Z)", re.M | re.S)


def defines_jail(path, names):
    return path.is_file() and any(match[1] in names for match in SECTION.finditer(path.read_text()))


def jail_files():
    return [path for path in (FAIL2BAN / "jail.d").iterdir() if path.suffix in {".conf", ".local"}]


def retire_stock_jails(text, installed):
    matches = [match for match in SECTION.finditer(text) if match[1] in LEGACY]
    if len(matches) != len(LEGACY) or {match[1] for match in matches} != LEGACY.keys():
        return None
    if any(defines_jail(path, LEGACY) for path in jail_files()):
        return None
    for match in reversed(matches):
        name = match[1]
        retries, ban, window, digest = LEGACY[name]
        filter_path = FAIL2BAN / "filter.d" / (name + ".conf")
        if (filter_path.with_suffix(".local").exists() or not filter_path.is_file()
                or hashlib.sha256(filter_path.read_bytes()).hexdigest() != digest):
            return None
        section = ConfigParser(interpolation=None)
        section.read_string(match[0])
        expected = dict(enabled="true", port="80,443", protocol="tcp", filter=name,
                        logpath="/var/log/nginx/access*.log", maxretry=str(retries),
                        bantime=str(ban), findtime=str(window),
                        action=f"iptables-allports[name={name}, protocol=all]")
        if installed and section[name].get("enabled") == "false":
            expected["enabled"] = "false"
        if dict(section[name]) != expected:
            return None
        # Keep any comments and unrelated settings in jail.local verbatim.
        retired = re.sub(r"(?mi)^([ \t]*enabled[ \t]*=[ \t]*)true([ \t]*)$",
                         r"\g<1>false\2", match[0])
        text = text[:match.start()] + retired + text[match.end():]
    return text


def atomic_write(path, data):
    path = path.resolve()
    current = path.stat() if path.exists() else None
    with tempfile.NamedTemporaryFile(dir=path.parent, delete=False) as stream:
        temp = Path(stream.name)
        try:
            stream.write(data)
            stream.flush()
            if current:
                os.fchown(stream.fileno(), current.st_uid, current.st_gid)
            os.fchmod(stream.fileno(), current.st_mode & 0o7777 if current else 0o644)
            os.replace(temp, path)
        finally:
            temp.unlink(missing_ok=True)


def configure(upgrade):
    jail = FAIL2BAN / "jail.d" / (JAIL + ".conf")
    local = FAIL2BAN / "jail.local"
    old = local.read_text() if local.exists() else ""
    legacy = any(match[1] in LEGACY for match in SECTION.finditer(old))
    if upgrade and not legacy and not jail.exists():
        print("FS PBX legacy nginx jails were not detected. Skipping HTTP jail migration.")
        return
    changes = {
        FAIL2BAN / "filter.d" / (JAIL + ".conf"): (SOURCE / "filter.d" / (JAIL + ".conf")).read_bytes(),
        jail: (SOURCE / (JAIL + ".conf")).read_bytes(),
    }
    if any(path.exists() and path.read_bytes() != data for path, data in changes.items()):
        print("Custom FS PBX HTTP jail or filter found. Review the web protection configuration.")
        return
    if legacy:
        retired = retire_stock_jails(old, jail.exists())
        if retired is None:
            print("Custom legacy nginx jail settings or filters found. Review the web protection configuration.")
            return
        changes[local] = retired.encode()
    if not SITE.is_file():
        if not upgrade:
            raise FileNotFoundError(f"FS PBX nginx site missing at {SITE}")
        print(f"FS PBX nginx site missing at {SITE}. Review the web protection configuration.")
        return
    site = SITE.read_bytes()
    changes[SITE] = re.sub(
        rb"(?m)^([ \t]*location = /(?:favicon\.ico|robots\.txt)[ \t]+\{[ \t]*)"
        rb"access_log off;[ \t]*(log_not_found off;[ \t]*\}[ \t]*$)", rb"\1\2", site,
    )
    previous = {}
    nginx_reloaded = fail2ban_reloaded = False
    started = False
    has_override = any(defines_jail(path, {JAIL}) for path in [local, *jail_files()] if path != jail)
    active = subprocess.run(["systemctl", "is-active", "--quiet", "fail2ban"]).returncode == 0
    try:
        for path, data in changes.items():
            before = path.read_bytes() if path.exists() else None
            if before != data:
                atomic_write(path, data)
                previous[path] = before
        subprocess.run(["nginx", "-t"], check=True)
        subprocess.run(["fail2ban-client", "-t"], check=True)
        if SITE in previous:
            subprocess.run(["systemctl", "reload", "nginx"], check=True)
            nginx_reloaded = True
        if active:
            fail2ban_reloaded = True
            subprocess.run(["fail2ban-client", "reload"], check=True)
        elif not upgrade:
            subprocess.run(["systemctl", "start", "fail2ban"], check=True)
            started = True
        if (active or started) and not has_override:
            for attempt in range(10):
                result = subprocess.run(["fail2ban-client", "get", JAIL, "logpath"],
                                        capture_output=True, text=True)
                if result.returncode == 0 and "/var/log/nginx/access.log" in result.stdout.split():
                    break
                if attempt < 9:
                    time.sleep(1)
            else:
                raise RuntimeError(f"{JAIL} is not monitoring /var/log/nginx/access.log")
    except BaseException:
        for path, before in reversed(previous.items()):
            if before is None:
                path.unlink()
            else:
                atomic_write(path, before)
        if nginx_reloaded:
            subprocess.run(["systemctl", "reload", "nginx"])
        if fail2ban_reloaded:
            subprocess.run(["fail2ban-client", "reload"])
        if started:
            subprocess.run(["systemctl", "stop", "fail2ban"])
        raise


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--upgrade", action="store_true")
    mode.add_argument("--install", action="store_true")
    try:
        configure(parser.parse_args().upgrade)
    except (OSError, ValueError, RuntimeError, subprocess.CalledProcessError) as error:
        sys.exit(str(error))
