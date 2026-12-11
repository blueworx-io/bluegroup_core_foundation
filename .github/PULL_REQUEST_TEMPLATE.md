<!-- Shared PR template — copied into each project from bluegroup_core_foundation. -->

## What this PR does

<!-- A short summary of the change and why. -->

## Theme

<!--
BlueWorx plugins only: work that goes into the plugin must also go into the BlueWorx theme.
Keep one of these lines below (outside this comment), or delete this section in other projects:
Theme: https://github.com/blueworx-io/blueworx_labs_wordpress_theme/pull/<number>
Theme: not needed - <why, in a few words>
-->

## Type

- [ ] First build (initial project scaffold)
- [ ] Change (feature or fix on an existing project)

## Checklist

- [ ] Worked on a branch (not `main`)
- [ ] Version bumped (patch for fixes, minor for features)
- [ ] `CHANGELOG.md` updated alongside the version bump
- [ ] Any new dependencies added to `approved-deps.json`
- [ ] Lint and build pass locally
- [ ] Plugin zip rebuilt and only the current version's zip is present *(WordPress plugins only)*
- [ ] Netlify preview checked *(headless / where relevant)*
