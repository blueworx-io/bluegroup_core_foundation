// Pure parts of scripts/wp-test-env.mjs: which of a plugin and a theme a run
// sets up, and the PHP that activates them. Kept here so they can be tested
// without provisioning a WordPress.

import { resolve, basename } from 'node:path';

// A theme slug is a folder name under wp-content/themes and is written into the
// bootstrap PHP between single quotes, so only a plain folder name is allowed.
const THEME_SLUG = /^[A-Za-z0-9_-][A-Za-z0-9._-]*$/;

// `args` is parsed argv: { plugin, slug, theme, 'theme-slug' }.
//
// With no --theme, this is exactly the old behaviour: --plugin defaults to the
// current directory and --slug to its folder name. With --theme, a plugin is
// only set up when --plugin is passed too, so a theme repo is tested alone and
// a plugin such as Clubhouse can still sit on top of it.
export function resolveTargets(args) {
  const themeGiven = args.theme !== undefined;

  if (args.theme === true) throw new Error('--theme needs a directory, e.g. --theme .');
  if (args['theme-slug'] !== undefined && !themeGiven) {
    throw new Error('--theme-slug needs --theme <dir>.');
  }
  if (themeGiven && args.plugin === undefined && args.slug !== undefined) {
    throw new Error('--slug names the plugin. With --theme alone, name the theme with --theme-slug.');
  }

  let theme = null;
  if (themeGiven) {
    const dir = resolve(args.theme);
    const slug = args['theme-slug'] ?? basename(dir);
    if (typeof slug !== 'string' || !THEME_SLUG.test(slug) || slug === '..') {
      throw new Error(`Invalid theme slug "${slug}". Use a plain folder name (letters, numbers, - _ .).`);
    }
    theme = { dir, slug };
  }

  let plugin = null;
  if (!themeGiven || args.plugin !== undefined) {
    const dir = resolve(args.plugin ?? '.');
    plugin = { dir, slug: args.slug ?? basename(dir) };
  }

  return { plugin, theme };
}

// How many requests the site answers side by side (#92). `php -S` alone answers
// one at a time, so a screen asking for eight things waits for each in turn.
// PHP_CLI_SERVER_WORKERS fixes that everywhere but Windows, where PHP ignores
// it, so Windows stays on one. The SQLite drop-in runs in WAL mode with a busy
// timeout, which is what lets the workers share the database file.
export const DEFAULT_SERVER_WORKERS = 4;

export function serverWorkers(value, os) {
  let n = DEFAULT_SERVER_WORKERS;
  if (value !== undefined) {
    n = typeof value === 'boolean' ? NaN : Number(value);
    if (!Number.isInteger(n) || n < 1) {
      throw new Error(`--server-workers needs a whole number, 1 or more; got "${value}".`);
    }
  }
  return os === 'win32' ? 1 : n;
}

// Pretty permalinks are required or /wp-json/ returns HTML and every REST spec
// fails on "Unexpected token '<'".
//
// With a plugin and no theme this is, byte for byte, the script the harness ran
// before themes were supported.
export function bootstrapScript({ plugin, theme, admin, gutenberg = false }) {
  const head = `<?php
require_once __DIR__ . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-includes/rewrite.php';
global $wp_rewrite;
if ( get_option( 'permalink_structure' ) !== '/%postname%/' ) {
  $wp_rewrite->set_permalink_structure( '/%postname%/' );
  $wp_rewrite->flush_rules( true );
}
`;

  // Switched before any plugin activates, so a plugin built on the theme sees
  // it in place. Only switched when it is not already the active theme, so a
  // re-run does not fire after_switch_theme again on the next request.
  const themePart = theme ? `$theme = wp_get_theme( '${theme.slug}' );
if ( ! $theme->exists() || $theme->errors() ) {
  $why = $theme->errors() ? $theme->errors()->get_error_message() : 'not found in ' . get_theme_root();
  echo 'ACTIVATION_ERROR: theme ${theme.slug}: ' . $why . "\\n";
} else {
  if ( get_stylesheet() !== '${theme.slug}' ) {
    switch_theme( '${theme.slug}' );
  }
  echo 'THEME_ACTIVE: ${theme.slug}' . "\\n";
}
` : '';

  const findMain = plugin ? `$main = '${plugin.slug}/${plugin.slug}.php';
if ( ! file_exists( WP_PLUGIN_DIR . '/' . $main ) ) {
  foreach ( glob( WP_PLUGIN_DIR . '/${plugin.slug}/*.php' ) as $candidate ) {
    if ( preg_match( '/^\\s*\\*?\\s*Plugin Name:/im', file_get_contents( $candidate ) ) ) {
      $main = '${plugin.slug}/' . basename( $candidate );
      break;
    }
  }
}
` : '';

  const resetAdmin = `// The login is whatever this script says it is, on an old instance as well as
// a new one. An instance installed under an earlier password is reused rather
// than rebuilt, and without this the banner below would promise a login the
// site did not have.
$admin = get_user_by( 'login', '${admin.user}' );
if ( $admin && ! wp_check_password( '${admin.pass}', $admin->user_pass, $admin->ID ) ) {
  wp_set_password( '${admin.pass}', $admin->ID );
  echo "ADMIN_PASSWORD: reset\\n";
}
`;

  const activate = plugin ? `$res = activate_plugin( $main, '', false, false );
echo is_wp_error( $res ) ? 'ACTIVATION_ERROR: ' . $res->get_error_message() : 'PLUGIN_ACTIVE: ' . $main;
` : '';

  // The plugin's line has no trailing newline, so the permalinks line supplies
  // one; with no plugin every line above already ended in one.
  const permalinks = `echo ${plugin ? '"\\n" . ' : ''}'PERMALINKS: ' . get_option( 'permalink_structure' ) . "\\n";
`;

  return head + themePart + (gutenberg ? gutenbergActivation() : '') + findMain + resetAdmin + activate + permalinks;
}

