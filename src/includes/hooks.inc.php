<?php
// @codingStandardsIgnoreFile
/**
 * Primary Hooks/Filters used by s2Member Pro.
 *
 * Copyright: © 2009-2011
 * {@link http://websharks-inc.com/ WebSharks, Inc.}
 * (coded in the USA)
 *
 * This WordPress plugin (s2Member Pro) is comprised of two parts:
 *
 * o (1) Its PHP code is licensed under the GPL license, as is WordPress.
 *   You should have received a copy of the GNU General Public License,
 *   along with this software. In the main directory, see: /licensing/
 *   If not, see: {@link http://www.gnu.org/licenses/}.
 *
 * o (2) All other parts of (s2Member Pro); including, but not limited to:
 *   the CSS code, some JavaScript code, images, and design;
 *   are licensed according to the license purchased.
 *   See: {@link http://s2member.com/prices/}
 *
 * Unless you have our prior written consent, you must NOT directly or indirectly license,
 * sub-license, sell, resell, or provide for free; part (2) of the s2Member Pro Add-on;
 * or make an offer to do any of these things. All of these things are strictly
 * prohibited with part (2) of the s2Member Pro Add-on.
 *
 * Your purchase of s2Member Pro includes free lifetime upgrades via s2Member.com
 * (i.e., new features, bug fixes, updates, improvements); along with full access
 * to our video tutorial library: {@link http://s2member.com/videos/}
 *
 * @since 1.0 Initial release.
 */
if (!defined('WPINC')) { // MUST have WordPress.
    exit('Do not access this file directly.');
}
/*
Add the plugin Actions/Filters here.
*/
add_action('init', 'c_ws_plugin__s2member_pro_rsf_files::serve', 3);
add_action('init', 'c_ws_plugin__s2member_pro_exports::export', 3);
add_action('init', 'c_ws_plugin__s2member_pro_exports_simple::export', 3);
add_action('init', 'c_ws_plugin__s2member_pro_remote_ops::remote_ops');

//260902.0340 Admin requests only schedule stale stats work; WP-Cron performs the actual ping.
add_action('admin_init', 'c_ws_plugin__s2member_pro_stats_pinger::maybe_ping');
add_action('ws_plugin__s2member_pro_stats_ping', 'c_ws_plugin__s2member_pro_stats_pinger::ping');

add_action('admin_init', 'c_ws_plugin__s2member_pro_lock_icons::configure_lock_icons');

//260812 Manage Pro shortcode template approvals and administrator warnings.
add_filter('ws_plugin__s2member_shortcode_templates_whitelist', 'c_ws_plugin__s2member_pro_admin_notices::shortcode_templates_whitelist');
add_action('ws_plugin__s2member_shortcode_template_approved', 'c_ws_plugin__s2member_pro_admin_notices::shortcode_template_approved', 10, 3);
add_action('ws_plugin__s2member_shortcode_template_unapproved', 'c_ws_plugin__s2member_pro_admin_notices::shortcode_template_unapproved', 10, 3);
add_action('admin_init', 'c_ws_plugin__s2member_pro_admin_notices::dismiss_shortcode_template_notice');
add_action('admin_notices', 'c_ws_plugin__s2member_pro_admin_notices::shortcode_template_notice', 11);

//261213.0015 Replace generic review reminders with verified reconciliation status.
add_action('admin_init', 'c_ws_plugin__s2member_pro_stripe_utilities::stripe_webhook_maybe_sync', 31);
add_action('admin_post_s2member_stripe_webhook_sync', 'c_ws_plugin__s2member_pro_stripe_utilities::stripe_webhook_manual_sync');
add_action('admin_notices', 'c_ws_plugin__s2member_pro_admin_notices::stripe_webhook_update_notice', 11);

add_action('widgets_init', 'c_ws_plugin__s2member_pro_widgets::login_widget_register');

add_filter('ws_plugin__s2member_during_constants_c', 'c_ws_plugin__s2member_pro_constants::constants', 9, 2);

