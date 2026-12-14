const { test, expect } = require('@playwright/test');
const path = require('node:path');

// The shared page lock, end to end: a page is locked as it is created, a
// client can change its words but not its sections, and the editor shows a
// client only what they can use. The example plugin carries the lock exactly
// as a theme or plugin does; the BlueWorx theme on the test site still has its
// own older lock, so this also proves the shared copy takes over from it.
const USER = process.env.WP_ADMIN_USER || 'admin';
const PASS = process.env.WP_ADMIN_PASS || 'wptest-admin-pw';
const LOGIN_PATH = '/' + (process.env.WP_LOGIN_PATH || 'wp-login.php').replace(/^\/+/, '');
const AUTH_STATE = path.join(__dirname, '.auth-state-lock.json');
const META = '_blueworx_page_lock';

const hero = (heading) => `<!-- wp:bwx/section-hero ${JSON.stringify({ heading, text: 'Words.' })} /-->`;
const LAYOUT = hero('First section') + hero('Second section');

let client = { login: '', password: '' };

async function signIn(page, user, pass) {
  await page.goto(LOGIN_PATH);
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/);
}

// WordPress's own nonce endpoint: works for any login, wherever the theme
// sends that login after signing in.
async function nonceFor(page) {
  const res = await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce');
  expect(res.ok(), 'fetching a REST nonce').toBeTruthy();
  return (await res.text()).trim();
}

test.beforeAll(async ({ browser }) => {
  const context = await browser.newContext({ storageState: undefined });
  const page = await context.newPage();
  await signIn(page, USER, PASS);
  await context.storageState({ path: AUTH_STATE });

  const stamp = Date.now();
  client = { login: `pw-client-${stamp}`, password: `pw-client-${stamp}!Aa` };
  const made = await page.request.post('/wp-json/wp/v2/users', {
    headers: { 'X-WP-Nonce': await nonceFor(page) },
    data: { username: client.login, email: `${client.login}@example.test`, password: client.password, roles: ['editor'] },
  });
  expect(made.ok(), 'creating the client login').toBeTruthy();
  await context.close();
});

test.use({ storageState: AUTH_STATE });

let pageErrors = [];
test.beforeEach(async ({ page }) => {
  pageErrors = [];
  page.on('pageerror', (err) => pageErrors.push(err.message));
  await page.emulateMedia({ reducedMotion: 'reduce' });
});
test.afterEach(async () => {
  expect(pageErrors, 'the page threw in the browser').toEqual([]);
});

async function asClient(browser) {
  const context = await browser.newContext({ storageState: undefined });
  const page = await context.newPage();
  page.on('pageerror', (err) => pageErrors.push(err.message));
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await signIn(page, client.login, client.password);
  return { context, page, nonce: await nonceFor(page) };
}

async function createPage(page, nonce, content) {
  const res = await page.request.post('/wp-json/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce },
    data: { title: `Locked page ${Date.now()}`, status: 'publish', content },
  });
  expect(res.ok(), await res.text()).toBeTruthy();
  return res.json();
}

async function savedContent(page, nonce, id) {
  const res = await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers: { 'X-WP-Nonce': nonce } });
  return (await res.json()).content.raw;
}

async function openEditor(page, id) {
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await expect(canvas.locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60000 });
  // Close the welcome guide or any other first-run dialog, until none has
  // shown for two seconds running: a second one can open after the first.
  const overlay = page.locator('.components-modal__screen-overlay');
  const deadline = Date.now() + 30000;
  let clearFor = 0;
  while (Date.now() < deadline && clearFor < 2) {
    if (await overlay.count()) {
      clearFor = 0;
      await page.getByRole('dialog').first().getByRole('button', { name: /^close$/i }).first().click();
      await overlay.first().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
    } else {
      clearFor += 1;
    }
    await page.waitForTimeout(1000);
  }
  await expect(overlay).toHaveCount(0);
  await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor').getCurrentPostId());
  return canvas;
}

