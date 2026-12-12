# Storing API keys and passwords safely

For #99. Research only, 11 December 2026. No product code was changed.

## Where WordPress's Secrets API stands

1. It is not in WordPress 7.2. It was taken out on 17 November, just before the first release candidate, after objections to its design: hosts wanted to plug in their own read-only key stores, and a review found missing permission checks. Checked on the 7.2 release itself: none of its functions exist.
2. WordPress's AI team says it is now aimed at 7.3 (their 25 November meeting notes). Nothing is committed and 7.3 has no dates yet.
3. It still exists as a separate test plugin by its author (github.com/ericmann/secrets-api).
4. The design changed late, so the notes on #99 are out of date. By the end it needed its own key line in wp-config.php (`WP_SECRETS_KEY`) and stayed switched off without it. It no longer fell back to the site's salts. A second key line allowed the key to be changed, and hosts could supply their own storage. Expect more changes before 7.3.
5. New in 7.2: AI tools can now read site settings through WordPress's new "abilities". A plugin's own settings are only included if the plugin opts in. WordPress's advice is never to opt in a setting that holds a key. We don't use this anywhere today.

## How we store keys today

Everything below is in both the theme and the plugin unless noted. Paths are from the repo root.

1. Klaviyo private key: saved as a site setting, not loaded on every page. A wp-config.php line overrides it (`includes/klaviyo/settings.php`, plugin `includes/klaviyo/client.php`). The box is a password field that never shows the key, only its last few characters, with a "remove" tick box (`includes/klaviyo/screen.php`).
2. Klaviyo / SureCart webhook secret: same pattern (`includes/klaviyo/store.php`, plugin `includes/klaviyo/client.php`).
3. Single sign-on client secret: saved as a site setting, not loaded on every page. Unlike the others, it has no wp-config.php override (`includes/sso/settings.php`).
4. Google PageSpeed key and the speed hub's site key (plugin only): saved as site settings with a wp-config.php override (`includes/pagespeed.php`, `includes/pagespeed-hub.php`).
5. Keys we only need to check, not send on: we keep only a scrambled copy (a hash), never the key. This covers the Claude connection's sign-in tokens (`includes/mcp/oauth.php`), the support access key (`includes/support-access.php`) and the speed hub key.
6. Tracking codes and the Klaviyo public key are IDs, not secrets.

What this means: anyone with a copy of the database can read the Klaviyo, sign-in, PageSpeed and webhook keys in plain text. That includes a backup or a staging copy. Nothing we store is encrypted. Our design system's example settings screen says keys are "stored encrypted in the options table", which isn't true of anything we build (`.claude/skills/blueworx-admin-design/ui_kits/plugin_admin/SettingsScreen.jsx`).

## Recommended standard: use it now, switch to WordPress's version later

1. One small shared "key store" in the theme that every feature uses to save, read and remove a key. Nothing reads a key setting directly.
2. It checks three places in order:
   1. A line in wp-config.php, if there is one.
   2. WordPress's Secrets API, once a release has it and the site has its key set.
   3. Otherwise, a site setting that isn't loaded on every page.
3. When WordPress ships the API, only the key store changes. It moves each saved key across once, deletes the old copy, and the change log tells the site owner to swap the key for a new one, because old backups still hold the old copy.
4. Rules for every key:
   1. Show it only as its last few characters.
   2. Leaving the box empty keeps the saved key, and a tick box removes it.
   3. Never load it on every page, never expose it to the site's API or AI tools, never log it or include it in exports.
   4. A key we only check is stored as a hash.
5. On live client sites, put keys in wp-config.php where the host allows it. That keeps them out of the database and its backups.
6. Write it up as a Recipe Book entry and point the design system example and the project template's Secrets section at it.

## Decisions for Luke

1. Approve the key store above as the standard now, rather than waiting for 7.3.
2. Our own encryption until WordPress has its own: yes or no. It would protect database backups, but every site needs a key line in wp-config.php, and moving to WordPress's version later becomes a second move. Recommendation: no. Use wp-config.php lines for live sites instead.
3. Give the sign-in client secret a wp-config.php override like the other keys.
4. Correct the "stored encrypted" wording in the design system example now.
5. Keep #99 open and aim it at 7.3.
