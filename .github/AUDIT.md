# Masrofy project audit

Reviewed upstream `b442e65` on `audit/project-improvements`. The review covered the Laravel routes, account and budgeting controllers, money and reporting calculations, models and migrations, templates and browser assets, static tour, documented behavior, and the InfinityFree workflow and FTPS script. Application tests used disposable local databases and local mail. The production check was a read of the public login URL.

## Findings and fixes

| Severity | Finding and root cause | Verified improvement |
| --- | --- | --- |
| High | Transaction edits replaced the original submission UUID. The upstream browser reproduction edited an expense, recorded offsetting income, then retried the original form against the restored balance version. The expense was recorded a second time. | Creation UUIDs stay stable. A separate version changes on every successful edit and protects old edit and delete forms. With the fix, the same browser regression leaves exactly the edited transaction. |
| High | Laravel’s console exception handler could print a failing standalone PHP test and return exit code 0. The deployment workflow relied on those exit codes, and it had no pull request test trigger. | The suite runner catches exceptions and exits nonzero. A failing HTML regression verified the failure signal. Pull requests run the same checks as deployment without running the production steps. |
| Medium | The locked Carbon 3.16.1 release had two upstream CPU-exhaustion advisories. Reachability through application inputs remains unverified. [Medium advisory](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c), [low advisory](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8) | Updated Carbon to 3.17.0. Composer reported zero known advisories for the updated lockfile. |
| Medium | Expense writes loaded each entry’s category separately while calculating the before and after balances under the account lock. The six-entry demo made 17 category reads for one extra expense. | Eager loading reduced the same request to six category reads. The PHP HTML suite enforces the bound. |
| Medium | The production HTTP probe counted any response below 500 as a successful check. On the live URL, InfinityFree returned HTTP 200 with its JavaScript challenge. | The probe checks for the Masrofy login form, warns explicitly on the InfinityFree challenge or an unavailable connection, and fails on unexpected HTTP responses. [InfinityFree browser challenge documentation](https://forum.infinityfree.com/t/browser-security-system-features-and-limitations/49353) |
| Low | Alert threshold fields were named only by their units. The recurring and savings deadline controls both announced “days before.” | Each threshold references the existing alert name and its unit. Those labels follow the selected language. |
| Low | The keyboard and contrast browser suite treated a canceled CSS animation as an application failure. Resizing or navigating could trigger an `AbortError`. | The test waits for the animations to settle and then checks the rendered theme and focus behavior. |

## Verification

- The four PHP suites passed on PHP 8.4.29 and 8.5.13 with isolated SQLite. They covered exact piastre calculations, negative balances, reserves, rollover, contributions, forecasts, category limits, account verification, personal data, and rollback guards.
- All 13 existing Chrome suites and the new replay regression passed on disposable databases. They covered signup, verification, sign-in and sign-out, password recovery, profile and password changes, privacy and account deletion, setup and rollover, transactions and reserves, recurring entries, categories, goals, alerts, reports, CSV and print. They also covered keyboard navigation, light and dark themes, Egyptian Arabic and RTL, and the static tour.
- MySQL 9.6 passed the existing migration cycle and the new migration’s upgrade, unused rollback and reapplication with a seeded legacy transaction. SQLite additionally verified the active edit-version rollback guard.
- PHP syntax checks, actionlint and the deployment script’s Python syntax check passed. Mock HTTP responses exercised the login check’s success, warning and failure paths.
- The defensive review checked route ownership, authentication and session invalidation, CSRF on POST forms, template escaping, bound database input, and account and CSV exports. The local cases covered by the suites passed. Production SMTP delivery and host access rules require environment access to verify.

## Release and product decisions

- The edit-version migration adds a nullable `transactions.edit_version` column. Legacy rows continue using their existing UUID as the initial edit version. The migration refuses rollback once rows contain active edit versions. UUIDs overwritten by edits before this release cannot be recovered from those rows.
- Coordinate the InfinityFree schema update before releasing the new application files. Back up the database, apply the new migration through the hosting migration procedure, and record it with the other Laravel migrations. For installations using phpMyAdmin and the MySQL connection, the schema statement is `ALTER TABLE transactions ADD COLUMN edit_version CHAR(36) NULL`. When the guarded automatic workflow reports the new migration, run it manually on `main` with `migrations_applied` selected after verifying the schema. Check the login and a demo in a regular browser after FTPS sync. [Deployment procedure](README.md#automatic-deployment)
- Decide how long a deleted transaction should reserve its submission UUID. The current permanent deletion releases the UUID with the row. Retaining retry protection beyond deletion would require retaining a submission receipt and agreeing on its lifetime.
  - **December 27 update.** The [receipt migration](README.md#upgrading-from-the-december-26-release) preserves retry protection for the lifetime of the monthly plan.
- Decide whether free-hosting releases need a required human browser sign-off. The host can return its challenge to the runner after a successful transfer. The workflow records that state as a warning.

## Production release verification, December 26, 2026

- The production database was exported before the transaction schema change. All six prior migrations were present. The new nullable `CHAR(36)` column was added and the migration was recorded exactly once in batch 4.
- Pull request [#1](https://github.com/mohamedtalaat23/Masrofy/pull/1) merged as `bbcaac9`. The migration guard stopped the push-triggered upload as expected. The [migration-confirmed deployment](https://github.com/mohamedtalaat23/Masrofy/actions/runs/52009143938) passed its PHP suites, dependency audit and FTPS verification of 22 updated files.
- The live browser opened the sign-in screen and a new fictional demo. Editing Campus lunch from EGP 85 to EGP 86 left one transaction, EGP 1,001 in expenses and EGP 1,199 available. Reports and sign-out worked. Earlier on December 26, the verification and recovery emails arrived and the signed verification link was redeemed.