//260903.1918 Beta static frontend assets keep Framework/Pro files separate by default with optional combining; customized/unsupported dynamic hooks retain the legacy dynamic assets.
add_action('ws_plugin__s2member_during_css', 'c_ws_plugin__s2member_pro_css_js::css');
add_filter('ws_plugin__s2member_dynamic_css_required', 'c_ws_plugin__s2member_pro_css_js::dynamic_css_required', 9);
add_filter('ws_plugin__s2member_static_pro_css_sources', 'c_ws_plugin__s2member_pro_css_js::static_css_sources', 10, 2);

add_action('ws_plugin__s2member_during_js_w_globals', 'c_ws_plugin__s2member_pro_css_js::js_w_globals');
add_filter('ws_plugin__s2member_dynamic_js_required', 'c_ws_plugin__s2member_pro_css_js::dynamic_js_required', 9);
add_filter('ws_plugin__s2member_static_pro_js_sources', 'c_ws_plugin__s2member_pro_css_js::static_js_sources', 10, 2);
add_filter('ws_plugin__s2member_static_js_page_text_supported', '__return_true'); //260906.2049 This Pro release ships the data map required to load JavaScript text with each WordPress page.
add_filter('ws_plugin__s2member_static_js_data_map_paths', 'c_ws_plugin__s2member_pro_css_js::static_js_data_map_paths', 10, 3); //260906.1530 Keep Pro static JavaScript data-map slots independent from Framework release versions.
add_filter('ws_plugin__s2member_static_js_inline_globals', 'c_ws_plugin__s2member_pro_css_js::static_js_inline_globals', 10, 3); //260906.0738 Resolve gateway translations/config in the normal page request, not the cacheable external JS.
add_action('ws_plugin__s2member_during_menu_pages_js', 'c_ws_plugin__s2member_pro_admin_css_js::menu_pages_js');

add_filter('ws_plugin__s2member_during_add_admin_options_add_divider_2', 'c_ws_plugin__s2member_pro_menu_pages::add_coupon_codes_page', 10, 2);
add_filter('ws_plugin__s2member_during_add_admin_options_add_divider_2', 'c_ws_plugin__s2member_pro_menu_pages::add_import_export_page', 10, 2);
add_filter('ws_plugin__s2member_during_add_admin_options_add_divider_3', 'c_ws_plugin__s2member_pro_menu_pages::add_other_gateways_page', 10, 2);

add_action('ws_plugin__s2member_during_gen_ops_page_during_left_sections_during_membership_levels', 'c_ws_plugin__s2member_pro_menu_pages::add_level_instructions');
add_action('ws_plugin__s2member_during_gen_ops_page_during_left_sections_after_login_welcome_page', 'c_ws_plugin__s2member_pro_menu_pages::gen_ops_lwp_otos');

//261016.1743 Provide inline profile success redirects only while Pro is loaded.
add_action('ws_plugin__s2member_during_profile_after_table', 'c_ws_plugin__s2member_pro_login_redirects::profile_success_hidden_field');
add_action('ws_plugin__s2member_after_handle_profile_modifications', 'c_ws_plugin__s2member_pro_login_redirects::profile_success_redirect');
add_action('ws_plugin__s2member_during_gen_ops_page_during_left_sections_during_profile_modifications', 'c_ws_plugin__s2member_pro_menu_pages::gen_ops_profile_success_attr');
add_action('ws_plugin__s2member_during_gen_ops_page_during_left_sections_after_url_shortening', 'c_ws_plugin__s2member_pro_menu_pages::gen_ops_captcha_ops');

//260812 Add the Pro Shortcode Templates Whitelist after the shared Shortcode User Fields Whitelist panel.
add_action('ws_plugin__s2member_during_gen_ops_page_during_left_sections_after_sc_s2get_shortcode', 'c_ws_plugin__s2member_pro_menu_pages::gen_ops_shortcode_templates');