test('a new page is locked as it is created, whoever creates it', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const byAdmin = await createPage(page, nonce, LAYOUT);
  expect(byAdmin.meta[META]).toBe(true);

  const { context, page: cp, nonce: clientNonce } = await asClient(browser);
  const byClient = await createPage(cp, clientNonce, LAYOUT);
  await context.close();
  const check = await page.request.get(`/wp-json/wp/v2/pages/${byClient.id}?context=edit`, { headers: { 'X-WP-Nonce': nonce } });
  expect((await check.json()).meta[META]).toBe(true);

  // Searched by its own title: on a busy site the list runs to several screens.
  await page.goto(`/wp-admin/edit.php?post_type=page&s=${encodeURIComponent(byAdmin.title.raw)}`);
  await expect(page.locator(`#post-${byAdmin.id} .post-state`)).toContainText('Locked');
});

test('a client or Claude can change words but not sections', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const post = await createPage(page, nonce, LAYOUT);
  const { context, page: cp, nonce: clientNonce } = await asClient(browser);

  const words = await cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, {
    headers: { 'X-WP-Nonce': clientNonce },
    data: { content: hero('New words') + hero('Second section') },
  });
  expect(words.ok(), await words.text()).toBeTruthy();

  const added = await cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, {
    headers: { 'X-WP-Nonce': clientNonce },
    data: { content: hero('New words') + hero('Second section') + hero('Sneaked in') },
  });
  expect(added.status()).toBe(403);
  expect(await added.text()).toContain('This page is locked');

  const unlock = await cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, {
    headers: { 'X-WP-Nonce': clientNonce },
    data: { meta: { [META]: false } },
  });
  expect(unlock.ok()).toBeFalsy();
  await context.close();

  const raw = await savedContent(page, nonce, post.id);
  expect(raw).toContain('New words');
  expect(raw).not.toContain('Sneaked in');
});

test('an empty page takes its first layout once', async ({ page, browser }) => {
  const { context, page: cp, nonce } = await asClient(browser);
  const post = await createPage(cp, nonce, '');
  const first = await cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, {
    headers: { 'X-WP-Nonce': nonce },
    data: { content: LAYOUT },
  });
  expect(first.ok(), await first.text()).toBeTruthy();
  const second = await cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, {
    headers: { 'X-WP-Nonce': nonce },
    data: { content: LAYOUT + hero('Third') },
  });
  expect(second.status()).toBe(403);
  await context.close();
});

test('a client gets the simple editor on a locked page', async ({ page, browser }) => {
  const post = await createPage(page, await nonceFor(page), LAYOUT);
  const { context, page: cp } = await asClient(browser);
  const canvas = await openEditor(cp, post.id);

  const state = await cp.evaluate(() => ({
    code: wp.data.select('core/editor').getEditorSettings().codeEditingEnabled,
    templateLock: wp.data.select('core/block-editor').getSettings().templateLock,
    listView: (wp.data.select('core/editor').isListViewOpened || wp.data.select('core/edit-post').isListViewOpened)(),
  }));
  expect(state.code).toBe(false);
  expect(state.templateLock).toBe('all');
  expect(state.listView).toBe(true);

  await expect(cp.locator('.editor-document-tools__inserter-toggle, .edit-post-header-toolbar__inserter-toggle')).toBeHidden();
  await expect(cp.locator('.blueworx-page-lock')).toHaveCount(1);
  await expect(cp.locator('.blueworx-page-lock')).toContainText('This page is locked');

  // Words typed onto the page still save.
  const heading = canvas.locator('.bwx-hero__heading').first();
  await heading.click();
  await cp.keyboard.press('Control+A');
  await cp.keyboard.type('Typed by the client');
  await cp.getByRole('button', { name: /^(Update|Save)$/ }).click();
  await expect(cp.getByText(/updated\.|Page updated/i).first()).toBeVisible({ timeout: 30000 });
  await context.close();

  expect(await savedContent(page, await nonceFor(page), post.id)).toContain('Typed by the client');
});

