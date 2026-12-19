# Recipe Book

The standard approach to problems we keep solving. Before building anything on
this list, read its recipe and follow it. If no recipe exists yet, propose one
for Luke's approval rather than inventing an approach per project — the point of
this book is that the fifth project doesn't relitigate what the first four
learned.

A recipe is only worth reading if it is honest, so each one states what it does
**not** solve as plainly as what it does. A recipe that only documents the happy
path sends the next project down the same wall the last one hit.

Recipes are approved before they become standing guidance. An unapproved draft
belongs in a pull request, not here.

**Contents**

- [WordPress shortcodes on a headless site](#wordpress-shortcodes-on-a-headless-site)
- [Building WordPress pages from blocks](#building-wordpress-pages-from-blocks)
- [Contact form](#contact-form) — not written yet
- [Login](#login) — not written yet
- [File upload](#file-upload) — not written yet
- [Payment](#payment) — not written yet
- [Search](#search) — not written yet
- [Error and loading states](#error-and-loading-states) — not written yet

---

## WordPress shortcodes on a headless site

**Status:** approved standing guidance. Derived from
blueworx-io/blueworx_labs_wordpress#25 (the endpoint, shipped) and
blueworx-io/bluegroup_project_blueworx#11 (the consumer, closed unbuilt).

### Read this part first

**If a site leans on third-party shortcodes, that is an argument against
headless.** Not a detail to solve later — a reason to reconsider the
architecture while it is still cheap to change.

Every shortcode is a PHP function that expects to run inside a full WordPress
page render. Headless removes the thing it expects. What follows buys back most
of a shortcode's behaviour, but it buys it per shortcode, per plugin, forever:
each new third-party plugin is a fresh compatibility question, answered by
testing rather than by reading.

The BlueWorx marketing site is the worked example. It went headless, hit exactly
this, built the endpoint below — and then retired the Next.js app entirely and
became a WordPress plugin instead. The endpoint still ships and still works. The
project that needed it decided the class of problem was not worth owning.

### The problem

A shortcode's **markup** already reaches a headless frontend: `wp/v2` runs
`do_shortcode()` server-side, so `content.rendered` contains the output.

What does not reach it is the **CSS and JS**. Plugins enqueue those on
`wp_enqueue_scripts`, a hook that never fires for a REST request. So a pricing
table, a form, a gallery or a slider arrives as inert markup or an empty
container — present, styled by nothing, wired to nothing.

### The recipe

A render endpoint on the WordPress side that runs the shortcode *and reports
what it enqueued*. The reference implementation is `POST blueworx/v1/render` in
`blueworx_labs_wordpress`; `HEADLESS_INTEGRATION.md` in that repo is the API
contract.

**WordPress side**

1. Run `do_shortcode()` inside an output buffer.
2. Diff `wp_styles()` / `wp_scripts()` before and after to capture what the
   shortcode registered.
3. Return `{ html, shortcodes, styles[], scripts[] }` — the full dependency
   closure, dependencies first, including `wp_localize_script` data.
4. **Allowlist which tags may render**, in an admin setting, empty by default. A
   shortcode is a PHP function; an unallowlisted endpoint is arbitrary code
   execution for anonymous callers. A request mixing allowed and disallowed tags
   is refused whole, never rendered in part.
5. Rate limit it.

**Frontend side**

1. Detect shortcode-backed content and call the endpoint.
2. Load styles and scripts **in array order** — the list is already dependency
   ordered.
3. **Skip entries with an empty `src`**; some handles (`jquery`) are grouping
   aliases with no file of their own.
4. Inject `data` (the `wp_localize_script` output) **before** its script, or
   anything reading its config object throws on load.
5. Degrade gracefully. A failed asset fetch must still render the page — never a
   500.

### What this does not solve

State these to the client before quoting the work, not after.

- **Shortcodes that write to `wp_head`** or emit inline output outside the
  enqueue system. The diff cannot see what never entered the queue.
- **Shortcodes that depend on the loop** or on global post context.
- **Assets registered site-wide rather than in the shortcode's own callback.**
  `with_global_enqueue: true` fires `wp_enqueue_scripts` to catch these, but it
  also drags in whatever the theme and every other plugin enqueue globally. Off
  by default for that reason.
- **Every third-party plugin is its own compatibility test.** There is no
  general guarantee, only a per-plugin result you find by trying it.

### Choosing

- **A handful of known, tested shortcodes** → the recipe works. Test each one and
  record the result.
- **A shortcode-heavy site, or one where the client adds plugins themselves** →
  do not go headless. Build it as a WordPress plugin. The support burden is
  unbounded and lands on whoever maintains it, which is us.

---

## Building WordPress pages from blocks

**Status:** approved standing guidance (Luke, 11 Dec 2026). Derived from the
Court Pass Home page trial on staging, built from Figma through the BlueWorx
MCP. The findings and gap list are on the Forge card "CourtPass: Landing Page
Copy/Images".

### Read this part first

**Use what already exists before building anything new.** A new block is code
we own and maintain on every site, forever. A setting, a free block or a paid
upgrade is not. Building is the last resort, not the first idea.

Pages are built from blocks through the MCP. No page builders (Elementor and
the like).

### The order

Work down this list for every part of a design. Stop at the first step that can
do it.

1. **Standard WordPress blocks.**
2. **Spectra Blocks (free).**
3. **Spectra Pro.** If Pro covers it, upgrade rather than build.
4. **Site CSS** (the site's Additional CSS), for small visual touches only, and
   only by the CSS rules below.
5. **A new block in the BlueWorx theme.** Last resort. It must be generic (for
   example "Ticker", never "Court Pass ticker") and styled from the theme's
   named styles, so any client site can use it.

Forms are always SureForms. A feature only one client would ever use goes in
that client's own plugin, not the theme.

### Lock the page after the build

Decided by Luke, 11 Dec 2026: pages are built in the order above, **then
locked** with the shared [page lock](../page-lock/). A client can change words,
images, links and list items, and show or hide a section. They cannot add, move,
remove or unlock sections, so the design cannot be broken.

This keeps the fast build order and protects the layout. It replaces the
18 Nov rule that client pages are built only from our own section blocks.

The lock offers a client the approved blocks: standard WordPress blocks,
Spectra, SureForms and the site's own. They can change words, links, images,
alt text and show or hide, and add or remove list items. Adding, moving or
removing buttons, cards or columns is refused.

**Spectra blocks (page lock 1.2.2).** A client keeps a Spectra block's words,
links, images, alt text and show/hide, but a save that changes its colours,
spacing, fonts or layout is refused, and the editor hides the block's settings
sidebar so the controls are not offered (Luke, 14 Dec: both). Administrators can
change anything. A setting counts as style unless it is on the lock's list of
content settings, so if a client's words on a Spectra block are ever refused,
add the setting with the `blueworx_page_lock_content_attributes` filter.
Free Spectra is tested in CI; Spectra Pro is checked by hand on staging.
From 1.2.1 a container keeps the width it was built with. Set the width when
building: one saved without any stays at the content width.
From 1.2.2 this also holds for a login WordPress cleans the HTML of, such as the
theme's Client Admin: what they did not touch stays as built.

**Not done yet:** the lock does not check the style of standard WordPress
blocks, only Spectra's.

### Keep the page light

Checked on ten of our home pages, 19 Dec 2026. Sites on the BlueWorx theme load
between 2 and 21 stylesheets. Hiraste loads 199 and WSO 127, because their
setup loads the styles of every block SureCart and Spectra have, used or not.

1. **Load the styles of the blocks on the page, and no others.** On a site not
   on the theme, switch on WordPress's own
   `should_load_separate_core_block_assets` and
   `should_load_block_assets_on_demand` filters, on the front end only.
2. **A header or popup printed outside the page content needs its own check.**
   Its styles can be missed, above all on Elementor pages and the not-found
   page.
3. **Ask for only the font weights the design uses,** in one request, with
   `display=swap`. Never every weight from 100 to 900.
4. **The top image is never lazy-loaded.** Preload it with high priority.
   Images further down stay lazy.
5. **Count before you finish.** More than about 30 stylesheets on a finished page
   means something is loading that the page does not use.

### Site CSS

Site-specific CSS lives in WordPress's own **Additional CSS** (Appearance ›
Customize). There is no CSS or JavaScript slot of our own.

**No site JavaScript.** Anything that needs JavaScript is built as a generic
theme feature, or in a client plugin if it is truly one-off. Both go through
GitHub and CI like any other code.

The MCP holds these rules and checks every save. CSS that breaks a rule is
refused with the reason, and nothing changes on the site. The check reuses the
logic of the [section styles check](section-styles-check.md).

**Values**

- Colours, fonts, sizes, spacing, corners and shadows use the theme's names
  only, such as `var(--color-primary)` or `var(--space-6)`. No typed-in values
  like `#d4ff3a` or `14px`.
- No `!important`.

**Targeting**

- Only target classes added to blocks for this purpose, never WordPress's or a
  plugin's own classes.
- Every class starts with a short site prefix (`cp-` for Court Pass), so it
  cannot clash with anything else.
- Simple selectors, at most two levels deep. No IDs.

**Comments and layout**

- Every block of CSS starts with a comment: the page, the section, why it is
  needed, and the date.
- Grouped by page, then by section, in page order.
- Mobile and tablet rules sit directly under the rule they change.

**Limits**

- A size limit for the whole file.
- No `@import`, no outside web addresses, no fonts loaded from other sites.
- Animations respect the visitor's "reduce motion" setting.

**Housekeeping**

- CSS needed on a second client site is flagged to move into the theme.
- When a block or page is removed, its CSS is removed with it.

### What this does not solve

As of 11 Dec 2026. Strike each one through as it is fixed.

- **The MCP cannot yet** upload images, SVGs or fonts, list the Media Library,
  set the theme's Design settings, set SureForms form settings, read or write
  Additional CSS, or preview a page. Until it can, a person does these by hand,
  and the CSS rules above are followed by hand too.
- **Spectra's icons are Font Awesome only** in the free plugin, so a design's
  own icons come out close, not exact. Check Spectra Pro before building
  anything for this.
- **Free Spectra has no scrolling ticker (marquee).** Check Spectra Pro before
  building one.
- **SureForms forms are created as drafts** and must be published before they
  show on a page.
- **The theme offers two fonts** (heading and body) and six named colours. A
  design that needs a third font (such as a monospace label font) or more named
  colours, tints or gradients needs the theme extended first.
- **The page lock covers Spectra's style, not standard blocks'.** See "Lock the
  page after the build" above.
- **The page lock covers Spectra blocks by name (`spectra/`).** If a Spectra
  block is missing from the client's block list, check its namespace and add it
  with the `blueworx_page_lock_section_namespaces` filter.
- **Nobody sees the page through the MCP.** A person checks the result in the
  editor (no "unexpected content" warnings) and on mobile before it is
  published.

---

## Contact form

Not written yet. Add the recipe the next time a project solves this, rather than
after.

## Login

Not written yet.

## File upload

Not written yet.

## Payment

Not written yet.

## Search

Not written yet.

## Error and loading states

Not written yet.
