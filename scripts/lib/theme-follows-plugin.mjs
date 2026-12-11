// One-way rule: work that goes into a BlueWorx plugin must also go into the
// BlueWorx theme. Work that goes into the theme only never has to come back.
//
// Pure functions, no I/O. scripts/check-theme-follows-plugin.mjs gathers the
// inputs (git, the PR description, GitHub) and passes them in.

// Folders and files that hold the plugin's working code. A pull request that
// touches none of these (tests, docs, changelog, CI) has nothing to copy.
export const DEFAULT_CODE_PATHS = ['includes/', 'assets/'];

export function splitPaths(text) {
  if (!text) return [...DEFAULT_CODE_PATHS];
  const paths = String(text)
    .split(/[\n,]/)
    .map((p) => p.replace(/#.*$/, '').trim().replace(/^\/+/, ''))
    .filter(Boolean);
  return paths.length > 0 ? paths : [...DEFAULT_CODE_PATHS];
}

export function codeFilesChanged(changedFiles, codePaths = DEFAULT_CODE_PATHS) {
  return changedFiles.filter((file) =>
    codePaths.some((p) => (p.endsWith('/') ? file.startsWith(p) : file === p || file.startsWith(`${p}/`))),
  );
}

// Reads the "Theme:" line from the pull request description. Two shapes:
//   Theme: https://github.com/<owner>/<repo>/pull/<n>
//   Theme: not needed - <reason>
// Markdown bold around "Theme" and a leading list marker are allowed. Text inside
// HTML comments (the PR template's hints) is ignored.
export function readThemeLine(body) {
  const lines = String(body || '').replace(/<!--[\s\S]*?-->/g, '').split(/\r?\n/);
  for (const raw of lines) {
    const line = raw.replace(/^\s*(?:[-*>]\s*)?/, '').replace(/\*\*|__/g, '').trim();
    const match = /^theme\s*:\s*(.*)$/i.exec(line);
    if (!match) continue;
    const value = match[1].trim();

    const pr = /https:\/\/github\.com\/([\w.-]+)\/([\w.-]+)\/pull\/(\d+)/i.exec(value);
    if (pr) {
      return { kind: 'pr', owner: pr[1], repo: pr[2], number: Number(pr[3]) };
    }

    const notNeeded = /^not\s+needed\b\s*[-:–—,]?\s*(.*)$/i.exec(value);
    if (notNeeded) {
      return { kind: 'not-needed', reason: notNeeded[1].trim() };
    }

    return { kind: 'unreadable', value };
  }
  return null;
}

// Feature keys from blueworx_get_feature_definitions() in includes/features.php:
// each feature opens with 'key' => array( on its own line inside that function.
export function featureKeys(source) {
  if (!source) return new Set();
  const text = String(source);
  const start = text.indexOf('function blueworx_get_feature_definitions');
  if (start < 0) return new Set();
  const next = text.indexOf('\nfunction ', start + 1);
  const body = text.slice(start, next > start ? next : undefined).replace(/\/\*[\s\S]*?\*\//g, '');
  const keys = new Set();
  for (const m of body.matchAll(/^[ \t]+['"]([a-z0-9_]+)['"]\s*=>\s*array\s*\(/gim)) {
    keys.add(m[1]);
  }
  return keys;
}

// Features this pull request adds to the plugin (in its branch, not in its base).
export function newFeatures({ pluginBase, pluginHead }) {
  return [...pluginHead].filter((key) => !pluginBase.has(key));
}

const MIN_REASON_WORDS = 3;

// The verdict. Returns { ok, message }.
//
// codeFiles      plugin code files this PR changes
// themeLine      readThemeLine() of the PR description
// themeRepo      "owner/repo" of the theme
// themePr        { state, merged, title } of the linked theme PR, or null
// added          feature keys this PR adds to the plugin
// themeFeatures  feature keys the theme has (its main branch plus the linked PR)
export function themeFollowsPlugin({ codeFiles, themeLine, themeRepo, themePr, added = [], themeFeatures = new Set() }) {
  const how = [
    'Add one line to the pull request description:',
    `  Theme: https://github.com/${themeRepo}/pull/<number>   (the theme pull request with the same change)`,
    '  Theme: not needed - <why this change does not belong in the theme>',
  ].join('\n');

  if (codeFiles.length === 0) {
    return { ok: true, message: 'Theme follows plugin: this pull request does not change the plugin\'s code, so nothing needs to go into the theme.' };
  }

  const changed = `This pull request changes the plugin's code (${codeFiles.length} file${codeFiles.length === 1 ? '' : 's'}, e.g. ${codeFiles[0]}).`;

  if (!themeLine) {
    return {
      ok: false,
      message: `Theme follows plugin: ${changed} Work that goes into the plugin must also go into the theme, and this pull request does not say where.\n${how}`,
    };
  }

  if (themeLine.kind === 'unreadable') {
    return { ok: false, message: `Theme follows plugin: the "Theme:" line says "${themeLine.value}", which is neither a theme pull request link nor "not needed - <reason>".\n${how}` };
  }

  if (themeLine.kind === 'not-needed') {
    const words = themeLine.reason.split(/\s+/).filter(Boolean).length;
    if (words < MIN_REASON_WORDS) {
      return { ok: false, message: `Theme follows plugin: "Theme: not needed" needs a reason of at least ${MIN_REASON_WORDS} words, so the reviewer can judge it.\n${how}` };
    }
    if (added.length > 0) {
      return {
        ok: false,
        message: `Theme follows plugin: this pull request adds new plugin feature${added.length === 1 ? '' : 's'} (${added.join(', ')}). A new feature always goes into the theme too, so "not needed" is not accepted. Link the theme pull request instead.`,
      };
    }
    return { ok: true, message: `Theme follows plugin: marked as not needed in the theme. Reason given: "${themeLine.reason}". The reviewer should agree with it before merging.` };
  }

  const linked = `${themeLine.owner}/${themeLine.repo}`;
  if (linked.toLowerCase() !== themeRepo.toLowerCase()) {
    return { ok: false, message: `Theme follows plugin: the "Theme:" line links ${linked}, but the theme is ${themeRepo}.\n${how}` };
  }
  if (!themePr) {
    return { ok: false, message: `Theme follows plugin: theme pull request #${themeLine.number} could not be found in ${themeRepo}.` };
  }
  if (themePr.state === 'closed' && !themePr.merged) {
    return { ok: false, message: `Theme follows plugin: theme pull request #${themeLine.number} was closed without being merged, so the change is not going into the theme. Link the theme pull request that carries it.` };
  }

  const missing = added.filter((key) => !themeFeatures.has(key));
  if (missing.length > 0) {
    return {
      ok: false,
      message: `Theme follows plugin: this pull request adds plugin feature${missing.length === 1 ? '' : 's'} ${missing.join(', ')}, which ${missing.length === 1 ? 'is' : 'are'} not in the theme's main branch or in theme pull request #${themeLine.number}. Add ${missing.length === 1 ? 'it' : 'them'} to the theme's includes/features.php in that pull request.`,
    };
  }

  const state = themePr.merged ? 'merged' : 'open';
  return { ok: true, message: `Theme follows plugin: the same change is in theme pull request #${themeLine.number} (${state}).${added.length ? ` New features found in the theme too: ${added.join(', ')}.` : ''}` };
}
