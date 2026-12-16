# Theme deployment

The `main` branch includes the compiled CSS/JS and editorial module. Composer's `vendor/` must exist on the server; it is deliberately not committed. `deploy_info.json` is generated during deployment and ignored by Git.

Editorial functionality is loaded from `function/Extensions/editorial.php`. If a legacy `gdaily-editorial.php` MU plugin defines the same functions, that MU plugin takes precedence; disable it when switching to this bundled module.

Current production host: `GDaily-Debian-13`, theme path `/srv/gdaily/data/wordpress/wp-content/themes/gdaily_theme`. Use SSH agent forwarding with an authorized GitHub key; no private GitHub key is stored on production. Run Git through sudo with `SSH_AUTH_SOCK` preserved, and use `git pull --ff-only origin main`. Verify a clean worktree, back up the theme outside the web root, and validate PHP before deployment. Keep existing `vendor/` and runtime data. After updating, regenerate `deploy_info.json`, gracefully reload PHP-FPM and clear only the site's local FastCGI cache; verify article, home, and download pages.

The existing GitHub Actions workflow targets `product` and a legacy deployment path. It is not used for the current `main` Git pull deployment.
