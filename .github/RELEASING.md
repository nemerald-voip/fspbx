# Publishing FS PBX

Increase the stable `X.Y.Z` release version in `config/version.php` and push it to
`main`. The **Publish release** workflow tags that commit, creates a draft, builds
the core frontend assets, and uploads the archive and checksum. It downloads and
verifies the uploaded files before publishing the release and refreshing the
website's release list. No personal access token is required.

Each new FS PBX release automatically uses the latest stable Vacanza `holidays` release on PyPI. The workflow saves the exact Python package versions and wheel hashes in the draft asset `fspbx-holiday-requirements.txt` before building. Retries and verification use that same file. If the latest Vacanza release is incompatible with the build environment, the workflow reports the failure.

Calendar coverage starts in the tagged commit's UTC year and includes the following three years. The workflow packages the calendars in the core release archive and compares the downloaded files with the generator output before publication. Fresh installs and `app:update` activate the catalog with the release. When upstream renames a holiday, add the new source name and original canonical name under its country in `.github/scripts/holidays/aliases.json` to preserve saved selections.

Local builds reuse the installed release's calendar. On a source-only checkout, `npm run dev` and `npm run build` generate a local catalog in `storage/app/holidays` on first use. This requires Python 3 with `venv` and access to PyPI. To run calendar tests before building the UI, use `bash build/local-holiday-calendar.sh` once.

For written release notes, include `.github/release-notes/vX.Y.Z.md` in the same
commit. Otherwise GitHub generates the notes automatically.

A failed build or verification leaves the release as a draft. Retry the failed
workflow from the Actions tab. Alternatively, run **Publish release** manually
from `main`, supplying the draft's tag as `ref`.

Manual retries use the workflow tooling from `main` while building the original
tagged source. Release-tooling fixes can therefore be applied without retagging.

Tags always identify the original commit. If the source needs a fix, increase the
version again; the workflow will not move an existing tag. Published assets are
never overwritten. Retrying an older release cannot replace a newer latest
release.
