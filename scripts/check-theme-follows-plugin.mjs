#!/usr/bin/env node
// WordPress plugins: fails a plugin pull request that changes the plugin's code
// without saying where the same change goes into the BlueWorx theme.
//
// One way only. Plugin work must reach the theme; theme-only work never has to
// come back to the plugin, so the theme runs no matching check.
//
// The pull request description carries one line:
//   Theme: https://github.com/<theme repo>/pull/<n>
//   Theme: not needed - <reason>
// A new feature in includes/features.php must also be in the theme (its main
// branch or the linked theme pull request); "not needed" is refused for it.
//
// Env:
//   BASE_REF         the PR's base branch (unset => skipped, not a PR)
//   PR_BODY          the pull request description
//   THEME_REPO       owner/repo of the theme
//   CODE_PATHS       plugin code paths, comma or newline separated (default includes/, assets/)
//   FEATURES_FILE    plugin and theme feature registry (default includes/features.php)
//   GITHUB_TOKEN     read access to the theme repo (public repos work without)
//   THEME_FOLLOWS_PLUGIN  error (default) | warn | off

import { gitChangedFiles, gitShowFile } from './lib/io.mjs';
import {
  codeFilesChanged,
  featureKeys,
  newFeatures,
  readThemeLine,
  splitPaths,
  themeFollowsPlugin,
} from './lib/theme-follows-plugin.mjs';

const mode = process.env.THEME_FOLLOWS_PLUGIN || 'error';
if (mode === 'off') {
  console.log('Theme follows plugin: skipped (THEME_FOLLOWS_PLUGIN=off).');
  process.exit(0);
}

const baseRef = process.env.BASE_REF;
if (!baseRef) {
  console.log('Theme follows plugin: no BASE_REF set, skipped (not a pull request).');
  process.exit(0);
}

const themeRepo = process.env.THEME_REPO || 'blueworx-io/blueworx_labs_wordpress_theme';
const featuresFile = process.env.FEATURES_FILE || 'includes/features.php';
const token = process.env.GITHUB_TOKEN || '';

function finish(result) {
  console.log(result.message);
  if (result.ok) process.exit(0);
  if (mode === 'warn') {
    console.log('\nTHEME_FOLLOWS_PLUGIN=warn — reporting this as a warning, not a failure.');
    process.exit(0);
  }
  process.exit(1);
}

async function github(path, accept = 'application/vnd.github+json') {
  const headers = { Accept: accept, 'User-Agent': 'bluegroup-foundation-ci' };
  if (token) headers.Authorization = `Bearer ${token}`;
  const res = await fetch(`https://api.github.com/${path}`, { headers });
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`GitHub answered ${res.status} for ${path}`);
  return accept.endsWith('.raw') ? res.text() : res.json();
}

const changedFiles = gitChangedFiles(baseRef);
if (changedFiles === null) {
  finish({ ok: false, message: `Theme follows plugin: could not compare this branch with origin/${baseRef}. The workflow must fetch the base branch.` });
}

const codeFiles = codeFilesChanged(changedFiles, splitPaths(process.env.CODE_PATHS));
const themeLine = readThemeLine(process.env.PR_BODY);

const added = newFeatures({
  pluginBase: featureKeys(gitShowFile(`origin/${baseRef}`, featuresFile)),
  pluginHead: featureKeys(gitShowFile('HEAD', featuresFile)),
});

let themePr = null;
const themeFeatures = new Set();

try {
  if (codeFiles.length > 0 && themeLine?.kind === 'pr'
    && `${themeLine.owner}/${themeLine.repo}`.toLowerCase() === themeRepo.toLowerCase()) {
    const pr = await github(`repos/${themeRepo}/pulls/${themeLine.number}`);
    if (pr) {
      themePr = { state: pr.state, merged: Boolean(pr.merged_at), title: pr.title };
      if (added.length > 0) {
        const head = await github(`repos/${themeRepo}/contents/${featuresFile}?ref=${pr.head.sha}`, 'application/vnd.github.raw');
        for (const key of featureKeys(head)) themeFeatures.add(key);
      }
    }
    if (added.length > 0) {
      const main = await github(`repos/${themeRepo}/contents/${featuresFile}`, 'application/vnd.github.raw');
      for (const key of featureKeys(main)) themeFeatures.add(key);
    }
  }
} catch (error) {
  finish({ ok: false, message: `Theme follows plugin: could not read ${themeRepo} from GitHub (${error.message}). Re-run the check.` });
}

finish(themeFollowsPlugin({ codeFiles, themeLine, themeRepo, themePr, added, themeFeatures }));
