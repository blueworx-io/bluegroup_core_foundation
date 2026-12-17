const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

// The page lock and free Spectra Blocks: a client can change the words, links
// and show/hide of a Spectra block, but a save that changes its colours,
// spacing, fonts or layout is refused, and the editor does not offer the
// controls that would fail. Spectra Blocks is installed from wordpress.org for
// the run. Spectra Blocks Pro is not tested here: it is checked by hand on
// staging.
const USER = process.env.WP_ADMIN_USER || 'admin';
const PASS = process.env.WP_ADMIN_PASS || 'wptest-admin-pw';
const LOGIN_PATH = '/' + (process.env.WP_LOGIN_PATH || 'wp-login.php').replace(/^\/+/, '');
const AUTH_STATE = path.join(__dirname, '.auth-state-lock-spectra.json');
const SPECTRA = 'spectra-blocks/spectra-blocks';

let client = { login: '', password: '' };
let built = { id: 0, raw: '' };

async function signIn(page, user, pass) {
  await page.goto(LOGIN_PATH);
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await page.click('#wp-submit');
  await page.waitForURL(/\/wp-admin\//,{ timeout: 60000 });
  await expect(page.locator('body')).toHaveClass(/wp-admin|wp-core-ui/, { timeout: 30000 });
}

async function nonceFor(page) {
  const res = await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce');
  expect(res.ok(), 'fetching a REST nonce').toBeTruthy();
  return (await res.text()).trim();
}

async function waitForEditor(page) {
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 90000 });
  await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor').getCurrentPostId());
  // First-run dialogs (WordPress's welcome guide, Spectra's design library)
  // are closed with Escape until none has shown for two seconds running. The
  // "already being edited" one, shown while another login still holds the
  // page, is answered by taking the page over.
  const dialogs = page.locator('.components-modal__screen-overlay, [class*="design-library"], [class*="DesignLibrary"]');
  const takeOver = page.getByRole('link', { name: 'Take over' });
  let clearFor = 0;
  for (let i = 0; i < 20 && clearFor < 2; i++) {
    if (await takeOver.isVisible()) {
      clearFor = 0;
      await takeOver.click();
    } else if (await dialogs.first().isVisible()) {
      clearFor = 0;
      await page.keyboard.press('Escape');
    } else {
      clearFor += 1;
    }
    await page.waitForTimeout(1000);
  }
  // Taking a page over reloads it.
  await expect(page.frameLocator('iframe[name="editor-canvas"]').locator('.editor-styles-wrapper')).toBeVisible({ timeout: 90000 });
  await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor').getCurrentPostId());
}

test.beforeAll(async ({ browser }) => {
  test.setTimeout(300000);
  const context = await browser.newContext({ storageState: undefined });
  const page = await context.newPage();
  page.setDefaultTimeout(60000);
  await signIn(page, USER, PASS);
  await context.storageState({ path: AUTH_STATE });
  const nonce = await nonceFor(page);
  const headers = { 'X-WP-Nonce': nonce };

  // Free Spectra Blocks, from wordpress.org. A site that already has it only
  // needs it switched on. Never the Pro add-on.
  const installed = await page.request.post('/wp-json/wp/v2/plugins', { headers, data: { slug: 'spectra-blocks', status: 'active' } });
  if (!installed.ok()) {
    expect((await installed.json()).code, 'installing Spectra Blocks').toBe('folder_exists');
    const active = await page.request.post(`/wp-json/wp/v2/plugins/${SPECTRA}`, { headers, data: { status: 'active' } });
    expect(active.ok(), await active.text()).toBeTruthy();
  }

  // Spectra sends the first administrator screen after it is switched on to
  // its welcome setup. Take that redirect here, without opening the setup
  // page, so the editor is not sent there later.
  await page.request.get('/wp-admin/index.php', { maxRedirects: 0, timeout: 60000 });

  const stamp = Date.now();
  client = { login: `pw-spectra-${stamp}`, password: `pw-spectra-${stamp}!Aa` };
  const made = await page.request.post('/wp-json/wp/v2/users', {
    headers,
    data: { username: client.login, email: `${client.login}@example.test`, password: client.password, roles: ['editor'] },
  });
  expect(made.ok(), 'creating the client login').toBeTruthy();

  // Build the page the way a person would, in the editor, so the markup is
  // what Spectra really saves and its editor accepts it again on reopening.
  const first = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title: `Spectra locked page ${Date.now()}`, status: 'publish', content: '<!-- wp:paragraph --><p>Placeholder</p><!-- /wp:paragraph -->' },
  });
  expect(first.ok(), await first.text()).toBeTruthy();
  const id = (await first.json()).id;
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await waitForEditor(page);
  await page.evaluate(async () => {
    const { createBlock } = wp.blocks;
    const block = createBlock(
      'spectra/container',
      { backgroundColor: 'primary', style: { spacing: { padding: { top: '40px' } } } },
      [
        createBlock('spectra/content', { text: 'Words to change' }),
        createBlock('spectra/button', { text: 'Go', linkURL: 'https://example.test/old' }),
      ]
    );
    wp.data.dispatch('core/block-editor').resetBlocks([block]);
    await wp.data.dispatch('core/editor').savePost();
  });
  const res = await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers });
  built = { id, raw: (await res.json()).content.raw };
  expect(built.raw).toContain('wp:spectra/container');
  expect(built.raw).toContain('"backgroundColor":"primary"');
  await context.close();
});

