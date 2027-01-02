<?php
/**
 * Module manifest: the single, ordered list of what gend-society loads.
 *
 * Read by inc/bootstrap/loader.php. ORDER MATTERS: modules are required in
 * exactly this order (it is the old gend-society.php require chain, 1:1).
 *
 * 'modules' entry keys:
 *   file   path relative to the plugin root
 *   tier   core      every runtime (hub, container, standalone)
 *          customer  every customer-facing site; also loads on the hub
 *          container gend.me-managed sites (containers + local) and the hub
 *          hub       the gend.me hub only
 *          updater   the GitHub self-updater
 *   needs  'bp' BuddyPress, 'wu' WP Ultimo, 'paired' linked to gend.me,
 *          'skin' GenD admin skin on (hub: always; container: unless the
 *          site chose native; standalone: only after opting in),
 *          'admin' wp-admin request, 'standalone' standalone runtime only.
 *          On hub and container bp/wu/paired are always met (see
 *          gend_society_module_needs_met()).
 *   after  optional callable run right after the require (hook wiring that
 *          used to follow the require in gend-society.php, verbatim)
 *   note   optional one-line reason / history
 * A 'group' entry registers one action on 'hook' at its position; when it
 * fires and 'requires_class' exists, its 'modules' are required in order.
 *
 * 'partials': inc/ files the loader never requires (another module includes
 * them, or they are deliberately unloaded). Listed so that every
 * inc/**\/*.php appears exactly once in this file.
 *
 * Every require is file_exists-guarded by the loader (hub PVC
 * .no-plugin-sync partial-deploy defence: a missing file must degrade, not
 * fatal and get the plugin auto-deactivated). Deploy new files BEFORE the
 * manifest that lists them.
 *
 * Phase 105's distribution build excludes files by THIS tier metadata, not
 * by directory: hub-tier files stay at their historic paths.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'modules'  => array(
		array(
			'file'  => 'inc/theme-bundle.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Bundled GenD Society block theme (registered before setup_theme).',
		),
		array(
			'file'  => 'inc/remote-assets.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Consent-gated gend.me image table (Phase 105).',
		),
		array(
			'file'  => 'inc/hub-url.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Pure hub-URL / OAuth-config helpers used by customer files (split out of oauth-login.php in 106).',
		),
		array(
			'file'  => 'inc/consent.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Consent record + gate for every gend.me call (Phase 106).',
		),
		array(
			'file'  => 'inc/admin-style.php',
			'tier'  => 'core',
			'needs' => array( 'skin' ),
		),
		array(
			'file'  => 'inc/admin-menu.php',
			'tier'  => 'core',
			'needs' => array( 'skin' ),
		),
		array(
			'file'  => 'inc/design-studio.php',
			'tier'  => 'core',
			'needs' => array( 'studio' ),
			'note'  => 'Design Studio: replaces the Site Editor landing screen; live style preview endpoint + style-guide page.',
		),
		array(
			'file'  => 'inc/brand-kit.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Brand kit: Voice and Tone, App Styling and Cast Members for the Design Studio and the Brand Guidelines page; adds the brand brief to AI chats on this site (aipa_system_context) and serves it at /brand-kit/brief.',
		),
		array(
			'file'  => 'inc/brand-tokens.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Brand font roles: --gs-font-heading/body/button/mono from Global Styles (Design Studio Font Types), on the front end, in block editors and in the studio preview, so hand-written page CSS follows the site fonts.',
		),
		array(
			'file'  => 'inc/setup-brand.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'The approved style guide on the store pages, store emails and social emails of a site set up through the chat.',
		),
		array(
			'file'  => 'inc/account-dashboard.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'My Account on a member web app as a dashboard in its style guide: greeting, stat tiles, quick actions, recent orders, user block, page titles and empty states (2026-11-16). Inert on the main site (gend_society_sb_scoped()).',
		),
		array(
			'file'  => 'inc/store-templates.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'The shop, category, product, cart, checkout and order-received pages of a member web app in its style guide, in the account dashboard\'s card language: stand-in product pictures, badges, trust row, empty states, thank-you mark and next steps (2026-11-16). Inert on the main site (gend_society_sb_scoped()).',
		),
		array(
			'file'  => 'inc/app-skin.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'The hub apps embedded on a member web app (Projects board, Sales Team affiliate portal) in the site style guide instead of the gend.me neon look (2026-11-26). Inert on the main site (gend_society_sb_scoped()).',
		),
		array(
			'file'  => 'inc/proposal-slides.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Slide decks the setup chat sends with sales_proposal_template_save: cleaned, stored with ST_Slide_Store, never over slides made by hand (2026-11-15).',
		),
		array(
			'file'  => 'inc/live-widgets.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Live dashboard widgets ([gs_live]): the site\'s own store, projects, proposals and community numbers, animated, in the style guide colours.',
		),
		array(
			'file'  => 'inc/live-widgets-pro.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Live widgets with periods, comparisons, trends, sortable tables and eight more types; gs/v1/live; dashboard checks (gend_society_live_verify).',
		),
		array(
			'file'  => 'inc/community-home.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'The community home of a web app (Activity) as a designed page: hero with live numbers and a community panel in place of the starter widgets.',
		),
		array(
			'file'  => 'inc/hub-boundary.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Keeps gend.me operations on gend.me: hub sub-sites get no network capability, hub-only routes or money jobs.',
		),
		array(
			'file'  => 'inc/app-wording.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'App wording: live app sections (group content endpoint panels) keep a shown-text => new-text list (block attribute gsTexts, Wording panel) applied to their text nodes and placeholders when they render.',
		),
		array(
			'file'  => 'inc/html-visual-edit.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Custom HTML blocks in every block editor: shown as the page looks in a live frame (their scripts run), text edited by clicking it, images replaced from the media library; Edit HTML shows the code.',
		),
		array(
			'file'  => 'inc/taxonomy-templates.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Category templates: the block template each blog category, product category and product attribute uses (Design Studio Blog Archives / Product Categories & Attributes); the choice goes first in the template hierarchy.',
		),
		array(
			'file'  => 'inc/product-templates.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Product templates: the block template product pages use by product type, category or attribute (Design Studio Product Templates); goes in the single product template hierarchy.',
		),
		array(
			'file'  => 'inc/shortcode-customizer.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Shortcode customiser: per-site colours, hidden sections, wording and CSS for plugin components that are shortcodes (Sales Team), applied on do_shortcode_tag; edited in the Design Studio.',
		),
		array(
			'file'  => 'inc/sales-blocks.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Sales blocks: each Sales Team component as a block (live preview; its own colours, sections, wording and CSS on top of the site-wide Customise settings). Needs inc/shortcode-customizer.php.',
		),
		array(
			'file'  => 'inc/live-blocks.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Live blocks: every Design Studio live-data feature (wallets, points, ranks, projects, jobs, store account, sales portals) as a gend-society/live-* block with Content, Layout, Sections, Colours, Style, Visibility, Empty state and Advanced settings; gives the Sales blocks the same. Needs inc/shortcode-customizer.php.',
		),
		array(
			'file'  => 'inc/live-blocks-wallet.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Wallets & Rewards live blocks: the wallet features\' real colour variables and sections (customiser schema at priority 20, colour-role rules for plain points markup), ranks/badges at /ranks/ /badges/ /rank-levels/ with 301s from the old points-plugin addresses, wp-admin menu "Points Engine".',
		),
		array(
			'file'  => 'inc/live-blocks-projects.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Projects live blocks: the real colour variables of the project, job and retainer features (vendor gold theme, PM groups brand vars, retainer --grt-*, careers) or colour-role rules, and their real tabs, panels and page sections (customiser schema at priority 20).',
		),
		array(
			'file'  => 'inc/live-blocks-sales.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Sales live blocks: colour roles of every feature drawn by the Sales Team stylesheet also set its buttons, numbers, cards and borders directly (customiser schema at priority 30), plus parts for the smaller Sales features.',
		),
		array(
			'file'  => 'inc/live-blocks-account.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'My Account live blocks: Store Plans and Spend Summary recoloured through their --gsh-* palette, purchase options through the Sales Team colours, and their parts (customiser schema at priority 20).',
		),
		array(
			'file'  => 'inc/live-blocks-site.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Site live blocks: header and footer parts (Cart Button with the real count, Account Button, Wallet Chip, Notifications Bell) as live blocks under App in the studio, and Heading, Colours, Visibility, Empty state and CSS for the social and group blocks (output unchanged when unset).',
		),
		array(
			'file'  => 'inc/live-fields.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Live fields: each group, app, project-manager and proposal value (name, photo, status, members, links...) and the interactive header pieces as live blocks with settings and example data in editors; block layouts for the GenD Builder Make it editable (header cards, profile header).',
		),
		array(
			'file'  => 'inc/dashboard-pages.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Dashboard pages: Wallet, Projects and Store My Account studio panels in the Group/Profile Pages style - page layouts (Edit in the GenD Builder) and the dashboards tabs (order, names, shown or hidden, site-wide; My Account through the WooCommerce menu filter). Option gend_society_dash_tabs.',
		),
		array(
			'file'  => 'inc/live-dashboards.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Dashboard and careers blocks: Careers Hero, Open Roles, Talk Flows forms; Team Dashboard, Group App Section, Vendor and Project Manager sections; card/radius/hover look and entrance animations; Layout dropdown choices (gend_society_lb_att_options).',
		),
		array(
			'file'  => 'inc/live-data-blocks.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Live data blocks for custom dashboards: every [gs_live] type as a block plus Live Data, warehouse blocks from WooCommerce stock (levels, low stock, value, movement) and HR blocks (team members, hiring pipeline from Talk Flows applications).',
		),
		array(
			'file'  => 'inc/live-dashboard-parts.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Vendor and project manager dashboards as separate blocks: heading, tab bar (keeps tab settings, switches sections, carries the popups), one block per section, KPI cards; split automatically when the builder opens.',
		),
		array(
			'file'  => 'inc/dashboard-tab-pages.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Every dashboard tab (wallet, points wallet, vendor, project manager, affiliate) gets its own builder page shown inside the tab; Dashboard Tab block.',
		),
		array(
			'file'  => 'inc/member-page-block.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Member Page block: the page a member built for their profile Overview, on any page (shown / signed-in / chosen member).',
		),
		array(
			'file'  => 'inc/profile-tab-parts.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Profile tab pages in parts: a sample of the editor own profile tab, cut into wording (text) and Profile Tab Part blocks matched by structure; a tab page holding only the starting block is split when opened.',
		),
		array(
			'file'  => 'inc/apply-layout.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Careers apply page (/apply/<posting>/, email-manager) designed in the GenD Builder: layout replaces the shell main area (filter em_posting_landing_html); blocks Apply Posting / Apply Agreement.',
		),
		array(
			'file'  => 'inc/profile-404.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Profile not found page built in the GenD Builder (gs_dash_page _gs_profile_404), shown instead of the social network one while published.',
		),
		array(
			'file'  => 'inc/account-layout.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'My Account layout designed once (menu + frame + tab content slot) replacing [woocommerce_my_account] for signed-in members; Account Menu block (horizontal/vertical, pills/tabs/underline/plain, individual buttons) and Account Tab Content block (reload or ajax).',
		),
		array(
			'file'  => 'inc/theme-sections-chat.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Chat tools for the dashboards, tab pages, popups, banners and app sections (app_sections_map, app_section_page_read/save, app_dashboard_tab_page, app_dashboard_tabs_save, app_popup_save, app_banner_save, app_theme_sections_style) + brand styling of every section with a contrast review, re-run when the palette is saved.',
		),
		array(
			'file'  => 'inc/pm-popups.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Project workspace sidebar + task popup designed in the GenD Builder: parts as blocks keeping the projects plugin ids (filter psoo_pm_drawer_task_modal_html), workspace tabs rename/reorder/hide, Project Pages section.',
		),
		array(
			'file'  => 'inc/proposal-viewer.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Proposal page (sales-team st_proposal) designed in the GenD Builder: template proposal-page used once saved; Proposal Viewer block (the walkthrough with colour roles, hideable parts, renamable wording, Buttons & motion); newest proposal fills the canvas.',
		),
		array(
			'file'  => 'inc/sequence-builder.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Sequence builder (leo Members Hub Sequences) styled site-wide from Project Pages: colour roles, hidden parts, wording (filter aipa_seq_render_html) scoped to .aipa-seq so every sequence popup follows; sequence popups in the popup quick style; Sequences block for any page.',
		),
		array(
			'file'  => 'inc/contracts-blocks.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Execution contracts workflow as blocks: Contracts block per stage (open, applications, active, approvals = approve & release payment, completed & paid) for the viewer, colour roles/parts/wording; vendor and PM contract tabs start from these blocks.',
		),
		array(
			'file'  => 'inc/store-views.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Store views in the GenD Builder: cart, checkout, order received and mini-cart pages are edited with demo data (cart with products, full, empty, order placed) held only in the canvas request; script-drawn cart/checkout blocks preview their server render.',
		),
		array(
			'file'  => 'inc/group-banners.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Group header banners (Design Studio > Social > Group Banners): built-in banners on/off with editable copies, own banners with who/when/dates/priority/dismissible (gdc_gs_top_banner_pre), and the builder example group picker.',
		),
		array(
			'file'  => 'inc/make-editable.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Make it editable for any code-drawn block in the GenD Builder: rendered for the example group/member, per-group/member values as {{tokens}}, fresh nonces, sign-in links following the page; assets kept in one hidden part.',
		),
		array(
			'file'  => 'inc/runtime/registry.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Runtime module registry (Canvas Block Library 2026-12-07): per-feature styles + scripts loaded only on pages whose blocks use them; the interactive blocks register as the first module.',
		),
		array(
			'file'  => 'inc/runtime/library-tpl.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Canvas Library look (2026-12-07): stylesheets of library templates (brand-token tints, glows, icons, drawn placeholder art): base where a gsl- class is used, each family file only where its own gsl-<family>- prefix is.',
		),
		array(
			'file'  => 'inc/runtime/library-forms.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Canvas Library form slot (2026-12-07, round 6a): [gend_form_slot] shows the chosen Talk Flows form, its own sign-in form or its registration link inside form and sign-in templates (no <form> in templates); GET gend-builder/v1/forms (edit_posts) lists the forms for the builder.',
		),
		array(
			'file'  => 'inc/runtime/library-ui.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Canvas Library behaviour (2026-12-07, round 6b): popups (modal), corner toasts and dismissible alerts (toast), headers with a phone menu and sticky bar (hdr); each loads only on pages that use it.',
		),
		array(
			'file'  => 'inc/builder-interactive.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Runtime of the GenD Builder interactive blocks: Accordion, Tabs, Carousel and Animated text (styles + script, loaded where used).',
		),
		array(
			'file'  => 'inc/popups.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Popups (Design Studio > App > Popups): builder-designed popups with size, look, backdrop, animation, triggers (link, delay, scroll, exit), pages, audience, devices, frequency; links to #popup-<slug>.',
		),
		array(
			'file'  => 'inc/header-parts.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Profile header as blocks (cover photo, identity card, groups & gas, balance cards, menu bar; split on open in the builder) and the Group Menu block for group headers.',
		),
		array(
			'file'  => 'inc/dashboard-builder.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Custom team dashboards in the GenD Builder (converted on first Edit, old sections kept for Undo; [gs_dashboard_page]) and the Projects workspace and task popup styling.',
		),
		array(
			'file'  => 'inc/group-app-pages.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Pages for group app tabs (Payments, Marketing, Activity...): a tab page per audience shows in place of the app; the Group App Tab block puts the app back where it is placed; editors preview it in a frame (gs_tab_only).',
		),
		array(
			'file'  => 'inc/studio-chat-tools.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Design Studio chat tools: app_studio_map, app_studio_item_read/save (any template or part, revisions kept, confirm before replacing a designed one), app_live_block_update, app_component_style_save, app_palette_save, app_fonts_save. The studio sends the open item to the chat (window.gsChatPageContext).',
		),
		array(
			'file'  => 'inc/page-heading.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Page basics: a visually hidden H1 with the page title when a page renders without one; the bare permalink base (e.g. /society/) goes to the blog page.',
		),
		array(
			'file'  => 'inc/site-sidebars.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Site sidebars: optional left/right sidebar per area (pages, blog, shop, social), block template parts; the rendering block template gets a main column between its header and footer parts.',
		),
		array(
			'file'  => 'inc/design-studio-templates.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Studio block templates (product types, plugin dashboard pages); join the hierarchy only once customised.',
		),
		array(
			'file'  => 'inc/frontend-bar.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Container tier + bp: never loads on standalone and never ships in the wordpress.org zip (RUN-06 structural guarantee).',
		),
		array(
			'file'  => 'inc/network-referrals.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'gend.me network-wide referral program.',
		),
		array(
			'file'  => 'inc/live-view.php',
			'tier'  => 'core',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/seo-meta.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'SEO title/description box + meta, Open Graph and Twitter tags.',
		),
		array(
			'file'  => 'inc/self-update.php',
			'tier'  => 'updater',
			'needs' => array( 'standalone' ),
			'note'  => 'Signed self-updates from updates.gend.me (full build, standalone only). Hub/container are image-managed.',
		),
		array(
			'file'  => 'inc/feature-installer.php',
			'tier'  => 'updater',
			'needs' => array( 'standalone' ),
			'note'  => 'Installs and activates the dashboards a plan includes from signed packages on gend.me (full build, standalone only; never deletes).',
		),
		array(
			'file'  => 'inc/feature-updater.php',
			'tier'  => 'updater',
			'needs' => array( 'standalone' ),
			'note'  => 'Updates the dashboards the installer put here from newer signed packages on gend.me, through the WordPress update system (full build, standalone only; same verification as the installer, never a downgrade).',
		),
		array(
			'file'  => 'inc/static-pages.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Fast pages: this site builds static copies of its own public pages in PHP (loopback guest renders, WP-Cron batches) and serves them to guests from uploads/gend-static. Runs entirely on the member server; nothing on gend.me (standalone; free and full builds; shown on the Content Campaigns Speed tab).',
		),
		array(
			'file'  => 'inc/static-export.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Export as an Astro project: the fast-pages selection rendered once and written as an Astro 7 project (pages, layout, combined CSS, copied media) zipped under uploads/gend-static/export for an admin-post download. Same lock and render as fast pages (standalone; free and full builds).',
		),
		array(
			'file'  => 'inc/static-speed-tab.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Puts the fast-pages and Astro export panels on the Content Campaigns Speed tab (sub-tab "Astro pages") and sends their forms back there.',
		),
		array(
			'file'  => 'inc/app-takeover.php',
			'tier'  => 'updater',
			'needs' => array( 'standalone' ),
			'note'  => 'Full build, first load after the free GenD App plugin switched itself for this one: finishes the hand-over (removes the free plugin folder if it is still there, keeps the connection) and shows one welcome notice.',
		),
		array(
			'file'  => 'inc/dashboard-overview.php',
			'tier'  => 'customer',
			'needs' => array( 'wu' ),
			'note'  => 'Dashboard overrides (Standalone).',
		),
		array(
			'file'  => 'inc/dashboard-app-management.php',
			'tier'  => 'customer',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/dashboard-remote-membership.php',
			'tier'  => 'customer',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/feature-state-reporter.php',
			'tier'  => 'customer',
			'needs' => array( 'paired' ),
			'note'  => 'Container -> hub plugin-state reporter (no-op on hub: no install pairing).',
		),
		array(
			'file'  => 'inc/mail-relay.php',
			'tier'  => 'customer',
			'needs' => array( 'paired' ),
			'note'  => 'gend.me mail service, container side: a paired install sends mail through gend.me.',
		),
		array(
			'file'  => 'inc/compute-meter.php',
			'tier'  => 'customer',
			'needs' => array( 'paired' ),
			'note'  => 'Hourly CPU seconds -> hub compute/usage (shared pool billed as T3 gas, own machine = savings). No-op on hub.',
		),
		array(
			'file'  => 'inc/dashboard-hosting.php',
			'tier'  => 'customer',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/dashboard-hosting-domains.php',
			'tier'  => 'customer',
			'needs' => array(),
			'note'  => 'Phase 72-02 Connect-a-Domain wizard; never deployed to the hub, absent-safe.',
		),
		array(
			'file'  => 'inc/dashboard-hosting-records-modal.php',
			'tier'  => 'customer',
			'needs' => array(),
			'note'  => 'Phase 73-02 DNS records-editor modal; never deployed to the hub, absent-safe.',
		),
		array(
			'file'  => 'inc/media-storage-panel.php',
			'tier'  => 'customer',
			'needs' => array(),
			'note'  => 'Loads AFTER dashboard-hosting + dashboard-remote-membership (uses their helpers).',
		),
		array(
			'file'  => 'inc/feature-cards.php',
			'tier'  => 'customer',
			'needs' => array( 'skin' ),
		),
		array(
			'file'  => 'inc/dashboard-kit.php',
			'tier'  => 'customer',
			'needs' => array( 'skin' ),
			'note'  => '2026-11-12: shared header + tab style for every gend.me dashboard; uses feature-cards.php definitions.',
		),
		array(
			'file'  => 'inc/pages/dashboard.php',
			'tier'  => 'customer',
			'needs' => array( 'skin' ),
		),
		array(
			'file'  => 'inc/group-embed.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Group menu -> inline tab pages; must load after the renderers above.',
		),
		array(
			'file'  => 'inc/web-shell.php',
			'tier'  => 'hub',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/web-shell-gcloud.php',
			'tier'  => 'hub',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/web-shell-sites.php',
			'tier'  => 'hub',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/web-shell-chat.php',
			'tier'  => 'hub',
			'needs' => array(),
		),
		array(
			'group'          => 'bp_include',
			'hook'           => 'bp_include',
			'requires_class' => 'BP_Group_Extension',
			'note'           => 'BP group tabs wait for BP_Group_Extension (gend-society loads before social-network, where BP ships).',
			'modules'        => array(
				array(
					'file'  => 'inc/group-feature-suite.php',
					'tier'  => 'container',
					'needs' => array( 'bp' ),
				),
				array(
					'file'  => 'inc/group-app-tabs.php',
					'tier'  => 'container',
					'needs' => array( 'bp' ),
				),
				array(
					'file'  => 'inc/group-davinci-ai-tab.php',
					'tier'  => 'container',
					'needs' => array( 'bp' ),
					'note'  => 'Davinci Architect AI tab; after group-app-tabs (shared helpers).',
				),
				array(
					'file'  => 'inc/collab/group-tab-collab.php',
					'tier'  => 'container',
					'needs' => array( 'bp' ),
					'note'  => 'GenD Match swipe-deck group tab; after group-app-tabs (access gate).',
				),
			),
		),
		array(
			'file'  => 'inc/member-profile-pages.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Member profile pages (per-user CPT + BuddyPress embed).',
		),
		array(
			'file'  => 'inc/member-profile-header.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Member profile header (terminal-style header + nav bar).',
		),
		array(
			'file'  => 'inc/profile-styling.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Profile Styling: block-built profile headers, tab layouts and menu (after member-profile-header: takes over its header hook).',
		),
		array(
			'file'  => 'inc/social-pages.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Social Pages: per-tab pages by audience (visitors, roles, member/group types, plan features) and per-page layout + sidebar for groups and profiles; API for the studio Group / Profile Pages builder.',
		),
		array(
			'file'  => 'inc/profile-widgets.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Profile Widget block: any profile Overview widget as a block; new Overview tab layouts start with today\'s widgets.',
		),
		array(
			'file'  => 'inc/directory-styling.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Directory Styling: block layouts for the members / groups directories and the activity feed (published layouts only).',
		),
		array(
			'file'  => 'inc/activity-blocks.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Activity wall blocks: filter bar, post form, feed and sidebar for the Activity feed layout (same markup and scripts as the wall).',
		),
		array(
			'file'  => 'inc/youzify-assets.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Youzify styling control: stops Youzify front-end CSS where block layouts replaced it, or per area (scripts keep loading).',
		),
		array(
			'file'  => 'inc/studio-previews.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Live previews of Social templates in the block editor (?gs_studio_view= parts, live CSS in the canvas).',
		),
		array(
			'file'  => 'inc/live-html.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Live HTML: Social template blocks convert to Custom HTML with {{tokens}} filled per group / member (live parts stay live).',
		),
		array(
			'file'  => 'inc/member-calendar.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Member calendar (CALENDAR primary-nav tab + glass grid).',
		),
		array(
			'file'  => 'inc/calendar-events-rest.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'CALENDAR REST events aggregation (Phase 27).',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Calendar_Events_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/class-availability-schema.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Availability + Meetings schema installer (Phase 28-01).',
			'after' => static function () {
				Gend_GS_Availability_Schema::init();
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-taxonomy.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'GenD Match rule-based taxonomy (pure static class).',
		),
		array(
			'file'  => 'inc/collab/class-collab-schema.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'GenD Match swipe-ledger schema (Phase 82-01).',
			'after' => static function () {
				Gend_GS_Collab_Schema::init();
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-deck.php',
			'tier'  => 'container',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/collab/class-collab-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Own rest_api_init binding (per-class pattern; do not fold into the calendar REST class).',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Collab_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-match.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Mutual-match engine (Phase 83); no hooks.',
		),
		array(
			'file'  => 'inc/collab/class-collab-contract.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Contract escalation engine (Phase 84); must load before rest_api_init.',
		),
		array(
			'file'  => 'inc/collab/class-collab-resolver.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Terminal-outcome recorder + cron backstop (Phase 85-02); after the contract class.',
			'after' => static function () {
				Gend_GS_Collab_Resolver::init();
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-bc-math.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Float-free bcmath LMSR money math (Phase 86-01).',
		),
		array(
			'file'  => 'inc/collab/class-collab-market.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'LMSR market engine; lock (pri 10) runs before settle (pri 20) on the outcome hook.',
			'after' => static function () {
				// MARKET-01: auto-create on the contracted flip (gated inside on_contracted).
				add_action( 'gend_gs_collab_contracted', array( 'Gend_GS_Collab_Market', 'on_contracted' ), 10, 2 );
				// MARKET-05: lock on any recorded terminal outcome (flag-independent CAS).
				add_action( 'gend_gs_collab_outcome_recorded', array( 'Gend_GS_Collab_Market', 'on_outcome_recorded' ), 10, 2 );
				// Phase 88: deterministic resolve after the pri-10 lock; hub-only, flag-independent (money-safety).
				add_action( 'gend_gs_collab_outcome_recorded', array( 'Gend_GS_Collab_Market', 'settle' ), 20, 2 );
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-market-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Self-gates on is_main_node() + GS_COLLAB_MARKET_PUBLIC: routes absent (404) when off.',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Collab_Market_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-portfolio-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Private portfolio route; self-gates like the market REST class.',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Collab_Portfolio_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/collab/member-markets.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Self-registers its dark-guarded bp_setup_nav tab.',
		),
		array(
			'file'  => 'inc/collab/member-tab-collab.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Member Match tab helpers (nav retired); uses GS_Group_Tab_Collab at runtime.',
		),
		array(
			'file'  => 'inc/collab/group-payments-match-launcher.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Business-partner match popup on group Payments pages.',
		),
		array(
			'file'  => 'inc/group-mobile-menu.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Mobile group menu (sticky folder button).',
		),
		array(
			'file'  => 'inc/collab/class-collab-sync-crypto.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'ed25519 sign/verify primitive for collab federation (Phase 89-01).',
		),
		array(
			'file'  => 'inc/collab/class-collab-sync.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Collab federation; one class self-gating hub vs container (Phase 89-02).',
			'after' => static function () {
				// HUB: receive route under the existing gend-pm-sync/v1 namespace (self-gates on is_hub()).
				add_action( 'rest_api_init', array( 'Gend_GS_Collab_Sync', 'register_receive' ) );
				// CONTAINER: push after every local swipe. No-ops on the hub. Priority 10, 4 args.
				add_action( 'gend_gs_collab_swiped', array( 'Gend_GS_Collab_Sync', 'on_local_swipe' ), 10, 4 );
				// CONTAINER: outbox drain on the existing gs_fifteen_min interval; self-gates on ! is_hub().
				if ( class_exists( 'Gend_GS_Collab_Resolver' ) && method_exists( 'Gend_GS_Collab_Resolver', 'init_container' ) ) {
					Gend_GS_Collab_Resolver::init_container();
				}
			},
		),
		array(
			'file'  => 'inc/collab/class-collab-market-mirror.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Container read-only hub market mirror (Phase 89-03).',
			'after' => static function () {
				Gend_GS_Collab_Market_Mirror::init(); // self-gates on GS_COLLAB_MARKET_PUBLIC + ! is_hub().
			},
		),
		array(
			'file'  => 'inc/class-availability-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'GET/PUT gs/v1/calendar/availability (Phase 28-02).',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Availability_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/class-booking-public-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Public booking REST (Phase 29-01).',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Booking_Public_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/class-booking-meetings-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Authed meetings REST (Phase 29-02); after 29-01.',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Booking_Meetings_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/class-jitsi-jwt.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Hand-rolled HS256 JWT minter for native gend video (static helpers).',
		),
		array(
			'file'  => 'inc/class-jitsi-rest.php',
			'tier'  => 'container',
			'needs' => array(),
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Jitsi_REST', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/jitsi-embed-assets.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Phase 30-03 jitsi-embed enqueue on the member profile (was inline in gend-society.php).',
		),
		array(
			'file'  => 'inc/class-booking-notifications.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Booking emails + reminder cron; init() at include time (hooks may precede rest_api_init).',
			'after' => static function () {
				Gend_GS_Booking_Notifications::init();
			},
		),
		array(
			'file'  => 'inc/class-booking-ics.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'ICS download + subscribable feed (Phase 29-04).',
			'after' => static function () {
				add_action( 'rest_api_init', array( 'Gend_GS_Booking_ICS', 'register_routes' ) );
			},
		),
		array(
			'file'  => 'inc/class-booking-public-page.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Public booking page /calendar-book/{token} (Phase 29-04).',
			'after' => static function () {
				Gend_GS_Booking_Public_Page::init();
			},
		),
		array(
			'file'  => 'inc/class-calendar-public-view.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Read-only shared calendar /calendar-view/{token} (Phase 31).',
			'after' => static function () {
				Gend_GS_Calendar_Public_View::init();
			},
		),
		array(
			'file'  => 'inc/profile-invite.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Connections -> Invite sub-tab (optional module).',
		),
		array(
			'file'  => 'inc/profile-invite-oauth.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
		),
		array(
			'file'  => 'inc/profile-invite-settings.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
		),
		array(
			'file'  => 'inc/profile-portfolio.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
		),
		array(
			'file'  => 'inc/profile-portfolio-mosaic.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
		),
		array(
			'file'  => 'inc/member-settings-popup.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Designed Settings popup (profile, photo, cover, account, email notifications) on the profile nav gear.',
		),
		array(
			'file'  => 'inc/profile-resume.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
		),
		array(
			'file'  => 'inc/profile-contracts.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
		),
		array(
			'file'  => 'inc/profile-video-backdrop.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Scroll-scrubbed video backdrop + glass panels on the Contracts and Projects profile tabs.',
		),
		array(
			'file'  => 'inc/profile-growth-apps.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Contracts → Growth Investments: app picker + embedded group Marketing → Advertising page.',
		),
		array(
			'file'  => 'inc/profile-board-tabs.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Projects → My Projects: Calendar + My Connections tabs (top-nav items removed).',
		),
		array(
			'file'  => 'inc/profile-joined-groups.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Projects → Memberships → Joined: group-header cards with AJAX search.',
		),
		array(
			'file'  => 'inc/scroll-scene.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Scroll Scene block: backgrounds that zoom, pan or cross-fade with the scroll (dynamic, media-library images).',
		),
		array(
			'file'  => 'inc/login-style.php',
			'tier'  => 'core',
			'needs' => array( 'skin' ),
			'note'  => 'Custom login styling.',
		),
		array(
			'file'  => 'inc/oauth-login.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => '"Sign in with gend.me" on every site except gend.me itself; container tier since 106: hub + containers only; never standalone, never in the wordpress.org zip.',
		),
		array(
			'file'  => 'inc/migration-preview.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Preview marker + noindex for a migrated container while it is in Preview (Phase 111-10). Options only on the front end; never in the wordpress.org zip.',
		),
		array(
			'file'  => 'inc/container-host-urls.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Host-keyed home/siteurl for a migrated container: answers on the verified custom domain as well as the temporary host (Phase 111-06). Durable-option read on the front end, cron + admin sync only; never in the wordpress.org zip.',
		),
		array(
			'file'  => 'inc/portal-connect.php',
			'tier'  => 'customer',
			'needs' => array(),
			'note'  => 'gend.me portal handshake. 109-30: no page; standalone Connect popup on the dashboard Integration Hub card (assets/gs-connect-modal.js/.css), old page URLs redirect to the dashboard.',
		),
		array(
			'file'  => 'inc/connect-flow.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Connect to a gend.me business group: redirect flow client, challenge endpoint, code exchange (Phase 108). Standalone only.',
		),
		array(
			'file'  => 'inc/connection-health.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone', 'paired' ),
			'note'  => 'Connection health without cron: throttled admin-load ping to /install/{id}/health, Reconnect notice on 401 (Phase 108). Standalone, connected only.',
		),
		array(
			'file'  => 'inc/plan-access.php',
			'tier'  => 'customer',
			'needs' => array( 'plan_ui' ),
			'note'  => 'Phase 109: plan/feature data layer, ETag fetches, gend.me Change Plan URL. Standalone, connected only.',
		),
		array(
			'file'  => 'inc/signed-request.php',
			'tier'  => 'core',
			'needs' => array(),
			'note'  => 'Security 2027-01-02: the one verifier of hub-signed inbound requests (signature, audience, single-use id, install id).',
		),
		array(
			'file'  => 'inc/support-access.php',
			'tier'  => 'customer',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/ai-edit-access.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone', 'paired' ),
			'note'  => 'Plan C (2026-12-26): gend.me AI editing of a connected site, off until the administrator turns it on (Settings > gend.me AI access). Signed route gs/v1/ai-edit (Ed25519 + per-site grant HMAC), allow-listed content operations only, live changes need the member\'s Confirm. Full build only.',
		),
		array(
			'file'  => 'inc/agent-switch.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => '"Switch to this Agent" identity swap; container tier: no hub gate inside, caller (projects) runs on containers too.',
		),
		array(
			'file'  => 'inc/agent-provision.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Container-side agent provisioning rail.',
		),
		array(
			'file'  => 'inc/member-access.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Execution Contracts: gend.me grants / revokes the web app role of a specialist (signed; never deletes accounts or touches the owner).',
		),
		array(
			'file'  => 'inc/dashboard-access.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Dashboard access (2026-11-14): None / Use / Manage per wp-admin dashboard by member type, person or service-task grant; gs_dash_* capabilities; signed get/save for gend.me Organization > Access.',
		),
		array(
			'file'  => 'inc/user-site-credentials.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Feature-scoped desktop chat editing: links a site account to its gend.me user at "Sign in with gend.me" and mints a site-pinned Application Password for that person (signed by gend.me). Must load after agent-provision.php (uses its signature verifier).',
		),
		array(
			'file'  => 'inc/chat-tools.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Chat tools for every feature: one list, signed by gend.me, checked against plan, person and capability.',
		),
		array(
			'file'  => 'inc/chat-tools-actions.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Chat tools that change things, and reads behind admin-ajax handlers.',
		),
		array(
			'file'  => 'inc/agent-chat.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Container-side AI-agent chat reply hook (Phase 35).',
		),
		array(
			'file'  => 'inc/messages-tabs.php',
			'tier'  => 'container',
			'needs' => array( 'bp' ),
			'note'  => 'Members/Agents/Projects chat tabs; after agent-chat (gs_user_is_agent).',
		),
		array(
			'file'  => 'inc/feature-gates.php',
			'tier'  => 'customer',
			'needs' => array(),
		),
		array(
			'file'  => 'inc/ai-proxy.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Server-side bridge to LEO on the hub over the C&P OAuth bearer.',
		),
		array(
			'file'  => 'inc/ai-widget.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'Serves LEO\'s frontend widget from the hub on sites without LEO.',
		),
		array(
			'file'  => 'inc/wireframe-store.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => '[aipa_wireframe] artifact store + hub mirror.',
		),
		array(
			'file'  => 'inc/chatflows-router.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'gs/v1/chatflows/<slug>: local on the hub, forwarded over OAuth elsewhere.',
		),
		array(
			'file'  => 'inc/user-profile-router.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'gs/v1/user-profile: Leo_DB on the hub, blog-suffixed user_meta elsewhere.',
		),
		array(
			'file'  => 'inc/pages/feature-upgrade.php',
			'tier'  => 'customer',
			'needs' => array(),
			'note'  => 'Feature-access upgrade prompt page.',
		),
		array(
			'file'  => 'inc/standalone-menu.php',
			'tier'  => 'core',
			'needs' => array( 'standalone', 'skin' ),
			'note'  => 'Phase 109-35 (D36): gend.me/wp-admin sidebar on standalone - bundled menu pages only (upgrade page until the plan includes a feature), hub tab strips on the core screens, sidebar order.',
		),
		array(
			'file'  => 'inc/admin-experience.php',
			'tier'  => 'core',
			'needs' => array( 'standalone' ),
			'note'  => 'Standalone opt-in admin skin: toggle handler + Switch back.',
		),
		array(
			'file'  => 'inc/readiness.php',
			'tier'  => 'customer',
			'needs' => array(),
			'note'  => 'Local readiness checks; pure functions, reused by Phase 110 pre-flight; no remote call.',
		),
		array(
			'file'  => 'inc/migration-preflight.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Migration pre-flight sizing + report; consent-gated remote (Phase 110-09). Standalone only.',
		),
		array(
			'file'  => 'inc/migration-export.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Chunked migration exporter (Phase 110-13); no exec; staging outside web root when possible.',
		),
		array(
			'file'  => 'inc/migration-serve.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Signed migration file route gs/v1/migration/file (Phase 110-15); HMAC + expiry, no cookie auth.',
		),
		array(
			'file'  => 'inc/pages/welcome.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'GenD page + welcome notice.',
		),
		array(
			'file'  => 'inc/pages/plan.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'Phase 109: gs-plan.css/.js helpers for the standalone upgrade page (the Plan & features page was removed in 109-30). Standalone only.',
		),
		array(
			'file'  => 'inc/theme-download-notice.php',
			'tier'  => 'customer',
			'needs' => array( 'standalone' ),
			'note'  => 'wordpress.org build: dismissible link to the gend.me theme download; inert when the theme bundle is present.',
		),
		array(
			'file'  => 'inc/app-free.php',
			'tier'  => 'core',
			'needs' => array( 'standalone', 'wporg' ),
			'note'  => 'Free wordpress.org build only: the single App menu (Theme Builder, Content Campaigns, Connect) in the standard WordPress admin, the bundled Content Campaigns loader and the Connect page.',
		),
		array(
			'file'  => 'inc/app-free-hubs.php',
			'tier'  => 'core',
			'needs' => array( 'standalone', 'wporg' ),
			'note'  => 'Free wordpress.org build only: a Store menu (Business) when WooCommerce is active and a Social menu (Member Management with BuddyPress, Point Bank with myCRED). Free overview pages that read from those plugins and link to their screens.',
		),
		array(
			'file'  => 'inc/app-upgrade.php',
			'tier'  => 'core',
			'needs' => array( 'standalone', 'wporg' ),
			'note'  => 'Free wordpress.org build only: when the connected site is on a paid gend.me plan, installs the signed full GenD Society plugin (same pinned keys as the updater), switches to it and removes the free plugin.',
		),
		array(
			'file'  => 'inc/admin/fiat-gas-rates-tab.php',
			'tier'  => 'hub',
			'needs' => array( 'admin' ),
			'note'  => 'Phase 63-02 Hosting > Chain Gas Rates (super-admin); wp-admin only; never deployed to the hub, absent-safe.',
		),
		array(
			'file'  => 'inc/compat-aliases.php',
			'tier'  => 'container',
			'needs' => array(),
			'note'  => 'full build only: old names for sibling plugins (generated by bin/gen-compat.php --part=late; keep LAST).',
		),
	),
	'partials' => array(
		array(
			'file'      => 'inc/static-serve.php',
			'tier'      => 'customer',
			'needs'     => array( 'standalone' ),
			'loaded_by' => array( 'inc/static-pages.php' ),
			'note'      => 'Fast pages early serve; also required by the mu-plugin drop-in gend-society-static.php that inc/static-pages.php writes.',
		),
		array(
			'file'      => 'inc/static-transform.php',
			'tier'      => 'customer',
			'needs'     => array( 'standalone' ),
			'loaded_by' => array( 'inc/static-pages.php' ),
			'note'      => 'Fast pages transform: same-origin CSS combined + minified into hashed files, optional safe script defer (pure functions).',
		),
		array(
			'file'      => 'inc/static-export-transform.php',
			'tier'      => 'customer',
			'needs'     => array( 'standalone' ),
			'loaded_by' => array( 'inc/static-export.php' ),
			'note'      => 'Astro export transform: head/body split, route mapping, same-origin link rewriting, asset collection, the project file renderers (pure functions).',
		),
		array(
			'file'      => 'inc/class-calendar-native.php',
			'tier'      => 'container',
			'needs'     => array( 'bp' ),
			'loaded_by' => array( 'inc/calendar-events-rest.php' ),
		),
		array(
			'file'      => 'inc/pages/feature-access.php',
			'tier'      => 'customer',
			'needs'     => array(),
			'loaded_by' => array( 'inc/admin-menu.php', 'inc/dashboard-remote-membership.php', 'inc/group-app-tabs.php', 'inc/group-embed.php' ),
		),
		array(
			'file'      => 'inc/pages/features.php',
			'tier'      => 'customer',
			'needs'     => array(),
			'loaded_by' => array( 'inc/admin-menu.php' ),
		),
		array(
			'file'      => 'inc/pages/shortcodes.php',
			'tier'      => 'customer',
			'needs'     => array(),
			'loaded_by' => array( 'inc/admin-menu.php' ),
		),
		array(
			'file'      => 'inc/pages/shortcodes-editor.php',
			'tier'      => 'container',
			'needs'     => array(),
			'loaded_by' => array( 'inc/pages/shortcodes.php' ),
			'note'      => 'Phase 105: the "New Shortcode" PHP writer (mu-plugins/gs-shortcodes.php); not in the wordpress.org build.',
		),
		array(
			'file'      => 'inc/pages/store.php',
			'tier'      => 'customer',
			'needs'     => array(),
			'loaded_by' => array( 'inc/admin-menu.php' ),
			'note'      => 'Via the gs_store_dashboard_path filter.',
		),
		array(
			'file'      => 'inc/pages/users.php',
			'tier'      => 'customer',
			'needs'     => array(),
			'loaded_by' => array(),
			'note'      => 'unloaded: no loader anywhere today.',
		),
		array(
			'file'      => 'inc/pages/app.php',
			'tier'      => 'customer',
			'needs'     => array(),
			'loaded_by' => array(),
			'note'      => 'unloaded: no loader anywhere today.',
		),
		array(
			'file'      => 'inc/templates/live-view-blank.php',
			'tier'      => 'core',
			'needs'     => array(),
			'loaded_by' => array( 'inc/live-view.php' ),
		),
		array(
			'file'      => 'inc/member-playlists.php',
			'tier'      => 'container',
			'needs'     => array( 'bp' ),
			'loaded_by' => array(),
			'note'      => 'not loaded on any runtime; kept unloaded to preserve behaviour.',
		),
		array(
			'file'      => 'inc/bootstrap/context.php',
			'tier'      => 'core',
			'needs'     => array(),
			'loaded_by' => array( 'gend-society.php' ),
			'note'      => 'Bootstrap: runtime-mode resolver (hard require in the entrypoint).',
		),
		array(
			'file'      => 'inc/bootstrap/loader.php',
			'tier'      => 'core',
			'needs'     => array(),
			'loaded_by' => array( 'gend-society.php' ),
			'note'      => 'Bootstrap: this manifest\'s loader (hard require in the entrypoint).',
		),
		array(
			'file'      => 'inc/bootstrap/key-migration.php',
			'tier'      => 'core',
			'needs'     => array(),
			'loaded_by' => array( 'gend-society.php' ),
			'note'      => 'Bootstrap: one-time copy-not-move gs_/gdc_ -> gend_society_ key migration (hard require in the entrypoint, before the loader).',
		),
		array(
			'file'      => 'inc/bootstrap/key-map.php',
			'tier'      => 'core',
			'needs'     => array(),
			'loaded_by' => array( 'inc/bootstrap/key-migration.php' ),
			'note'      => 'Generated key allowlist (bin/gen-keymap.php); required by inc/bootstrap/key-migration.php.',
		),
		array(
			'file'      => 'inc/compat-bridges.php',
			'tier'      => 'container',
			'needs'     => array(),
			'loaded_by' => array( 'inc/bootstrap/key-migration.php' ),
			'note'      => 'Generated old-key read/write bridges (bin/gen-compat.php --part=early); full build only.',
		),
		array(
			'file'      => 'inc/bootstrap/manifest.php',
			'tier'      => 'core',
			'needs'     => array(),
			'loaded_by' => array( 'inc/bootstrap/loader.php' ),
			'note'      => 'This file.',
		),
	),
);
