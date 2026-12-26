# SPPOS GitHub Security Cleanup Report

Date: 2026-12-26
Repository: `https://github.com/bharathweb870-ux/sppos` (public)

No secret values are included in this report.

## 1. Findings and severity

| ID | Severity | Finding | Status |
| --- | --- | --- | --- |
| SEC-01 | Critical | `.env.bak-tunnel` was tracked and pushed to the public repository. It contains a non-empty Laravel `APP_KEY` (the same key used by the local `.env`), plus local DB connection settings (MySQL database `saas_pos`, user `root`, empty password) and a tunnel-era `APP_URL`. Mail and Redis values in that file are literal `null`. | File removed from HEAD and local Git history. Key must still be rotated (see section 4). |
| SEC-02 | High | `.gitignore` only ignored `.env`, `.env.backup` and `.env.production`. Other environment backups such as `.env.bak-tunnel` were not ignored, so the file could be committed again. | Fixed: `.env.*` is ignored with `!.env.example`. |
| SEC-03 | Medium | Local backup archives exist in `storage/app/backups/` (`pos-*.sql.gz`). They contain application data but are not tracked (ignored by existing Git ignore rules). | Not tracked. Keep out of Git. |
| SEC-04 | Medium | Public exposure of `APP_KEY` makes encrypted application data recoverable by anyone who also gets the DB dump. Live local DB has 5 encrypted `platform_settings` values: `payment_api_key`, `payment_secret`, `payment_app_id`, `payment_app_secret`, `mail_api_key`. | Rotation required. Not rotated automatically. |
| SEC-05 | Info | No third-party credentials (AWS, GitHub, Stripe, Google, Slack, private keys, JWTs) were found in any commit. Only the local `APP_KEY` pattern matched. | No revocation needed for third-party services. |
| SEC-06 | Info | Repository has 1 branch (`main`), no tags, 0 forks, 0 watchers. Visibility: public. Collaborators and branch protection could not be listed without authenticated GitHub API access. | Visibility not changed. |

### What the exposed `APP_KEY` protects

- Encrypted cookies and encrypted session/cookie payloads (`SESSION_ENCRYPT=false`, `SESSION_DRIVER=database`, so DB session rows are not encrypted, but the session cookie is encrypted).
- `encrypt()` / `decrypt()` values in `platform_settings` (mail/payment/SMS API settings). Five rows exist and look encrypted.
- Signed URLs and any `Crypt::` usage. No Eloquent `encrypted` model casts were found in `app/`.
- It does not protect user passwords (hashed with bcrypt) or password reset tokens in the normal Laravel way.

## 2. Files removed / ignore changes

- Removed from the Git index and all local commits: `.env.bak-tunnel` (local ignored copy is kept for now; delete it after rotation).
- `.gitignore`: replaced individual env ignores with:
  - `.env`
  - `.env.*`
  - `!.env.example`
- `.env.example` stays tracked and contains no secret values (empty `APP_KEY`, empty DB password, empty AWS keys).
- No other tracked sensitive files found:
  - `vendor/`, `node_modules/`, `storage/logs/`, `public/build/` are not tracked.
  - `bootstrap/cache/.gitignore` is the only tracked file there.
  - No SQL dumps, database files, logs, private keys, ZIP/tar archives are tracked.
  - `database/database.sqlite`, `.env`, `public/build/`, `storage/app/backups/` are ignored and untracked.
- Untracked `thevsi-kuddi/` (about 3.5 GB reference copy) is not tracked. Keep it out of Git.

## 3. Git history cleanup status

- `.env.bak-tunnel` existed in all 10 original commits from `47da455` to `a1af3c1`.
- Local history was rewritten with `git filter-branch` to remove `.env.bak-tunnel` from every commit on all refs.
- New local history has 11 commits, from `548b7a8` to the report commit on `main`.
- Verification after rewrite:
  - `git log --all -- .env.bak-tunnel` returns no commits.
  - `git rev-list --all --objects` contains no `.env.bak-tunnel` object.
  - History secret scan finds no `APP_KEY` value, private key or third-party token.
  - Only `.env.example` remains tracked under `.env*`.
- **Remote force-push: DONE after owner approval.** `origin/main` was force-pushed with `--force-with-lease` from old head `a1af3c1` to new history (head `3ef2355` at time of push).
- Remote checks after push:
  - `https://raw.githubusercontent.com/bharathweb870-ux/sppos/main/.env.bak-tunnel` returns 404.
  - `.env.example` returns 200 (still tracked).
  - The old commit file URL for `a1af3c1` still returns 200. GitHub keeps old commit objects/caches even after a force-push. Contact GitHub Support to purge old cached views and unreachable commits, or delete and recreate the repository if the owner wants a full purge.
