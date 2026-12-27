# Plan C deploy: AI editing of connected WordPress sites

**Nothing here has been deployed.** Every step needs the owner's approval of the exact command, as was required for earlier connector deploys.

The work has two halves:

- **A.** Hub files (gend.me pod), from local copies in `C:\tmp\livepull\planc-1226\new\`.
- **B.** The gend-society plugin release that customers' sites receive, from Society-Core branch `feat/connected-site-ai-edit`.

A works safely without B: no site has the `gs/v1/ai-edit` route, so nothing can be granted. The hub then only adds connected groups to the web-app lists and returns a clear "turn on gend.me AI access" message.

## 0. Before you start

1. **Privacy Policy (blocker, CLAUDE.md).** Add a line to section 6/11, in English #80144 and French #154156. It must say: when a member turns on gend.me AI access on their own WordPress site, gend.me sends edit instructions to that site, and keeps a sealed access key and a log of calls (who, what, when) for as long as the site stays connected. Follow the method in `privacy/apply-claude-connector-privacy*.php`: edit on the pod at ASCII markers, with kses off.
2. **Owner decisions** (SECURITY-REVIEW.md §10):
   - Connected-site editing is allowed by the site's own switch, not by the plan's `app` area.
   - Super admins get no access by role.
3. **Optional, recommended: the seal key.** Record this as an infrastructure change. Run it from the owner's terminal, so the value never enters a prompt:

   ```bash
   export MSYS_NO_PATHCONV=1
   K=$(openssl rand -base64 32)
   kubectl --context gke_gend-me_us-central1_gend-prod -n wp-hub create secret generic gdc-ai-edit --from-literal=GDC_AI_EDIT_SEAL_KEY="$K"
   unset K
   ```

   Then add it to the `wordpress` Deployment as `envFrom`/`secretKeyRef`. Note that the Crossplane re-render drops hand-added environment variables (memory: hub-image notes). The Composition needs the same entry, otherwise the key silently falls back to `derived`. Without the key, everything works with `kv=derived`.

   Changing the key later voids stored grants. Sites must then turn access off and on again.
4. **Drift check.** `live/` holds the snapshots taken on 2026-12-26 from pod `wordpress-df575b48f-7mmtw`. `deploy.sh` aborts if any live file differs. If one does, merge onto the live file; never overwrite it.

| File | md5 |
|---|---|
| gdc-connect.php | 04be076da4b1643c1a42eb5871d2a684 |
| unified-chat-site-tools.php | db5c1ad467365d5bbca621468f8e5e52 |
| unified-chat-app-tools.php | b4aca6f063fd04514071914c1da39009 |
| rest-unified-chat.php | 1833304345a4e0fdcb46764ec3b59c44 |
| gend-mcp-connector.php | d528740faaecda29a8da9daaf431acf0 |

## A. Hub deploy

The manifest is `C:\tmp\livepull\planc-1226\manifest-planc.txt`. It lists the new file `gdc-ai-edit.php` first, because `gdc-connect.php` requires it. The reviewable diffs are in `diffs-*.diff`.

```bash
cd /c/tmp/livepull/sec-2026-10-18/fixes
ROUND=planc-1226 bash deploy.sh /c/tmp/livepull/planc-1226/manifest-planc.txt
```

`deploy.sh` does the following:

1. Checks every file for drift and lints every upload on the pod.
2. Keeps rollback copies in `wp-content/gdc-private/rollback-sec-20261018/planc-1226/`.
3. Swaps each file with `mv -f`.
4. Records the deploy.

If you deploy any other way, record it afterwards:

```bash
bash /c/tmp/gend-deploy/record-deploy.sh "Plan C: gend.me AI editing of connected WordPress sites (hub side: grant route, resolver, signed calls, Leo/MCP routing, confirm claim)" \
  plugins/vendor-app-manager/inc/integrations/gdc-ai-edit.php plugins/vendor-app-manager/inc/integrations/gdc-connect.php \
  plugins/leo/includes/unified-chat-site-tools.php plugins/leo/includes/unified-chat-app-tools.php plugins/leo/includes/rest-unified-chat.php \
  mu-plugins/gend-mcp-connector.php
