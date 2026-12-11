import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  codeFilesChanged,
  featureKeys,
  newFeatures,
  readThemeLine,
  splitPaths,
  themeFollowsPlugin,
} from './theme-follows-plugin.mjs';

const THEME = 'blueworx-io/blueworx_labs_wordpress_theme';
const themeLink = `Theme: https://github.com/${THEME}/pull/12`;

const FEATURES = `<?php
function blueworx_get_feature_definitions() {
	return array(
		'login_security' => array(
			'label'   => __( 'Login security', 'x' ),
			'default' => '1',
		),
		/* 'old_thing' => array( */
		'bot_control' => array( // speed
			'default' => '0',
		),
	);
}

function blueworx_get_feature_default( $key ) {
	$x = array(
		'not_a_feature' => array(),
	);
}
`;

test('code paths: only plugin code counts', () => {
  const files = ['includes/a.php', 'assets/js/b.js', 'tests/c.spec.js', 'CHANGELOG.md', 'docs/x.md'];
  assert.deepEqual(codeFilesChanged(files), ['includes/a.php', 'assets/js/b.js']);
  assert.deepEqual(codeFilesChanged(['main.php', 'mainx.php'], splitPaths('main.php')), ['main.php']);
  assert.deepEqual(splitPaths(''), ['includes/', 'assets/']);
  assert.deepEqual(splitPaths('/includes/\n# note\nassets/'), ['includes/', 'assets/']);
});

test('reads the Theme line in its accepted shapes', () => {
  assert.deepEqual(readThemeLine(`Summary\n\n${themeLink}\n`), { kind: 'pr', owner: 'blueworx-io', repo: 'blueworx_labs_wordpress_theme', number: 12 });
  assert.equal(readThemeLine(`- **Theme:** https://github.com/${THEME}/pull/7`).number, 7);
  assert.deepEqual(readThemeLine('Theme: not needed - only the plugin updater uses it'), { kind: 'not-needed', reason: 'only the plugin updater uses it' });
  assert.equal(readThemeLine('theme: Not needed: the theme has its own copy').kind, 'not-needed');
  assert.equal(readThemeLine('Theme: later').kind, 'unreadable');
  assert.equal(readThemeLine('No line here'), null);
  assert.equal(readThemeLine(null), null);
  assert.equal(readThemeLine(`<!--\nTheme: https://github.com/x/y/pull/<number>\n-->\n${themeLink}`).number, 12);
});

test('reads feature keys from the registry only', () => {
  assert.deepEqual([...featureKeys(FEATURES)].sort(), ['bot_control', 'login_security']);
  assert.equal(featureKeys('').size, 0);
  assert.deepEqual(newFeatures({ pluginBase: new Set(['a']), pluginHead: new Set(['a', 'b']) }), ['b']);
});

test('passes when no plugin code changed', () => {
  const r = themeFollowsPlugin({ codeFiles: [], themeLine: null, themeRepo: THEME });
  assert.equal(r.ok, true);
});

test('fails when plugin code changed and no Theme line', () => {
  const r = themeFollowsPlugin({ codeFiles: ['includes/a.php'], themeLine: null, themeRepo: THEME });
  assert.equal(r.ok, false);
  assert.match(r.message, /Theme: https/);
});

test('fails on an unreadable Theme line', () => {
  const r = themeFollowsPlugin({ codeFiles: ['includes/a.php'], themeLine: readThemeLine('Theme: soon'), themeRepo: THEME });
  assert.equal(r.ok, false);
});

test('not needed: needs a reason, and never for a new feature', () => {
  const short = themeFollowsPlugin({ codeFiles: ['includes/a.php'], themeLine: readThemeLine('Theme: not needed'), themeRepo: THEME });
  assert.equal(short.ok, false);
  const ok = themeFollowsPlugin({ codeFiles: ['includes/a.php'], themeLine: readThemeLine('Theme: not needed - plugin updater only code'), themeRepo: THEME });
  assert.equal(ok.ok, true);
  const feature = themeFollowsPlugin({ codeFiles: ['includes/a.php'], themeLine: readThemeLine('Theme: not needed - plugin updater only code'), themeRepo: THEME, added: ['bot_control'] });
  assert.equal(feature.ok, false);
  assert.match(feature.message, /bot_control/);
});

test('theme PR link: right repo, not abandoned', () => {
  const base = { codeFiles: ['includes/a.php'], themeRepo: THEME };
  const wrongRepo = themeFollowsPlugin({ ...base, themeLine: readThemeLine('Theme: https://github.com/blueworx-io/other/pull/1'), themePr: null });
  assert.equal(wrongRepo.ok, false);
  const missing = themeFollowsPlugin({ ...base, themeLine: readThemeLine(themeLink), themePr: null });
  assert.equal(missing.ok, false);
  const closed = themeFollowsPlugin({ ...base, themeLine: readThemeLine(themeLink), themePr: { state: 'closed', merged: false } });
  assert.equal(closed.ok, false);
  const open = themeFollowsPlugin({ ...base, themeLine: readThemeLine(themeLink), themePr: { state: 'open', merged: false } });
  assert.equal(open.ok, true);
  const merged = themeFollowsPlugin({ ...base, themeLine: readThemeLine(themeLink), themePr: { state: 'closed', merged: true } });
  assert.equal(merged.ok, true);
});

test('a new plugin feature must be in the theme', () => {
  const base = { codeFiles: ['includes/features.php'], themeRepo: THEME, themeLine: readThemeLine(themeLink), themePr: { state: 'open', merged: false } };
  const missing = themeFollowsPlugin({ ...base, added: ['bot_control'], themeFeatures: new Set(['login_security']) });
  assert.equal(missing.ok, false);
  assert.match(missing.message, /bot_control/);
  const present = themeFollowsPlugin({ ...base, added: ['bot_control'], themeFeatures: new Set(['bot_control']) });
  assert.equal(present.ok, true);
});