// Switched off again, so the specs that run after this one are not slowed down
// by a plugin they know nothing about.
test.afterAll(async ({ browser }) => {
  const context = await browser.newContext({ storageState: AUTH_STATE });
  const page = await context.newPage();
  const off = await page.request.post(`/wp-json/wp/v2/plugins/${SPECTRA}`, { headers: { 'X-WP-Nonce': await nonceFor(page) }, data: { status: 'inactive' } });
  expect(off.ok(), await off.text()).toBeTruthy();
  await context.close();
});

test.use({ storageState: AUTH_STATE });

let pageErrors = [];
test.beforeEach(async ({ page }) => {
  pageErrors = [];
  page.on('pageerror', (err) => pageErrors.push(err.message));
  await page.emulateMedia({ reducedMotion: 'reduce' });
});

async function asClient(browser) {
  const context = await browser.newContext({ storageState: undefined });
  const page = await context.newPage();
  page.on('pageerror', (err) => pageErrors.push(err.message));
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await signIn(page, client.login, client.password);
  return { context, page, nonce: await nonceFor(page) };
}

const save = (page, nonce, content) =>
  page.request.post(`/wp-json/wp/v2/pages/${built.id}`, { headers: { 'X-WP-Nonce': nonce }, data: { content } });

async function savedContent(page, nonce) {
  const res = await page.request.get(`/wp-json/wp/v2/pages/${built.id}?context=edit`, { headers: { 'X-WP-Nonce': nonce } });
  return (await res.json()).content.raw;
}

test('a client cannot change the background of a Spectra block, and an administrator can', async ({ page, browser }) => {
  const adminNonce = await nonceFor(page);
  const { context, page: cp, nonce } = await asClient(browser);
  const recoloured = built.raw.replace('"backgroundColor":"primary"', '"backgroundColor":"secondary"');
  expect(recoloured).not.toBe(built.raw);

  // What a client reads is what they send back, with only the style changed.
  const clientRead = await savedContent(cp, nonce);
  const refused = await save(cp, nonce, clientRead.replace('"backgroundColor":"primary"', '"backgroundColor":"secondary"'));
  expect(refused.status()).toBe(403);
  expect(await refused.text()).toContain('colours, spacing, fonts or layout');

  // Spacing, and a style taken off, are refused too.
  expect((await save(cp, nonce, clientRead.replace('40px', '120px'))).status()).toBe(403);
  expect((await save(cp, nonce, clientRead.replace('"backgroundColor":"primary",', ''))).status()).toBe(403);
  await context.close();
  expect(await savedContent(page, adminNonce)).toBe(built.raw);

  const byAdmin = await save(page, adminNonce, recoloured);
  expect(byAdmin.ok(), await byAdmin.text()).toBeTruthy();
  expect(await savedContent(page, adminNonce)).toContain('"backgroundColor":"secondary"');
  // Put it back for the tests after this one.
  expect((await save(page, adminNonce, built.raw)).ok()).toBeTruthy();
});