- Force-pushing rewritten history changes every commit hash after the first rewrite point. Consequences:
  - Anyone with a clone must re-clone or reset hard to the new `main`.
  - Open pull requests based on old commits can break.
  - GitHub may keep old commits accessible by SHA/API or cached views for some time, and forks (currently 0) would keep copies. Ask GitHub Support to purge cached views/old objects if needed.
  - Because the repo is public and the key was visible, treat the key as compromised even after history cleanup.

## 4. APP_KEY rotation and migration procedure (not run automatically)

Do this on the machine that holds the live `.env` and database. Do not commit any key.

1. Back up the database first, for example:
   `mysqldump -u root saas_pos > saas_pos-before-key-rotation.sql`
   Store the backup outside Git and delete it when done.
2. Generate a new key without overwriting `.env`:
   `php artisan key:generate --show`
   Save it in a password manager or temporary secure variable.
3. Re-encrypt the 5 encrypted `platform_settings` values before switching the key. They are:
   `payment_api_key`, `payment_secret`, `payment_app_id`, `payment_app_secret`, `mail_api_key`.
   Use a one-off local script (not committed) that:
   - reads the old key from `.env` and the new key from a secure variable,
   - decrypts each value with `Illuminate\Encryption\Encrypter` using the old key,
   - encrypts it with a new `Encrypter` using the new key,
   - updates the row in one DB transaction.
4. Replace `APP_KEY` in `.env` with the new key. Remove the old key from shell history and temporary files.
5. Clear caches and sessions:
   `php artisan optimize:clear`
   Truncate the `sessions` table (all users will be logged out because cookies are encrypted with the old key). Restart queue workers if any.
6. Verify decryption works for all 5 settings without printing values (count rows that decrypt successfully with the new key). Open admin payment/mail settings pages and confirm they load.
7. As an extra precaution, rotate the real PayHere/payment, mail (SMTP/API) and SMS credentials stored in those settings, because the key that protected them was public. Update them in the admin settings page.
8. Delete the local `.env.bak-tunnel` file after rotation.
9. Keep `.env` ignored and never place it in backups that are inside the repository.

If the encrypted settings are empty or not needed, an alternative is: generate a new key, clear those setting values, and re-enter provider credentials in the admin settings UI.

## 5. Credential rotation recommendations

- **Laravel APP_KEY (Critical):** rotate with the migration procedure above. This is the only real secret found in Git history.
- **Local MySQL `root` with empty password:** not a remote credential, but do not expose the local database service to the network. Set a password for local DB use and update local `.env` only.
- **Payment (PayHere), mail and SMS provider keys:** stored encrypted in `platform_settings`. Rotate them in the provider dashboards if there is any chance the database was copied or exposed.
- **GitHub account/repo:** review Settings -> Collaborators, Deploy keys, GitHub Apps, and Actions secrets. Enable secret scanning and push protection. No GitHub tokens were found in the repo.
- **Repository visibility:** kept public as requested; change to private only with owner approval.

## 6. Tests and verification results

- PHP syntax check (`php -l`) for all tracked PHP files: pass.
- `php artisan test --compact`: 303 passed, 3902 assertions.
- `npm run build`: success (Vite build completed).
- `git check-ignore`: `.env`, `.env.bak-tunnel`, `.env.backup`, `.env.production`, `.env.local` ignored; `.env.example` not ignored and tracked.
- History scan: only `.env.bak-tunnel` matched the secret patterns; no third-party credentials or private keys.
- No changes were made to local `.env` or database contents.

## 7. Remaining risks

- The old commit `a1af3c1` and earlier are still reachable on GitHub by commit SHA (verified with a raw file check returning 200). The file is gone from `main`, but GitHub caches/old objects remain until purged. Contact GitHub Support or recreate the repository.
- Anyone who cloned or forked the repository before the rewrite still has the old history and the exposed key.
- The exposed `APP_KEY` is compromised. Until the rotation and re-encryption in section 4 are done, encrypted `platform_settings` values are at risk if the DB is accessed.
- The local `.env.bak-tunnel` still exists on disk (ignored). Delete it after rotation.
- `thevsi-kuddi/` (3.5 GB) remains untracked; do not stage it.
- Public repository collaborators, branch protection and GitHub secret-scanning alerts were not reviewed because they need GitHub authentication.
