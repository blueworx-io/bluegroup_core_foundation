# Changelog

## Page rules: build from standard blocks and Spectra first, and keep pages light

- The README, project template, WordPress starter prompt and admin design guide still said pages use only our own section blocks. They now give the order agreed on 11 December: standard WordPress blocks, Spectra, Spectra Pro, a little site CSS, then a block of our own as the last resort. Pages are still locked.
- New "Keep the page light" rules in the recipe book, from a check of ten of our home pages: load only the styles of the blocks on the page, only the font weights in use, and the top image first.
- No code changed.

## Page lock 1.2.2: a Client Admin's edits are no longer lost

- WordPress cleans the HTML of a login that may not save raw HTML, such as the theme's Client Admin. On a locked page with a highlighted word, custom CSS, an inline drawing or similar, the lock took that for a style change: the person's words were dropped while the save said it had worked. Their words are now saved.
- The parts of the page they did not touch stay exactly as built. Anything they add is still cleaned.
- If cleaning would still change the design, the save is refused with a message instead of being dropped.
- Adding a formula with the editor's Math button leaves the rest of the page as built.

## Page lock 1.2.1: a client's text edit no longer widens a section

- Opening a page, Spectra makes a container full width if it was saved without a width. A client's save kept that, so a narrow section could stretch across the page. The lock now takes it off again, and the editor shows the section as built. The same goes for a container inside a standard group, where a client's save used to be refused.
- Headings, tables, rules and other layout can no longer be written into a Spectra block's words by a connected tool. Bold, italics, links and line breaks still can.
- Spectra's "Change Layout" and "Align" toolbar buttons are hidden from a client on a locked page, because their changes are refused.
- A client can change the screen-reader label of a Spectra icon, or of a button that is only an icon, from the block's toolbar.
- A list already built with the older Spectra can take new items. The older Spectra's other blocks are still not offered.

## Research: paid plugin licences

- New `docs/research/plugin-licences.md`: how Spectra Pro, SureForms Pro, SureRank Pro, SureCart and Object Cache Pro licences work across ClubHouse, client sites and staging copies. Recommends one way of working and lists what Luke has to decide. No code changed.

## Design system 1.4.1: matches the Spectra and SureForms admin look

- The admin design system now looks like the Spectra, SureForms and SureRank admin screens, so BlueWorx screens sit in the same family. Neutral greys, 14px text, 40px buttons and inputs with a 6px corner, a bigger toggle, sentence-case labels, badges and table headers, tabs as a 56px sub header and a flat 240px side menu. The BlueWorx indigo, ink and fonts stay.
- Every existing class name still works. Plugins pick the new look up when they copy the new stylesheet.
- New `docs/research/admin-look-spectra-sureforms.md` has the measurements and side-by-side screenshots.
- The save bar's status text wraps instead of being cut short, so a long "Unsaved changes in …" message is always readable. The page now keeps room for the bar's real height: the save bar component and the page editor measure themselves, and a bar written as plain HTML falls back to a taller guess. The status stops at four lines and scrolls inside itself (and can be focused with the keyboard), and the bar never takes more than half the window, so it cannot cover a whole form on a short screen. The page editor library moves to 1.1.1 so WordPress loads the updated editor over an older copy.

## Page lock 1.2.0: Spectra blocks keep their styles

- On a locked page, a client (or a connected tool) can still change the words, links, images, alt text and show/hide of a Spectra block, but a save that changes its colours, spacing, fonts or layout is refused with a plain message. An administrator can still change anything.
- Setting a Spectra block's style is only checked once the page has its layout; the first layout can still be saved with its styles.
- In the block editor, a client no longer sees the settings sidebar of a Spectra block on a locked page, because its controls would fail. A "Show or hide" button in the block's toolbar keeps hiding a block on desktop, tablet or mobile available.
- In a Spectra block with an icon, links, images and bold text can still change; the icon itself, and any style written into the markup (a style element, a stylesheet, a font tag), cannot.
- Markup whose tags are written out of order is checked tag by tag, so a style cannot be moved by misnesting tags.
- A refused form save now says which it was: a section change, or a Spectra style change.
- Anything on a Spectra block that is not on the list of words, links, images and show/hide settings counts as style. Sites can add to the list (`blueworx_page_lock_content_attributes`) or to the blocks that are checked (`blueworx_page_lock_style_namespaces`).
- Restoring an old revision that has other styles is refused, the same as one with other sections.
- New test page for the lock with free Spectra Blocks, installed from wordpress.org when the test runs. Spectra Blocks Pro is checked by hand on staging.
- In a Spectra list, a client can add, remove and reorder items. A new item may look like the others in the list or like a new plain one, but cannot bring a style of its own.
- A client cannot put a colour or font on words with the text toolbar, and is not offered the button that turns text into a heading. A map's address can be changed from its toolbar.
- Recipe Book: the lock now covers Spectra blocks.

