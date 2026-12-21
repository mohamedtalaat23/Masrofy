# Masrofy

Masrofy helps university students in Egypt budget in Egyptian pounds (EGP), set aside transport money and save toward several goals. It addresses [FinTech Egypt consumer problems 17 and 16](https://fintech-egypt.com/problem-statement-consumer-facing.php). This classroom prototype uses manual entries and Cairo dates (`Africa/Cairo`). It has no bank sync, payments or transfers.

## Try the static tour

The [GitHub Pages tour source](../docs/index.html) shows Nour Hassan’s fictional budget in read-only **Preview** mode. Try the theme toggle, **Can I afford it?**, [transaction note search and category filtering](../docs/transactions.html) or **Print report**. The [report](../docs/reports.html) includes a fixed December 2026 vs. November 2026 comparison.

You can [serve the tour locally](#run-the-static-tour). Editing the [tour files](../docs/) does not automatically publish GitHub Pages. Use the [Laravel app](../App/) to sign in, save, edit or delete data, record purchases, archive or restore goals, export CSV or switch to a historical month.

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
- **Export CSV.** Signed-in users download their selected month’s expenses only at `/reports?month=YYYY-MM-01&format=csv`. The file `masrofy-expenses-YYYY-MM.csv` uses UTF-8 without a BOM and the header `Date,Category,Description,Amount (EGP),Uses reserve`. EGP amounts have two decimals and no grouping. An apostrophe neutralizes formula-like category and description text.

Light and dark themes sync across tabs via `masrofy.theme`. Both use tabular numerals (`tabular-nums`), contrasting borders and progress bars, visible focus and controls at least 44 px tall for theme, dialog Close and history summaries. **Skip to content** bypasses navigation. Tab order follows the visual layout, the calculator contains focus and returns it on close, and overflowing expense tables scroll by keyboard.

### Batch 6 protections

- **Shortfalls.** The balance version includes the configured reserve even when none remains. The browser sends the exact shortfall reviewed in piastres. If the version or amount changes, review the refreshed figures before confirming again.
- **Savings.** Corrections preserve the original contribution UUID so replaying the original submission cannot create another contribution. A correction version token rejects edits based on an outdated contribution or balance.
- **Calculator.** Both previews follow the server’s amount rules. After trimming spaces, enter a positive amount with 1–8 whole digits and optionally a decimal point followed by 1–2 digits. Omit grouping commas. Empty input shows the baseline and invalid input hides estimates.
- **Transactions and reports.** A note of `0` stays visible and searchable. Nonzero percentage changes that round to zero show **Up** or **Down** with `<0.1%` instead of `-0%` or `+0%`. The static tour’s printed report includes a print-only notice identifying the figures as fictional.

## Automated checks

Run all **nine automated suites** (one PHP and eight browser suites) from [Masrofy/App/](../App/) with Composer dependencies installed. The PHP checks cover integer-piastre calculations, rounding, CSV formatting and comparison baselines without a server.

```powershell
php tests/money.php
```

Browser checks require Node.js, the `playwright` package available to Node and Google Chrome. **The seven Laravel browser scripts write records.** Use an isolated Laravel server with `DEMO_ENABLED=true`, a separate test key and isolated storage, plus a migrated, disposable SQLite database. Leave your local `.env`, application keys and non-disposable databases untouched.

The example uses `http://127.0.0.1:8787` for the isolated server. Substitute its actual port and omit the trailing slash. Batches 4 and 6 call PHP on `PATH` with PDO SQLite and insert historical test records directly. Set `MASROFY_BATCH4_DB` to the **absolute path of the same disposable SQLite file the server uses**. Allow a minute between repeated runs for the guest limit of 12 login, registration or demo requests per minute.

```powershell
node tests/check.cjs http://127.0.0.1:8787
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

After testing, stop both temporary servers with Ctrl+C in their terminals and remove only the disposable database and test storage.

Verify the PHP 8.4/MySQL 8.4 launcher, other browsers, screen readers and desktop Excel separately. The automated browser suite uses Chrome with SQLite for the Laravel tests.

Bootstrap, Bootstrap Icons and Plus Jakarta Sans ship with their licenses in the [app](../App/public/assets/) and [tour](../docs/assets/) assets.