//261018.0627 Resolve Pro date shortcuts before each gateway creates or signs checkout terms.
add_action('ws_plugin__s2member_pro_before_sc_paypal_form_after_shortcode_atts', 'c_ws_plugin__s2member_pro_utilities::calendar_paypal_form');
add_action('ws_plugin__s2member_pro_before_sc_stripe_form_after_shortcode_atts', 'c_ws_plugin__s2member_pro_utilities::calendar_stripe_form');
add_action('ws_plugin__s2member_pro_before_sc_authnet_form_after_shortcode_atts', 'c_ws_plugin__s2member_pro_utilities::calendar_authnet_form');
add_filter('ws_plugin__s2member_sc_paypal_button_default_attrs', 'c_ws_plugin__s2member_pro_paypal_extras::paypal_button_default_attrs', 10, 2);
add_action('ws_plugin__s2member_before_sc_paypal_button_after_shortcode_atts', 'c_ws_plugin__s2member_pro_paypal_extras::paypal_button_after_attrs');
add_filter('ws_plugin__s2member_during_sc_paypal_button_success_return_url', 'c_ws_plugin__s2member_pro_paypal_extras::paypal_button_success_return_url', 10, 2);
add_filter('ws_plugin__s2member_ppco_sdk_src', 'c_ws_plugin__s2member_pro_paypal_extras::ppco_sdk_src', 10, 2);
add_action('ws_plugin__s2member_during_paypal_buttons_page_during_left_sections_during_shortcode_attrs_lis', 'c_ws_plugin__s2member_pro_menu_pages::paypal_button_attrs');
add_action('ws_plugin__s2member_during_paypal_ops_page_during_left_sections_during_paypal_pdt_after_more_info', 'c_ws_plugin__s2member_pro_menu_pages::paypal_return_template');

add_filter('ws_plugin__s2member_during_scripting_page_during_left_sections_display_api_hooks', 'c_ws_plugin__s2member_pro_menu_pages::scripting_page_login_widget_api');
add_filter('ws_plugin__s2member_during_scripting_page_during_left_sections_display_api_hooks', 'c_ws_plugin__s2member_pro_menu_pages::scripting_page_remote_ops_api');
add_action('ws_plugin__s2member_during_scripting_page_during_left_sections_during_list_of_api_constants', 'c_ws_plugin__s2member_pro_menu_pages::scripting_page_api_constants');
add_action('ws_plugin__s2member_during_scripting_page_during_left_sections_during_list_of_api_constants_farm', 'c_ws_plugin__s2member_pro_menu_pages::scripting_page_api_constants');

add_action('ws_plugin__s2member_after_update_all_options', 'c_ws_plugin__s2member_pro_coupons::after_update_all_options');

add_filter('ws_plugin__s2member_recaptcha_version', 'c_ws_plugin__s2member_pro_utils_captchas::recaptcha_version', 10, 2);
add_filter('ws_plugin__s2member_recaptcha_keys', 'c_ws_plugin__s2member_pro_utils_captchas::recaptcha_keys', 10, 2);

//261003.0407 Keep provider configuration testing in one authenticated admin endpoint; successful tests activate modern providers without adding gateway-specific admin plumbing.
add_action('wp_ajax_ws_plugin__s2member_pro_antispam_test_configuration', 'c_ws_plugin__s2member_pro_antispam::ajax_test_configuration');
//261003.0533 Keep the bot simulation admin-only and out-of-band so diagnostics can prove blocking behavior without submitting a live Pro-Form or touching a gateway.
add_action('wp_ajax_ws_plugin__s2member_pro_antispam_self_test', 'c_ws_plugin__s2member_pro_antispam::ajax_self_test');

//261003.0229 Attach the new anti-spam layer at every existing Pro-Form CAPTCHA render point; the shortcode's established `captcha` attribute remains the per-form switch.
foreach(array('stripe', 'paypal', 'authnet') as $ws_plugin__s2member_pro_antispam_gateway)
    foreach(array('cancellation', 'registration', 'update', 'sp', 'modification', '') as $ws_plugin__s2member_pro_antispam_form)
        add_action('ws_plugin__s2member_pro_during_sc_'.$ws_plugin__s2member_pro_antispam_gateway.($ws_plugin__s2member_pro_antispam_form ? '_'.$ws_plugin__s2member_pro_antispam_form : '').'_form', 'c_ws_plugin__s2member_pro_antispam::render_form_hook');
