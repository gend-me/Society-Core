# Plan C: AI editing of a member's own connected WordPress site. Design and threat model

Date: 2026-12-26. Status: built on branch `feat/connected-site-ai-edit` (Society-Core) and as local hub copies in `C:\tmp\livepull\planc-1226\new\`. **Not deployed, not released.**

## 1. Goal and scope

Leo (the gend.me chat) and the gend.me Claude connector (`https://gend.me/mcp`) can read and edit a member's own WordPress site that is connected through the GenD Society plugin. The safety model matches web apps hosted on gend.me:

- Drafts and edits to drafts save at once.
- Publishing, changing anything already published, and the header, footer or templates need a person's **Confirm** click on gend.me first. The connector or chat returns a `confirm_url`.
- Nothing involving money, users, plugins, themes, settings or deletion is possible.

Out of scope for this round: page sections (`get_page_sections`, `move_section`), feature tools (`app_tools_list`, `app_tool_run`), image and page-builder tools, the confirm-page iframe preview, static or Astro export. On a connected site these give a plain "not available on a connected WordPress site yet" message.

Today the request fails with `gdc_agent_no_container: group has no linked Web App URL`. The hub resolver does not know Connected memberships, and the plugin's credential routes are container tier, so they answer 404 on a standalone site.

## 2. Decision: signed requests, not application passwords

The audit suggested moving `user-site-credentials.php` to the customer tier, so that gend.me would mint WordPress application passwords on the customer's server. **Rejected:**

- An application password is a long-lived bearer credential for the full REST API, with every capability of its user.
- It would sit in gend.me memory and caches, and in transit on every call.
- WordPress caps nothing on it except by role.
- Revoking it needs a login to the site.

**Chosen:** a new signed-request channel built on the trust the connect pairing already set up, with a second, per-site key the site's administrator controls.

| Layer | What | Where it comes from |
|---|---|---|
| Hub identity | Ed25519 detached signature over `"gend-ai-edit-v1|" . body` | gend.me signing key. The site stored its public key (`gend_society_gend_pubkey`) when it connected (`/connect/complete`). |
| Site consent | HMAC-SHA256 over the same message (`X-Gend-Grant-Mac`) | A 32-byte **grant key** the plugin generates when the administrator turns access on. It is sealed to gend.me (see 3.2) and deleted on the site when access is turned off. |
| Binding | `install_id` (exact, `hash_equals`), `aud` (site host, `www.` ignored), `typ=gend-ai-edit`, `v=1` | Envelope claims |
| Freshness | `iat` within -300 s / +60 s, `exp > now`, `exp - iat <= 300` (hub uses 120 s), `jti` single use | Envelope claims. Replay rows use `INSERT IGNORE` on the unique `option_name`. `add_option()` was not used: it upserts, so it is not atomic. |
| Domain separation | The `gend-ai-edit-v1|` prefix | An ai-edit signature never verifies on support-access or agent routes, which sign the raw body. A raw-body signature from those routes never verifies here. |

Both checks must pass. A leaked grant key alone cannot call the site, because it cannot produce gend.me's signature. Gend.me's signing key alone cannot call a site that turned access off (no key) or never turned it on. Algorithms are fixed in code: sodium Ed25519 and HMAC-SHA256. Nothing in a request selects an algorithm.

## 3. Flows

### 3.1 Turning access on (site → hub)

1. The WordPress administrator opens **Settings › gend.me AI access**. This needs `manage_options` and a nonce. They pick **Read only** or **Read and edit**.
2. The plugin generates `K = random_bytes(32)` and computes `sealed = crypto_box_seal(K, X25519(gend.me Ed25519 public key))`.
3. It POSTs `{hub}/wp-json/gdc-app-manager/v1/install/{id}/ai-edit` with:
   - header `Authorization: Bearer <install token>`;
   - body `{action: grant, level, sealed_key, kid, ts, nonce, sig}`, where `sig` is the Ed25519 signature by the **install key** over `"gend-ai-edit-grant|" . canonical_json`.
4. On the hub, `permission_callback`:
   - `resolve_install(id, bearer)`: the token hash must match and the install must be connected;
   - type must be membership;
   - verifies the install signature with the record's `gdc_society_pubkey`;
   - `|ts - now| <= 300` and `ts > last ts` (monotonic, so an old grant cannot be replayed).
5. The callback:
   - opens the sealed box with gend.me's X25519 secret;
   - checks `kid == sha256(K)[0:12]`;
   - stores `secretbox(K)` under the seal key (see 3.2);
   - stores the level, `granted_at`, and `token_at` (the install token `issued_at` it was granted under);
   - writes an audit row.