test('a client can change the words, link and visibility of a Spectra block', async ({ page, browser }) => {
  const adminNonce = await nonceFor(page);
  const { context, page: cp, nonce } = await asClient(browser);
  const read = await savedContent(cp, nonce);
  const changed = read
    .replace('Words to change', 'New words')
    .replace('https://example.test/old', 'https://example.test/new');
  const words = await save(cp, nonce, changed);
  expect(words.ok(), await words.text()).toBeTruthy();

  const hidden = await save(cp, nonce, changed.replace('<!-- wp:spectra/container {', '<!-- wp:spectra/container {"responsiveConditions":{"hideOnMobile":true},'));
  expect(hidden.ok(), await hidden.text()).toBeTruthy();
  await context.close();

  const raw = await savedContent(page, adminNonce);
  expect(raw).toContain('New words');
  expect(raw).toContain('https://example.test/new');
  expect(raw).toContain('"hideOnMobile":true');
  expect((await save(page, adminNonce, built.raw)).ok()).toBeTruthy();
});

test('a client sees no style controls on a Spectra block, and an administrator does', async ({ page, browser }) => {
  // Two editors with Spectra loaded, one after the other.
  test.setTimeout(300000);
  const settingsOf = async (p) => {
    await waitForEditor(p);
    await p.evaluate(() => {
      const [container] = wp.data.select('core/block-editor').getBlocks();
      wp.data.dispatch('core/block-editor').selectBlock(container.clientId);
    });
    const inspector = p.locator('.block-editor-block-inspector');
    if (!(await inspector.count())) {
      await p.getByRole('button', { name: /^Settings$/ }).first().click();
    }
    await expect(inspector.locator('.block-editor-block-card')).toBeVisible({ timeout: 30000 });
    // What a person could actually see and use in the sidebar.
    return inspector.evaluate((el) =>
      Array.from(el.children).filter((child) => !child.classList.contains('block-editor-block-card') && child.offsetHeight > 0).length
    );
  };

  const { context, page: cp } = await asClient(browser);
  await cp.goto(`/wp-admin/post.php?post=${built.id}&action=edit`);
  expect(await settingsOf(cp), 'visible controls for a client').toBe(0);
  await expect(cp.locator('body')).toHaveClass(/blueworx-page-lock-hide-styles/);

  // Showing and hiding is still theirs: a button in the block's toolbar.
  // WordPress may still say an administrator is editing the page, a little
  // after it opens; if it does, take the page over.
  const showHide = cp.getByRole('button', { name: 'Show or hide' });
  await expect(async () => {
    const takeOver = cp.getByRole('link', { name: 'Take over' });
    if (await takeOver.isVisible()) {
      await takeOver.click();
    }
    // Taking over reloads the page, which leaves nothing selected.
    await cp.evaluate(() => {
      const [container] = wp.data.select('core/block-editor').getBlocks();
      wp.data.dispatch('core/block-editor').selectBlock(container.clientId);
    });
    await expect(showHide).toBeVisible({ timeout: 3000 });
  }).toPass({ timeout: 120000 });
  await showHide.click();
  await cp.getByRole('checkbox', { name: 'Hide on mobile' }).check();
  const hidden = await cp.evaluate(async () => {
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(hidden).toBe(true);
  await context.close();
  const adminNonce = await nonceFor(page);
  expect(await savedContent(page, adminNonce)).toContain('"hideOnMobile":true');
  expect((await save(page, adminNonce, built.raw)).ok()).toBeTruthy();

  await page.goto(`/wp-admin/post.php?post=${built.id}&action=edit`);
  expect(await settingsOf(page), 'visible controls for an administrator').toBeGreaterThan(0);
  await expect(page.locator('body')).not.toHaveClass(/blueworx-page-lock-hide-styles/);
  expect(pageErrors).toEqual([]);
});

test('a client can still type words into a Spectra block in the editor and save', async ({ page, browser }) => {
  test.setTimeout(300000);
  const { context, page: cp } = await asClient(browser);
  await cp.goto(`/wp-admin/post.php?post=${built.id}&action=edit`);
  await waitForEditor(cp);
  // Spectra fills in a few settings of its own as it opens a block (full width
  // on a top-level container, its own id). Those save without trouble.
  await cp.waitForFunction(() => wp.data.select('core/editor').getEditedPostContent().includes('spectraId'), null, { timeout: 30000 });
  const saved = await cp.evaluate(async () => {
    const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
    const text = find(wp.data.select('core/block-editor').getBlocks()).find((b) => b.name === 'spectra/content');
    wp.data.dispatch('core/block-editor').updateBlockAttributes(text.clientId, { text: 'Typed by the client' });
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(saved).toBe(true);
  await context.close();

  const adminNonce = await nonceFor(page);
  expect(await savedContent(page, adminNonce)).toContain('Typed by the client');
  expect((await save(page, adminNonce, built.raw)).ok()).toBeTruthy();
});

// Nothing can be added to a list until the editor has drawn it.
const listDrawn = (p) => p.waitForFunction(() => {
  const be = wp.data.select('core/block-editor');
  const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
  const block = find(be.getBlocks()).find((b) => b.name === 'spectra/list');
  return block && be.getBlockListSettings(block.clientId);
}, null, { timeout: 60000 });

test('a client can add and remove the items of a Spectra list in the editor, but not bring in a style', async ({ page, browser }) => {
  test.setTimeout(400000);
  const adminNonce = await nonceFor(page);
  const headers = { 'X-WP-Nonce': adminNonce };
  const made = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title: `Spectra list ${Date.now()}`, status: 'publish', content: '<!-- wp:paragraph --><p>Placeholder</p><!-- /wp:paragraph -->' },
  });
  const id = (await made.json()).id;
  const rawOf = async () => (await (await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers })).json()).content.raw;

  // Built in the editor, with two items that look different.
  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await waitForEditor(page);
  await page.evaluate(async () => {
    const { createBlock } = wp.blocks;
    const item = (words, style) => createBlock('spectra/list-child-item', style, [
      createBlock('spectra/list-child-icon'),
      createBlock('spectra/container', { variationSelected: true }, [createBlock('spectra/content', { text: words })]),
    ]);
    wp.data.dispatch('core/block-editor').resetBlocks([
      createBlock('spectra/container', { backgroundColor: 'primary', variationSelected: true }, [
        createBlock('spectra/list', {}, [item('First item', { style: { color: { text: '#cc0000' } } }), item('Second item', {})]),
      ]),
    ]);
  });
  await listDrawn(page);
  await page.waitForTimeout(3000); // Spectra fills in ids and places a moment after it draws the blocks.
  await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
  const start = await rawOf();
  expect(start).toContain('#cc0000');
  // What Spectra writes by itself, which the lock must not take for a style.
  expect(start).toContain('"index":2');

  const { context, page: cp, nonce } = await asClient(browser);
  await cp.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await waitForEditor(cp);
  await listDrawn(cp);
  const list = () => cp.evaluate(() => {
    const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
    const block = find(wp.data.select('core/block-editor').getBlocks()).find((b) => b.name === 'spectra/list');
    return { id: block.clientId, items: block.innerBlocks.map((b) => b.clientId) };
  });
  const saveInEditor = () => cp.evaluate(async () => {
    await wp.data.dispatch('core/editor').savePost();
    const error = wp.data.select('core/notices').getNotices().filter((n) => n.status === 'error').map((n) => n.content);
    return { ok: wp.data.select('core/editor').didPostSaveRequestSucceed(), error };
  });

  // A new item, as Spectra itself makes one, with words typed into it.
  const before = await list();
  await cp.evaluate(({ root }) => wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock('spectra/list-child-item'), undefined, root), { root: before.id });
  await expect.poll(async () => (await list()).items.length, { message: 'an item was added' }).toBe(3);
  await cp.waitForTimeout(3000);
  await cp.evaluate(() => {
    const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
    const all = find(wp.data.select('core/block-editor').getBlocks()).filter((b) => b.name === 'spectra/list-child-item');
    const wrapper = all[all.length - 1].innerBlocks.find((b) => b.name === 'spectra/container');
    wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock('spectra/content', { text: 'Third item' }), undefined, wrapper.clientId);
  });
  await cp.waitForTimeout(3000);
  expect(await saveInEditor()).toEqual({ ok: true, error: [] });
  expect(await rawOf()).toContain('Third item');

  // An item copied with the editor's own Duplicate: Spectra gives the copy ids of its own.
  await cp.evaluate((item) => wp.data.dispatch('core/block-editor').duplicateBlocks([item]), (await list()).items[0]);
  await expect.poll(async () => (await list()).items.length, { message: 'an item was duplicated' }).toBe(4);
  await cp.waitForTimeout(3000);
  expect(await saveInEditor()).toEqual({ ok: true, error: [] });
  await cp.evaluate((item) => wp.data.dispatch('core/block-editor').removeBlock(item), (await list()).items[1]);

  // The first item, the red one, taken off.
  await cp.evaluate((item) => wp.data.dispatch('core/block-editor').removeBlock(item), (await list()).items[0]);
  await expect.poll(async () => (await list()).items.length, { message: 'an item was removed' }).toBe(2);
  await cp.waitForTimeout(3000);
  expect(await saveInEditor()).toEqual({ ok: true, error: [] });
  const after = await rawOf();
  expect(after).not.toContain('First item');
  expect(after).toContain('Second item');

  // An item that brings a colour of its own is refused.
  const styled = after.replace('<!-- /wp:spectra/list -->', '<!-- wp:spectra/list-child-item {"style":{"color":{"text":"#00cc00"}}} --><!-- wp:spectra/container {"variationSelected":true} --><!-- wp:spectra/content {"text":"Green"} /--><!-- /wp:spectra/container --><!-- /wp:spectra/list-child-item --><!-- /wp:spectra/list -->');
  expect(styled).not.toBe(after);
  const refused = await cp.request.post(`/wp-json/wp/v2/pages/${id}`, { headers: { 'X-WP-Nonce': nonce }, data: { content: styled } });
  expect(refused.status()).toBe(403);
  await context.close();
});

