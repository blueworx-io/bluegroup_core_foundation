const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

// WordPress cleans the HTML of a login without `unfiltered_html`, such as the
// theme's Client Admin. On a locked page that used to look like a change of
// style, so the client's words were dropped while the save said it had worked.
const WP_LOAD = path.join(__dirname, '..', 'wp', 'wp-load.php');

test('a login WordPress cleans the HTML of can edit a locked page, and nothing is lost or let through', () => {
  test.setTimeout(120000);
  expect(fs.existsSync(WP_LOAD), 'the local test site').toBe(true);
  const out = execFileSync('php', [path.join(__dirname, 'page-lock-cleaned-saves.php'), WP_LOAD], { encoding: 'utf8' });
  expect(JSON.parse(out.trim().split('\n').pop())).toEqual([]);
});