## Page lock 1.1.3: offers standard, Spectra, SureForms and the site's own blocks

- A locked page used to offer a client every block that isn't WordPress's own. It now offers an approved list: standard WordPress blocks (not raw HTML or shortcodes), Spectra, SureForms and the site's own blocks.
- A client can change words, links, images, alt text and show/hide, and add or remove list items. Adding, moving or removing buttons, cards or columns is still refused, on standard and Spectra pages.
- A list is only free to change while its items hold nothing but words. A list with a button, a styled card or an extra container inside an item is fixed like the rest of the page, and its cards cannot be swapped round.
- Tests added for a standard sample page and a Spectra sample page, and a browser test for words, an image and a link. This is the Foundation copy only; the theme copy is a separate card.

## Client Figma files: three page widths

- The page width in a client's Figma file now has a desktop, a tablet and a phone value, matching Content width on the theme's Design screen (theme 2.49.0).

## Design system: example settings screen no longer says keys are encrypted

- The example secret key field said keys are "stored encrypted", which isn't true of anything we build. It now says only the last 4 characters are shown again, and that live sites should set the key in wp-config.php.

## Approved plugins: Spectra Blocks and Spectra Blocks Pro

- Spectra Blocks is approved, and sites can install it from the Plugin check screen. Spectra Blocks Pro is approved too, installed by hand.
- The old Spectra, now called Spectra Legacy, is not approved, so sites still using it are flagged.

## Research: WordPress 7.2 and storing API keys

- New `docs/research/wordpress-7-2-readiness.md`: the BlueWorx theme and the BlueWorx Labs plugin both pass their tests on WordPress 7.2. Nothing broke.
- New `docs/research/api-key-storage.md`: WordPress's Secrets API isn't in 7.2 and is now aimed at 7.3. Covers how we store keys today and a standard we can use now that moves to WordPress's version later. Needs Luke's decisions.

## Test sites stay on the WordPress version they were made with

- The local test site no longer updates WordPress on its own. A site made with `--wp-version 7.1` used to turn itself into 7.2 within the hour, so a 7.1 comparison was really 7.2. Existing test sites pick this up the next time they are started.

## Approved plugins: SureForms, Object Cache Pro, and which ones a site can install

- SureForms and Object Cache Pro are now approved.
- Free plugins from wordpress.org are marked so, and the theme's Plugin check can install them for a site. Paid plugins and our own are installed by hand.
- Clubhouse V1 is listed as not approved, so it stays flagged even though every `blueworx-` plugin is now approved.

## Old BlueWorx plugin changes also go into the theme

- New rule in `CLAUDE.md.template`: any change to the old BlueWorx plugin must also be made in the BlueWorx theme. Theme changes do not have to go back into the plugin.

## Approved plugins: every BlueWorx plugin

- Any plugin whose folder name starts with `blueworx-` is now approved (`approved_prefixes` in `approved-plugins.json`). The theme's Plugin check still needs updating to read it.

## Client Figma files: Cover page

- Every client Figma file now opens with a Cover page, before the seven sections (Luke, 11 Dec). Jess first added it in the WSO file.

## Recipe Book: building WordPress pages from blocks

- New recipe: the order to follow for every part of a design (WordPress blocks, then free Spectra, then Spectra Pro, then site CSS, and a new theme block only as a last resort).
- Site-specific CSS goes in WordPress's Additional CSS, with rules for how it is written and commented. No site JavaScript.
- Lists what this does not solve yet, from the Court Pass trial.
- Pages are locked with the shared page lock after the build (Luke, 11 Dec). This replaces the rule that client pages use only our own section blocks. The lock still needs updating to work with Spectra blocks.

