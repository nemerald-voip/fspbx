"""Generate FS PBX's offline holiday catalog for four years starting at --year."""
import argparse
import hashlib
import json
import re
from importlib.metadata import distribution
from pathlib import Path

import holidays
import pycountry

ROOT = Path(__file__).resolve().parents[3]
OUTPUT = ROOT / "storage" / "app" / "holidays"
# When upstream renames a holiday, map its new source name to the original
# canonical name under the two-letter country code before regenerating.
ALIASES = json.loads(Path(__file__).with_name("aliases.json").read_text())
# Time-qualified names emitted by the holiday providers (local civil time).
# All other HALF_DAY events remain visible as unconfirmed and never route.
WINDOWS = {
    "AU": {"Christmas Eve (from 6pm)": "18:00", "Christmas Eve (from 7pm)": "19:00",
           "New Year's Eve (from 7pm)": "19:00"},
    "IS": {"Christmas Eve (from 1pm)": "13:00", "New Year's Eve (from 1pm)": "13:00"},
    "PR": {"Christmas Eve (from 12pm)": "12:00"},
    "US": {"Christmas Eve (from 12pm)": "12:00"},
    "TR": {name + " (from 1pm)": "13:00" for name in ("Eid al-Fitr", "Eid al-Adha", "Republic Day")},
}


def encode(obj):
    return (json.dumps(obj, ensure_ascii=False, sort_keys=True, separators=(",", ":")) + "\n").encode()


def make_country(code, regions, first_year):
    years = range(first_year, first_year + 4)
    labels, calendars, region_names = {}, {}, {}
    for region in [None, *regions]:
        params = dict(subdiv=region, years=years, observed=False, language="en_US")
        public = holidays.country_holidays(code, categories="public", **params)
        categories = [("public", public)]
        if "half_day" in public.supported_categories:
            categories.append(("half_day", holidays.country_holidays(code, categories="half_day", **params)))
        dates = []
        for category, calendar in categories:
            for day in sorted(calendar):
                if day.year not in years:
                    continue
                for name in calendar.get_list(day):
                    # Some providers include dated substitute workdays even with observed=False.
                    if re.search(r"\b(observed|substituted|in lieu)\b", name, re.I):
                        continue
                    start = WINDOWS.get(code, {}).get(name) if category == "half_day" else None
                    label = name.split(" (from ")[0] if start else name
                    canonical = ALIASES.get(code, {}).get(label, label)
                    key = hashlib.sha256(canonical.encode()).hexdigest()[:20]
                    labels[key] = label
                    row = [day.isoformat(), key]
                    if category == "half_day":
                        row.append(start or "unconfirmed")
                    dates.append(row)
        calendars[region or ""] = sorted(dates)
        if region:
            iso = pycountry.subdivisions.get(code=f"{code}-{region}")
            aliases = [key for key, value in public.subdivisions_aliases.items() if value == region]
            region_names[region] = iso.name if iso else next(iter(aliases), region)
    return {"names": labels, "regions": calendars}, region_names


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--year", type=int, required=True)
    parser.add_argument("--output", type=Path, default=OUTPUT)
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    files, countries, hashes = {}, {}, {}
    for code, regions in sorted(holidays.list_supported_countries(include_aliases=False).items()):
        data, region_names = make_country(code, regions, args.year)
        files[code + ".json"] = encode(data)
        hashes[code] = hashlib.sha256(files[code + ".json"]).hexdigest()
        country = pycountry.countries.get(alpha_2=code)
        countries[code] = {"name": country.name if country else code, "regions": region_names}
    manifest = {"first_year": args.year, "last_year": args.year + 3, "countries": countries, "files": hashes}
    manifest["checksum"] = hashlib.sha256(encode(manifest)).hexdigest()
    manifest["vacanza_version"] = holidays.__version__
    files["manifest.json"] = encode(manifest)
    dist = distribution("holidays")
    for filename in ("LICENSE", "CONTRIBUTORS"):
        source = next(f for f in dist.files if str(f).endswith("/licenses/" + filename))
        files[filename] = dist.locate_file(source).read_bytes()
    locations = distribution("pycountry")
    license_file = next(f for f in locations.files if str(f).endswith(".dist-info/LICENSE.txt"))
    files["LICENSE-pycountry.txt"] = locations.locate_file(license_file).read_bytes()
    if args.check:
        stale = [name for name, content in files.items() if not (args.output / name).is_file()
                 or (args.output / name).read_bytes() != content]
        extra = {p.name for p in args.output.glob("*.json")} - files.keys()
        if stale or extra:
            raise SystemExit(f"Regenerate holiday catalog for {args.year}: {sorted(stale + list(extra))}")
    else:
        args.output.mkdir(parents=True, exist_ok=True)
        for name, content in files.items():
            (args.output / name).write_bytes(content)
        for path in args.output.glob("*.json"):
            if path.name not in files:
                path.unlink()


if __name__ == "__main__":
    main()