test('a client is offered only approved blocks on an empty page', async ({ page, browser }) => {
  const { context, page: cp, nonce } = await asClient(browser);
  const post = await createPage(cp, nonce, '');
  await openEditor(cp, post.id);
  const allowed = await cp.evaluate(() => wp.data.select('core/block-editor').getSettings().allowedBlockTypes);
  expect(allowed).toContain('bwx/section-hero');
  expect(allowed).toContain('core/paragraph');
  // Approved: standard WordPress blocks, Spectra, SureForms and the site's own. Nothing that runs raw code.
  expect(allowed).not.toContain('core/html');
  expect(allowed).not.toContain('core/shortcode');
  expect(allowed.filter((name) => !/^(core|spectra|srfm|bwx|blueworx)\//.test(name))).toEqual([]);
  const templateLock = await cp.evaluate(() => wp.data.select('core/block-editor').getSettings().templateLock);
  expect(templateLock).toBeFalsy();
  await context.close();
});

test('a client who adds a page from the Add Page screen gets all four: locked, sections only, no code view, structure open', async ({ page, browser }) => {
  const { context, page: cp } = await asClient(browser);
  const errors = [];
  cp.on('pageerror', (err) => errors.push(err.message));

  // The real route: Pages > Add New, not a REST call.
  await cp.goto('/wp-admin/post-new.php?post_type=page');
  await expect(cp.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 60000 });
  await cp.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor').getCurrentPostId());
  const id = await cp.evaluate(() => wp.data.select('core/editor').getCurrentPostId());

  // 1. Locked from the moment it exists, with no one switching it on.
  const nonce = await nonceFor(page);
  const made = await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers: { 'X-WP-Nonce': nonce } });
  expect((await made.json()).meta[META]).toBe(true);

  const state = await cp.evaluate(() => {
    const settings = wp.data.select('core/block-editor').getSettings();
    const listView = wp.data.select('core/editor').isListViewOpened || wp.data.select('core/edit-post').isListViewOpened;
    return {
      allowed: settings.allowedBlockTypes,
      code: wp.data.select('core/editor').getEditorSettings().codeEditingEnabled,
      listView: listView(),
    };
  });
  // 2. Only the approved blocks.
  expect(state.allowed).toContain('bwx/section-hero');
  expect(state.allowed).not.toContain('core/html');
  expect(state.allowed.filter((name) => !/^(core|spectra|srfm|bwx|blueworx)\//.test(name))).toEqual([]);
  // 3. No code view.
  expect(state.code).toBe(false);
  // 4. The page structure panel is open.
  expect(state.listView).toBe(true);
  await expect(cp.locator('.blueworx-page-lock')).toContainText('This page is locked');

  // 5. Once the page has its sections, the add button is gone and stays gone.
  const addButton = cp.locator('.editor-document-tools__inserter-toggle, .edit-post-header-toolbar__inserter-toggle');
  await expect(addButton).toBeVisible();
  await cp.evaluate(() => {
    wp.data.dispatch('core/block-editor').insertBlocks([wp.blocks.createBlock('bwx/section-hero', { heading: 'A section' })]);
    return wp.data.dispatch('core/editor').savePost();
  });
  await expect(addButton).toBeHidden({ timeout: 15000 });

  // Reopen the same page and wait until it has drawn its saved section and
  // the lock has applied, so a button that never loaded cannot pass as hidden.
  await cp.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await expect(cp.frameLocator('iframe[name="editor-canvas"]').locator('.bwx-hero__heading').first()).toBeVisible({ timeout: 60000 });
  await cp.waitForFunction(() => wp.data.select('core/block-editor').getSettings().templateLock === 'all');
  await expect(cp.locator('.editor-document-tools, .edit-post-header-toolbar').first()).toBeVisible();
  await expect(addButton).toBeHidden();
  expect(errors).toEqual([]);
  await context.close();
});

test('an administrator gets the normal editor and the lock switch', async ({ page }) => {
  const post = await createPage(page, await nonceFor(page), LAYOUT);
  await openEditor(page, post.id);
  const settings = await page.evaluate(() => wp.data.select('core/block-editor').getSettings());
  expect(settings.templateLock).toBeFalsy();
  await expect(page.locator('.blueworx-page-lock')).toHaveCount(1);
  await expect(page.locator('.blueworx-page-lock').getByRole('checkbox', { name: 'Locked' })).toBeChecked();
});

test('the editor locks as soon as the first layout is saved, without a reload', async ({ page, browser }) => {
  const { context, page: cp, nonce } = await asClient(browser);
  const post = await createPage(cp, nonce, '');
  await openEditor(cp, post.id);
  const addButton = cp.locator('.editor-document-tools__inserter-toggle, .edit-post-header-toolbar__inserter-toggle');
  const templateLock = () => cp.evaluate(() => wp.data.select('core/block-editor').getSettings().templateLock || false);
  await expect(addButton).toBeVisible();

  await cp.evaluate(() => {
    wp.data.dispatch('core/block-editor').insertBlocks(['First section', 'Second section'].map((heading) => wp.blocks.createBlock('bwx/section-hero', { heading })));
  });
  // Laid out but not saved: still theirs to arrange.
  expect(await templateLock()).toBe(false);

  await cp.evaluate(() => wp.data.dispatch('core/editor').savePost());
  await expect.poll(templateLock, { timeout: 15000 }).toBe('all');
  await expect(addButton).toBeHidden();
  expect(await cp.evaluate(() => wp.data.select('core/block-editor').canInsertBlockType('bwx/section-hero'))).toBe(false);

  // Words still save.
  await cp.evaluate(() => {
    const [first] = wp.data.select('core/block-editor').getBlocks();
    wp.data.dispatch('core/block-editor').updateBlockAttributes(first.clientId, { heading: 'Typed after the lock' });
    return wp.data.dispatch('core/editor').savePost();
  });
  expect(await cp.evaluate(() => wp.data.select('core/editor').didPostSaveRequestSucceed())).toBe(true);
  await context.close();
  expect(await savedContent(page, await nonceFor(page), post.id)).toContain('Typed after the lock');
});

test('markup outside the sections, and sections swapped round, are refused', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const post = await createPage(page, nonce, LAYOUT);
  const { context, page: cp, nonce: clientNonce } = await asClient(browser);
  const save = (content) => cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, { headers: { 'X-WP-Nonce': clientNonce }, data: { content } });

  expect((await save(LAYOUT + '<p>Outside</p>')).status()).toBe(403);
  expect((await save('<p>Outside</p>' + LAYOUT)).status()).toBe(403);
  expect((await save(hero('Second section') + hero('First section'))).status()).toBe(403);

  // What a client reads says which section is which, so a section moved and
  // reworded in one go is still refused.
  const read = await savedContent(cp, clientNonce, post.id);
  const [first, second] = read.split(/(?=<!-- wp:)/);
  expect((await save(second.replace('Second section', 'Reworded') + first)).status()).toBe(403);

  // Reading a page and saving it back with new words leaves nothing behind.
  const reworded = await save(read.replace('First section', 'New words'));
  expect(reworded.ok(), await reworded.text()).toBeTruthy();
  await context.close();
  expect(await savedContent(page, nonce, post.id)).toBe(hero('New words') + hero('Second section'));
});

