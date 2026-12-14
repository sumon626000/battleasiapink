# BattleAsia

`public_html/` is the deployed player, Shop, and Admin web tree. `laravel/` contains the backend source, migrations, and seeders; it belongs outside the web root. The repo does not contain runtime configuration, a database dump, installed dependencies, or production user data.

## Update the existing Hostinger site

1. Download a backup of the existing site files. Keep the current Laravel configuration and take a separate database backup through hPanel.
2. Download or clone this repository. For the current UI update, upload only the paths in [the FTP update list](deploy/frontend-update.txt), relative to the live `public_html` directory. Upload the assets before replacing the three `index.html` files.
3. Use upload/replace in SFTP or FTPS. Disable “delete remote files” or mirror mode. The existing server files, uploads, database configuration, and database stay in place.
4. Purge the hosting or CDN cache if enabled. Verify the Home, Shop and Admin pages in a private browser window.
5. The player site uses Royal Violet through the theme import-map entry in `public_html/index.html`. Removing that entry restores the Admin-managed palette. The sun/moon display-mode toggle is separate.

This UI update runs no database migrations or seeds. Do not configure Hostinger to deploy the repository root as a public web directory.

The player site's Shop page links to the BAC Shop. Exact balance, recent wallet activity, withdrawals, and transfers are on `shop.battleasia.gg`. Legacy player Wallet and Transfer routes forward to the matching Shop route.

To verify the FTP connection without changing the live site, run **Hostinger FTP check** from GitHub Actions. It uses the `FTP_HOST`, `FTP_USERNAME` and `FTP_PASSWORD` secrets, and accepts an optional `FTP_REMOTE_DIR` repository variable. The check requires a valid FTPS certificate and does not upload any files.

## Local development and demo data

The backend needs PHP compatible with its Composer lockfile and a separate local database. Install dependencies in `laravel/`, create a local `.env` from `.env.example`, generate a local app key and configure a local database before migrating. Avoid Laravel's fresh-database setup or seed commands on an existing production database: the bootstrap seeders can update existing records.

The exact six-product marketplace fixture used for local testing is in `laravel/database/demo/`. On a migrated, initialized local database named `battleasia_local`, run the guarded loader from `laravel/`:

```sh
php artisan db:seed --class=LocalMarketplaceFixtureSeeder
```

The loader requires `APP_ENV=local` and a loopback MySQL/MariaDB connection. It skips an existing complete fixture and refuses partial or conflicting fixture data. The fixture is for development and demo use. Add real catalog data through the live Admin after confirming the live shop configuration.
