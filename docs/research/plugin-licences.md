# Managing paid plugin licences: ClubHouse and client sites

For #163 (items 5 and 16 of Enhance Theme Polish). Research only, 14 December 2026. No product code was changed.

Paid plugins are installed by hand (Luke, 13 Dec). This is about what happens after that: where the licence key lives, who types it in, and what the theme shows.

## What the vendors say

Everything below comes from the vendors' own pages, read on 14 December. "Not found" means I looked and the vendor does not say. I did not install any paid plugin, so how each one stores its key or reports its status is not checked.

### Brainstorm Force (Spectra Pro, Astra Pro, SureForms Agency)

1. The multisite guide on the card (wpastra.com) is short. A person with network admin access activates each plugin's key, then network-activates the plugin from Network Admin > Plugins. Some plugins also need activating on each subsite (it names Astra Pro Addon, Astra Premium Sites and Convert Pro). It is an Astra-era guide: it does not mention Spectra Pro, SureForms Pro or SureRank Pro, so it does not settle how those behave.
2. A key is activated by pasting it into the plugin's own screen on that site. For Spectra Pro that is Spectra > Settings > Your License. The key comes from the store account (Account > Dashboard).
3. The store lists every domain that has the key active ("View Sites"). Anyone with the account can deactivate a site there, and the site can re-activate later.
4. **Staging and local sites count.** Their pricing page says every site where the licence is activated counts: live, staging, local or development. A 10-site licence is 10 sites in total.
5. **One key can cover client sites.** The same page says all plans cover client sites, up to the plan's site count. Essential Toolkit is 10 sites (includes Spectra Pro). Business Toolkit is 1,000 sites (adds SureForms Agency). Astra Pro on its own is 3 sites.
6. Their troubleshooting page says the usual causes of "key not valid" are an expired subscription, a key already used on that site, or too many sites. To move a key from a test site to the live one, deactivate the test site in the store first.
7. Not found: what happens to the key when a live site is copied to staging. Their rule suggests the copy would need its own activation (and its own slot), but they don't say.

### SureForms Pro

1. Keys come from billing.sureforms.com. Activation is SureForms > Settings > License on the site.
2. **Multisite: no network-wide activation.** Each subsite is activated one by one, and SureForms must be network-activated first.
3. Their pricing page says licences are per website, one activation per live site, and sold by site count (5 sites, up to 100 for Agency, larger on request). Staging is not mentioned.
4. Sites are removed from the key in the billing portal ("Delete Activation"), or from the site itself.

### SureRank Pro

1. Their pricing page says Pro can be used on up to 10 WordPress websites. I found no SureRank Pro activation or staging page. Treat it as the same store and the same rules as Spectra Pro until Brainstorm Force says otherwise (not confirmed).

### SureCart

1. SureCart does not work like the others. The plugin is free from wordpress.org. What is paid is the store plan on a SureCart account, and a site connects to that store. There is no key to paste.
2. For agencies they say to create stores for clients under our account and later transfer each store to the client, who then picks a plan. They also have an agency partner programme.
3. So "SureCart Pro" is a store and plan decision, not a licence-key one. It needs its own small rule (below).

### Object Cache Pro

1. The key is a token in a `WP_REDIS_CONFIG` line in wp-config.php. It is not typed into the admin and not saved in the database.
2. The standard licence covers unlimited sites and environments, **as long as every site is owned and operated by the same organisation**, and it does not allow redistribution. Agencies and site-management partners need a separate plan from them.
3. If it lapses, the cache stops working after 14 days.
4. This means one Object Cache Pro licence in our name does not cover a client's own site. That needs the agency plan or the client's own licence. This is the biggest finding.

### Not looked at

LatePoint add-ons (free core from wordpress.org, paid add-ons). Nothing found yet worth acting on. Check when a client asks for one.

## What this means for ClubHouse and client sites

1. **ClubHouse (multisite).** Network-activate the plugin, then activate the key where the plugin needs it. SureForms Pro needs a key per subsite, so a ClubHouse with many subsites uses many activations. Brainstorm Force's guide says only some of its plugins need a per-subsite step. Which way Spectra Pro and SureRank Pro go is not known. Decide first which subsites really need the Pro features.
2. **Client sites.** Brainstorm Force and SureForms allow one agency key across clients, up to the site count, and the count includes staging. Object Cache Pro does not, without their agency plan. SureCart is per store.
3. **Staging copies.** Three problems:
   1. Each staging site may take up a slot (certain for Brainstorm Force).
   2. A copied database carries the saved key with it. Our own key notes (`api-key-storage.md`) already say a staging copy holds everything in plain text.
   3. A key left active on an old staging site is hard to notice, and the slot is lost until someone removes it in the store.
4. **Handover.** If a client leaves or takes the site over, our key cannot go with it. The key must be deactivated in the store and the client buys their own.

## Options

| | What it is | For | Against |
|---|---|---|---|
| A. Agency keys, a person activates, theme only reports | We hold one agency key per vendor. Luke activates on live sites at go-live. The theme shows read-only status on Plugin check. Nothing stores keys. | Simplest. No new place for keys to leak. Matches "installed by hand". Uses the vendors' agency plans as intended. | Needs a person for every site. Staging slots must be cleaned up by hand. |
| B. Client buys their own | Each client site has its own key, in the client's name. | No sharing problem. Clean handover. Object Cache Pro is covered. | Client has to buy and manage it. Cost passes on to them. Harder to support. |
| C. Mixed (recommended) | Option A for the Brainstorm Force plugins and SureForms Pro, where agency keys are allowed. Option B, or the vendor's agency plan, for Object Cache Pro. SureCart by store transfer. | Matches what each vendor actually allows. | Three small rules to remember. The register (below) holds them. |
| D. Theme stores and enters keys | The theme saves a key per vendor and activates plugins for the site. | Hands-off for a site. | Needs each vendor's activation to be driven from outside (not confirmed possible). Keys in the database and backups. Breaks "installed by hand". Not recommended. |

