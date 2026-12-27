# Masrofy

**[Open the live Masrofy app](https://masrofy.page.gd/login)** · [Deployment history](https://github.com/mohamedtalaat23/Masrofy/actions/workflows/deploy-infinityfree.yml)

Choose **Explore demo account** to try the full app with fictional data. The dashboard starts with EGP 1,200 available and a daily guide of EGP 120. Open **Reports** to see how the totals are calculated. No installation or personal information is needed.

Masrofy helps university students in Egypt budget in Egyptian pounds (EGP), set aside transport money and save toward several goals. It addresses [FinTech Egypt consumer problems 17 and 16](https://fintech-egypt.com/problem-statement-consumer-facing.php). This classroom prototype uses manual entries and Cairo dates (`Africa/Cairo`). It has no bank sync, payments or transfers.

## Try the static tour

The [GitHub Pages tour source](../docs/index.html) shows Nour Hassan’s fictional budget in read-only **Preview** mode. Try the theme toggle, **Can I afford it?**, [transaction note search and category filtering](../docs/transactions.html) or **Print report**. The [report](../docs/reports.html) includes a fixed December 2026 vs. November 2026 comparison.

You can [serve the tour locally](#run-the-static-tour). Editing the [tour files](../docs/) does not automatically publish GitHub Pages. Use the [Laravel app](../App/) to sign in, save, edit or delete data, record purchases, archive or restore goals, export CSV or switch to a historical month.

## How InfinityFree hosts Masrofy

InfinityFree runs the PHP application and hosts its MySQL database. The separate GitHub Pages tour uses fixed examples. Only the live app supports signing in and saving changes online.

1. A browser requests a page over HTTPS. The hosting account’s `.htaccess` serves files such as CSS and JavaScript from `public/assets` and sends application requests to `public/index.php`.
2. Laravel checks the session and routes the request to a controller. For example, **Record purchase** sends a POST to `/entry`. Laravel checks the form token, ownership, amount and current budget before saving the expense in MySQL.
3. Laravel redirects to `/transactions`. The HTML renderer fills the transaction list with the signed-in student’s records and returns the page to the browser.

## Automatic deployment

The [GitHub Actions workflow](https://github.com/mohamedtalaat23/Masrofy/blob/main/.github/workflows/deploy-infinityfree.yml) updates an **existing** InfinityFree installation. A push to `main` triggers it when files under `App/`, the [deployment script](https://github.com/mohamedtalaat23/Masrofy/blob/main/.github/deploy_infinityfree.py) or the workflow itself change. README-only edits skip this deployment.

1. **Check the code.** Pull requests and deployments install locked dependencies on PHP 8.4, run the five PHP suites, check PHP syntax and audit the lockfile. The deployment also requires all 16 Chrome suites to pass. Pull requests run these checks without production credentials.
2. **Check the database schema.** The script compares migration files with the server copies. If they differ, the automatic run stops before upload. Back up the database, apply the required changes through phpMyAdmin, then run **Deploy Masrofy to InfinityFree** manually on `main` with `migrations_applied` selected. The workflow does not run production migrations.
3. **Transfer changes.** The script reads FTP credentials from GitHub Actions secrets, connects over encrypted FTPS and syncs changed application files to `/htdocs`. It reads uploads back to verify them, removes obsolete managed files and records the deployed commit and file hashes. The server’s `.env`, runtime storage and hosting rules stay in place.
4. **Check the live app.** The workflow looks for the sign-in form at `/login`. An unexpected response fails the job. A connection failure or InfinityFree browser challenge produces a warning and requires a browser check. After the transfer finishes, open the live link, try the demo, check **Reports** and sign out. A visitor may see a temporary error while files are being replaced.

## Live HTML pages

The application uses [HTML templates](../App/resources/views/) and the existing Laravel controllers. Edit the shared header in `layout.html`, the login and registration forms in `auth.html`, and the overview in `dashboard.html`. The pages share CSS and JavaScript under `App/public/assets`.

`App/app/Html/HtmlViews.php` registers the HTML view engine with Laravel. `PageData.php` prepares display values such as `[[free]]` and lists of records. `HtmlEngine.php` uses PHP's DOM extension to fill text and attributes, expand HTML template elements, and add a CSRF token to each POST form. The forms submit to [Laravel routes](../App/routes/web.php). The controllers validate the request and use the signed-in user's records in MySQL. No database credentials are sent to the browser.

Run `php tests/run.php html` from `App` to exercise the pages and save a sample transaction with an isolated in-memory SQLite database. This check requires PDO SQLite.

## Run the full application

The Laravel 12 app uses PHP 8.2.12 or later compatible PHP 8.x, Composer 2 and MySQL Server 8. Enable PDO MySQL, mbstring, fileinfo, OpenSSL, DOM, XML, tokenizer and ctype. No npm build is required.

1. Create an empty MySQL schema and a user limited to it.
2. In `App`, run `composer install` for a source checkout. Check that `storage` and `bootstrap/cache` are writable. For a new installation, copy `.env.example` to `.env`, configure the database and set `DEMO_ENABLED=true` for the local demo. Set `DEMO_ENABLED=false` to disable demo creation.
3. Generate a key once with `php artisan key:generate` on a new installation. Run `php artisan migrate`, then `php artisan serve`. Keep existing installations’ keys and configuration.
4. Open the local address and choose **Explore demo account**. Each demo writes a fresh fictional account dated 22 December 2026 with ten days left including today.

**Three-minute demo.** Nour starts with 1,500 EGP in the monthly balance, 300 EGP reserved and 1,200 EGP available, or 120 EGP per day. In **Goals**, save 200 EGP toward **New laptop** to reach 24% and 100 EGP per day. In **Can I afford it?**, enter `1100` to see a 100 EGP reserve shortfall. Cancel, reopen the calculator and record 300 EGP for Books. December now shows 1,300 EGP spent, 200 EGP saved and 700 EGP available, or 70 EGP per day.

## Budgeting and reports

- **Plan and Overview.** Manually check the named reserve on an expense. The category alone never uses it. Editing a marked expense excludes its old amount when showing what remains. At zero, all money is allocated. Negative availability shows the shortfall.
- **Transactions.** Note-only search combines with category filtering and announces the match count. **Clear search** keeps the category. **Clear filter** resets both.
- **Review and recovery.** A transaction that creates or worsens a shortfall requires a separate acknowledgement. Invalid fields have linked errors. Stale balances require a fresh review. The calculator reopens after rejection, and a failed goal correction reopens the matching history.
- **Goals.** Current-month corrections adjust only the difference. Archive completed goals and restore them from read-only history without changing monthly reports.
- **Reports.** The heading identifies the selected month. **Print report** uses a light layout (`@media print`) even in dark mode. The month-over-month comparison covers income, expenses, savings including archived contributions, and available money. It requires a plan for the immediately preceding calendar month. The current month is marked **Month to date**. Zero or negative baselines show the EGP change with a dash for the percentage.
- **Export CSV.** See [CSV exports](#csv-exports) for the format in each language.

Light and dark themes sync across tabs via `masrofy.theme`. Both use tabular numerals (`tabular-nums`), contrasting borders and progress bars, visible focus and controls at least 44 px tall for theme, dialog Close and history summaries. **Skip to content** bypasses navigation. Tab order follows the visual layout, the calculator contains focus and returns it on close, and overflowing expense tables scroll by keyboard.

### Accounts, savings and rollover

- Select your **initial** in the header to open **Account settings**. Change your full name, update your email using your current password, or choose a new password. Other signed-in sessions will need to sign in again after a password change. The fictional demo allows name changes only.
- **Forgot password?** sends a single-use link to a registered address. It expires in 60 minutes. Set `APP_URL` to the actual app address, including the port. The local launcher sets it to `http://127.0.0.1:8787` for its server.
- **Local mail.** With `MAIL_MAILER=log` and `LOG_CHANNEL=single`, the link appears in the private `storage/logs/laravel.log` file. Keep this file private. For actual delivery, set `MAIL_MAILER=smtp`, configure the provider’s `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and verified `MAIL_FROM_ADDRESS` in your local `.env`. Restart the server. Use an HTTPS app URL for an internet deployment.
- **Manage goals.** Choose **Edit or delete goal**. The new target must cover all savings to date. In **Contribution history**, choose **Delete contribution** to review and remove one current-month deposit. Deleting a goal releases all its current-month deposits. Confirm the amount before proceeding. Earlier monthly reports keep their original savings. Restore an archived goal before making changes.
- **New month.** With a prior calendar month on file, choose **Carry over** or **Enter a different amount**. Carryover uses closing cash, including unused reserve and excluding savings. Review the copied reserve amounts and save to confirm. No income or spending entries are copied. A missing month or a closing balance outside the permitted range requires manual setup.

Run `php artisan migrate` in App before using these changes on an existing installation. Keep the existing database and application key.

### Saving changes safely

- **Editing in two tabs.** Saving an edit changes the transaction version, even for a note alone. An older edit or delete form shows the latest saved details. Reapply your intended change after reviewing them. Retrying the original creation form for an edited transaction leaves the saved transaction intact.
- **Plan changes and deletions.** If saving a plan or removing income creates or increases a shortfall, the app shows the total and any reserve and cash portions before writing. Check the acknowledgement and submit again to proceed. Changing the proposal or the balance requires another review. An improvement can go through immediately.
- **Shortfalls.** The balance version includes the configured reserve even when none remains. Confirmation binds the reviewed shortfall to the proposed entry and current balances. Review the refreshed figures if either changes.
- **Savings.** Corrections preserve the original contribution UUID so replaying the original submission cannot create another contribution. A correction version token rejects edits based on an outdated contribution or balance.
- **Calculator.** Both previews follow the server’s amount rules. After trimming spaces, enter a positive amount with 1–8 whole digits and optionally a decimal point followed by 1–2 digits. Omit grouping commas. Empty input shows the baseline and invalid input hides estimates.
- **Transactions and reports.** A note of `0` stays visible and searchable. Nonzero percentage changes that round to zero show **Up** or **Down** with `<0.1%` instead of `-0%` or `+0%`. The static tour’s printed report includes a print-only notice identifying the figures as fictional.

## Student tools

Run `php artisan migrate` in **App** before opening an existing installation. Keep the existing application key and database. The migration retains each plan’s original reserve and treats all previously recorded reserve expenses as payments from it.

| Where to go | What to do |
| --- | --- |
| Transactions → Recurring | Choose daily, weekly, monthly or yearly income or spending. Review and edit each due entry, then confirm or skip. Pending entries remain available across months. Confirming uses the current month. Skip amounts already included in opening cash. Short months use their last valid date and return to the original day when possible. |
| Plan | Add named reserves and choose at most one per expense. Review the previous month’s names and planned amounts before saving a new month. These suggestions never add to starting cash. Reassign linked expenses before removing a reserve. |
| Transactions → Categories | Create private income and expense categories. Renaming updates history. Archiving keeps earlier records and requires a same-kind replacement for affected schedules and pending entries. Restore a category to use it again. |
| Goals | Add an optional deadline. Review the daily and weekly amounts still needed, then enter a contribution to preview its effect on available money and the daily guide. Saving always requires confirmation through **Save money**. |
| Reports | Choose 3, 6 or 12 months and a category. Tap, hover or focus chart points, or expand **View figures**. The asterisk marks the current partial month. A gap means no plan. The original guide is captured once per day. Earlier or missed days use estimates marked ≈. |
| Bell | Review history and mark notifications as read. All five alerts start enabled. Adjust the available balance and individual reserve thresholds (20% each), recurring lead time (0 days), savings reminder (7 days) and daily spending limit (100% of the original guide). Shortfall reviews stay active. |
| مصري / English | Switch between English and right-to-left Egyptian Arabic in the app and preview. Names and notes stay as entered. The selected language applies to recovery email, print and CSV. |

For example, after 80 EGP of ordinary spending, confirm a 350 EGP fare against 300 EGP left in Transport. Reports count the full fare. Only 50 EGP comes from available money, bringing the daily total to 130 EGP. That is 10 EGP above an original guide of 120 EGP.

### Background processing

Keep `php artisan schedule:work` running in a separate terminal for unattended hourly checks. On a server, Laravel’s scheduler can instead run through `php artisan schedule:run` every minute. Run `php artisan masrofy:daily` for one immediate check. The app catches up when opened. Days without a recorded guide remain estimates. Only accounts explicitly marked as demos expire after 48 hours without activity. The demo’s simulated budget date has no effect on this clock. Cleanup leaves registered accounts and unmarked legacy records alone.

`php artisan masrofy:status` reports the mail transport and last successful maintenance run. InfinityFree's [free plan disables cron](https://forum.infinityfree.com/t/cron-job-feature-is-now-disabled/80495/), so ordinary visits catch up the live app.

### Account verification and budgeting updates

The updated source includes signed email verification for new accounts and changed addresses, password-protected personal JSON export, confirmed account deletion, category limits, today's allowance tracker, recurring-entry forecasting and historical transaction filters. Apply the migration and configure an [external SMTP provider](https://forum.infinityfree.com/t/emails-from-my-website-arent-working/49242/1) before deploying mandatory verification. See [Local mail](#accounts-savings-and-rollover) for test setup.

## CSV exports

Signed-in users can download their selected month’s expenses at `/reports?month=YYYY-MM-01&format=csv`. The file name is `masrofy-expenses-YYYY-MM.csv`. EGP amounts use two decimals without grouping. An apostrophe protects formula-like category and description text.

| Selected language | Encoding | Header | Reserve flags |
| --- | --- | --- | --- |
| English | UTF-8 without BOM | `Date,Category,Description,Amount (EGP),Uses reserve` | `Yes` / `No` |
| Egyptian Arabic | UTF-8 with BOM | `التاريخ,التصنيف,الوصف,المبلغ بالجنيه,من الاحتياطي` | `أيوه` / `لأ` |

## Upgrading from the December 26 release

The previous application release was `bbcaac9`, deployed on December 26, 2026. It retains each transaction's creation UUID through edits and uses a separate nullable edit version. It included seven migrations. See the [verified production run](https://github.com/mohamedtalaat23/Masrofy/actions/runs/52009143938).

Back up the database and keep the application key. Run `php artisan migrate` in `App` before serving updated code. On InfinityFree, apply [the eighth migration](../App/database/migrations/2026_12_27_000007_add_write_receipts.php) through phpMyAdmin before confirming the migration gate. Create `write_receipts` with `monthly_plan_id` (unsigned BIGINT referencing `monthly_plans.id` with cascading delete), `action` (VARCHAR(8)) and `submission_key` (CHAR(36)). All three columns are required and form the primary key in that order. Verify the table and record `2026_12_27_000007_add_write_receipts` in Laravel’s migrations table with the next batch number. The archive migration only changes rollback safety and needs no reapplication.

Receipts prevent duplicate goals and retries of deleted purchases. They contain no amounts or notes, are excluded from personal exports and persist until the plan or account is deleted. Previously deleted submission keys cannot be recovered.

## Automated checks

Run the five PHP suites and browser suites from [Masrofy/App/](../App/) with Composer dependencies installed. The PHP checks cover money, HTML rendering, form submission, verification, planning, personal data and migration rollback protection.

The [project audit](AUDIT.md) records the findings, test results and release steps for the transaction migration.

```powershell
php tests/run.php money
php tests/run.php html
php tests/run.php migrations
php tests/run.php planning
php tests/run.php sync
```

From the repository root, run `python .github/test_browser.py` to execute all 16 Chrome suites. Use `--suite write-guards --suite audit-ui` for the two new suites. Install Composer dependencies in `App`, put PHP with PDO SQLite and Node.js on `PATH`, install Google Chrome and set `NODE_PATH` to the absolute directory containing the Playwright package (the `node_modules` directory). The runner copies the app into temporary storage, starts local servers and creates a fresh key, SQLite database and mail log per suite.

### Running browser scripts manually

Browser checks require Node.js, the `playwright` package available to Node and Google Chrome. **The Laravel browser scripts write records.** Use an isolated Laravel server with `DEMO_ENABLED=true`, a separate test key and isolated storage, plus a migrated, disposable SQLite database. Leave your local `.env`, application keys and non-disposable databases untouched.

Configure the isolated server's mail log and set `MASROFY_TEST_LOG` to its absolute path so browser tests that register accounts can retrieve their signed verification links. Set `APP_URL` to the actual test server origin.

The example uses `http://127.0.0.1:8787` for the isolated server. Substitute its actual port and omit the trailing slash. Batches 4 and 6 call PHP on `PATH` with PDO SQLite and insert historical test records directly. Set `MASROFY_BATCH4_DB` to the **absolute path of the same disposable SQLite file the server uses**. Allow a minute between repeated runs for the guest limit of 12 login, registration or demo requests per minute.

```powershell
$env:MASROFY_TEST_LOG = Read-Host 'Absolute path to the isolated storage/logs/laravel.log'
node tests/check.cjs http://127.0.0.1:8787
node tests/planning-browser.cjs http://127.0.0.1:8787
node tests/archive.cjs http://127.0.0.1:8787
node tests/batch1.cjs http://127.0.0.1:8787
Start-Sleep -Seconds 60
node tests/batch2.cjs http://127.0.0.1:8787
node tests/batch3.cjs http://127.0.0.1:8787
$env:MASROFY_BATCH4_DB = Read-Host 'Absolute path to the disposable SQLite file used by the isolated server'
node tests/batch4.cjs http://127.0.0.1:8787
```

### Run the static tour

From `App`, serve `../docs` over HTTP and open the [local preview](http://127.0.0.1:8788/index.html). Browsing the tour needs no database or Composer installation.

```powershell
php -S 127.0.0.1:8788 -t ../docs
```

Run Batch 5 from `App` in a second terminal. It needs only the static server.

```powershell
node tests/batch5-docs.cjs http://127.0.0.1:8788
```

For [Batch 6](../App/tests/batch6.cjs), keep both servers running on distinct ports. Use the PowerShell terminal from Batch 4 in `Masrofy/App/` so `MASROFY_BATCH4_DB` still points to the same disposable file. For a standalone run, set that variable as shown above. Pass the Laravel URL first and the static tour URL second, both in the form `http://127.0.0.1:PORT` without a trailing slash.

```powershell
node tests/batch6.cjs http://127.0.0.1:8787 http://127.0.0.1:8788
```

Run Batch 7 on the disposable Laravel server. It checks two-tab edits and deletions, changed plan amounts, invalid confirmations and final balances.

```powershell
node tests/batch7.cjs http://127.0.0.1:8787
```

For Batch 8, keep the same disposable SQLite path and set `MASROFY_TEST_LOG` to the absolute path of the **isolated** server’s Laravel log. The server needs `MAIL_MAILER=log`, `LOG_CHANNEL=single` and `APP_URL` matching the test address. The test creates fictional accounts, seeds the previous month and reads only its own test reset link. Use a fresh server storage directory to avoid the guest throttle.

```powershell
$env:MASROFY_TEST_LOG = Read-Host 'Absolute path to the isolated storage/logs/laravel.log'
node tests/batch8.cjs http://127.0.0.1:8787
```

After testing, stop both temporary servers with Ctrl+C in their terminals and remove only the disposable database and test storage.

Verify the PHP 8.4/MySQL 8.4 launcher, other browsers, screen readers and desktop Excel separately. The automated browser suite uses Chrome with SQLite for the Laravel tests.

Bootstrap, Bootstrap Icons and Plus Jakarta Sans ship with their licenses in the [app](../App/public/assets/) and [tour](../docs/assets/) assets.

### Test the student tools

Use a **fresh, empty** disposable SQLite database for Batch 9. In the Laravel and test terminals set `DB_CONNECTION=sqlite` and point both `DB_DATABASE` and `MASROFY_BATCH4_DB` to its absolute path. Migrate it and start the two servers as above. This test exercises the maintenance command, so never use a shared database.

```powershell
node tests/batch9.cjs http://127.0.0.1:8787 http://127.0.0.1:8788
```

### Pre-push checks

Run `php tests/run.php migrations` to verify safe migration rollback in a private in-memory SQLite database. Use a separate fresh disposable SQLite database and Laravel server for Batch 10 and for the transaction replay check.

```powershell
php tests/run.php migrations
node tests/batch10.cjs http://127.0.0.1:8787
node tests/audit-replay.cjs http://127.0.0.1:8787
composer audit --locked
```

Schedule creation uses an owner-scoped submission key to prevent replay. The migration keeps prior schedule IDs and data. A previously authenticated legacy demo keeps its simulated date across the web app and background checks. Its legacy marker does not enable automatic deletion. Before upgrading an installed database, retain a backup. The feature migrations reject rollback when dropping their fields or tables would discard student data or reactivate deleted savings.
