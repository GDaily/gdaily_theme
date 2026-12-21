# Theme deployment

The `main` branch includes the compiled CSS/JS and editorial module. Composer's `vendor/` must exist on the server; it is deliberately not committed. `deploy_info.json` is generated during deployment and ignored by Git.

Editorial functionality is loaded from `function/Extensions/editorial.php`. If a legacy `gdaily-editorial.php` MU plugin defines the same functions, that MU plugin takes precedence; disable it when switching to this bundled module.

Current production host: `GDaily-Debian-13`, theme path `/srv/gdaily/data/wordpress/wp-content/themes/gdaily_theme`. Use SSH agent forwarding with an authorized GitHub key; no private GitHub key is stored on production. Run Git through sudo with `SSH_AUTH_SOCK` preserved, and use `git pull --ff-only origin main`. Verify a clean worktree, record the previous commit, and validate PHP before deployment. Per the site owner, routine Git deployments do not create theme backups. Keep existing `vendor/` and runtime data. After updating, regenerate `deploy_info.json`, gracefully reload PHP-FPM and clear only the site's local FastCGI cache; verify article, home, and download pages.

The existing GitHub Actions workflow targets `product` and a legacy deployment path. It is not used for the current `main` Git pull deployment.

## Download modules

Download routing/CPT registration and template integration now live in `function/Downloads/routes.php` and `function/Downloads/template.php`, loaded by `functions.php`. Existing layout files remain in `gdaily-file/`.

During the first production deployment, back up `wp-content/mu-plugins/gdaily-file-routes.php` and `gdaily-file-template.php` outside the web root, temporarily disable them after pulling the theme, and remove their files from the live MU directory after validating the theme implementation. Keep the backup for rollback. The theme checks for the old functions and skips its matching module while the legacy MU plugin remains active, preventing duplicate registrations during the transition. It will only use the Git-managed download modules after those MU files are disabled. Subsequent download code updates travel with normal theme Git updates.

Keep the site's FastCGI cache-path MU plugin; it is host configuration, not download functionality. No database migration or rewrite flush is required for this move. Download records and their metadata remain in WordPress. Switching away from this theme disables its download functionality, so migrate these modules or restore the legacy MU files before changing themes.