6. If gend.me refuses, the site does not store K and access stays off.

`level` changes the level only. `revoke` deletes the hub's copy. **Turn off deletes K on the site first**, so it takes effect even if gend.me is unreachable.

### 3.2 Hub storage of K

K is stored as `gdc_ai_edit_key = nonce || secretbox(K)` on the Connected membership. The seal key comes from `GDC_AI_EDIT_SEAL_KEY` (a Kubernetes secret exposed as an environment variable; base64 of 32 bytes). If that is missing, the key is derived from gend.me's signing secret and marked `kv=derived`. That works, but it is weaker, because the key and the data are in the same database. DEPLOY.md adds the environment key. A key sealed under the other kind does not open, and the site must grant again (fail closed).

### 3.3 A call (hub → site)

1. Leo or MCP asks for site credentials. `aipa_uc_site_credentials_mint()` calls `gdc_ai_edit_site_for(uid, group)`, which returns one of:
   - **null**: not a connected group, so the old path runs unchanged;
   - **WP_Error**: not allowed, or access is off;
   - **a descriptor**: `{base, user:'', pass:'', connected:{install_id, group_id, uid, level}}`. It contains no secret.
2. `aipa_uc_remote()` sees `connected` and calls `gdc_ai_edit_remote()`, which re-checks on every call:
   - the record is still connected and the only one for the group;
   - the person may use it;
   - the grant is on and bound to the current install token;
   - the level allows writes;
   - the rate limit (120 per minute per person and site).
3. It builds the envelope `{v, typ, iss, install_id, aud, iat, exp=iat+120, jti, actor{id,name}, group_id, op{method, route, query, body}, confirm?}`. It signs and MACs it, then sends it with `wp_safe_remote_post` (`reject_unsafe_urls`, no redirects, 8 MB response cap) to `https://<proved address>/?rest_route=/gs/v1/ai-edit`. Only `https` addresses are accepted.
4. The site runs `permission_callback`, then the rate limit (120 per minute, every outcome counts), then full verification. The callback then:
   - runs the allow list;
   - checks the level;
   - checks live state and Confirm;
   - runs the active-content rule;
   - calls `rest_do_request` as the local **gend.me AI** user;
   - logs the call.

### 3.4 Confirm

Leo's live guard (unchanged) turns live edits and publishing into a pending action. The member clicks Confirm in the chat or on `/mcp/confirm`, which posts to `aipa/v1/unified-chat/app-confirm`.

- For `remote_live_update` and `remote_publish` **only**, that handler sets `$GLOBALS['gdc_ai_edit_confirm'] = {id, at, by, group_id}` and clears it in `finally`.
- The transport signs it into POST envelopes for the same group and the same person only.
- The site requires a valid claim for any live change. Without one it answers HTTP 428.
- A valid claim has an id of 12 to 40 characters `[a-z0-9]`, was clicked within 15 minutes, and has been used at most 3 times (the save, plus an undo if the after-save structure check restores). Each use is counted with an atomic `INSERT IGNORE`.

**The plugin decides for itself what is live.** These count as live:

- the post's current status is `publish`, `future` or `private`, or the post has a password;
- the requested status is `publish`, `private` or `future`;
- any template part or template.

## 4. Exactly what the site allows

| Method | Route | Level | Live → Confirm |
|---|---|---|---|
| GET | `/` (name, description, url only; not the REST index) | read | – |
| GET | `/wp/v2/{posts,pages,product}` and `/{id}` | read | – |
| GET | `/wp/v2/media` | read | – |
| GET | `/wp/v2/{template-parts,templates}` and `/<theme>//<slug>` | read | – |
| POST | `/wp/v2/{posts,pages,product}` (create) | edit | when status is publish, private or future |
| POST | `/wp/v2/{posts,pages,product}/{id}` | edit | when the item is live or would become live |
| POST | `/wp/v2/{template-parts,templates}/<theme>//<slug>` | edit | always |

Rules that apply to every operation:

- **Everything else is refused (403)**, including users, settings, plugins, themes, media upload, revisions, autosaves, global styles, WooCommerce `/wc/*`, DELETE and PUT.
- Query arguments are limited to an allow list: `context`, `per_page` (at most 100), `page`, `search`, `slug`, `status` (no trash), `orderby`, `order`, `media_type`, `_fields`.
- Body fields:
  - posts and pages: `title`, `content`, `excerpt`, `status` only, with status limited to draft, pending, publish, private or future;
  - parts: `content` only;
  - author, password, meta and template cannot be set.