test('a client can swap the words of two sections in the editor', async ({ page, browser }) => {
  const post = await createPage(page, await nonceFor(page), LAYOUT);
  const { context, page: cp } = await asClient(browser);
  await openEditor(cp, post.id);
  expect(await cp.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()), 'opening a page changes nothing').toBe(false);
  const saved = await cp.evaluate(async () => {
    const [first, second] = wp.data.select('core/block-editor').getBlocks();
    wp.data.dispatch('core/block-editor').updateBlockAttributes(first.clientId, { heading: 'Second section' });
    wp.data.dispatch('core/block-editor').updateBlockAttributes(second.clientId, { heading: 'First section' });
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(saved).toBe(true);
  // And again from the same open editor.
  const again = await cp.evaluate(async () => {
    const [first] = wp.data.select('core/block-editor').getBlocks();
    wp.data.dispatch('core/block-editor').updateBlockAttributes(first.clientId, { heading: 'Third go' });
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(again).toBe(true);
  await context.close();

  const raw = await savedContent(page, await nonceFor(page), post.id);
  expect(raw).not.toContain('blueworxSection');
  expect(raw.indexOf('Third go')).toBeLessThan(raw.indexOf('First section'));
});

test('words an older page has outside its sections can change, but nothing joins them', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const post = await createPage(page, nonce, 'Plain old words\n\nand <b>more</b> of them\n\n' + hero('First section'));
  const { context, page: cp, nonce: clientNonce } = await asClient(browser);
  const save = (content) => cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, { headers: { 'X-WP-Nonce': clientNonce }, data: { content } });
  expect((await save('Plain old words\n\nand more of them\n\nand yet more\n\n' + hero('First section'))).status()).toBe(403);

  // The editor puts paragraph tags round plain words, so editing a section
  // beside them changes their markup without anyone touching them.
  await openEditor(cp, post.id);
  const saved = await cp.evaluate(async () => {
    const section = wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'bwx/section-hero');
    wp.data.dispatch('core/block-editor').updateBlockAttributes(section.clientId, { heading: 'New heading' });
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(saved).toBe(true);
  await context.close();
  const raw = await savedContent(page, nonce, post.id);
  expect(raw).toContain('New heading');
  expect(raw).toContain('<p>Plain old words</p>');
});

test('a client can restore a revision that only changes words, and is told when one changes sections', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const post = await createPage(page, nonce, LAYOUT);
  const { context, page: cp, nonce: clientNonce } = await asClient(browser);
  const write = async (who, whoNonce, content) => {
    const res = await who.request.post(`/wp-json/wp/v2/pages/${post.id}`, { headers: { 'X-WP-Nonce': whoNonce }, data: { content } });
    expect(res.ok(), await res.text()).toBeTruthy();
  };
  const revisions = async () => (await (await page.request.get(`/wp-json/wp/v2/pages/${post.id}/revisions?context=edit`, { headers: { 'X-WP-Nonce': nonce } })).json());

  // One change first, so WordPress holds LAYOUT as a revision; then the client
  // swaps the words of two sections that stay put.
  await write(cp, clientNonce, (await savedContent(cp, clientNonce, post.id)).replace('First section', 'x'));
  await write(cp, clientNonce, (await savedContent(cp, clientNonce, post.id)).replace('"x"', '"First section"'));
  const old = (await revisions())[0];
  expect(old.content.raw).toBe(LAYOUT);
  const read = await savedContent(cp, clientNonce, post.id);
  await write(cp, clientNonce, read.replace('First', 'TEMP').replace('Second', 'First').replace('TEMP', 'Second'));
  expect(await savedContent(page, nonce, post.id)).toBe(hero('Second section') + hero('First section'));

  // Straight to WordPress's own restore link, as its revisions screen draws it.
  const restore = async (id) => {
    await cp.goto(`/wp-admin/revision.php?revision=${id}`);
    const href = await cp.evaluate(() => window._wpRevisionsSettings.revisionData.map((r) => r.restoreUrl)).then((urls) => urls.find((u) => u && u.includes(`revision=${id}&`)));
    return cp.goto(href.replace(/&amp;/g, '&'));
  };
  await restore(old.id);
  expect(await savedContent(page, nonce, post.id)).toBe(LAYOUT);

  // An administrator adds a section: going back would take it away again.
  const longer = LAYOUT + hero('Third section');
  await write(page, nonce, longer);
  const refused = await restore(old.id);
  expect(refused.status()).toBe(403);
  await expect(cp.locator('body')).toContainText('This page is locked');
  await context.close();
  expect(await savedContent(page, nonce, post.id)).toBe(longer);
});

// A standard page: words, a link and an image are the client's; the buttons,
// the columns and the list's place on the page are not. (A list's items are
// the client's too: the server tests cover them.)
const IMG = '<!-- wp:image {"id":0} --><figure class="wp-block-image"><img src="/old.jpg" alt="Old alt"/></figure><!-- /wp:image -->';
const BUTTON = (n) => `<!-- wp:button {"url":"/${n}"} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/${n}">Button ${n}</a></div><!-- /wp:button -->`;
const STANDARD =
  '<!-- wp:heading --><h2 class="wp-block-heading">Welcome words</h2><!-- /wp:heading -->' +
  '<!-- wp:paragraph --><p>Read <a href="/old-link">more</a></p><!-- /wp:paragraph -->' +
  IMG +
  '<!-- wp:buttons --><div class="wp-block-buttons">' + BUTTON('one') + BUTTON('two') + '</div><!-- /wp:buttons -->' +
  '<!-- wp:columns --><div class="wp-block-columns">' +
  '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Card A</p><!-- /wp:paragraph --></div><!-- /wp:column -->' +
  '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Card B</p><!-- /wp:paragraph --></div><!-- /wp:column -->' +
  '</div><!-- /wp:columns -->';

test('a client can change words, an image and a link on a standard page, but cannot add, move or remove anything', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const post = await createPage(page, nonce, STANDARD);
  const { context, page: cp } = await asClient(browser);
  const canvas = await openEditor(cp, post.id);
  await expect.poll(() => cp.evaluate(() => wp.data.select('core/block-editor').getSettings().templateLock)).toBe('all');

  // Nothing can be added, moved or removed: the editor says so, and refuses when tried.
  const before = await cp.evaluate(() => {
    const be = wp.data.select('core/block-editor');
    const all = be.getBlocks();
    const buttons = all.find((b) => b.name === 'core/buttons');
    const columns = all.find((b) => b.name === 'core/columns');
    return {
      canAdd: be.canInsertBlockType('core/paragraph'),
      canAddButton: be.canInsertBlockType('core/button', buttons.clientId),
      canRemoveButton: be.canRemoveBlocks([buttons.innerBlocks[0].clientId]),
      canMoveButton: be.canMoveBlocks([buttons.innerBlocks[0].clientId]),
      canRemoveColumn: be.canRemoveBlocks([columns.innerBlocks[0].clientId]),
      canMoveColumn: be.canMoveBlocks([columns.innerBlocks[1].clientId]),
      canMoveHeading: be.canMoveBlocks([all[0].clientId]),
      canRemoveHeading: be.canRemoveBlocks([all[0].clientId]),
      names: JSON.stringify(wp.data.select('core/block-editor').getBlocks().map((b) => [b.name, b.innerBlocks.length])),
    };
  });
  expect(before.canAdd).toBe(false);
  expect(before.canAddButton).toBe(false);
  expect(before.canRemoveButton).toBe(false);
  expect(before.canMoveButton).toBe(false);
  expect(before.canRemoveColumn).toBe(false);
  expect(before.canMoveColumn).toBe(false);
  expect(before.canMoveHeading).toBe(false);
  expect(before.canRemoveHeading).toBe(false);
  await expect(cp.locator('.editor-document-tools__inserter-toggle, .edit-post-header-toolbar__inserter-toggle')).toBeHidden();

  const tried = await cp.evaluate(() => {
    const be = wp.data.select('core/block-editor');
    const d = wp.data.dispatch('core/block-editor');
    const buttons = be.getBlocks().find((b) => b.name === 'core/buttons');
    d.insertBlocks([wp.blocks.createBlock('core/paragraph', { content: 'Sneaked in' })]);
    d.insertBlocks([wp.blocks.createBlock('core/button', { text: 'Third' })], 2, buttons.clientId);
    d.removeBlocks([buttons.innerBlocks[0].clientId]);
    d.moveBlocksDown([buttons.innerBlocks[0].clientId], buttons.clientId);
    d.moveBlocksUp([be.getBlocks()[1].clientId]);
    return JSON.stringify(be.getBlocks().map((b) => [b.name, b.innerBlocks.length]));
  });
  expect(tried).toBe(before.names);

  // Words: typed into the page.
  const heading = canvas.locator('h2').first();
  await heading.click();
  await cp.keyboard.press('Control+A');
  await cp.keyboard.type('Words typed by the client');

  // An image and its alt text, and a link.
  await cp.evaluate(() => {
    const be = wp.data.select('core/block-editor');
    const d = wp.data.dispatch('core/block-editor');
    const blocks = be.getBlocks();
    const image = blocks.find((b) => b.name === 'core/image');
    d.updateBlockAttributes(image.clientId, { url: '/new.jpg', alt: 'New alt text' });
    const buttons = blocks.find((b) => b.name === 'core/buttons');
    d.updateBlockAttributes(buttons.innerBlocks[0].clientId, { url: '/new-link', text: 'New button words' });
    const para = blocks.find((b) => b.name === 'core/paragraph');
    d.updateBlockAttributes(para.clientId, { content: 'Read <a href="/new-paragraph-link">the lot</a>' });
  });
  const saved = await cp.evaluate(async () => {
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(saved).toBe(true);
  await context.close();

  const raw = await savedContent(page, nonce, post.id);
  expect(raw).toContain('Words typed by the client');
  expect(raw).toContain('/new.jpg');
  expect(raw).toContain('New alt text');
  expect(raw).toContain('/new-link');
  expect(raw).toContain('New button words');
  expect(raw).toContain('/new-paragraph-link');
  expect(raw).not.toContain('Sneaked in');
  expect((raw.match(/<!-- wp:button /g) || []).length).toBe(2);
  expect((raw.match(/<!-- wp:column /g) || []).length).toBe(2);
});

test('the server refuses a client who adds, moves or removes buttons or columns on a standard page', async ({ page, browser }) => {
  const nonce = await nonceFor(page);
  const post = await createPage(page, nonce, STANDARD);
  const { context, page: cp, nonce: clientNonce } = await asClient(browser);
  const save = (content) => cp.request.post(`/wp-json/wp/v2/pages/${post.id}`, { headers: { 'X-WP-Nonce': clientNonce }, data: { content } });
  const column = '<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Card B</p><!-- /wp:paragraph --></div><!-- /wp:column -->';

  expect((await save(STANDARD.replace(BUTTON('two'), BUTTON('two') + BUTTON('three')))).status()).toBe(403);
  expect((await save(STANDARD.replace(BUTTON('two'), ''))).status()).toBe(403);
  expect((await save(STANDARD.replace(BUTTON('one') + BUTTON('two'), BUTTON('two') + BUTTON('one')))).status()).toBe(403);
  expect((await save(STANDARD.replace(column, column + column))).status()).toBe(403);
  expect((await save(STANDARD.replace(column, ''))).status()).toBe(403);

  // Words, links, images and alt text save.
  const changed = await save(STANDARD.replace('Welcome words', 'New words').replace('/old-link', '/other').replace('/old.jpg', '/other.jpg').replace('Old alt', 'Other alt'));
  expect(changed.ok(), await changed.text()).toBeTruthy();
  await context.close();
});