// Which WordPress the test site installs. "latest" (the default) is the current
// release; an exact version, including a beta or release candidate such as
// "7.2-RC1", tests an upcoming release before it reaches client sites;
// "nightly" is the development build.
const WP_VERSION = /^\d+\.\d+(?:\.\d+)?(?:-(?:alpha|beta|RC)\d*)?$/i;

export function wordpressZipUrl(version = 'latest') {
  const v = String(version || 'latest').trim();
  if (v === 'latest') return 'https://wordpress.org/latest.zip';
  if (v === 'nightly') return 'https://wordpress.org/nightly-builds/wordpress-latest.zip';
  if (WP_VERSION.test(v)) return `https://wordpress.org/wordpress-${v}.zip`;
  throw new Error(`--wp-version "${v}" is not a WordPress version. Use latest, nightly, or one such as 7.2 or 7.2-RC1.`);
}

// The Gutenberg plugin is where the block editor's next changes (React 19
// among them) are switched on first. Activated before the plugin under test so
// that plugin loads against it, as it would on a site that runs both.
export const GUTENBERG_ZIP = 'https://downloads.wordpress.org/plugin/gutenberg.latest-stable.zip';

export function gutenbergActivation() {
  return `$gb = activate_plugin( 'gutenberg/gutenberg.php', '', false, false );
echo is_wp_error( $gb ) ? 'ACTIVATION_ERROR: gutenberg: ' . $gb->get_error_message() . "\n" : 'GUTENBERG_ACTIVE: ' . ( defined( 'GUTENBERG_VERSION' ) ? GUTENBERG_VERSION : 'yes' ) . "\n";
`;
}

// The test site's wp-config.php. Throwaway values only: never reuse any of them.
export function wpConfigSource({ baseUrl, jwtSecret }) {
  const salts = Array.from({ length: 8 }, (_, i) => `wptest-not-a-secret-${i + 1}`);
  const [authKey, secureAuthKey, loggedInKey, nonceKey, authSalt, secureAuthSalt, loggedInSalt, nonceSalt] = salts;
  return `<?php
// Generated by wp-test-env.mjs — disposable local test instance.
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'AUTH_KEY', '${authKey}' );
define( 'SECURE_AUTH_KEY', '${secureAuthKey}' );
define( 'LOGGED_IN_KEY', '${loggedInKey}' );
define( 'NONCE_KEY', '${nonceKey}' );
define( 'AUTH_SALT', '${authSalt}' );
define( 'SECURE_AUTH_SALT', '${secureAuthSalt}' );
define( 'LOGGED_IN_SALT', '${loggedInSalt}' );
define( 'NONCE_SALT', '${nonceSalt}' );
// Headless auth endpoints return 503 without this, so auth specs would fail.
define( 'BLUEWORX_LABS_JWT_SECRET', '${jwtSecret}' );
$table_prefix = 'wp_';
// Debug ON, but never rendered into the response. The SQLite drop-in emits
// harmless notices on large transients, and HTML error output injected into a
// REST body makes JSON.parse fail — which reads as a broken endpoint rather
// than a warning. Errors go to wp-content/debug.log instead.
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', true );
@ini_set( 'display_errors', '0' );
// A test site stays on the WordPress it was made with. A new install updates
// itself to each major release, so a site made with --wp-version 7.1 was
// quietly running 7.2 within the hour, and comparing the two meant nothing.
// Only WordPress itself is held back: plugins still update themselves, so a
// plugin that installs its own releases can be tested.
define( 'WP_AUTO_UPDATE_CORE', false );
define( 'WP_HOME', '${baseUrl}' );
define( 'WP_SITEURL', '${baseUrl}' );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
`;
}
