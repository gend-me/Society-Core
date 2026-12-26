<?php
/**
 * Phase 109 hub loader: dashboard plan + feature access for connected installs.
 *
 * One require from wp-multisite-waas.php; every 109 hub file is optional here (a missing file is skipped),
 * so files land in any order and a partial deploy never fatals.
 *
 * @package WP_Ultimo
 * @since 2.3.x (Phase 109)
 */

defined('ABSPATH') || exit;

foreach (array(
    'gdc-install-plan.php',
    'gdc-install-plan-lifecycle.php',
    'gdc-vam-plan-subscription.php',
    'gdc-install-checkout-signal.php',
    'gdc-install-hub-data.php',
    'gdc-install-gas.php', // 109-28: GET /install/{id}/gas + /backups-status (standalone dashboard panels)
    'gdc-install-feature-packages.php', // Phase 114: signed dashboard-plugin packages for entitled installs
    'gdc-install-static-pages.php', // Plan D: fast static pages for connected installs (built here, served by the plugin)
    'gdc-install-trial.php', // 7-day dashboard trial: days left, tier switches inside it, Pay now
    'gdc-checkout-focus.php', // the plan-change checkout shows only the form
    'gdc-install-hosting-plans.php', // hosting-resource plans of a membership (Backups, Media, Codebase, Database, Server, Emails)
    'gdc-launch-trial.php', // launch sub-sites: the trial is a WooCommerce dashboard subscription too
) as $gdc_install_plan_file) {
    if (file_exists(__DIR__ . '/' . $gdc_install_plan_file)) {
        require_once __DIR__ . '/' . $gdc_install_plan_file;
    }
}
unset($gdc_install_plan_file);