## Recommendation: option C

### Where keys are kept

1. In one password-manager vault for licences, owned by Luke. Never in a repo (ours are public), never in a card, never in a chat with an agent. Agents in the runner never see keys.
2. A licence register next to it: one row per paid plugin and per site, with the vendor, the plan and site count, which site holds a slot, who activated it and when. It holds no keys. It is how we notice a staging slot or a client who has left.
3. On live sites, put a key in wp-config.php where the plugin allows it (Object Cache Pro requires it). The Brainstorm Force and SureForms plugins take the key in their admin screen, and I found no wp-config line for them. So their key lands in the database. The key-storage research already covers that risk.

### Who activates

1. A person (Luke or someone he names), at go-live, on the live domain only.
2. Never on local, test or staging sites for the Brainstorm Force plugins, because staging counts against the slot count (certain for Brainstorm Force; not confirmed for SureForms or SureRank). Object Cache Pro is the exception: its standard licence covers unlimited environments, so staging sites for a site we own may use the token (from wp-config.php). Without it the cache stops working there.
3. After a staging refresh or a copy from live, check the copied site has not kept the live key, for plugins whose key is saved in the database. Object Cache Pro is the exception: its token is a wp-config.php line, not copied with the database, so a database refresh does not carry it, but a full-site copy that includes wp-config.php would. Only keep or set the token on a staging site whose owner is covered by that licence (our own sites). On a client-owned site, use the client's own token or none, and never leave our token there. Exclude `wp-config.php` from the copy in the first place, rather than removing the token afterwards, so a client who can reach the staging files or backups never receives it. The staging site then needs its own `wp-config.php`: a new staging site gets a fresh one (its own database details and salts, as any new WordPress install has), with the client's token or none; an existing staging site keeps the one it already has. Without any token, staging has no working cache.
4. When a site is retired or handed over, deactivate it in the vendor store the same day and update the register.

### What the theme should do

Small and read-only. Nothing stores or shows a key.

1. Add a "Licence" line to Plugin check for each paid plugin on `approved-plugins.json`, using a new optional field there (for example `"licence": "brainstorm-force"`) so the list stays the single place that says which plugins are paid. Today only `spectra-blocks-pro` and `object-cache-pro` are paid plugins on that list. SureForms Pro and SureRank Pro are **not** on it, so Plugin check would flag them as not approved. They need approving first (decision 8) or they get no licence line.
2. Status words: **Active**, **Not active**, **Can't tell**, and **Not needed here** on a site where `wp_get_environment_type()` is not `production`, but only for plugins where staging is confirmed to count against a site limit. Today that is Spectra Pro and Astra Pro. For SureForms Pro and SureRank Pro, show "Can't tell" off production until the vendors confirm their staging rules. Object Cache Pro is never "not needed": it needs its token in every environment, so show Active or Not active there too. The `licence` field should say which rule applies. For "Not active" on a live site, link to the plugin's own licence screen. Do not try to enter or fix the key from the theme.
3. First version: only the link and the environment message, because how each plugin reports its status is not checked. Add real status for a plugin only after we have looked at it on a real install and it gives a stable answer. A wrong "Active" is worse than "Can't tell".
4. On multisite, show it per subsite, since SureForms needs a key per subsite.
5. Must not pull anything from the vendor on page load. If a status check ever calls out, it runs on demand and is cached.
6. Add a short rule to the project template's Secrets section: licence keys follow the same rules as other keys, and a staging copy must not keep a database-saved live key. A wp-config.php token that the vendor allows on staging (Object Cache Pro) stays in place only on our own sites; a client's staging site gets its own wp-config.php without our token.

## Decisions for Luke

1. Approve option C (agency keys for Brainstorm Force and SureForms, Object Cache Pro per owner, SureCart by store).
2. Which Brainstorm Force plan do we hold, and is the site count enough once staging is counted? Essential is 10 sites in total, staging included. This is the first thing that will run out.
3. Object Cache Pro: ask them for an agency plan, or leave it to each client? The standard licence does not cover client-owned sites.
4. Who besides Luke can activate keys, and where does the register live? It needs to be private. The Foundation repo is public, so not there.
5. ClubHouse: which subsites need Spectra Pro, SureForms Pro and SureRank Pro? SureForms Pro is one activation per subsite.
6. Are we happy that the theme only reports, and never stores or enters a key? (Option D is the alternative, not recommended.)
7. Do you want a follow-up card to add the Plugin check licence line, starting with the link and environment message only?
8. Approve SureForms Pro and SureRank Pro in `approved-plugins.json` (installed by hand)? The licence plan assumes both are used, but neither is listed yet.

## Questions for the vendors (not answered by their pages)

1. Brainstorm Force: does a copy of a site on a new domain take a new slot, and do staging domains ever not count? Does Spectra Pro need a per-subsite key on multisite?
2. SureForms: does staging count as a second activation? (Their page says one activation per live site.)
3. SureRank Pro: where is its licence page, and is it per site?
4. Object Cache Pro: agency plan price and terms.