```

**Verify:**

- [ ] `https://gend.me/`, `/mcp` (HTML help page), a group page and the chat return 200. There are no PHP fatals in the logs (Cloud Logging) for 10 minutes.
- [ ] `wp eval 'var_dump(function_exists("gdc_ai_edit_remote"), (bool) gdc_connected_install_for_group(224));'` prints `true` and `true`. Group 224 is the trycloudflare test install; it is false if the tunnel URL is not https.
- [ ] `POST /wp-json/gdc-app-manager/v1/install/<random uuid>/ai-edit` returns 401.
- [ ] An existing hub web app is unchanged. Run Leo or the connector `get_content` on Sojnocki (group 323): it still uses application-password credentials.
- [ ] On the hub, the plugin test file is not needed. On the hub, gend-society runs in hub mode, so `inc/ai-edit-access.php` never loads there.

**Rollback:** move the copies back from `gdc-private/rollback-sec-20261018/planc-1226/`, delete `gdc-ai-edit.php` after `gdc-connect.php` has been restored, reset OPcache, and record the rollback. Stored meta (`gdc_ai_edit_*` on memberships) is harmless and can stay or be deleted.

## B. Plugin release (gend-society 1.9.46)

1. Review, then merge the draft PR on Society-Core. CI runs compliance (WPCS, PHPCompat, Plugin Check), the manifest check and `build-dist`. The wporg build excludes `inc/ai-edit-access.php`; this is asserted.
2. Bump the version (`bin/stamp-version.sh 1.9.46`), add the changelog entry "New: let gend.me AI edit your connected site (Settings › gend.me AI access, off by default)", then cut the release with the usual signed feed (`release.yml`, Ed25519 `gs-2026a`).
3. Bump the gend-web-builder gitlink and base image as usual. Containers and the hub do not load this module (standalone tier only), so nothing changes there.
4. Self-update reaches connected sites. Nothing turns on by itself: the default is **Off**.

**Verify end to end:** use a connected test site with the trycloudflare bed, or a real customer with consent.

1. Settings › gend.me AI access › Read and edit › Save. The key id shows, and the hub audit has a `connected_ai_edit_grant` row.
2. In Claude, run `my_web_apps` (expect `kind: connected WordPress site`, `ai_access: edit`), then `list_content`, `get_content`, then `update_content` on a draft (expect it to save).
3. Run `update_content` on a published page. You get a `confirm_url`. Click Confirm, and it saves. The site log shows the write with the Confirm id.
4. Turn access off. The next call says access is off, and the hub level becomes off.
5. Disconnect. The gend.me AI user is gone and its content is reassigned.

**Plugin rollback:** release the previous version through the feed (sites self-update), or the site administrator turns access Off. That one switch ends all access immediately, without gend.me.

## Local evidence (2026-12-26)

- `php tests/ai-edit/run.php` (in the repo): 69 checks pass.
- `php tests/interop.php` (this folder) runs the real hub file and the real plugin file together: 21 checks pass.
- A real WordPress 7.1.4 run on a copy of the SQLite bed (`bed/`, server stopped) covered these scripts in `bedtest/`:
  - reads, including template parts;
  - a draft edit saves;
  - a live edit without Confirm returns 428, and with Confirm returns 200;
  - an existing `<script>` is kept;
  - an added script returns 422;
  - a create is authored by the owner;
  - a header part without Confirm returns 428, and with Confirm returns 200;
  - users routes return 403;
  - a bad MAC returns 401, and a replay returns 401;
  - the read-only level refuses writes;
  - Off returns 403;
  - the AI user cannot sign in, has no app passwords, and has no rights outside a call.
- That run found and fixed a bug: `kses_init` runs on `set_current_user`, so the capability flag must be on before the user switch.