- The post id must exist and be of the route's type, so `/pages/{id of a post}` answers 404.
- **Active content:** a write may keep or remove, never add or change:
  - `<script>` blocks (compared byte for byte);
  - `on*=` handlers;
  - `javascript:`, `vbscript:`, `data:text/html` and `data:image/svg+xml`, checked after entity decoding and whitespace removal;
  - `srcdoc`, `<object>`, `<embed>`, `<base>`, `<meta>`, `<link>` and `<frame>`;
  - the number of `<style>` blocks, `@import` and `expression(`.

  Rules inside an existing `<style>` block may still be edited, as Leo's live guard allows. On multisite, where WordPress withholds `unfiltered_html`, a save that would strip existing scripts is refused (409) instead of breaking the page.
- New content is authored by the connection owner, not by the AI user.

**The gend.me AI user:**

- It is created when access is first turned on, with role `gend_ai_editor`, which has `read` only.
- Editing capabilities are added through `user_has_cap` **only while a verified call runs** (a static flag):
  - the edit, publish and read-private capabilities for posts, pages and products;
  - `edit_theme_options`, for template parts;
  - `unfiltered_html`, at the edit level only.
- It never has delete, user, plugin, theme or option capabilities.
- It cannot sign in (`authenticate` filter) and cannot have application passwords.
- It is deleted on disconnect, with any content reassigned to the owner.

## 5. Who may use it

On gend.me, the person must be an **admin of the connected business group**, or the **customer of the Connected membership**, and not banned from the group. **Super admins are not added by role.** This follows the 12-22 connector decision: staff use the support access the customer grants. On the site, the administrator chooses Off, Read only, or Read and edit, and the settings page says exactly who gains access: "Owners and admins of <group> on gend.me".

Leo's plan gate (`$may_edit`, which needs the app area) is bypassed for connected groups. The site's own switch decides instead. **This is an owner decision to confirm** (section 10).

## 6. Visibility, revocation, rotation, disconnect

- **Site:**
  - Settings › gend.me AI access shows the level, the key id, and the last 50 calls: when, who on gend.me (name and id), read or write plus the route, the result, and the Confirm id.
  - Up to 200 calls are kept. Unverified requests are logged at most once a minute, so a flood cannot push real entries out.
  - Content and keys are never logged.
- **Turn off:** the key is deleted locally first, which takes effect immediately. Then gend.me is told. If gend.me cannot be reached, the site still refuses, and gend.me drops its copy on the site's next `gend_ai_edit_off` answer.
- **Make a new key:** the old key is deleted locally first, then a new one is granted.
- **Disconnect** (`gend_society_portal_connect_forget_local`): this deletes the key and level, and the gend.me AI user (its content goes to the owner). The token and public key go too, so the level resolves to off.
- **Reconnect:** a new install token is minted, which changes `gdc_install_token_issued_at`. A grant stored under the old token is void (`token_at` mismatch). The site has no key after a disconnect either.
- **gend.me signing key rotation:** every site's stored public key stops matching, so all calls fail closed until sites reconnect. Grants sealed to the old X25519 key cannot be opened, so they must be granted again.
- **Seal key change** (an environment key added or removed): stored keys stop opening (`kv` mismatch), the calls fail closed, and the site must grant again.
- **Hub audit:** `Gend_Compliance::audit` events `connected_ai_edit_grant`, `_level`, `_revoke`, and `connected_site_write` (user, route, HTTP status, inner status, Confirm id). Leo's existing `chat_site_write` audit still runs.

## 7. Rate limits

| Where | Limit |
|---|---|
| Site, all requests to `gs/v1/ai-edit` | 120 per minute (filter `gend_society_ai_edit_rate`), counted before verification |
| Hub, per person and site | 120 per minute (`gdc_ai_edit_rate`) |
| Hub grant route | the existing install bucket, 120 per minute per IP |

## 8. Threats

