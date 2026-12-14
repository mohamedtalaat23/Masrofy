# Masrofy

Student budgeting in Egyptian pounds. Set a reserve for essentials, manage savings goals and preview purchases before recording them.

The GitHub Pages tour in docs uses fictional data. The full application in App uses Laravel, PHP and MySQL.

## Run the full application

Use PHP 8.2.12 or later compatible PHP 8.x with PDO MySQL, Composer 2 and MySQL 8.

1. Create an empty MySQL schema and a user limited to this schema.
2. In App, run `composer install`. Copy .env.example to .env and configure the database connection.
3. Run `php artisan key:generate`, then `php artisan migrate` and `php artisan serve`.
4. Open the local address and select Explore demo account. Each demo uses a fresh fictional student with ten days left in December.

Run `php tests/money.php` for the calculation checks. Browser tests require Playwright, Chrome and a disposable local database. Run `node tests/check.cjs http://127.0.0.1:8000` and `node tests/archive.cjs http://127.0.0.1:8000`.

The app is a classroom prototype. It makes no payments. Local assets include Bootstrap, Bootstrap Icons and Plus Jakarta Sans with their licenses.
