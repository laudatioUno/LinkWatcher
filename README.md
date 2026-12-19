# LinkWatcher

Nightly URL health watchdog for translation text keys.

LinkWatcher fetches the localisation files of a (public) GitHub repository, picks every text key that contains a URL, checks all of those URLs and sends **one summary mail per night** when something is broken. A small dashboard shows the health of every URL, every key and every language.

- **Sources:** iOS `.strings` (`"key" = "value";`) and Android `strings.xml` (`<string name="key">value</string>`, incl. `string-array` / `plurals`), any number of files and languages – plus the **FAQ pages of the swiyu website** (every question with a link in its answer)
- **Key sync:** new keys are picked up automatically, vanished keys are archived (and restored if they come back)
- **Checks:** parallel (`curl_multi`) with a per-host limit, HEAD with automatic GET fallback, redirects followed, timeouts, delayed retry for failures, identical URLs checked only once
- **Result:** `OK` · `Warnung` (redirect to another URL, slow, 401/403/429 – often bot protection) · `Fehler` (4xx/5xx, DNS, connection, timeout, TLS)
- **Alerting:** one mail per run with all broken URLs, the affected keys/languages and a direct link to the line on GitHub; new vs. still-broken vs. recovered
- **Dashboard:** overview with filters, key × language matrix, key list incl. archive, per-URL history, run log, manual run ("Jetzt prüfen"), ignore list, test mail
- **Dead cron detection:** the dashboard raises an alarm if the nightly run has not happened for 26 h; optional heartbeat ping (e.g. healthchecks.io)
- **No dependencies:** plain PHP 8.1+ with SQLite – no Composer, no framework

## Requirements

PHP 8.1 or newer with the extensions `pdo_sqlite`, `curl`, `dom`, `mbstring` (all standard), a web server and cron.

## Installation

```bash
git clone https://github.com/laudatioUno/LinkWatcher.git
cd LinkWatcher

cp config/config.example.php config/config.php
chmod 600 config/config.php          # contains the SMTP password
php bin/hash-password.php            # → paste the hash into config.php (admin.password_hash)
```