| Threat | Mitigation |
|---|---|
| Someone on the internet calls `gs/v1/ai-edit` | Needs gend.me's Ed25519 signature and the site's HMAC key. Generic 401, no oracle, rate limited. |
| Replay of a captured request | `jti` single use (atomic), `exp` of 120 s or less, `install_id` and `aud` binding. TLS only (https required). |
| A request for site A replayed on site B | `install_id` and `aud` mismatch. B's grant key differs, so the HMAC fails. |
| An ai-edit signature used on `grant-admin-access` and similar | Prefix domain separation. Those routes verify the raw body, which is never what we sign. |
| Hub database leak | The grant key is sealed (env key recommended). An attacker would also need the signing key in the same database to forge. Residual risk with a full hub compromise: see 9. |
| Compromised hub, or a prompt injection driving Leo or Claude | Prompt injection can only use the allow-listed operations. Live changes need a click from a real member session. The active-content rule stops script injection, even into drafts, that could run in an administrator's browser. No delete, no users, no settings. |
| A group admin the site owner did not expect | The settings page names the group. Read-only mode. The log shows each person. Turn off at any time. |
| SSRF through the site address | The address is the one proved at pairing. https is required. `wp_safe_remote_post` with `reject_unsafe_urls` and no redirects. `view_page` on a connected site also requires `wp_http_validate_url` (public address). |
| Malicious site response | Treated as data. Leo and MCP already treat site content as untrusted. Response size is capped at 8 MB. |
| Stale grant after disconnect and reconnect | Grant bound to the install token `issued_at`. The site forgets its key on disconnect. |
| CSRF on the settings page | `manage_options` and `check_admin_referer`. |
| Abuse of the AI user's login | `authenticate` blocks it, no application passwords, random 64-character password, `read` only outside calls. |

## 9. Residual risks

1. **A full gend.me compromise** (code execution on the hub) can call every site that turned access on, within the allow list, and forge a Confirm claim. The claim is signed by the hub, so the site cannot tell whether a person really clicked. Mitigations: the allow list, the active-content rule, no deletion, the site log, Read-only mode. A stronger option for later is to confirm on the site itself (the administrator clicks in wp-admin).
2. The `kv=derived` seal key until `GDC_AI_EDIT_SEAL_KEY` is set.
3. `<style>` rules can still be edited inside existing blocks. A compromised hub could change how a live page looks after a forged Confirm, but it could not add CSS `@import`.
4. Leo's plan gate is bypassed for connected sites (section 5).
5. The rate-limit counter on the site is written to the database on every request, including unverified ones. It is bounded, but a flood causes option writes. Not a security issue.
6. `aipa_uc_pb_after_publish` (setting the front page) and `talk_flow_status` do not apply on connected sites. Those calls are refused, and nothing breaks.

## 10. Owner decisions

1. Connected-site editing is allowed by the site's own switch, not by the gend.me plan's `app` area. Change this if it should be a paid feature.
2. Super admins get no access by role (consistent with 12-22).
3. Privacy Policy: section 6/11 needs a line. When the member turns it on, gend.me sends instructions to their own site and keeps a sealed key and the call log (who, what, when) while the connection exists. The site keeps its own log. CLAUDE.md requires the policy update before go-live.

## 11. CLAUDE.md secure development checklist

| Item | How it is met |
|---|---|
| Network-level actions need `manage_network`; `manage_options` never authorises them | No network-level action exists. Settings › gend.me AI access acts on the single site only and needs `manage_options` there, which is correct for that site's own data. On the hub, access needs group admin or membership customer. Super admin is not added. |
| Each REST route's `permission_callback` matches what it does; `__return_true` only for public reads or token/HMAC/signature checks | Site `gs/v1/ai-edit`: `permission_callback` = `gend_society_ai_edit_rest_permission` (rate limit, Ed25519, HMAC, claims, replay). Hub `/install/{id}/ai-edit`: `permission_callback` = `gdc_ai_edit_rest_grant_permission` (bearer install token, install signature, monotonic ts). No `__return_true`. |
| AJAX: nonce plus capability or ownership; every id checked against the caller | No AJAX. admin-post `gend_society_ai_edit_save` uses `manage_options` and `check_admin_referer`. The post id is checked against the route's type. The group id is checked against the caller (`gdc_ai_edit_user_may`) on every call. The install id comes from the record, never from the client. |
| Prices, totals, payers and amounts computed on the server; balance moves locked | No money paths. WooCommerce prices cannot be set (body fields are limited to title, content, excerpt and status). |
| Signed tokens: pinned algorithm, verified signature, required expiry; secrets compared with `hash_equals` | Ed25519 (sodium) and HMAC-SHA256 are fixed in code. `exp` is required (120 s, at most 300 s). The MAC, install id, kid and state hash are compared with `hash_equals`. `jti` is single use. |
| No secrets in pages, scripts, logs or API responses; never paste production secrets into prompts | The grant key is never printed, logged or returned. The settings page shows only `kid` (12 hex of its sha256). The hub descriptor has an empty user and pass. Audit rows carry no content and no keys. MCP and Leo never see the key. The `GDC_AI_EDIT_SEAL_KEY` value is generated on the cluster by the owner (DEPLOY.md), never in a prompt. |
| Record every production change | DEPLOY.md: `deploy.sh` manifest (it records), plus an infra record for the secret. |
| Policies and code agree | Privacy Policy update listed as a go-live blocker (section 10.3). |