unset($ws_plugin__s2member_pro_antispam_gateway, $ws_plugin__s2member_pro_antispam_form);
add_filter('ws_plugin__s2member_pro_stripe_form_submission_validation_response', 'c_ws_plugin__s2member_pro_antispam::validation_response', 20, 3);
add_filter('ws_plugin__s2member_pro_paypal_form_submission_validation_response', 'c_ws_plugin__s2member_pro_antispam::validation_response', 20, 3);
add_filter('ws_plugin__s2member_pro_authnet_form_submission_validation_response', 'c_ws_plugin__s2member_pro_antispam::validation_response', 20, 3);

add_filter('ws_plugin__s2member_login_redirect', 'c_ws_plugin__s2member_pro_login_redirects::login_redirect', 11, 2);

add_filter('ws_plugin__s2member_return_template_header', 'c_ws_plugin__s2member_pro_return_templates::return_template_header', 10, 2);

add_filter('ws_plugin__s2member_profile_s2member_subscr_gateways', 'c_ws_plugin__s2member_pro_gateways::profile_subscr_gateways');
add_action('ws_plugin__s2member_after_loaded', 'c_ws_plugin__s2member_pro_gateways::load_gateways', 1);

add_filter('plugin_row_meta', 'c_ws_plugin__s2member_pro_menu_pages::module_identifier', 10, 2);

//260820.1952 Reminders based on users' stored End-of-Term dates run independently every 10 minutes.
// The older Auto-EOT completion hook remains only for optional gateway-derived Next Payment Time (NPT) reminders until that path is redesigned.
add_action('init', 'c_ws_plugin__s2member_pro_reminders::ensure_fixed_eot_reminder_schedule', 4);
add_action('ws_plugin__s2member_after_update_all_options', 'c_ws_plugin__s2member_pro_reminders::ensure_fixed_eot_reminder_schedule', 20);
add_action('ws_plugin__s2member_pro_fixed_eot_reminders__schedule', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_remind');
add_action('ws_plugin__s2member_pro_fixed_eot_reminders__continuation', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_remind_continuation');
add_action('ws_plugin__s2member_before_auto_eot_system_via_cron', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_remind_via_cron');
add_action('ws_plugin__s2member_after_auto_eot_system', 'c_ws_plugin__s2member_pro_reminders::remind');

//260821.0555 Keep site-wide EOT reminder warnings quiet until automatic recovery is materially at risk; detailed status remains available on the reminder settings panel.
//260909.2042 Handle the nonce-protected per-incident X on `admin_init`, before any of the three admin notice contexts can emit output; the handler stores only this administrator/site's dismissal and redirects safely.
add_action('admin_init', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_reminder_admin_notice_dismiss', 13);
add_action('admin_notices', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_reminder_admin_notice', 13);
add_action('user_admin_notices', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_reminder_admin_notice', 13);
add_action('network_admin_notices', 'c_ws_plugin__s2member_pro_reminders::fixed_eot_reminder_admin_notice', 13);

add_filter('update_feedback', 'c_ws_plugin__s2member_pro_mms_patches::sync_mms_patches');
//260930.2113 Automatic/background core updates do not pass through the Network Admin feedback flow; reapply legacy Multisite patches only after WordPress reports a successful core update.
add_action('_core_updated_successfully', 'c_ws_plugin__s2member_pro_mms_patches::sync_mms_patches_after_core_update');
add_filter('ws_plugin__s2member_before_mms_ops_page', 'c_ws_plugin__s2member_pro_menu_pages::before_mms_ops_page_hook');

//261007.2010 Pro rules extend shared EOT controls and run before established developer overrides.
add_action('ws_plugin__s2member_after_eot_ccap_options', 'c_ws_plugin__s2member_pro_eot_rules::render');
add_action('ws_plugin__s2member_during_menu_pages_css', 'c_ws_plugin__s2member_pro_eot_rules::styles');
add_filter('ws_plugin__s2member_eot_demotion_role', 'c_ws_plugin__s2member_pro_eot_rules::destination', 10, 2);
add_filter('ws_plugin__s2member_eot_remove_ccaps_default', 'c_ws_plugin__s2member_pro_eot_rules::removal_default', 10, 2);
add_filter('ws_plugin__s2member_eot_ccaps_to_remove', 'c_ws_plugin__s2member_pro_eot_rules::removal_list', 10, 2);
