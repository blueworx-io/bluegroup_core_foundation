# Theme follows plugin

**Rule:** any work that goes into a BlueWorx plugin (the Labs / Enhance plugin) must
also go into the BlueWorx theme. It is one way only: work done in the theme alone
never has to come back to the plugin.

## How it is checked

Every plugin pull request runs the **Theme follows plugin** check. If the pull
request changes the plugin's code (`includes/` or `assets/` by default), its
description must carry one line:

```
Theme: https://github.com/blueworx-io/blueworx_labs_wordpress_theme/pull/<number>
```

the theme pull request that makes the same change (open or merged), or, for the
rare change that has no place in the theme:

```
Theme: not needed - <why, in a few words>
```

The check fails when:

- the plugin's code changed and there is no `Theme:` line;
- the link is not a theme pull request, or that pull request was closed without merging;
- the pull request adds a new feature to `includes/features.php` that is not in the
  theme's `main` branch or in the linked theme pull request (a new feature is never
  "not needed");
- "not needed" has no reason (at least three words).

Pull requests that only touch tests, docs, the changelog or CI pass on their own.
Editing the description re-runs the check, so fixing the line is enough.

Themes do not run this check, because theme-only work is allowed.

## Adding it to a plugin

`.github/workflows/theme-follows-plugin.yml` in the plugin repo:

```yaml
name: Theme follows plugin
on:
  pull_request:
    types: [opened, edited, synchronize, reopened]
jobs:
  theme-follows-plugin:
    uses: blueworx-io/bluegroup_core_foundation/.github/workflows/theme-follows-plugin.yml@v1
    with:
      foundation_ref: v1
```

Inputs: `theme_repo` (default the BlueWorx theme), `code_paths`, `features_file`
(default `includes/features.php`), and `mode` (`error`, `warn` or `off`).

Make it a required check in the plugin's branch protection so it blocks a merge.