## Theme follows plugin

- New check for BlueWorx plugins: work that goes into the plugin must also go into the BlueWorx theme. A plugin pull request that changes the plugin's code must link the matching theme pull request (`Theme: <link>`) or say why it is not needed (`Theme: not needed - <reason>`). A new feature must be in the theme too. Theme-only work never has to come back to the plugin. See `docs/theme-follows-plugin.md`.
- New reusable workflow `theme-follows-plugin.yml`, kept apart from the main CI so editing the description re-runs only this check.

## Page lock tests

- No change to the page lock itself, so its version stays 1.0.9. The lock already locks every new page, gives a client only the site's own sections, no code view and the page structure panel open, and hides the add-block button once a page has its layout.
- New test: a client adds a page from Pages > Add New and all four hold on it, including after a reload.

## Page lock 1.0.9

- New version number, so it is told apart from any copy of 1.0.8.
- HTML inside an SVG's description, title or foreignObject (and MathML's text) is now closed the way a browser closes it. An end tag no longer closes more than a browser does (`<span><div></span>` leaves both open, and `</desc>` does nothing while an HTML tag is open in it), and a formatting tag a browser opens again (`<p><b>Note</p> more`) is open again, so CDATA after them is read as a browser reads it and cannot hide a tag.
- HTML written inside an SVG or MathML (a `div`, `p`, `b`, `br`, `span`, a `font` with a colour, face or size, and the like) ends it, as in a browser, so CDATA after it can no longer hide page elements. A large SVG is set aside up to that tag.
- An end tag for something left open outside an SVG (`<i><svg></i>`) ends the SVG, and an `svg` inside MathML (or `math` inside an SVG) is just one more element of it.
- `mglyph` and `malignmark` straight inside MathML's text elements (`mi`, `mo`, `mn`, `ms`, `mtext`) stay MathML, as in a browser, so what follows them is not read as HTML.
- A table part written inside an SVG's HTML place inside a table cell closes the cell, as in a browser.
- Markup nested more than 200 levels deep, on the page or inside an SVG's HTML places, is not followed when an SVG is on the page, so only the same markup is accepted there.
- MathML's `annotation-xml` holds HTML when its encoding is `text/html` or `application/xhtml+xml`, and an `svg` tag straight inside it is a real SVG, as in a browser. Character references in the encoding (`text&#47;html`) are read first, and an `svg` with another MathML element between it and `annotation-xml` is just a MathML element.
## Page lock 1.0.8

- New version number, so it is told apart from any copy of 1.0.7.
- Typing words beside a line break that stands alone inside an SVG is no longer refused; deleting the break, adding one or swapping it for a rule still is.
- MathML text (`<![CDATA[ a > b <svg> ]]>` inside `<math>`) can no longer hide a large inline SVG after it, so words beside the SVG stay editable. Text inside MathML's own text elements is read as HTML, as a browser does.
- A textarea, title, xmp, iframe, noembed or noframes written with a slash (`<textarea/>`) still holds text until its closing tag, as in a browser, so an SVG tag written inside it cannot hide a real SVG.
- A horizontal rule written with the editor's own marker (`<hr class="bwplbr">`) can no longer stand in for a line break standing alone; the marker is now one no page can write.
- A very large inline SVG is read as it comes, not tag by tag in memory, so a words-only save no longer runs a small host out of memory.
- The final layout check skips what is written inside a textarea (and script, style and the like), so an edited code example there cannot upset it.
- Inside an SVG's foreignObject, desc and title, and MathML's text elements, markup follows HTML rules, so an SVG written as text in an iframe or textarea there is not read as a nested SVG.
- The marker left where an SVG stood can no longer be forged by a `bwplsvg` element in the page.
- A quote added in a code example inside a textarea no longer upsets the layout check (the cleanup step skips textarea text too).
- Text in an SVG's desc or title (including a `>` or a literal `</svg>` in its CDATA) is read as text again; only what is written inside an HTML tag there follows HTML rules.
- A deeply nested SVG is read in one pass (the open elements are no longer walked again for each tag), and a very large one is held as one piece of text, so saves stay fast and small.
- Names that look like the page lock's own markers (`bwplsvg-card`, `bwplsvx-card`) stay different from each other.
- An unfinished tag typed in a textarea (such as `<br`) can no longer cut away its real closing tag: what is inside a textarea, script or style is taken out before the markup is cleaned up.
- In an SVG's desc or title, CDATA written after an HTML tag has closed is text again, as in a browser.
- Closing a tag in a deeply nested SVG no longer copies the list of open elements, so a 20,000-level SVG is read in about two seconds, not minutes.
- A textarea inside MathML or an SVG is an ordinary element there, not text, so it can no longer hide the page elements after it from the layout check.
- In an SVG's desc or title, `<ul><li>Note</ul>` closes both elements, as in a browser, so CDATA after it is still text.