test('a client can change a map address from the toolbar, and is not offered a new HTML tag', async ({ page, browser }) => {
  test.setTimeout(300000);
  const headers = { 'X-WP-Nonce': await nonceFor(page) };
  const made = await page.request.post('/wp-json/wp/v2/pages', {
    headers,
    data: { title: `Spectra map ${Date.now()}`, status: 'publish', content: '<!-- wp:spectra/content {"text":"Words"} /-->\n\n<!-- wp:spectra/google-map {"address":"Old address"} /-->' },
  });
  expect(made.ok(), await made.text()).toBeTruthy();
  const id = (await made.json()).id;

  const { context, page: cp } = await asClient(browser);
  await cp.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await waitForEditor(cp);
  const select = (name) => cp.evaluate((wanted) => {
    const block = wp.data.select('core/block-editor').getBlocks().find((b) => b.name === wanted);
    wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
  }, name);

  // Selected again until its toolbar shows: the editor may still be settling.
  // WordPress's welcome window can open late on a first visit, and hides the
  // rest of the screen from a search by role.
  const toolbarOf = (name) => expect(async () => {
    await cp.evaluate(() => {
      wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
      wp.data.dispatch('core/preferences').set('core', 'welcomeGuide', false);
    });
    await select(name);
    await expect(cp.getByRole('button', { name: 'Show or hide' })).toBeVisible({ timeout: 3000 });
  }).toPass({ timeout: 90000 });
  await toolbarOf('spectra/content');
  const tag = cp.locator('.block-editor-block-toolbar [aria-label="Change HTML tag"]');
  await expect(tag).toHaveCount(1);
  await expect(tag).toBeHidden();

  await toolbarOf('spectra/google-map');
  await cp.getByRole('button', { name: 'Map address' }).click();
  await cp.getByRole('textbox', { name: 'Map address' }).fill('New address');
  // A wording edit on a page a tool wrote, with whatever Spectra filled in as it opened.
  await cp.evaluate(() => {
    const block = wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'spectra/content');
    wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { text: 'New words' });
  });
  const saved = await cp.evaluate(async () => {
    await wp.data.dispatch('core/editor').savePost();
    return wp.data.select('core/editor').didPostSaveRequestSucceed();
  });
  expect(saved).toBe(true);
  await context.close();
  const raw = (await (await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers })).json()).content.raw;
  expect(raw).toContain('New address');
  expect(raw).toContain('New words');
  expect(raw).toContain('"isRootBlock":true');
});

