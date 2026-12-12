# WordPress 7.2 readiness: theme and plugin

For #101. Checked 11 and 12 December 2026, on the final 7.2 release (out 8 December).

## Result

Nothing broke. The BlueWorx theme and the BlueWorx Labs plugin both work on 7.2. Two small things came out of it:

1. One plugin test is unreliable on Windows on 7.2.
2. A fault in our test site made 7.1 comparisons secretly run 7.2. Both are below.

## What was checked

1. Theme, full test suite on a 7.2 test site on Luke's PC: 548 passed, 8 skipped, none failed. Two tests passed only on a second try. Run again on their own, they passed first time, so they were slow-server timeouts.
2. Plugin, full test suite on a 7.2 test site on Luke's PC: 503 passed, 8 skipped, 2 failed.
   1. Slow-page log: passes when run again on 7.2, so it's a timing failure.
   2. Translation flag: see "Found" below.
3. PHP checks for both: all pass.
4. CI: it uses the newest WordPress, which has been 7.2 since 8 December. Every run since then has passed.
   1. Theme: 548 tests on 11 December.
   2. Plugin: 505 tests on 11 December.
5. WordPress's error log during the 7.2 runs, compared with a real 7.1 site: no new warnings. The ones that appear are already there on 7.1, and are listed under "Left over".
6. Code search of both for each 7.2 change on our checklist: nothing found.
   1. Links to the old combined admin script files.
   2. Database queries built by hand without WordPress's safe query builder.
   3. Old React start-up code, or React features that React 19 drops.

## Found

1. Translation flag test, plugin. On browsers that can't draw flag emoji, which includes Chrome on Windows, WordPress swaps each emoji for a small picture. 7.2's rewritten emoji script does that sooner. The test reads the flag's text, finds the picture instead, and fails. CI runs on Linux, where flags draw normally, so it passes there. Visitors see the same picture on 7.1 and 7.2, so nothing is broken for them. The theme has the same test, which passed on this run. Left unchanged: a one-line test fix in both repos if Luke wants it.
2. Test sites updated themselves. A local test site made with `--wp-version 7.1` turned itself into 7.2 within the hour, because new WordPress installs update themselves to each major release. Every earlier "7.1 vs 7.2" comparison could have been 7.2 against 7.2. Fixed in foundation pull request 155. The 7.1 comparisons above were rerun on a site that stayed on 7.1.

## What was changed

1. Theme pull request 107: marks the theme "Tested up to: 7.2" (version 2.33.1). Other theme pull requests are open, so the number may change at merge.
2. Plugin pull request 296: the same for the plugin (version 1.110.2).
3. Foundation pull request 155: test sites stay on the WordPress version they were made with.

## Left over (not caused by 7.2, already there on 7.1)

1. Both load their translations too early, so WordPress logs a notice on every page. It has done this since 6.7.
2. The custom sign-in page logs three "undefined variable" warnings each time it is shown.
3. Read-only access switches off WordPress's background "heartbeat", so WordPress logs a notice on admin screens. It has done this since 6.9.1.
4. One admin screen has no page title, which logs a PHP warning.
5. None of these affect visitors. They could be one tidy-up task if Luke wants quieter error logs.

## Not tested

1. Real client sites, other hosts, and MySQL. The test site uses SQLite and PHP's built-in server.
2. The Gutenberg plugin with React 19 switched on. That was covered by #98.
3. Client plugins other than BlueWorx Labs.
4. A full plugin or theme suite on real 7.1. Only the specs that failed on 7.2, plus the error log, were compared there.

## Still open on #101

1. #99, the Secrets API, isn't in 7.2. See `api-key-storage.md` next to this file.