## Page lock 1.0.7

- New version number, so it is told apart from any copy of 1.0.6.
- A stray `<?` ends at the first `>`, as in a browser, so a `?>` further on cannot swallow a large inline SVG; a textarea, script or style ends only at its own closing tag (`</textarea-example>` does not end one).
- A long run of line breaks inside an SVG is read once, not once per break, so a save stays fast.
- A line break standing alone between elements inside an SVG can no longer be deleted or swapped for a horizontal rule, and outside an SVG a standalone break swapped for a rule is refused too.

## Page lock 1.0.6

- New version number, so it is told apart from any copy of 1.0.5.
- A stray `<?`, or one written in a textarea, script or style, can no longer hide a large inline SVG after it, so words beside the SVG stay editable.
- A line break standing alone between elements inside an SVG (such as in a foreignObject) is a layout change on a locked page, as it is outside an SVG.

## Page lock 1.0.5

- New version number, so it is told apart from any copy of 1.0.4.
- Large inline SVGs are now set aside before anything else reads the markup, and inside one comments, CDATA and processing instructions are passed over whole. What an SVG's description says (even `<svg>` or an unfinished `<svg title="`) is no longer mistaken for markup or damaged, so editing it, or the words beside it, is not refused.

## Page lock 1.0.4

- New version number, so it is told apart from any earlier 1.0.3 copy (a site runs the copy with the highest number).
- Literal `<svg>` text inside an SVG's CDATA is no longer taken for a nested SVG, so words beside that graphic stay editable.
- Pages with many inline SVGs are read much faster on save (the tag list is no longer copied for each SVG).

## Page lock 1.0.3

- New version number, so a site can tell this copy from 1.0.2 (the first with the fixes below).
- Words beside a large inline SVG can be edited on a locked page again: when WordPress cannot tidy the markup, its tags are read as they stand instead of the whole piece having to stay the same.
- Large inline SVGs are set aside before WordPress tidies the words round them, so paragraphs beside one are read as anywhere else (editor-added paragraph tags are no change; a paragraph added or removed is), and a text edit that tips an SVG over WordPress's limit is not refused.
- Autosaves keep their section ids (the live page and ordinary revisions still do not), so restoring one that only changed words is no longer mistaken for a move.
- Each inline SVG is matched to its own closing tag: a self-closing one before another no longer joins them with the words between, and a nested one ends at its own closing tag.
- A `<br` written inside a quoted attribute is no longer read as a line break, so it cannot hide a closing tag.

## Page lock 1.0.2

- A locked-page save that is not a REST save and gets its content put back now sends the person to a page that says so, instead of "Page updated".
- Restoring a revision: edit permission is checked before the revision is read, and an autosave can no longer be restored to move sections.
- Markup outside sections is compared by tags, not by text inside quoted attributes.
- A closing marker that closes itself (`<!-- /wp:x /-->`) is read as a section, as WordPress reads it.
- A section with empty settings (`{}`) now gets an id like the others.
- Long attributes can no longer hide the layout check: markup that cannot be read is refused unless it is unchanged.
- Markup WordPress cannot tidy (such as a large inline SVG) no longer reads as empty, and a failed second reading of the old markup no longer blocks text edits when the layout already matches.
- The "page is locked" warning comes off the address after it is shown, so refreshing does not show it again.
- Already in 1.0.1: refusing added markup on locked pages, and keeping same-type sections in their saved places.
