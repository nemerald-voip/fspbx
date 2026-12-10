"""Write the exact PyPI wheels used to generate one FS PBX release's calendars."""
import json
from pathlib import Path
import re
import subprocess
import sys
from urllib.request import urlopen


def resolve():
    # An unqualified pip install can silently fall back to an older release
    # when the latest requires a newer Python interpreter.
    with urlopen("https://pypi.org/pypi/holidays/json", timeout=30) as response:
        latest = json.load(response)["info"]["version"]
    report = subprocess.check_output([
        sys.executable, "-m", "pip", "--isolated", "--disable-pip-version-check", "install",
        "--index-url", "https://pypi.org/simple", "--only-binary=:all:", "--ignore-installed",
        "--dry-run", "--quiet", "--report", "-", "-r", str(Path(__file__).with_name("requirements.txt")),
        f"holidays<={latest}",
    ], text=True)
    packages = json.loads(report)["install"]
    chosen = next(p["metadata"]["version"] for p in packages if p["metadata"]["name"].lower() == "holidays")
    if chosen != latest:
        raise ValueError(f"Latest Vacanza release is {latest}, but pip selected {chosen}. Check the build interpreter and dependencies.")
    lines = []
    for item in packages:
        name, version = item["metadata"]["name"], item["metadata"]["version"]
        digest = item["download_info"]["archive_info"]["hashes"]["sha256"]
        if item.get("is_yanked") or not re.fullmatch(r"[0-9a-f]{64}", digest):
            raise ValueError(f"Unusable wheel for {name} {version}")
        lines.append(f"{name}=={version} --hash=sha256:{digest}")
    return "\n".join(sorted(lines)) + "\n"


if __name__ == "__main__":
    Path(sys.argv[1]).write_text(resolve(), encoding="utf-8")