test('a section a tool built narrow stays narrow after a client edits its words', async ({ page, browser }) => {
  test.setTimeout(300000);
  const headers = { 'X-WP-Nonce': await nonceFor(page) };
  const content = '<!-- wp:spectra/container {"variationSelected":true} -->\n<!-- wp:spectra/content {"text":"Narrow words"} /-->\n\n<!-- wp:spectra/button {"text":"Go","linkURL":"https://example.com/","showText":false,"icon":"circle-check","showIconOnHover":true,"hoverIcon":"circle-check","hoverIconAriaLabel":"Old label"} /-->\n<!-- /wp:spectra/container -->\n\n'
    + '<!-- wp:group -->\n<div class="wp-block-group"><!-- wp:spectra/container {"variationSelected":true} -->\n<!-- wp:spectra/content {"text":"Grouped words"} /-->\n<!-- /wp:spectra/container --></div>\n<!-- /wp:group -->';
  const made = await page.request.post('/wp-json/wp/v2/pages', { headers, data: { title: `Spectra narrow ${Date.now()}`, status: 'publish', content } });
  expect(made.ok(), await made.text()).toBeTruthy();
  const { id, link } = await made.json();
  const widths = async () => {
    await page.goto(link);
    const boxes = page.locator('.wp-block-spectra-container');
    await expect(boxes).toHaveCount(2);
    return boxes.evaluateAll((all) => all.map((el) => [el.className.includes('alignfull'), Math.round(el.getBoundingClientRect().width)]));
  };
  const before = await widths();

  const { context, page: cp } = await asClient(browser);
  await cp.goto(`/wp-admin/post.php?post=${id}&action=edit`);
  await waitForEditor(cp);
  // Spectra has been over both containers once it has set their root flag, and the lock takes the width off just after.
  const containers = () => cp.evaluate(() => {
    const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
    return find(wp.data.select('core/block-editor').getBlocks()).filter((b) => b.name === 'spectra/container').map((b) => [b.attributes.isBlockRootParent, b.attributes.align || 'none']);
  });
  await expect.poll(containers, { timeout: 60000, message: 'both containers as built' }).toEqual([[true, 'none'], [true, 'none']]);

  // The layout and width buttons are there for an administrator, but not shown to a client.
  const select = (name) => cp.evaluate((wanted) => {
    wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    wp.data.dispatch('core/preferences').set('core', 'welcomeGuide', false);
    const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
    const block = find(wp.data.select('core/block-editor').getBlocks()).find((b) => b.name === wanted);
    wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
  }, name);
  const toolbarOf = (name) => expect(async () => {
    await select(name);
    await expect(cp.getByRole('button', { name: 'Show or hide' })).toBeVisible({ timeout: 3000 });
  }).toPass({ timeout: 90000 });
  await toolbarOf('spectra/container');
  for (const label of ['Change Layout', 'Align']) {
    const button = cp.locator(`.block-editor-block-toolbar [aria-label="${label}"]`);
    await expect(button, label).toHaveCount(1);
    await expect(button, label).toBeHidden();
  }

  // A button that is only an icon: its screen-reader label is content.
  await toolbarOf('spectra/button');
  for (const [name, words] of [['Label for screen readers', 'Read <the> News&notes'], ['Label for screen readers on hover', 'New <label>']]) {
    await cp.getByRole('button', { name, exact: true }).click();
    await cp.getByRole('textbox', { name, exact: true }).fill(words);
    await expect(cp.getByRole('textbox', { name, exact: true })).toHaveValue(words);
    await cp.getByRole('button', { name, exact: true }).click();
  }

  const saved = await cp.evaluate(async () => {
    const find = (blocks) => blocks.flatMap((b) => [b, ...find(b.innerBlocks)]);
    for (const block of find(wp.data.select('core/block-editor').getBlocks()).filter((b) => b.name === 'spectra/content')) {
      wp.data.dispatch('core/block-editor').updateBlockAttributes(block.clientId, { text: `${block.attributes.text} changed` });
    }
    await wp.data.dispatch('core/editor').savePost();
    const error = wp.data.select('core/notices').getNotices().filter((n) => n.status === 'error').map((n) => n.content);
    return { ok: wp.data.select('core/editor').didPostSaveRequestSucceed(), error };
  });
  expect(saved).toEqual({ ok: true, error: [] });
  await context.close();

  const raw = (await (await page.request.get(`/wp-json/wp/v2/pages/${id}?context=edit`, { headers })).json()).content.raw;
  expect(raw).toContain('Narrow words changed');
  expect(raw).toContain('Grouped words changed');
  expect(raw).not.toContain('"align"');
  expect(raw).not.toContain('isBlockRootParent');
  expect(await widths(), 'the page looks as it was built').toEqual(before);
  await expect(page.getByRole('link', { name: 'Read <the> News&notes', exact: true }), 'what the published button announces').toBeVisible();
  await expect(page.locator('[data-hover-aria-label]')).toHaveAttribute('data-hover-aria-label', 'New <label>');
  expect(pageErrors).toEqual([]);
});

// WordPress cleans the HTML of a login without `unfiltered_html`, such as the
// theme's Client Admin. On a locked page that used to look like a change of
// style, so the client's words were dropped while the save said it had worked.
test('a login WordPress cleans the HTML of can edit a locked page, and nothing is lost or let through', () => {
  test.setTimeout(120000);
  const site = path.join(__dirname, '..', 'wp', 'wp-load.php');
  const out = execFileSync('php', [path.join(__dirname, 'page-lock-cleaned-saves.php'), site], { encoding: 'utf8' });
  expect(JSON.parse(out.trim().split('\n').pop())).toEqual([]);
});
