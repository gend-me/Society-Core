=== GenD App: Theme Builder & Content Campaigns ===
Contributors: gendme
Tags: theme builder, analytics, blogging, media, performance
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: {{VERSION}}
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A free Theme Builder and Content Campaigns (analytics, media, pages, blogging, speed) under one App menu in the standard WordPress admin.

== Description ==

GenD App adds one menu, **App**, to the standard WordPress admin. Everything in this plugin is free. There is no licence key, no locked screen and no feature that waits for a payment. The rest of wp-admin is left exactly as WordPress ships it.

= App › Theme Builder =

A design studio for block themes: set your logo, colours and fonts once, then edit the header, footer, templates and pages with the WordPress Site Editor. The Theme Builder keeps a brand checklist and a list of what you edited last, so you always know what is left to do.

= App › Content Campaigns =

Five tabs for running a content site:

* **Analytics**: connect your own Google Analytics, Tag Manager, Search Console and Business Profile and read the numbers inside WordPress; add your site tags in one place; SEO checks, a cleaner sitemap and an llms.txt file.
* **Media**: a media library view with image and video optimisation.
* **Pages**: plan, write and review the pages of your site.
* **Blogging**: plan and schedule posts.
* **Speed**: page caching, image and script loading settings, and **Astro pages**: choose the pages you want served as fast static copies, or export them as an Astro project you can host anywhere. WordPress stays the place you edit.

= App › Connect (optional) =

Connect the site to a business group on [gend.me](https://gend.me). Connecting is free and optional: nothing is sent to gend.me until you click "Agree and connect", and the Connect page lists exactly what is sent first.

= Store and Social menus =

The plugin adds these only when the matching plugin is already active on your site:

* **Store › Business** (WooCommerce): orders waiting, your business details as WooCommerce holds them, and links to every store screen.
* **Social › Member Management** (BuddyPress): members, sign-ups waiting, groups, and links to every community screen.
* **Social › Point Bank** (myCRED): your point types, top balances, and links to every points screen.

These pages read from those plugins through their own functions. They are free and do not contact gend.me.

= Moving to the full GenD Society plugin =

gend.me sells memberships that add dashboards (for example Store Management, Sales Team, Member Management and Talk Flows). Those dashboards are not part of this plugin. They come with a second plugin, **GenD Society**, which gend.me distributes itself.

If your site is connected and you choose a membership for your business group on gend.me, this plugin can move the site to GenD Society for you:

1. It downloads the GenD Society plugin from `https://updates.gend.me`.
2. It checks the download's SHA-256 checksum and its Ed25519 signature against two public keys that ship inside this plugin. A download that fails either check is deleted and nothing is installed.
3. It installs GenD Society with WordPress's own plugin installer, activates it, and GenD Society removes this plugin.

Your connection, theme work, content and settings stay: both plugins use the same settings.

This is your choice. On **App › Connect** the box "Switch automatically" is ticked by default; untick it and nothing is downloaded until you click "Install the full plugin" yourself. A site that is not connected, or is connected on the free plan, is never switched.

== External services ==

This plugin works without any of these. Each one is contacted only after the action named.

= gend.me (optional connection) =

Used only after an administrator clicks "Agree and connect to gend.me" on App › Connect.

* When you connect, the plugin sends: your site address, your wp-admin address, a random install ID created by the plugin, the site's public key, the site admin email address and the plugin version. gend.me links them to the gend.me account and business group you choose.
* While connected, the plugin asks gend.me for the site's membership (which plan, which dashboards it includes) and for the health of the connection. These requests carry the install ID and an access token; no content, visitor data or user list is sent.
* "Disconnect" on App › Connect ends this and removes the token from your site.

Service provided by GenD Digital: [Terms of Service](https://gend.me/terms-of-service/), [Privacy Policy](https://gend.me/privacy-policy/).

= updates.gend.me (only when moving to the full plugin) =

Contacted only when a connected site has a gend.me membership that includes dashboards and either "Switch automatically" is on or an administrator clicks "Install the full plugin". The plugin downloads a small manifest and the GenD Society plugin zip. Nothing about your site is sent beyond what any download request carries (your server's IP address and WordPress's standard user agent). Same terms and privacy policy as above.

= Google (only if you connect your own Google account in Content Campaigns) =

Content Campaigns › Analytics can read Google Analytics, Google Tag Manager and Google Search Console. This needs your own Google OAuth client ID and secret, which you enter yourself, and your approval on Google's consent screen. Until then no request is made to Google. After you connect, the plugin sends requests to Google's APIs with your access token to read the reports you open. If you add a Google tag (gtag.js) or a Tag Manager container ID, that script is loaded from Google on your public pages, as with any Google tag.

Service provided by Google: [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy).

= IndexNow (off by default) =

Content Campaigns › Analytics › SEO has an IndexNow switch. It is off until you turn it on. When it is on, the plugin sends the addresses of pages you publish, update or unpublish, together with your site's IndexNow key, to `api.indexnow.org`, which passes them to the search engines that take part (for example Bing). [IndexNow terms](https://www.indexnow.org/terms), [Microsoft Privacy Statement](https://privacy.microsoft.com/privacystatement).

= AI assistants (only if you add your own API key) =

Content Campaigns › Analytics › SEO › AI visibility can ask AI assistants the questions you save and record whether your site is mentioned. Nothing is sent unless you enter your own API key for a provider and start a run (or leave the weekly run on after adding a key). The plugin then sends your saved questions to that provider with your key, and stores the answers on your site:

* OpenAI (`api.openai.com`): [Terms](https://openai.com/policies/terms-of-use/), [Privacy](https://openai.com/policies/privacy-policy/)
* Anthropic (`api.anthropic.com`): [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy](https://www.anthropic.com/legal/privacy)
* Google Gemini (`generativelanguage.googleapis.com`): [Terms](https://ai.google.dev/gemini-api/terms), [Privacy](https://policies.google.com/privacy)
* Perplexity (`api.perplexity.ai`): [Terms](https://www.perplexity.ai/hub/legal/perplexity-api-terms-of-service), [Privacy](https://www.perplexity.ai/hub/legal/privacy-policy)

== Installation ==

1. Install and activate the plugin.
2. Open **App** in the admin menu. Theme Builder and Content Campaigns work straight away.
3. Optional: open **App › Connect** to link the site to a gend.me business group.

== Frequently Asked Questions ==

= Is anything locked until I pay? =

No. Everything in this plugin is free and works without an account. gend.me memberships add separate dashboards through a separate plugin.

= Does the plugin change my WordPress admin? =

It adds the App menu (and Store or Social when WooCommerce, BuddyPress or myCRED is active). Nothing else in wp-admin is restyled, moved or hidden.

= What happens to my work if I move to the full GenD Society plugin? =

It stays. The full plugin uses the same settings and the same content, and it removes this plugin for you.

= Can I stop the automatic switch? =

Yes. Untick "Switch automatically" on App › Connect and save. You can also disconnect the site at any time.

= What does "Astro pages" do? =

It makes static copies of the pages you choose and serves them to visitors who are not logged in, or exports those pages as an Astro project for a static host. You pick the pages; nothing is turned on by default.

= Does uninstalling remove my data? =

Deleting the plugin from the Plugins screen removes its settings. Moving to the full GenD Society plugin does not.

== Changelog ==

= {{VERSION}} =
* First release as GenD App: one App menu with the Theme Builder, Content Campaigns and Connect in the standard WordPress admin; Store and Social menus when WooCommerce, BuddyPress or myCRED is active; Astro pages in Content Campaigns › Speed.