No shell on the server? Leave `admin.password_hash` empty, set `admin.setup_key` (at least 16 random characters) and open the dashboard: it asks for the key and lets you create the first admin in the browser (see [Users and roles](#users-and-roles)).

1. Edit `config/config.php`: sources, mail settings, `app.base_url`.
2. Point the **document root** of the (sub)domain to the `public/` folder. Everything else (`config/`, `data/`, `src/`, `bin/`) must not be reachable from the web. The folders contain `.htaccess` files with `Require all denied` as a second line of defence for Apache.
3. The web server user needs write access to `data/` (SQLite database and lock file).
4. Test the mail settings: `php bin/test-mail.php` (or in the dashboard under *Einstellungen*).
5. Run once by hand: `php bin/run.php`
6. Set up the cron job (as the same user as the web server, so the database stays writable):

```cron
17 3 * * * php /path/to/LinkWatcher/bin/run.php --quiet
```

`bin/run.php` options: `--quiet` (no output), `--no-mail`. Exit codes: `0` OK, `1` problems found, `2` run failed, `3` already running.

## Update

Updating means replacing the application files. Your own data lives in only two places, which must be kept:

| Keep | What it is |
|---|---|
| `config/config.php` | your configuration incl. SMTP password and login hash |
| `data/` | SQLite database (`linkwatcher.sqlite` plus `-wal` / `-shm` files while in use) and the lock file |

Everything else (`bin/`, `public/`, `src/`, `config/config.example.php`, `VERSION`, `.htaccess` files, `README.md`) belongs to the release and is simply overwritten. The release archives do not contain `config/config.php` or anything in `data/`, so unpacking a release over an installation never touches your data.

**1. Back up**

Make sure no check is running (dashboard shows no "Prüfung läuft …", or avoid the cron time), then:

```bash
cd /path/to/LinkWatcher
cp config/config.php ~/linkwatcher-backup-config.php
sqlite3 data/linkwatcher.sqlite ".backup '$HOME/linkwatcher-backup.sqlite'"
# without the sqlite3 tool: copy the whole data/ folder instead
```

**2. Replace the files** – one of these ways:

- **Release archive (recommended):** download `LinkWatcher-<version>.zip` from [Releases](https://github.com/laudatioUno/LinkWatcher/releases), unpack it and copy the contents of the `LinkWatcher-<version>/` folder over the installation, overwriting existing files. With shell access, this also removes files that no longer exist in the new version while protecting your data:

  ```bash
  unzip LinkWatcher-1.1.0.zip
  rsync -a --delete --exclude '/config/config.php' --exclude '/data/' LinkWatcher-1.1.0/ /path/to/LinkWatcher/
  ```

  Via FTP: upload the contents of `LinkWatcher-<version>/` and overwrite – but never delete `config/config.php` or the `data/` folder on the server.
- **Git checkout:** if the installation is a git clone, `git pull` (or `git checkout v1.1.0`). `config/config.php` and `data/` are ignored by git and stay untouched.
- **Test build of a pull request:** every PR has a package under *Actions → run → Artifacts*; install it the same way as a release archive.

**3. Check the configuration**

New options are documented in `config/config.example.php` and the release notes. Your `config/config.php` is never changed automatically: missing options use the built-in defaults, so compare it with `config.example.php` and add what you need (e.g. 1.1.0 adds the `faq_page` source and `checker.redirect_ok_hosts` / `checker.anchor_check_hosts`).

**4. Done – database and verification**

- Database changes are migrated automatically the first time the new version opens the database (next page view or cron run). There is nothing to run by hand.
- Make sure `data/` is still writable for the web server user (and the cron user), especially after uploading via FTP.
- The footer of the dashboard shows the installed version. Start a check with "Jetzt prüfen" to verify everything works.

**Rollback:** put the previous release files back and restore the backup (`config.php` and the `.sqlite` file, after deleting `linkwatcher.sqlite-wal` / `-shm` in `data/`).

## Configuration of the sources

```php
'sources' => [
    [
        'label'  => 'iOS',
        'format' => 'ios_strings',          // ios_strings | android_xml | auto
        'repo'   => 'owner/repository',
        'branch' => 'main',
        'files'  => [
            'de' => 'path/to/de.lproj/Localizable.strings',
            'fr' => 'path/to/fr.lproj/Localizable.strings',
            // …
        ],
    ],
    [
        'label'  => 'Android',
        'format' => 'android_xml',
        'repo'   => 'owner/repository',
        'branch' => 'main',
        'files'  => [
            'de' => 'path/to/values-de/strings.xml',
            // …
        ],
    ],
],
```

Files are downloaded from `raw.githubusercontent.com`; links in the mail and dashboard point to `github.com/…/blob/…#L<line>`. Instead of a path, a direct URL can be used: `'de' => ['url' => 'https://…']`.

Only keys whose value contains an `http(s)://` URL are tracked. `key_filter` (regex) narrows this further, e.g. `'/_link/'`.

Safety net: if a file suddenly contains no URL keys at all, or cannot be downloaded or parsed, nothing is archived and the problem is reported instead.

## Website FAQ (swiyu help pages)

A source with `'format' => 'faq_page'` reads the FAQ of [swiyu.admin.ch/de/hilfe](https://swiyu.admin.ch/de/hilfe). Configure only the help start page per language:

```php
[
    'label'  => 'Website FAQ',
    'format' => 'faq_page',
    'files'  => [
        'de' => ['url' => 'https://swiyu.admin.ch/de/hilfe'],
        'fr' => ['url' => 'https://swiyu.admin.ch/fr/…'],   // start page of each language
    ],
],
```

- **Category pages are found automatically:** every link in the page content whose path starts with the start path plus `-` (`/de/hilfe` → `/de/hilfe-e-id`, `/fr/aide` → `/fr/aide-e-id`). Links in header, navigation and footer and the quick-start guides are ignored. A linked page without any FAQ (e.g. `/de/hilfe-organisationen`) is skipped; pages can also be excluded explicitly with `'exclude' => ['/hilfe-organisationen']` (part of the URL). New categories and questions are picked up, removed ones are archived.
- **One entry per question**, identified by its anchor (e.g. `doc-1jqoaaah20`), which is the same in every language – so the matrix shows each question once with one dot per language – shown with its title and *Category › Section*, linked to the question on the website (`…/hilfe-e-id#doc-…`). Only links inside the answer are checked.
- **Safety net:** if a category page cannot be loaded, or a page that had questions suddenly contains none (e.g. after a redesign), the whole language is reported as source error and nothing is archived.
- Test a page before adding it: `php bin/faq-test.php https://swiyu.admin.ch/fr/… -v` lists the categories, questions and links that were recognised (also works with a saved HTML file: `php bin/faq-test.php page.html <url>`).

Two checker options help with the website links:

- `checker.redirect_ok_hosts` – redirects on these hosts are expected and not reported (e.g. the CMS short links `backend.swiyu.admin.ch/141`, `youtu.be`, `sid.admin.ch`). The redirect target still has to answer.
- `checker.anchor_check_hosts` – for links with `#anchor` on these hosts (e.g. `swiyu.admin.ch/de/hilfe-e-id#doc-…`) the page is loaded and the anchor must exist; otherwise the link is reported as warning, because the page itself still answers 200 when the referenced question was removed.

## Users and roles

| | Admin | Benutzer (user) |
|---|:---:|:---:|
| Overview, matrix, text keys & FAQ, URL details, runs and logs | ✓ | ✓ |
| Re-check a single URL, start a check ("Jetzt prüfen") | ✓ | ✓ |
| Start a check **with** summary mail | ✓ | |
| Exclude a URL from checking / include it again | ✓ | |
| Settings page, test mail | ✓ | |
| Manage accounts ("Benutzer") | ✓ | |

- **Main admin:** the account from `config.php` (`admin.username` / `admin.password_hash`) is always an admin and cannot be changed or locked out in the GUI – it is the way back in. Existing installations keep working with it unchanged.
- **Further accounts** are created by admins under *Benutzer*: username, optional name, role and a start password (min. 10 characters). Accounts can be locked (*nicht aktiv*), get a new password or be deleted. Everyone with a database account can change their own password under *Mein Konto*.
- **First admin without shell:** if there is neither a `password_hash` in `config.php` nor an admin account, the login page shows *Ersten Admin anlegen* – but only when `admin.setup_key` (≥ 16 characters) is set; the key must be entered there. Remove the key from `config.php` afterwards.
- Changes take effect immediately: a locked or deleted account, a changed role or a new password ends existing sessions of that account. Nobody can change their own role, lock or delete themselves, and the last admin cannot be removed.
- Manual runs and excluded URLs record who did it (shown in *Prüfläufe* and on the URL page).

The permissions per role are defined in one place (`Auth::PERMISSIONS` in `src/Auth.php`).

## Security

- The SMTP password lives in `config/config.php` outside the web root (`chmod 600`, ignored by git). Alternatively set it via the environment variable `LINKWATCHER_SMTP_PASSWORD`.
- Accounts with roles (see above), passwords stored as hashes (`password_hash`), session cookies (`HttpOnly`, `SameSite`, `Secure` on HTTPS), CSRF tokens on every form, login throttling (5 attempts / 15 min), strict Content-Security-Policy.
- Check history and runs older than `history_days` (default 90) are deleted automatically.

## Manual run from the dashboard

"Jetzt prüfen" starts a run immediately and redirects to the live log. With PHP-FPM or LiteSpeed the response is returned at once and the check continues in the background; with other setups the browser waits until the run is done (usually well under a minute). Admins can tick "Mail" to also send the summary mail for a manual run. A lock file prevents overlapping runs (cron and manual).

## Project structure

```
bin/        CLI: run.php (cron), hash-password.php, test-mail.php, faq-test.php
config/     config.example.php → config.php
data/       SQLite database, lock file (not in git)
public/     web root: index.php + assets
src/        application code (sync, checker, runner, mail, web UI)
```

## Versioning & releases

The version lives in the `VERSION` file (shown in the dashboard footer and the alert mail).

To publish a release, bump `VERSION` in your pull request (e.g. `1.0.0` → `1.1.0`). When the PR is merged to `main`, the GitHub Action `.github/workflows/release.yml` lints the PHP files, creates the tag `v<version>` and a GitHub release with generated release notes and a `.zip` / `.tar.gz` of the app attached. A version with a suffix (e.g. `1.1.0-beta.1`) is published as pre-release. If the tag already exists, nothing happens; the workflow can also be started by hand under *Actions → Release → Run workflow*.

How to install a new release on the server is described under [Update](#update).
