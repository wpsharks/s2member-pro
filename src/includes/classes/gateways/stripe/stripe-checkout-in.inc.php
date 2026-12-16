<?php
// @codingStandardsIgnoreFile
/**
 * Stripe Checkout Form handler (inner processing routines).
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
 * @package s2Member\Stripe
 * @since 140617
 */
if(!defined('WPINC')) // MUST have WordPress.
	exit('Do not access this file directly.');

if(!class_exists('c_ws_plugin__s2member_pro_stripe_checkout_in'))
{
	/**
	 * Stripe Checkout Form handler (inner processing routines).
	 *
	 * @package s2Member\Stripe
	 * @since 140617
	 */
	class c_ws_plugin__s2member_pro_stripe_checkout_in
	{
		/**
		 * Handles processing of Pro-Form checkouts.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @attaches-to ``add_action('init');``
		 */
		public static function stripe_checkout()
		{
			//261128.2339 TO-DO Refactor Stripe checkout into explicit, documented state transitions with dedicated handlers for customer/card resolution, SetupIntent authentication, subscription/payment creation, PaymentIntent authentication, failure/retry recovery, and fulfillment.
			// Map all existing checkout variants and provider/browser/webhook transitions first, establish comprehensive characterization QA, and preserve Gateway Checkout ownership, idempotency, payment verification, hooks, and backward compatibility throughout the refactor.
			// Evaluate reusable gateway orchestration methods afterward, without assuming that other payment gateways share Stripe's lifecycle.
			if(!empty($_POST['s2member_pro_stripe_checkout']['nonce'])
			   && ($nonce = $_POST['s2member_pro_stripe_checkout']['nonce'])
			   && wp_verify_nonce($nonce, 's2member-pro-stripe-checkout')
			)
			{
				$GLOBALS['ws_plugin__s2member_pro_stripe_checkout_response'] = array(); // This holds the global response details.
				$global_response                                             = &$GLOBALS['ws_plugin__s2member_pro_stripe_checkout_response'];
				$gateway_checkout_state = FALSE;
				$gateway_checkout_lock = '';
				$gateway_checkout_fulfilled = FALSE;
				$gateway_checkout_redirect_url = '';

				$post_vars         = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['s2member_pro_stripe_checkout']));
				//260808 Safely unserialize the form attributes.
				$post_vars['attr'] = !empty($post_vars['attr']) ? (array)c_ws_plugin__s2member_utils_arrays::maybe_unserialize(c_ws_plugin__s2member_utils_encryption::decrypt($post_vars['attr'])) : array();
				$post_vars['attr'] = apply_filters('ws_plugin__s2member_pro_stripe_checkout_post_attr', $post_vars['attr'], get_defined_vars());

				// Stripe Payment Method and Intent IDs.
				$post_vars['pm_id']                    = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['stripe_pm_id']));
				$post_vars['pi_id']                    = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['stripe_pi_id']));
				$post_vars['seti_id']                  = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['stripe_seti_id']));
				$post_vars['sub_id']                   = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['stripe_sub_id']));
				$post_vars['cancel_incomplete_sub_id'] = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['stripe_cancel_incomplete_sub_id']));

				$post_vars['name']     = trim($post_vars['first_name'].' '.$post_vars['last_name']);
				$post_vars['email']    = apply_filters('user_registration_email', sanitize_email((string)@$post_vars['email']), get_defined_vars());
				$post_vars['username'] = (is_multisite()) ? strtolower((string)@$post_vars['username']) : (string)@$post_vars['username']; // Force lowercase.
				$post_vars['username'] = sanitize_user(($post_vars['_o_username'] = $post_vars['username']), is_multisite());

				$gateway_checkout_state = c_ws_plugin__s2member_pro_stripe_utilities::gateway_checkout_state($post_vars);
				//260830.0520 Only completed fulfillment can replay a final browser result here. Pending Stripe authentication must continue through normal checkout recovery so the existing intent/client secret is rendered again.
				if($gateway_checkout_state && (string)$gateway_checkout_state['fulfillment_status'] === 'fulfilled' && !empty($gateway_checkout_state['context']['browser_response']))
				{
					$global_response = array('response' => (string)$gateway_checkout_state['context']['browser_response']);
					if(!empty($gateway_checkout_state['context']['redirect_url']))
						wp_redirect((string)$gateway_checkout_state['context']['redirect_url']).exit();
					return;
				}

				//261003.0229 Any delayed checkout may reuse only the normalized anti-spam pass persisted after its original `captcha`-enabled submission; provider tokens themselves are never replayed.
				if($gateway_checkout_state)
					c_ws_plugin__s2member_pro_antispam::trust_gateway_checkout_state($gateway_checkout_state, 'checkout');

				//260924.2045 A pending guest checkout belongs to the account recorded in durable Gateway Checkout state; keep browser authentication independent from that account association.
				if($gateway_checkout_state && !empty($gateway_checkout_state['context']['pending_user_id']))
					$post_vars['_gateway_checkout_pending_user_id'] = abs((int)$gateway_checkout_state['context']['pending_user_id']);

				if(!empty($post_vars['cancel_incomplete_sub_id']))
				{
					$pre_setup_failure_response = '';
					$gateway_checkout_state = c_ws_plugin__s2member_pro_stripe_utilities::gateway_checkout_state($post_vars);
					//260926.0332 Failed-auth cleanup may cancel only Stripe objects already bound to this signed Gateway Checkout; never trust separately posted intent/subscription IDs.
					if($gateway_checkout_state)
					{
						$canceled_subscription_id = '';
						$cleanup_succeeded = FALSE;
						$cleanup_gateway_id_key = '';
						$cleanup_gateway_id = '';

						if(!empty($gateway_checkout_state['gateway_ids']['payment_intent_id']))
						{
							$cleanup_gateway_id_key = 'payment_intent_id';
							$cleanup_gateway_id = (string)$gateway_checkout_state['gateway_ids']['payment_intent_id'];
							$cleanup_succeeded = c_ws_plugin__s2member_pro_stripe_utilities::cancel_incomplete_subscription_by_payment_intent($cleanup_gateway_id, $canceled_subscription_id);
						}
						else if(!empty($gateway_checkout_state['gateway_ids']['customer_id']) && !empty($gateway_checkout_state['gateway_ids']['subscription_id']) && !empty($gateway_checkout_state['gateway_ids']['setup_intent_id']))
						{
							$cleanup_gateway_id_key = 'setup_intent_id';
							$cleanup_gateway_id = (string)$gateway_checkout_state['gateway_ids']['setup_intent_id'];
							$cleanup_succeeded = c_ws_plugin__s2member_pro_stripe_utilities::cancel_pending_subscription_by_setup_intent((string)$gateway_checkout_state['gateway_ids']['customer_id'], (string)$gateway_checkout_state['gateway_ids']['subscription_id'], $cleanup_gateway_id, $canceled_subscription_id);
						}

						else
							$pre_setup_failure_response = c_ws_plugin__s2member_pro_stripe_utilities::pre_subscription_setup_failure_response($gateway_checkout_state);

						//260926.0332 Browser and webhook cleanup can race; advance only if the latest durable checkout still points at the same failed provider generation.
						$latest_gateway_checkout_state = $cleanup_succeeded && $canceled_subscription_id ? c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$gateway_checkout_state['id']) : FALSE;
						if($latest_gateway_checkout_state && $cleanup_gateway_id_key && !empty($latest_gateway_checkout_state['gateway_ids']['subscription_id']) && !empty($latest_gateway_checkout_state['gateway_ids'][$cleanup_gateway_id_key])
						   && hash_equals((string)$canceled_subscription_id, (string)$latest_gateway_checkout_state['gateway_ids']['subscription_id'])
						   && hash_equals((string)$cleanup_gateway_id, (string)$latest_gateway_checkout_state['gateway_ids'][$cleanup_gateway_id_key]))
						{
							//260830.0135 The failed incomplete subscription was deliberately canceled, so the next card attempt must use a fresh Stripe subscription generation instead of recovering that canceled object.
							c_ws_plugin__s2member_pro_stripe_utilities::advance_gateway_checkout_generation((string)$gateway_checkout_state['id'], 'subscription', array('subscription_id', 'payment_intent_id', 'setup_intent_id', 'invoice_item_id', 'invoice_id'));
						}
					}

					$GLOBALS['ws_plugin__s2member_pro_stripe_checkout_response'] = array(
						'response' => $pre_setup_failure_response !== '' ? $pre_setup_failure_response : _x('The payment failed, please try again with a different card.', 's2member-front', 's2member'),
						'error'    => TRUE,
					);
					return;
				}

				$post_vars = c_ws_plugin__s2member_utils_captchas::recaptcha_post_vars($post_vars); // Collect reCAPTCHA™ post vars.

				if(!c_ws_plugin__s2member_pro_stripe_responses::stripe_form_attr_validation_errors($post_vars['attr']))
				{
					if(!($form_submission_validation_errors // Validate checkout input form fields.
						= c_ws_plugin__s2member_pro_stripe_responses::stripe_form_submission_validation_errors('checkout', $post_vars))
					) // If this fails the global response is set to the error(s) returned during form field validation.
					{
						unset($_POST['s2member_pro_stripe_checkout']['source_token']); // Good one-time only.
						unset($_POST['s2member_pro_stripe_checkout']['source_token_summary']); // Good one-time only.

						$is_bitcoin        = !empty($post_vars['source_token']) && stripos($post_vars['source_token'], 'btcrcv_') === 0;
						$cp_attr           = c_ws_plugin__s2member_pro_stripe_utilities::apply_coupon($post_vars['attr'], (isset($post_vars['coupon']) ? $post_vars['coupon'] : ''), 'attr', array('affiliates-silent-post'));
						$cost_calculations = c_ws_plugin__s2member_pro_stripe_utilities::cost($cp_attr['ta'], $cp_attr['ra'], $post_vars['state'], $post_vars['country'], $post_vars['zip'], $cp_attr['cc'], $cp_attr['desc'], $is_bitcoin);

						// So, if there's a trial cost or period (free trial period would not match here), but no regular cost...
						// then turn the trial into the regular amount, which being the first payment, will be charged directly.
						if($cost_calculations['total'] <= 0 && $post_vars['attr']['tp'] && $cost_calculations['trial_total'] > 0)
						{
							$post_vars['attr']['tp']              = '0'; // Ditch the trial period completely.
							$cost_calculations['sub_total']       = $cost_calculations['trial_sub_total']; // Use as regular sub-total (ditch trial sub-total).
							$cost_calculations['tax']             = $cost_calculations['trial_tax']; // Use as regular tax (ditch trial tax).
							$cost_calculations['tax_per']         = $cost_calculations['trial_tax_per']; // Use as regular tax (ditch trial tax).
							$cost_calculations['total']           = $cost_calculations['trial_total']; // Use as regular total (ditch trial).
							$cost_calculations['trial_sub_total'] = '0.00'; // Ditch the initial total (using as grand total).
							$cost_calculations['trial_tax']       = '0.00'; // Ditch this calculation now also.
							$cost_calculations['trial_tax_per']   = ''; // Ditch this calculation now also.
							$cost_calculations['trial_total']     = '0.00'; // Ditch this calculation now also.
						}
						$use_subscription          = ($post_vars['attr']['rr'] === 'BN' || (!$post_vars['attr']['tp'] && !$post_vars['attr']['rr'])) ? FALSE : TRUE;
						$is_independent_ccaps_sale = ($post_vars['attr']['level'] === '*') ? TRUE : FALSE; // Selling Independent Custom Capabilities?

						// If we'll use a subscription, there's no trial cost, and there is a total cost.
						if($use_subscription && $cost_calculations['trial_total'] <= 0 && $cost_calculations['total'] <= 0)
						{
							if(!$post_vars['attr']['rr'] && $post_vars['attr']['rt'] !== 'L')
							{
								if(substr_count($post_vars['attr']['level_ccaps_eotper'], ':') === 1)
									$post_vars['attr']['level_ccaps_eotper'] .= ':'.$post_vars['attr']['rp'].' '.$post_vars['attr']['rt'];

								else if(substr_count($post_vars['attr']['level_ccaps_eotper'], ':') === 0)
									$post_vars['attr']['level_ccaps_eotper'] .= '::'.$post_vars['attr']['rp'].' '.$post_vars['attr']['rt'];
							}
							else if($post_vars['attr']['rr'] && $post_vars['attr']['rrt'] && $post_vars['attr']['rt'] !== 'L')
							{
								if(substr_count($post_vars['attr']['level_ccaps_eotper'], ':') === 1)
									$post_vars['attr']['level_ccaps_eotper'] .= ':'.($post_vars['attr']['rp'] * $post_vars['attr']['rrt']).' '.$post_vars['attr']['rt'];

								else if(substr_count($post_vars['attr']['level_ccaps_eotper'], ':') === 0)
									$post_vars['attr']['level_ccaps_eotper'] .= '::'.($post_vars['attr']['rp'] * $post_vars['attr']['rrt']).' '.$post_vars['attr']['rt'];
							}
						}

						if(!$global_response && ($cost_calculations['trial_total'] > 0 || $cost_calculations['total'] > 0))
						{
							$gateway_checkout_operation = $use_subscription ? 'subscription' : 'payment';
							$gateway_checkout_terms = array(
								'form'            => 'checkout',
								'operation'       => $gateway_checkout_operation,
								'item_number'     => (string)$post_vars['attr']['level_ccaps_eotper'],
								'custom'          => (string)$post_vars['attr']['custom'],
								'trial_total'     => (string)$cost_calculations['trial_total'],
								'total'           => (string)$cost_calculations['total'],
								'currency'        => (string)$cost_calculations['cur'],
								'description'     => (string)$cost_calculations['desc'],
								'trial_period'    => (string)$post_vars['attr']['tp'].' '.(string)$post_vars['attr']['tt'],
								'regular_period'  => (string)$post_vars['attr']['rp'].' '.(string)$post_vars['attr']['rt'],
								'recurring'       => (string)$post_vars['attr']['rr'],
								'recurring_times' => (string)$post_vars['attr']['rrt'],
								'coupon'          => (string)@$cp_attr['_full_coupon_code'],
							);
							$gateway_checkout_terms = array_merge($gateway_checkout_terms, c_ws_plugin__s2member_paypal_utilities::calendar_checkout_metadata($post_vars['attr'])); //261209.1734 Bind the resolved date to the authenticated checkout identity.
							if(!($gateway_checkout_state = c_ws_plugin__s2member_pro_stripe_utilities::prepare_gateway_checkout($post_vars, $gateway_checkout_operation, $gateway_checkout_terms, get_current_user_id())))
								$global_response = array('response' => _x('Unable to initialize this payment securely. Please reload the checkout page and try again.', 's2member-front', 's2member'), 'error' => TRUE);
							else
							{
								//260830.0059 Keep any server-selected replacement identity in the rendered retry form.
								$_POST['s2member_pro_stripe_checkout']['gateway_checkout_id']    = $post_vars['gateway_checkout_id'];
								$_POST['s2member_pro_stripe_checkout']['gateway_checkout_token'] = $post_vars['gateway_checkout_token'];
								$_POST['s2member_pro_stripe_checkout']['request_id']             = $post_vars['request_id'];
								if(!empty($post_vars['gateway_checkout_reset']))
									$_POST['s2member_pro_stripe_checkout']['gateway_checkout_reset'] = '1';

								//261003.0120 If authoritative terms replace a trusted checkout, stop here and require a fresh form/provider token instead of migrating old anti-spam trust to the replacement identity.
								if(!empty($post_vars['gateway_checkout_reset']) && c_ws_plugin__s2member_pro_antispam::request_is_trusted())
									$global_response = array('response' => _x('This checkout changed. Please reload the checkout page and submit it again.', 's2member-front', 's2member'), 'error' => TRUE);
								else
								{
									//261003.0229 Persist the normalized pass as soon as authoritative terms are bound so any 3DS continuation can trust it, including logged-in checkout when `captcha` was explicitly enabled.
									if(($antispam_pass = c_ws_plugin__s2member_pro_antispam::current_pass_record()))
										c_ws_plugin__s2member_pro_stripe_utilities::update_gateway_checkout((string)$gateway_checkout_state['id'], array(), '', array('antispam_pass' => $antispam_pass));

									$gateway_checkout_lock = c_ws_plugin__s2member_gateway_checkouts::processing_lock((string)$gateway_checkout_state['id']);
									if(!$gateway_checkout_lock)
										$global_response = array('response' => _x('This checkout is already being processed. Please wait a moment and reload this page.', 's2member-front', 's2member'), 'error' => TRUE);
								}
							}
						}
						// Subscription, existing user.
						if($use_subscription && is_user_logged_in() && is_object($user = wp_get_current_user()) && ($user_id = $user->ID))
						{
							$plan_attr         = $cp_attr; // For the subscription plan.
							// Update amount attributes with taxes added.
							$plan_attr['ta']   = $cost_calculations['trial_total'];
							$plan_attr['ra']   = $cost_calculations['total'];
							$plan_attr['desc'] = $cost_calculations['desc'];

							update_user_meta($user_id, 'first_name', $post_vars['first_name']);
							update_user_meta($user_id, 'last_name', $post_vars['last_name']);

							$period1    = c_ws_plugin__s2member_paypal_utilities::paypal_pro_period1($post_vars['attr']['tp'].' '.$post_vars['attr']['tt']);
							$period3    = c_ws_plugin__s2member_paypal_utilities::paypal_pro_period3($post_vars['attr']['rp'].' '.$post_vars['attr']['rt']);
							$start_time = ($post_vars['attr']['tp']) ? // If there's an Initial/Trial Period; start when it's over.
								c_ws_plugin__s2member_pro_stripe_utilities::start_time($period1) : // After Trial is over.
								c_ws_plugin__s2member_pro_stripe_utilities::start_time($period3); // Or next billing cycle.

							if(!$global_response)
								if($cost_calculations['total'] > 0)
								{
									// The flow in this block is a bit complicated.

									//261119.1845 Resume a successfully authenticated card from the signed checkout; Stripe's browser return may omit pm_id.
									$setup_card_resume = c_ws_plugin__s2member_pro_stripe_utilities::resume_authenticated_subscription_payment_method($post_vars, $gateway_checkout_state);
									if($setup_card_resume !== TRUE)
										$global_response = array('response' => $setup_card_resume, 'error' => TRUE);

									// First we check if we come from authorizing a payment, or setting up an intent
									// If we have an payment intent ID, maybe its requirement was resolved.
									if(!empty($post_vars['pi_id'])) {
										// Check status.
										$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_subscription_payment_intent_status($post_vars['pi_id'], $post_vars['sub_id'], '', (string)@$gateway_checkout_state['gateway_ids']['invoice_id']);
										// If we get an object, then the charge succeeded!
										if(is_object($handle_intent_status))
											$stripe_intent_succeeded = $handle_intent_status;
										else if(!empty($post_vars['sub_id']) && !empty($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret']))
										{
											//261129.0022 Resume the bound first-invoice challenge instead of replacing its payment method on replay. stripe.js needs sub_id to select handleCardPayment().
											$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'] = $post_vars['sub_id'];
											$global_response = $handle_intent_status;
										}
									}
									// If we have a setup intent ID, maybe its requirement was resolved.
									//261129.0022 A succeeded card SetupIntent must never override the first invoice's PaymentIntent result. Only check setup when there is no PaymentIntent.
									else if(!empty($post_vars['seti_id']) && !empty($post_vars['sub_id'])) {
										// Check status.
										$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_setup_intent_status($post_vars['seti_id']);
										// If we get an object, then the setup succeeded!
										if(is_object($handle_intent_status))
											$stripe_intent_succeeded = $handle_intent_status;
									}

									// If the above didn't succeed, and we have a payment method ID... 
									if(!$global_response && !isset($stripe_intent_succeeded) && !empty($post_vars['pm_id'])) {
										// Get the Customer object (create or retrieve).
										if(!is_object($stripe_customer = c_ws_plugin__s2member_pro_stripe_utilities::get_customer($user_id, $user->user_email, $post_vars['first_name'], $post_vars['last_name'], array(), $post_vars)))
											$global_response = array('response' => $stripe_customer, 'error' => TRUE);
										// Attach payment method to Customer if needed, or get existing one for this card.
										else if(!is_object($payment_method = c_ws_plugin__s2member_pro_stripe_utilities::attached_card_payment_method($stripe_customer->id, $post_vars['pm_id'])))
											$global_response = array('response' => $payment_method, 'error' => TRUE);

										if (!$global_response) {
											// If we have a Payment Intent ID, let's try to update it and handle it again,
											if(!empty($post_vars['pi_id'])) {
												//261203.0153 The invoice's default PaymentIntent is managed by Stripe Billing; select a replacement card in Stripe.js, not a server-side edit.
												$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_subscription_payment_intent_status($post_vars['pi_id'], $post_vars['sub_id'], $payment_method->id, (string)@$gateway_checkout_state['gateway_ids']['invoice_id']);
												if(is_object($handle_intent_status))
													$stripe_intent_succeeded = $handle_intent_status;
												else $global_response = $handle_intent_status;
											}
											// Or if we have a Setup Intent ID, let's try to update it and handle it again.
											//261119.1721 A pre-subscription SetupIntent only authenticates the card; it cannot satisfy purchase fulfillment or skip Subscription::create.
											elseif(!empty($post_vars['seti_id']) && !empty($post_vars['sub_id'])) {
												$stripe_intent = c_ws_plugin__s2member_pro_stripe_utilities::update_setup_intent($post_vars['seti_id'], array('payment_method'=>$payment_method->id));
												if(!is_object($stripe_intent))
													$global_response = array('response' => $stripe_intent, 'error' => TRUE);
												else {
													$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_setup_intent_status($post_vars['seti_id']);
													// If we get an object, then the setup succeeded!
													if(is_object($handle_intent_status))
														$stripe_intent_succeeded = $handle_intent_status;
												}
											}
										}

										// If we don't have successful intent object here, we create the subscription. 
										if(!$global_response && (empty($stripe_intent_succeeded) || !is_object($stripe_intent_succeeded))) {
											// Get the plan for the subscription.
											if(!is_object($stripe_plan = c_ws_plugin__s2member_pro_stripe_utilities::get_plan($plan_attr)))
												$global_response = array('response' => $stripe_plan, 'error' => TRUE);
											// And now we create the subscription.
											elseif(!is_object($stripe_subscription = c_ws_plugin__s2member_pro_stripe_utilities::create_customer_subscription($stripe_customer->id, $stripe_plan->id, array(), $post_vars, $cost_calculations)))
												$global_response = array('response' => $stripe_subscription, 'error' => TRUE);
											else {
												// Save the subscription ID to have it later for the user profile.
												$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'] = $stripe_subscription->id;

												// if I have a payment intent object, then handle it
												if(!empty($stripe_subscription->latest_invoice->payment_intent) && is_object($stripe_intent = $stripe_subscription->latest_invoice->payment_intent)) {
													//261203.0153 The first invoice authenticates and saves the selected card; never edit its Stripe-managed PaymentIntent.
													$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_subscription_payment_intent_status($stripe_intent->id, $stripe_subscription->id, (string)$post_vars['pm_id'], (string)$stripe_subscription->latest_invoice->id);
													if(is_object($handle_intent_status))
														$stripe_intent_succeeded = $handle_intent_status;
												}
												// else if I have a setup intent object, then handle it
												elseif(!empty($stripe_subscription->pending_setup_intent) && is_object($setup_intent = $stripe_subscription->pending_setup_intent)) {
													if(!empty($post_vars['pm_id']) && empty($setup_intent->payment_method)) {
														$setup_intent = c_ws_plugin__s2member_pro_stripe_utilities::update_setup_intent($setup_intent->id, array('payment_method' => $post_vars['pm_id']));
														if(!is_object($setup_intent))
															$global_response = array('response' => $setup_intent, 'error' => TRUE);
													}
													if(!$global_response) {
														$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_setup_intent_status($setup_intent->id);
														// If we get an object, then the setup succeeded!
														if(is_object($handle_intent_status))
															$stripe_intent_succeeded = $handle_intent_status;
													}
												}
												// So we just created the subscription, but didn't need an intent, probably trialing already.
												elseif($stripe_subscription->status == 'trialing' || $stripe_subscription->status == 'active')
													$subscription_good = true;
											}
										}
									}

									//260619 Keep first-payment subscriptions pending only for recoverable/in-progress Stripe intent statuses.
									if(!isset($stripe_intent_succeeded) && !empty($handle_intent_status) && is_array($handle_intent_status) && !empty($stripe_subscription->id)
									   && ((!empty($stripe_intent) && is_object($stripe_intent) && (!empty($handle_intent_status['pending']) || in_array((string)$stripe_intent->status, array('requires_action', 'processing'), TRUE)))
									       || (!empty($setup_intent) && is_object($setup_intent) && in_array((string)$setup_intent->status, array('requires_action', 'processing'), TRUE))))
									{
										$stripe_pending_subscr = TRUE;
										$stripe_pending_subscr_response = $handle_intent_status;
										$stripe_pending_subscr_response['pending'] = TRUE;
									}
									//260923.0111 A recoverable pending subscription must continue into its account/recovery setup instead of being consumed here as an ordinary intent error.
									if(!isset($stripe_intent_succeeded) && !empty($handle_intent_status) && is_array($handle_intent_status) && empty($stripe_pending_subscr))
										$global_response = $handle_intent_status;
									// If we got here, and we don't have a setup or payment intent, or method ID, ask for a card.
									else if(empty($stripe_pending_subscr) && empty($post_vars['seti_id']) && empty($post_vars['pi_id']) && empty($post_vars['pm_id']))
										$global_response = array('response' => _x('Please submit a card.', 's2member-front', 's2member'), 'error' => TRUE);
									// Or we have a successful payment intent charge, or a recoverable pending subscription.
									else if((isset($stripe_intent_succeeded) && is_object($stripe_intent_succeeded) && $stripe_intent_succeeded->status == 'succeeded') 
										|| (isset($subscription_good) && $subscription_good)
										|| !empty($stripe_pending_subscr))
									{
										// The Stripe Customer ID
										if (!empty($stripe_subscription->customer))
											$new__subscr_cid = $stripe_subscription->customer;
										elseif (!empty($stripe_intent_succeeded->customer))
											$new__subscr_cid = $stripe_intent_succeeded->customer;
										
										// Getting the subscription's ID may be a bit trickier.
										// If we just created the subscription, that's easy.
										if (!empty($stripe_subscription->id))
											$new__subscr_id = $stripe_subscription->id;
										//261203.0153 The signed Gateway Checkout restores the subscription ID; a PaymentIntent ID is not a subscription ID.
										elseif (!empty($post_vars['sub_id']))
											$new__subscr_id = $post_vars['sub_id'];
									}
								}

								if(!$global_response && $cost_calculations['total'] > 0 && empty($new__subscr_id))
									$global_response = array('response' => _x('The payment could not be completed. Please try again or contact Support.', 's2member-front', 's2member'), 'error' => TRUE); //260617 Do not activate paid Stripe subscriptions without confirmed payment/subscription status.

								//261206.0752 Verify the signed subscription and its original invoice before any membership upgrade or paid registration. Pending checkout recovery remains separate.
								if(!$global_response && $cost_calculations['total'] > 0 && empty($stripe_pending_subscr))
									if(!($verified_subscription_fulfillment = c_ws_plugin__s2member_pro_stripe_utilities::checkout_subscription_fulfillment((string)@$gateway_checkout_state['id'], (string)@$new__subscr_cid, (string)@$new__subscr_id)))
										$global_response = array('response' => _x('Your subscription payment could not be verified. Please reload this page or contact Support.', 's2member-front', 's2member'), 'error' => TRUE);

								if(!$global_response)
							{
								$old__subscr_gateway  = get_user_option('s2member_subscr_gateway');
								$old__subscr_id       = get_user_option('s2member_subscr_id');
								$old__subscr_baid     = get_user_option('s2member_subscr_baid');
								$old__subscr_cid      = get_user_option('s2member_subscr_cid');
								$old__ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars();
								$old__subscr_or_wp_id = c_ws_plugin__s2member_utils_users::get_user_subscr_or_wp_id(); //260407 Capture the old context before the simulated IPN updates the member's current profile.

								if(empty($new__subscr_cid)) $new__subscr_cid = strtoupper('free-'.uniqid());
								if(empty($new__subscr_id)) $new__subscr_id = strtoupper('free-'.uniqid());

								$ipn['txn_type']   = 'subscr_signup';
								$ipn = array_merge($ipn, c_ws_plugin__s2member_paypal_utilities::calendar_checkout_metadata($post_vars['attr'])); //261209.1734 Save the authenticated calendar offer with the purchase.
								$ipn['subscr_cid'] = $new__subscr_cid;
								$ipn['subscr_id']  = $new__subscr_id;
								$ipn['custom']     = $post_vars['attr']['custom'];

								$ipn['txn_cid'] = !empty($new__txn_cid) ? $new__txn_cid : $new__subscr_cid;
								$ipn['txn_id']  = !empty($new__txn_id) ? $new__txn_id : $new__subscr_id;

								$ipn['period1'] = $period1;
								$ipn['period3'] = $period3;

								$ipn['mc_amount1'] = $cost_calculations['trial_total'];
								$ipn['mc_amount3'] = $cost_calculations['total'];

								$ipn['mc_gross'] = preg_match('/^[1-9]/', $ipn['period1']) ? $ipn['mc_amount1'] : $ipn['mc_amount3'];

								$ipn['mc_currency'] = $cost_calculations['cur'];
								$ipn['tax']         = $cost_calculations['tax'];

								$ipn['recurring'] = ($post_vars['attr']['rr']) ? '1' : '';

								$ipn['payer_email'] = $user->user_email;
								$ipn['first_name']  = $post_vars['first_name'];
								$ipn['last_name']   = $post_vars['last_name'];

								$ipn['option_name1']      = 'Referencing Customer ID';
								$ipn['option_selection1'] = $old__subscr_or_wp_id;

								$ipn['option_name2']      = 'Customer IP Address';
								$ipn['option_selection2'] = c_ws_plugin__s2member_utils_ip::current();

								$ipn['item_name']   = $cost_calculations['desc'];
								$ipn['item_number'] = $post_vars['attr']['level_ccaps_eotper'];

								$ipn['s2member_paypal_proxy']     = 'stripe';
								$ipn['s2member_paypal_proxy_use'] = 'pro-emails';
								$ipn['s2member_paypal_proxy_use'] .= ($ipn['mc_gross'] > 0) ? ',subscr-signup-as-subscr-payment' : '';
								$ipn['s2member_paypal_proxy_coupon']       = array('coupon_code' => $cp_attr['_coupon_code'], 'full_coupon_code' => $cp_attr['_full_coupon_code'], 'affiliate_id' => $cp_attr['_coupon_affiliate_id']);
								$ipn['s2member_paypal_proxy_return_url']   = $post_vars['attr']['success'];

								//260619 Keep current access unchanged until Stripe confirms the first subscription payment.
								if(!empty($stripe_pending_subscr))
								{
									if(empty($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret']) && empty($GLOBALS['ws_plugin__s2member_pro_stripe']['seti_secret']))
										$stripe_pending_subscr_response = array('response' => _x('<strong>Thank you.</strong> Your payment is still pending. Your access will be updated once payment is confirmed, usually within a few minutes, but it can take up to 24 hours. Please do not submit the form again; contact support if access is not updated after 24 hours.', 's2member-front', 's2member'));

									if(c_ws_plugin__s2member_pro_stripe_utilities::store_pending_subscr_details($new__subscr_id, array('user_id' => $user_id, 'ipn' => $ipn, 'old_subscr_gateway' => $old__subscr_gateway, 'old_subscr_id' => $old__subscr_id, 'old_subscr_baid' => $old__subscr_baid, 'old_subscr_cid' => $old__subscr_cid, 'old_ipn_signup_vars' => $old__ipn_signup_vars, 'list_server_opt_in' => (bool)@$post_vars['custom_fields']['opt_in'], 'gateway_checkout_id' => (string)@$post_vars['gateway_checkout_id'])))
									{
										$global_response = $stripe_pending_subscr_response;
										if($gateway_checkout_state)
											c_ws_plugin__s2member_pro_stripe_utilities::update_gateway_checkout((string)$gateway_checkout_state['id'], array(), '', array('browser_response' => (string)$global_response['response']), 'pending_gateway');
									}
									else
									{
										//261203.0153 Never start browser confirmation when the durable pending membership could not be saved.
										unset($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'], $GLOBALS['ws_plugin__s2member_pro_stripe']['pi_payment_method'], $GLOBALS['ws_plugin__s2member_pro_stripe']['seti_secret']);
										c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Unable to store pending Stripe subscription details during existing-user checkout; attempting to cancel subscription.'), 'subscr_id' => $new__subscr_id, 'subscr_cid' => $new__subscr_cid, 'user_id' => $user_id));

										if(!empty($new__subscr_cid) && !empty($new__subscr_id))
											c_ws_plugin__s2member_pro_stripe_utilities::cancel_customer_subscription($new__subscr_cid, $new__subscr_id, FALSE);

										$global_response = array('response' => _x('<strong>Oops.</strong> A problem occurred while saving your pending payment details. Please contact Support for assistance.', 's2member-front', 's2member'), 'error' => TRUE);
									}
								}
								else
								{
									$pending_checkout_fulfilled_elsewhere = FALSE;
									$pending_checkout_processing_elsewhere = FALSE;
									$pending_checkout_processed = c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $user_id);
									if($pending_checkout_processed)
										$ipn['s2member_stripe_proxy_return_url'] = '';
									else
									{
										$ipn['s2member_stripe_proxy_return_url'] = trim(c_ws_plugin__s2member_pro_stripe_utilities::stripe_notify_body($ipn));
										//260924.2301 The synchronous IPN request can race a webhook that updates this user in another PHP request; clear stale metadata before checking which side fulfilled first.
										wp_cache_delete($user_id, 'user_meta');
										$pending_checkout_processed = c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $user_id);
									}
									$pending_checkout_replay_response = '';
									if(!empty($verified_subscription_fulfillment) && $ipn['s2member_stripe_proxy_return_url'] === '')
									{
										//261216.0725 A duplicate Notify can return while the webhook is still updating this member. Wait for the saved result before deciding whether checkout succeeded.
										$recovered_gateway_checkout_state = $gateway_checkout_state ? c_ws_plugin__s2member_pro_stripe_utilities::wait_for_gateway_checkout_fulfillment((string)$gateway_checkout_state['id']) : FALSE;
										if($recovered_gateway_checkout_state && $recovered_gateway_checkout_state['operation'] === 'subscription'
										   && (int)$recovered_gateway_checkout_state['user_id'] === (int)$user_id
										   && (string)@$recovered_gateway_checkout_state['gateway_ids']['subscription_id'] === (string)$new__subscr_id
										   && (string)@$recovered_gateway_checkout_state['gateway_ids']['customer_id'] === (string)$new__subscr_cid
										   && (empty($recovered_gateway_checkout_state['gateway_ids']['invoice_id']) || (string)$recovered_gateway_checkout_state['gateway_ids']['invoice_id'] === (string)$verified_subscription_fulfillment['invoice']->id)
										   && !empty($recovered_gateway_checkout_state['context']['browser_response']))
										{
											//261216.0725 Require the fresh membership association and replay the owner's result without repeating its checkout work.
											wp_cache_delete($user_id, 'user_meta');
											if(c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $user_id))
											{
												$pending_checkout_replay_response = (string)$recovered_gateway_checkout_state['context']['browser_response'];
												if(!empty($recovered_gateway_checkout_state['context']['redirect_url']))
													$gateway_checkout_redirect_url = (string)$recovered_gateway_checkout_state['context']['redirect_url'];
											}
										}

										$pending_checkout_processing_elsewhere = $pending_checkout_replay_response === '';
									}
									else if($pending_checkout_processed && $gateway_checkout_state)
									{
										//260925.0411 An empty duplicate IPN response means another request may own fulfillment; wait for its durable terminal state instead of completing from this request's stale checkout snapshot.
										if(empty($ipn['s2member_stripe_proxy_return_url']))
											$recovered_gateway_checkout_state = c_ws_plugin__s2member_pro_stripe_utilities::wait_for_gateway_checkout_fulfillment((string)$gateway_checkout_state['id']);
										else
											$recovered_gateway_checkout_state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$gateway_checkout_state['id']);

										if($recovered_gateway_checkout_state && (string)$recovered_gateway_checkout_state['fulfillment_status'] === 'fulfilled')
										{
											$pending_checkout_fulfilled_elsewhere = TRUE;
											if(!empty($recovered_gateway_checkout_state['context']['redirect_url']))
												$gateway_checkout_redirect_url = (string)$recovered_gateway_checkout_state['context']['redirect_url'];
										}
										else if(empty($ipn['s2member_stripe_proxy_return_url']))
											$pending_checkout_processing_elsewhere = TRUE;
									}

									if($pending_checkout_replay_response !== '')
										$global_response = array('response' => $pending_checkout_replay_response);
									else if($pending_checkout_processing_elsewhere)
										$global_response = array('response' => _x('<strong>Thank you.</strong> Your payment has been confirmed, but your account update is still processing. Access should be enabled shortly; please contact Support if it is not.', 's2member-front', 's2member'));
									else
									{
										if($pending_checkout_processed)
											c_ws_plugin__s2member_pro_stripe_utilities::delete_pending_subscr_details($new__subscr_id);

										//261206.0752 Record coverage only after the new subscription is associated with this member.
										if($pending_checkout_processed && !empty($verified_subscription_fulfillment)
										   && !c_ws_plugin__s2member_pro_stripe_utilities::record_subscription_invoice_access_through($user_id, $verified_subscription_fulfillment['invoice'], $new__subscr_id, $new__subscr_cid))
											c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array('subscription_id' => $new__subscr_id), time(), 'Unable to record subscription access-through.');

										//261206.0755 The first regular payment may also be the last (rrt=1). Do not wait for the renewal-only webhook branch.
										if($pending_checkout_processed && !empty($verified_subscription_fulfillment))
											c_ws_plugin__s2member_pro_stripe_notify_in::_maybe_end_subscription_after_payment($new__subscr_cid, $verified_subscription_fulfillment['subscription'], (string)$verified_subscription_fulfillment['invoice']->id);

										if(!empty($stripe_subscription_failed_charge_succeeded))
											update_user_option($user_id, 's2member_auto_eot_time', $start_time);

										//260924.2301 If webhook recovery already fulfilled this Gateway Checkout, it also handled old-subscription cancellation and list-server updates; do not repeat those side effects in the browser race loser.
										if(!$pending_checkout_fulfilled_elsewhere)
										{
											if($old__subscr_id && apply_filters("s2member_pro_cancels_old_rp_before_new_rp", ($old__subscr_id !== $new__subscr_id), get_defined_vars())) //260406
												c_ws_plugin__s2member_utilities::cancel_gateway_subscription($old__subscr_gateway, $old__subscr_id, $old__subscr_baid, $old__subscr_cid, $old__ipn_signup_vars); //260407

											c_ws_plugin__s2member_list_servers::process_list_servers_against_current_user((bool)@$post_vars['custom_fields']['opt_in'], TRUE, TRUE);
										}

										setcookie('s2member_tracking', ($s2member_tracking = c_ws_plugin__s2member_utils_encryption::encrypt($new__subscr_id)), time() + 31556926, COOKIEPATH, COOKIE_DOMAIN).
										setcookie('s2member_tracking', $s2member_tracking, time() + 31556926, SITECOOKIEPATH, COOKIE_DOMAIN).
										($_COOKIE['s2member_tracking'] = $s2member_tracking);

										$global_response = array('response' => sprintf(_x('<strong>Thank you.</strong> Your account has been updated :-)', 's2member-front', 's2member'), esc_attr(wp_login_url())));
										$gateway_checkout_fulfilled = TRUE;

										if(!$gateway_checkout_redirect_url)
											$gateway_checkout_redirect_url = c_ws_plugin__s2member_pro_stripe_utilities::gateway_checkout_success_redirect((string)@$ipn['s2member_stripe_proxy_return_url'], (string)@$post_vars['attr']['success'], (string)$global_response['response']);
									}
								}
							}
						}
						// Subscription, new user.
						else if($use_subscription && !is_user_logged_in()) // Create a new account.
						{
							$plan_attr         = $cp_attr; // For the subscription plan.
							$plan_attr['ta']   = $cost_calculations['trial_total'];
							$plan_attr['ra']   = $cost_calculations['total'];
							$plan_attr['desc'] = $cost_calculations['desc'];

							$period1    = c_ws_plugin__s2member_paypal_utilities::paypal_pro_period1($post_vars['attr']['tp'].' '.$post_vars['attr']['tt']);
							$period3    = c_ws_plugin__s2member_paypal_utilities::paypal_pro_period3($post_vars['attr']['rp'].' '.$post_vars['attr']['rt']);
							$start_time = ($post_vars['attr']['tp']) ? // If there's an Initial/Trial Period; start when it's over.
								c_ws_plugin__s2member_pro_stripe_utilities::start_time($period1) : // After Trial is over.
								c_ws_plugin__s2member_pro_stripe_utilities::start_time($period3); // Or next billing cycle.

							if(!$global_response)
								if($cost_calculations['total'] > 0)
								{
									// The flow in this block is a bit complicated.

									//261119.1845 Resume a successfully authenticated card from the signed checkout; Stripe's browser return may omit pm_id.
									$setup_card_resume = c_ws_plugin__s2member_pro_stripe_utilities::resume_authenticated_subscription_payment_method($post_vars, $gateway_checkout_state);
									if($setup_card_resume !== TRUE)
										$global_response = array('response' => $setup_card_resume, 'error' => TRUE);

									// First we check if we come from authorizing a payment, or setting up an intent
									// If we have an payment intent ID, maybe its requirement was resolved.
									if(!empty($post_vars['pi_id'])) {
										// Check status.
										$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_subscription_payment_intent_status($post_vars['pi_id'], $post_vars['sub_id'], '', (string)@$gateway_checkout_state['gateway_ids']['invoice_id']);
										// If we get an object, then the charge succeeded!
										if(is_object($handle_intent_status))
											$stripe_intent_succeeded = $handle_intent_status;
										else if(!empty($post_vars['sub_id']) && !empty($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret']))
										{
											//261129.0022 Resume the bound first-invoice challenge instead of replacing its payment method on replay. stripe.js needs sub_id to select handleCardPayment().
											$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'] = $post_vars['sub_id'];
											$global_response = $handle_intent_status;
										}
									}
									// If we have a setup intent ID, maybe its requirement was resolved.
									//261129.0022 A succeeded card SetupIntent must never override the first invoice's PaymentIntent result. Only check setup when there is no PaymentIntent.
									else if(!empty($post_vars['seti_id']) && !empty($post_vars['sub_id'])) {
										// Check status.
										$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_setup_intent_status($post_vars['seti_id']);
										// If we get an object, then the setup succeeded!
										if(is_object($handle_intent_status))
											$stripe_intent_succeeded = $handle_intent_status;
									}

									// If the above didn't succeed, and we have a payment method ID... 
									if(!$global_response && !isset($stripe_intent_succeeded) && !empty($post_vars['pm_id'])) {
										// Get the Customer object (create or retrieve).
										if(!is_object($stripe_customer = c_ws_plugin__s2member_pro_stripe_utilities::get_customer(0, $post_vars['email'], $post_vars['first_name'], $post_vars['last_name'], array(), $post_vars)))
											$global_response = array('response' => $stripe_customer, 'error' => TRUE);
										// Attach payment method to Customer if needed, or get existing one for this card.
										else if(!is_object($payment_method = c_ws_plugin__s2member_pro_stripe_utilities::attached_card_payment_method($stripe_customer->id, $post_vars['pm_id'])))
											$global_response = array('response' => $payment_method, 'error' => TRUE);

										if (!$global_response) {
											// If we have a Payment Intent ID, let's try to update it and handle it again,
											if(!empty($post_vars['pi_id'])) {
												//261203.0153 The invoice's default PaymentIntent is managed by Stripe Billing; select a replacement card in Stripe.js, not a server-side edit.
												$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_subscription_payment_intent_status($post_vars['pi_id'], $post_vars['sub_id'], $payment_method->id, (string)@$gateway_checkout_state['gateway_ids']['invoice_id']);
												if(is_object($handle_intent_status))
													$stripe_intent_succeeded = $handle_intent_status;
												else $global_response = $handle_intent_status;
											}
											// Or if we have a Setup Intent ID, let's try to update it and handle it again.
											//261119.1721 A pre-subscription SetupIntent only authenticates the card; it cannot satisfy purchase fulfillment or skip Subscription::create.
											elseif(!empty($post_vars['seti_id']) && !empty($post_vars['sub_id'])) {
												$stripe_intent = c_ws_plugin__s2member_pro_stripe_utilities::update_setup_intent($post_vars['seti_id'], array('payment_method'=>$payment_method->id));
												if(!is_object($stripe_intent))
													$global_response = array('response' => $stripe_intent, 'error' => TRUE);
												else {
													$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_setup_intent_status($post_vars['seti_id']);
													// If we get an object, then the setup succeeded!
													if(is_object($handle_intent_status))
														$stripe_intent_succeeded = $handle_intent_status;
												}
											}
										}

										// If we don't have successful intent object here, we create the subscription. 
										if(!$global_response && (empty($stripe_intent_succeeded) || !is_object($stripe_intent_succeeded))) {
											// Get the plan for the subscription.
											if(!is_object($stripe_plan = c_ws_plugin__s2member_pro_stripe_utilities::get_plan($plan_attr)))
												$global_response = array('response' => $stripe_plan, 'error' => TRUE);
											// And now we create the subscription.
											elseif(!is_object($stripe_subscription = c_ws_plugin__s2member_pro_stripe_utilities::create_customer_subscription($stripe_customer->id, $stripe_plan->id, array(), $post_vars, $cost_calculations)))
												$global_response = array('response' => $stripe_subscription, 'error' => TRUE);
											else {
												// Save the subscription ID to have it later for the user profile.
												$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'] = $stripe_subscription->id;

												// if I have a payment intent object, then handle it
												if(!empty($stripe_subscription->latest_invoice->payment_intent) && is_object($stripe_intent = $stripe_subscription->latest_invoice->payment_intent)) {
													//261203.0153 The first invoice authenticates and saves the selected card; never edit its Stripe-managed PaymentIntent.
													$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_subscription_payment_intent_status($stripe_intent->id, $stripe_subscription->id, (string)$post_vars['pm_id'], (string)$stripe_subscription->latest_invoice->id);
													if(is_object($handle_intent_status))
														$stripe_intent_succeeded = $handle_intent_status;
												}
												// else if I have a setup intent object, then handle it
												elseif(!empty($stripe_subscription->pending_setup_intent) && is_object($setup_intent = $stripe_subscription->pending_setup_intent)) {
													if(!empty($post_vars['pm_id']) && empty($setup_intent->payment_method)) {
														$setup_intent = c_ws_plugin__s2member_pro_stripe_utilities::update_setup_intent($setup_intent->id, array('payment_method' => $post_vars['pm_id']));
														if(!is_object($setup_intent))
															$global_response = array('response' => $setup_intent, 'error' => TRUE);
													}
													if(!$global_response) {
														$handle_intent_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_setup_intent_status($setup_intent->id);
														// If we get an object, then the setup succeeded!
														if(is_object($handle_intent_status))
															$stripe_intent_succeeded = $handle_intent_status;
													}
												}
												// So we just created the subscription, but didn't need an intent, probably trialing already.
												elseif($stripe_subscription->status == 'trialing' || $stripe_subscription->status == 'active')
													$subscription_good = true;
											}
										}
									}

									//260619 Keep first-payment subscriptions pending only for recoverable/in-progress Stripe intent statuses.
									if(!isset($stripe_intent_succeeded) && !empty($handle_intent_status) && is_array($handle_intent_status) && !empty($stripe_subscription->id)
									   && ((!empty($stripe_intent) && is_object($stripe_intent) && (!empty($handle_intent_status['pending']) || in_array((string)$stripe_intent->status, array('requires_action', 'processing'), TRUE)))
									       || (!empty($setup_intent) && is_object($setup_intent) && in_array((string)$setup_intent->status, array('requires_action', 'processing'), TRUE))))
									{
										$stripe_pending_subscr = TRUE;
										$stripe_pending_subscr_response = $handle_intent_status;
										$stripe_pending_subscr_response['pending'] = TRUE;
									}
									//260923.0111 A recoverable pending subscription must continue into its account/recovery setup instead of being consumed here as an ordinary intent error.
									if(!isset($stripe_intent_succeeded) && !empty($handle_intent_status) && is_array($handle_intent_status) && empty($stripe_pending_subscr))
										$global_response = $handle_intent_status;
									// If we got here, and we don't have a setup or payment intent, or method ID, ask for a card.
									else if(empty($stripe_pending_subscr) && empty($post_vars['seti_id']) && empty($post_vars['pi_id']) && empty($post_vars['pm_id']))
										$global_response = array('response' => _x('Please submit a card.', 's2member-front', 's2member'), 'error' => TRUE);
									// Or we have a successful payment intent charge, or a recoverable pending subscription.
									else if((isset($stripe_intent_succeeded) && is_object($stripe_intent_succeeded) && $stripe_intent_succeeded->status == 'succeeded') 
										|| (isset($subscription_good) && $subscription_good)
										|| !empty($stripe_pending_subscr))
									{
										// The Stripe Customer ID
										if (!empty($stripe_subscription->customer))
											$new__subscr_cid = $stripe_subscription->customer;
										elseif (!empty($stripe_intent_succeeded->customer))
											$new__subscr_cid = $stripe_intent_succeeded->customer;
										
										// Getting the subscription's ID may be a bit trickier.
										// If we just created the subscription, that's easy.
										if (!empty($stripe_subscription->id))
											$new__subscr_id = $stripe_subscription->id;
										//261203.0153 The signed Gateway Checkout restores the subscription ID; a PaymentIntent ID is not a subscription ID.
										elseif (!empty($post_vars['sub_id']))
											$new__subscr_id = $post_vars['sub_id'];
									}
								}

							if(!$global_response && $cost_calculations['total'] > 0 && empty($new__subscr_id))
								$global_response = array('response' => _x('The payment could not be completed. Please try again or contact Support.', 's2member-front', 's2member'), 'error' => TRUE); //260617 Do not activate paid Stripe subscriptions without confirmed payment/subscription status.

							//261206.0752 Verify the signed subscription and its original invoice before any membership upgrade or paid registration. Pending checkout recovery remains separate.
							if(!$global_response && $cost_calculations['total'] > 0 && empty($stripe_pending_subscr))
								if(!($verified_subscription_fulfillment = c_ws_plugin__s2member_pro_stripe_utilities::checkout_subscription_fulfillment((string)@$gateway_checkout_state['id'], (string)@$new__subscr_cid, (string)@$new__subscr_id)))
									$global_response = array('response' => _x('Your subscription payment could not be verified. Please reload this page or contact Support.', 's2member-front', 's2member'), 'error' => TRUE);

							if(!$global_response) // No errors thus far?
							{
								if(empty($new__subscr_cid)) $new__subscr_cid = strtoupper('free-'.uniqid());
								if(empty($new__subscr_id)) $new__subscr_id = strtoupper('free-'.uniqid());

								$ipn['txn_type']   = 'subscr_signup';
								$ipn = array_merge($ipn, c_ws_plugin__s2member_paypal_utilities::calendar_checkout_metadata($post_vars['attr'])); //261209.1734 Save the authenticated calendar offer with the purchase.
								$ipn['subscr_cid'] = $new__subscr_cid;
								$ipn['subscr_id']  = $new__subscr_id;
								$ipn['custom']     = $post_vars['attr']['custom'];

								$ipn['txn_cid'] = !empty($new__txn_cid) ? $new__txn_cid : $new__subscr_cid;
								$ipn['txn_id']  = !empty($new__txn_id) ? $new__txn_id : $new__subscr_id;

								$ipn['period1'] = $period1;
								$ipn['period3'] = $period3;

								$ipn['mc_amount1'] = $cost_calculations['trial_total'];
								$ipn['mc_amount3'] = $cost_calculations['total'];

								$ipn['mc_gross'] = preg_match('/^[1-9]/', $ipn['period1']) ? $ipn['mc_amount1'] : $ipn['mc_amount3'];

								$ipn['mc_currency'] = $cost_calculations['cur'];
								$ipn['tax']         = $cost_calculations['tax'];

								$ipn['recurring'] = ($post_vars['attr']['rr']) ? '1' : '';

								$ipn['payer_email'] = $post_vars['email'];
								$ipn['first_name']  = $post_vars['first_name'];
								$ipn['last_name']   = $post_vars['last_name'];

								$ipn['option_name1']      = 'Originating Domain';
								$ipn['option_selection1'] = $_SERVER['HTTP_HOST'];

								$ipn['option_name2']      = 'Customer IP Address';
								$ipn['option_selection2'] = c_ws_plugin__s2member_utils_ip::current();

								$ipn['item_name']   = $cost_calculations['desc'];
								$ipn['item_number'] = $post_vars['attr']['level_ccaps_eotper'];

								$ipn['s2member_paypal_proxy']     = 'stripe';
								$ipn['s2member_paypal_proxy_use'] = 'pro-emails';
								$ipn['s2member_paypal_proxy_use'] .= ($ipn['mc_gross'] > 0) ? ',subscr-signup-as-subscr-payment' : '';
								$ipn['s2member_paypal_proxy_coupon']       = array('coupon_code' => $cp_attr['_coupon_code'], 'full_coupon_code' => $cp_attr['_full_coupon_code'], 'affiliate_id' => $cp_attr['_coupon_affiliate_id']);
								$ipn['s2member_paypal_proxy_return_url']   = $post_vars['attr']['success'];

								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_user_pass1'] = @$post_vars['password1'];
								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_first_name'] = $post_vars['first_name'];
								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_last_name']  = $post_vars['last_name'];
								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_opt_in']     = @$post_vars['custom_fields']['opt_in'];

								if($GLOBALS['WS_PLUGIN__']['s2member']['o']['custom_reg_fields'])
									foreach(json_decode($GLOBALS['WS_PLUGIN__']['s2member']['o']['custom_reg_fields'], TRUE) as $field)
									{
										$field_var      = preg_replace('/[^a-z0-9]/i', '_', strtolower($field['id']));
										$field_id_class = preg_replace('/_/', '-', $field_var);

										if(isset($post_vars['custom_fields'][$field_var]))
											$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_'.$field_var]
												= $post_vars['custom_fields'][$field_var];
									}
								//260619 Create pending subscription accounts without paid access until Stripe confirms payment.
								if(!empty($stripe_pending_subscr))
								{
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_level']  = '0';
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_ccaps']  = '';
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_custom'] = $post_vars['attr']['custom'];
								}
								else
								{
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_subscr_gateway'] = 'stripe';
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_subscr_cid']     = $new__subscr_cid;
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_subscr_id']      = $new__subscr_id;
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_level']          = $post_vars['attr']['level'];
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_ccaps']          = $post_vars['attr']['ccaps'];
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_custom']         = $post_vars['attr']['custom'];
									@list ($level, $ccaps, $eotper) = preg_split('/\:/', $post_vars['attr']['level_ccaps_eotper'], 3);
									if(!empty($eotper)) $GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_auto_eot_time']
										= date('Y-m-d H:i:s', c_ws_plugin__s2member_utils_time::auto_eot_time('', '', '', $eotper));
								}

								$create_user['user_email'] = $post_vars['email']; // Copy this into a separate array for `wp_create_user()`.
								$create_user['user_login'] = $post_vars['username']; // Copy this into a separate array for `wp_create_user()`.
								$create_user['user_pass']  = c_ws_plugin__s2member_registrations::maybe_custom_pass($post_vars["password1"]);
								$has_custom_password       = !empty($post_vars['password1']) && $post_vars['password1'] === $create_user['user_pass'];
								$pending_checkout_user_id  = !empty($post_vars['_gateway_checkout_pending_user_id']) ? abs((int)$post_vars['_gateway_checkout_pending_user_id']) : 0;

								//261002.0228 Preserve pending-new-user-signup semantics through delayed Stripe fulfillment, including webhook recovery.
								if(!empty($stripe_pending_subscr) || $pending_checkout_user_id)
									$ipn['pending_new_user_signup'] = '1';

								//260924.2045 Reuse the account already bound to this signed pending checkout instead of creating it again; the browser remains a guest.
								if($pending_checkout_user_id)
									$new__user_id = $pending_checkout_user_id;
								else $new__user_id = (is_multisite() && ($new__user_id = c_ws_plugin__s2member_registrations::ms_create_existing_user($create_user['user_login'], $create_user['user_email'], $create_user['user_pass'])))
									? $new__user_id : wp_create_user($create_user['user_login'], $create_user['user_pass'], $create_user['user_email']);

								if($new__user_id && !is_wp_error($new__user_id))
								{
									if(!$pending_checkout_user_id)
									{
										update_user_option($new__user_id, 'default_password_nag', $has_custom_password ? FALSE : TRUE, TRUE);

										//261002.0228 Keep the pending account at Level 0, but let the admin New User email report the paid level/ccaps selected at checkout.
										if(!empty($stripe_pending_subscr))
											$GLOBALS['ws_plugin__s2member_new_user_notification_access'] = array('user_id' => (int)$new__user_id, 'level' => (int)$post_vars['attr']['level'], 'ccaps' => (string)$post_vars['attr']['ccaps']);

										if (version_compare(get_bloginfo("version"), "4.3.1", ">="))
											wp_new_user_notification($new__user_id, null, $has_custom_password ? "admin" : "both", $create_user['user_pass']);
										else if (version_compare(get_bloginfo("version"), "4.3", ">="))
											wp_new_user_notification($new__user_id, $has_custom_password ? "admin" : "both", $create_user['user_pass']);
										else wp_new_user_notification($new__user_id, $create_user['user_pass']);

										if(!empty($stripe_pending_subscr))
											unset($GLOBALS['ws_plugin__s2member_new_user_notification_access']);
									}

									if($pending_checkout_user_id && $gateway_checkout_state && array_key_exists('pending_user_has_custom_password', (array)$gateway_checkout_state['context']))
										$has_custom_password = !empty($gateway_checkout_state['context']['pending_user_has_custom_password']);

									// if(!empty($stripe_subscription_failed_charge_succeeded))
									// 	update_user_option($new__user_id, 's2member_auto_eot_time', $start_time);

									//260619 Keep new subscription accounts at Level 0 until Stripe confirms the first payment.
									if(!empty($stripe_pending_subscr))
									{
										$ipn['option_name1']      = 'Referencing Customer ID';
										$ipn['option_selection1'] = $new__user_id;

										if(empty($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret']) && empty($GLOBALS['ws_plugin__s2member_pro_stripe']['seti_secret']))
											$stripe_pending_subscr_response = array('response' => _x('<strong>Thank you.</strong> Your account has been created, but your payment is still pending. Paid access will be enabled once payment is confirmed, usually within a few minutes, but it can take up to 24 hours. Please do not submit the form again; contact support if access is not enabled after 24 hours.', 's2member-front', 's2member'));

										if(c_ws_plugin__s2member_pro_stripe_utilities::store_pending_subscr_details($new__subscr_id, array('user_id' => $new__user_id, 'ipn' => $ipn, 'gateway_checkout_id' => (string)@$post_vars['gateway_checkout_id'])))
										{
											$global_response = $stripe_pending_subscr_response;
											if($gateway_checkout_state)
											{
												//260924.2045 Bind the pending account to the durable checkout instead of silently authenticating the customer's browser as that account.
												$gateway_checkout_context = array('browser_response' => (string)$global_response['response'], 'pending_user_id' => (int)$new__user_id);
												if(!$pending_checkout_user_id)
													$gateway_checkout_context['pending_user_has_custom_password'] = $has_custom_password ? 1 : 0;
												//261003.0120 Persist only the normalized anti-spam pass record; provider tokens are single-use and must never enter delayed-checkout state.
												if(($antispam_pass = c_ws_plugin__s2member_pro_antispam::current_pass_record()))
													$gateway_checkout_context['antispam_pass'] = $antispam_pass;

												c_ws_plugin__s2member_pro_stripe_utilities::update_gateway_checkout((string)$gateway_checkout_state['id'], array(), '', $gateway_checkout_context, 'pending_gateway');
											}
										}
										else
										{
											//261203.0153 Never start browser confirmation when the durable pending membership could not be saved.
											unset($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'], $GLOBALS['ws_plugin__s2member_pro_stripe']['pi_payment_method'], $GLOBALS['ws_plugin__s2member_pro_stripe']['seti_secret']);
											c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Unable to store pending Stripe subscription details during new-user checkout; attempting to cancel subscription.'), 'subscr_id' => $new__subscr_id, 'subscr_cid' => $new__subscr_cid, 'user_id' => $new__user_id));

											if(!empty($new__subscr_cid) && !empty($new__subscr_id))
												c_ws_plugin__s2member_pro_stripe_utilities::cancel_customer_subscription($new__subscr_cid, $new__subscr_id, FALSE);

											$global_response = array('response' => _x('<strong>Oops.</strong> A problem occurred while saving your pending payment details. Please contact Support for assistance.', 's2member-front', 's2member'), 'error' => TRUE);
										}
									}
									else
									{
										//260924.2045 A returning guest continues against the account already bound to this checkout; refresh pending recovery data for the current Stripe subscription generation before fulfillment.
										if($pending_checkout_user_id && !c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $new__user_id))
										{
											$ipn['option_name1']      = 'Referencing Customer ID';
											$ipn['option_selection1'] = $new__user_id;

											if(!c_ws_plugin__s2member_pro_stripe_utilities::store_pending_subscr_details($new__subscr_id, array('user_id' => $new__user_id, 'ipn' => $ipn, 'gateway_checkout_id' => (string)@$post_vars['gateway_checkout_id'])))
											{
												//261002.0410 A Stripe webhook can fulfill and delete these pending details between our pre-check and storage verification; recover that completed checkout instead of showing a false resume error.
												wp_cache_delete($new__user_id, 'user_meta');
												if(!c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $new__user_id))
												{
													c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Unable to refresh pending Stripe subscription details while resuming a guest checkout.'), 'subscr_id' => $new__subscr_id, 'subscr_cid' => $new__subscr_cid, 'user_id' => $new__user_id));
													$global_response = array('response' => _x('<strong>Oops.</strong> A problem occurred while resuming your payment. Please contact Support for assistance.', 's2member-front', 's2member'), 'error' => TRUE);
												}
												else c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Pending Stripe subscription was fulfilled concurrently while resuming the guest checkout; recovering the completed result.'), 'subscr_id' => $new__subscr_id, 'subscr_cid' => $new__subscr_cid, 'user_id' => $new__user_id));
											}
										}

										if(!$global_response)
										{
											$pending_checkout_processing_elsewhere = FALSE;
											$pending_checkout_processed = c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $new__user_id);
											if($pending_checkout_processed)
												$ipn['s2member_stripe_proxy_return_url'] = '';
											else
											{
												$ipn['s2member_stripe_proxy_return_url'] = trim(c_ws_plugin__s2member_pro_stripe_utilities::stripe_notify_body($ipn));
												//260924.2239 The synchronous IPN request can update this user's metadata in another PHP request; clear this request's stale user-meta cache before checking fulfillment.
												wp_cache_delete($new__user_id, 'user_meta');
												$pending_checkout_processed = c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $new__user_id);
											}
											if($pending_checkout_processed && $gateway_checkout_state)
											{
												//260925.0411 When another request processed this pending subscription, wait for its terminal Gateway Checkout publication instead of trusting this request's cached checkout state.
												if(empty($ipn['s2member_stripe_proxy_return_url']))
												{
													//261008.0648 Give the guest SetupIntent webhook up to 10 seconds to publish fulfillment before reporting that the account update is still processing.
													$recovered_gateway_checkout_state = c_ws_plugin__s2member_pro_stripe_utilities::wait_for_gateway_checkout_fulfillment((string)$gateway_checkout_state['id'], 10000);
												}
												else
													$recovered_gateway_checkout_state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$gateway_checkout_state['id']);

												if($recovered_gateway_checkout_state && (string)$recovered_gateway_checkout_state['fulfillment_status'] === 'fulfilled')
												{
													if(!empty($recovered_gateway_checkout_state['context']['redirect_url']))
														$gateway_checkout_redirect_url = (string)$recovered_gateway_checkout_state['context']['redirect_url'];
												}
												else if(empty($ipn['s2member_stripe_proxy_return_url']))
													$pending_checkout_processing_elsewhere = TRUE;
											}

											if($pending_checkout_user_id && !$pending_checkout_processed)
											{
												//261216.0530 A duplicate Notify can return before the webhook updates this guest. An empty body alone cannot confirm fulfillment.
												if($gateway_checkout_state && !empty($verified_subscription_fulfillment) && $ipn['s2member_stripe_proxy_return_url'] === '')
												{
													$recovered_gateway_checkout_state = c_ws_plugin__s2member_pro_stripe_utilities::wait_for_gateway_checkout_fulfillment((string)$gateway_checkout_state['id'], 10000);
													if($recovered_gateway_checkout_state && $recovered_gateway_checkout_state['operation'] === 'subscription'
													   && (int)@$recovered_gateway_checkout_state['context']['pending_user_id'] === (int)$new__user_id
													   && (string)@$recovered_gateway_checkout_state['gateway_ids']['subscription_id'] === (string)$new__subscr_id
													   && (string)@$recovered_gateway_checkout_state['gateway_ids']['customer_id'] === (string)$new__subscr_cid
													   && (empty($recovered_gateway_checkout_state['gateway_ids']['invoice_id']) || (string)$recovered_gateway_checkout_state['gateway_ids']['invoice_id'] === (string)$verified_subscription_fulfillment['invoice']->id)
													   && !empty($recovered_gateway_checkout_state['context']['browser_response']))
													{
														//261216.0530 Replay only the published browser result. The webhook owns fulfillment and its subscription side effects.
														wp_cache_delete($new__user_id, 'user_meta');
														if(c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_processed($new__subscr_id, $new__user_id))
														{
															$global_response = array('response' => (string)$recovered_gateway_checkout_state['context']['browser_response']);
															if(!empty($recovered_gateway_checkout_state['context']['redirect_url']))
																$gateway_checkout_redirect_url = (string)$recovered_gateway_checkout_state['context']['redirect_url'];
														}
													}
												}
												if(!$global_response)
												{
													//260924.2050 Stripe succeeded, but local fulfillment has not converged yet; keep the durable checkout pending so the webhook can finish it safely.
													$global_response = array('response' => _x('<strong>Thank you.</strong> Your payment has been confirmed, but your account update is still processing. Access should be enabled shortly; please contact Support if it is not.', 's2member-front', 's2member'));
													if($gateway_checkout_state)
														c_ws_plugin__s2member_pro_stripe_utilities::update_gateway_checkout((string)$gateway_checkout_state['id'], array(), '', array('browser_response' => (string)$global_response['response']), 'pending_gateway');
												}
											}
											else if($pending_checkout_processing_elsewhere)
												$global_response = array('response' => _x('<strong>Thank you.</strong> Your payment has been confirmed, but your account update is still processing. Access should be enabled shortly; please contact Support if it is not.', 's2member-front', 's2member'));
											else
											{
												if($pending_checkout_processed)
													c_ws_plugin__s2member_pro_stripe_utilities::delete_pending_subscr_details($new__subscr_id);

												//261206.0752 Record coverage only after the new subscription is associated with this member.
												if($pending_checkout_processed && !empty($verified_subscription_fulfillment)
												   && !c_ws_plugin__s2member_pro_stripe_utilities::record_subscription_invoice_access_through($new__user_id, $verified_subscription_fulfillment['invoice'], $new__subscr_id, $new__subscr_cid))
													c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array('subscription_id' => $new__subscr_id), time(), 'Unable to record subscription access-through.');

												//261206.0755 The first regular payment may also be the last (rrt=1). Do not wait for the renewal-only webhook branch.
												if($pending_checkout_processed && !empty($verified_subscription_fulfillment))
													c_ws_plugin__s2member_pro_stripe_notify_in::_maybe_end_subscription_after_payment($new__subscr_cid, $verified_subscription_fulfillment['subscription'], (string)$verified_subscription_fulfillment['invoice']->id);

												setcookie('s2member_tracking', ($s2member_tracking = c_ws_plugin__s2member_utils_encryption::encrypt($new__subscr_id)), time() + 31556926, COOKIEPATH, COOKIE_DOMAIN).
												setcookie('s2member_tracking', $s2member_tracking, time() + 31556926, SITECOOKIEPATH, COOKIE_DOMAIN).
												($_COOKIE['s2member_tracking'] = $s2member_tracking);

												if($has_custom_password)
													$global_response = array('response' => sprintf(_x('<strong>Thank you.</strong> Your account has been approved.<br />&mdash; Please <a href="%s" rel="nofollow">log in</a>.', 's2member-front', 's2member'), esc_attr(wp_login_url())));
												else $global_response = array('response' => _x('<strong>Thank you.</strong> Your account has been approved.<br />&mdash; You\'ll receive an email momentarily.', 's2member-front', 's2member'));
												$gateway_checkout_fulfilled = TRUE;

												if(!$gateway_checkout_redirect_url)
													$gateway_checkout_redirect_url = c_ws_plugin__s2member_pro_stripe_utilities::gateway_checkout_success_redirect((string)@$ipn['s2member_stripe_proxy_return_url'], (string)@$post_vars['attr']['success'], (string)$global_response['response']);
											}
										}
									}
								}
								else // Else, an error reponse should be given.
								{
									//260619 Do not proxy pending subscription IPNs when the local user was not created.
									if(empty($stripe_pending_subscr))
										c_ws_plugin__s2member_pro_stripe_utilities::stripe_notify_body($ipn);
									else
									{
										c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Local user creation failed during pending Stripe subscription checkout; attempting to cancel subscription.'), 'subscr_id' => $new__subscr_id, 'subscr_cid' => $new__subscr_cid));

										if(!empty($new__subscr_cid) && !empty($new__subscr_id))
											c_ws_plugin__s2member_pro_stripe_utilities::cancel_customer_subscription($new__subscr_cid, $new__subscr_id, FALSE);
									}

									$global_response = array('response' => _x('<strong>Oops.</strong> A slight problem. Please contact Support for assistance.', 's2member-front', 's2member'), 'error' => TRUE);
								}
							}
						}
						// Buy-now, existing user.
						else if(!$use_subscription && is_user_logged_in() && is_object($user = wp_get_current_user()) && ($user_id = $user->ID))
						{
							update_user_meta($user_id, 'first_name', $post_vars['first_name']);
							update_user_meta($user_id, 'last_name', $post_vars['last_name']);

							if(!$global_response)
								if($cost_calculations['total'] > 0)
								{
									// The flow in this block is a bit complicated.

									// If we have an intent ID, the some intent requirement was solved.
									if(!empty($post_vars['pi_id'])) {
										// Check status.
										$handle_pi_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_payment_intent_status($post_vars['pi_id']);
										// If we get an object, then the charge succeeded!
										if(is_object($handle_pi_status))
											$stripe_intent_succeeded = $handle_pi_status;
									}

									// If the above didn't succeed, and we have a payment method ID.
									if(!isset($stripe_intent_succeeded) && !empty($post_vars['pm_id'])) {
										// Get the Customer object (create or retrieve).
										if(!is_object($stripe_customer = c_ws_plugin__s2member_pro_stripe_utilities::get_customer($user_id, $user->user_email, $post_vars['first_name'], $post_vars['last_name'], array(), $post_vars)))
											$global_response = array('response' => $stripe_customer, 'error' => TRUE);

										// Attach payment method to Customer if needed, or get existing one for this card.
										else if(!is_object($payment_method = c_ws_plugin__s2member_pro_stripe_utilities::attached_card_payment_method($stripe_customer->id, $post_vars['pm_id'])))
											$global_response = array('response' => $payment_method, 'error' => TRUE);

										if (!$global_response) {
											//260828.2016 Once a checkout has a PaymentIntent, an update failure must remain an error; silently creating another intent here can turn a retry into another charge.
											if(!empty($post_vars['pi_id']))
												$stripe_intent = c_ws_plugin__s2member_pro_stripe_utilities::update_payment_intent($post_vars['pi_id'], array('payment_method'=>$payment_method->id));
											else
												$stripe_intent = c_ws_plugin__s2member_pro_stripe_utilities::create_payment_intent($stripe_customer->id, $payment_method->id, $cost_calculations['total'], $cost_calculations['cur'], $cost_calculations['desc'], array(), $post_vars, $cost_calculations);
											if(!is_object($stripe_intent))
												$global_response = array('response' => $stripe_intent, 'error' => TRUE);
											// Let's see now what the status for this intent is.
											// If we get an object, then the charge succeeded!
											else if(is_object($handle_pi_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_payment_intent_status($stripe_intent->id)))
												$stripe_intent_succeeded = $handle_pi_status;
										}
									}

									// If status didn't succeed, let's get the response with the status requirement.
									if(!isset($stripe_intent_succeeded) && !empty($handle_pi_status) && is_array($handle_pi_status))
										$global_response = $handle_pi_status;

									// If we got here, maybe we don't have a payment intent or method ID, ask for card.
									else if(empty($post_vars['pi_id']) && empty($post_vars['pm_id']))
										$global_response = array('response' => _x('Please submit a card.', 's2member-front', 's2member'), 'error' => TRUE);

									// Rejoice! We have a successful payment intent charge.
									else if(isset($stripe_intent_succeeded) && is_object($stripe_intent_succeeded) && $stripe_intent_succeeded->status == 'succeeded')
									{
										$new__txn_cid = $stripe_intent_succeeded->customer;
										$new__txn_id  = $stripe_intent_succeeded->id;
									}
								}
							if(!$global_response)
							{
								$old__subscr_gateway  = get_user_option('s2member_subscr_gateway');
								$old__subscr_id       = get_user_option('s2member_subscr_id');
								$old__subscr_baid     = get_user_option('s2member_subscr_baid');
								$old__subscr_cid      = get_user_option('s2member_subscr_cid');
								$old__ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars();
								$old__subscr_or_wp_id = c_ws_plugin__s2member_utils_users::get_user_subscr_or_wp_id(); //260407 Capture the old context before the simulated IPN updates the member's current profile.

								if(empty($new__txn_cid)) $new__txn_cid = strtoupper('free-'.uniqid());
								if(empty($new__txn_id)) $new__txn_id = strtoupper('free-'.uniqid());

								$ipn['txn_type'] = 'web_accept';
								$ipn = array_merge($ipn, c_ws_plugin__s2member_paypal_utilities::calendar_checkout_metadata($post_vars['attr'])); //261209.1734 Save the authenticated calendar offer with the purchase.
								$ipn['txn_cid']  = $new__txn_cid;
								$ipn['txn_id']   = $new__txn_id;
								$ipn['custom']   = $post_vars['attr']['custom'];

								$ipn['mc_gross']    = $cost_calculations['total'];
								$ipn['mc_currency'] = $cost_calculations['cur'];
								$ipn['tax']         = $cost_calculations['tax'];

								$ipn['payer_email'] = $user->user_email;
								$ipn['first_name']  = $post_vars['first_name'];
								$ipn['last_name']   = $post_vars['last_name'];

								$ipn['option_name1']      = 'Referencing Customer ID';
								$ipn['option_selection1'] = $old__subscr_or_wp_id;

								$ipn['option_name2']      = 'Customer IP Address';
								$ipn['option_selection2'] = c_ws_plugin__s2member_utils_ip::current();

								$ipn['item_name']   = $cost_calculations['desc'];
								$ipn['item_number'] = $post_vars['attr']['level_ccaps_eotper'];

								$ipn['s2member_paypal_proxy']              = 'stripe';
								$ipn['s2member_paypal_proxy_use']          = 'pro-emails';
								$ipn['s2member_paypal_proxy_coupon']       = array('coupon_code' => $cp_attr['_coupon_code'], 'full_coupon_code' => $cp_attr['_full_coupon_code'], 'affiliate_id' => $cp_attr['_coupon_affiliate_id']);
								$ipn['s2member_paypal_proxy_return_url']   = $post_vars['attr']['success'];

								$ipn['s2member_stripe_proxy_return_url'] = trim(c_ws_plugin__s2member_pro_stripe_utilities::stripe_notify_body($ipn));

								//260918 Buy-now checkouts use a transaction ID, not a new subscription ID; preserve the 260406 self-cancellation guard using the identifier created in this branch.
								if(!$is_independent_ccaps_sale) // Independent?
									if($old__subscr_id && apply_filters("s2member_pro_cancels_old_rp_before_new_rp", ($old__subscr_id !== $new__txn_id), get_defined_vars())) //260406
										c_ws_plugin__s2member_utilities::cancel_gateway_subscription($old__subscr_gateway, $old__subscr_id, $old__subscr_baid, $old__subscr_cid, $old__ipn_signup_vars); //260407

								c_ws_plugin__s2member_list_servers::process_list_servers_against_current_user((bool)@$post_vars['custom_fields']['opt_in'], TRUE, TRUE);

								setcookie('s2member_tracking', ($s2member_tracking = c_ws_plugin__s2member_utils_encryption::encrypt($new__txn_id)), time() + 31556926, COOKIEPATH, COOKIE_DOMAIN).
								setcookie('s2member_tracking', $s2member_tracking, time() + 31556926, SITECOOKIEPATH, COOKIE_DOMAIN).
								($_COOKIE['s2member_tracking'] = $s2member_tracking);

								$global_response = array('response' => sprintf(_x('<strong>Thank you.</strong> Your account has been updated :-)', 's2member-front', 's2member'), esc_attr(wp_login_url())));
								$gateway_checkout_fulfilled = TRUE;

								if($post_vars['attr']['success']
								   && substr($ipn['s2member_stripe_proxy_return_url'], 0, 2) === substr($post_vars['attr']['success'], 0, 2)
								   && ($custom_success_url = str_ireplace(array('%%s_response%%', '%%response%%'), array(urlencode(c_ws_plugin__s2member_utils_encryption::encrypt($global_response['response'])), urlencode($global_response['response'])), $ipn['s2member_stripe_proxy_return_url']))
								   && ($custom_success_url = trim(preg_replace('/%%(.+?)%%/i', '', $custom_success_url)))
								) $gateway_checkout_redirect_url = c_ws_plugin__s2member_utils_urls::add_s2member_sig($custom_success_url, 's2p-v');
							}
						}
						// Buy-now, new user.
						else if(!$use_subscription && !is_user_logged_in()) // Create a new account.
						{
							if(!$global_response)
								if($cost_calculations['total'] > 0)
								{
									// The flow in this block is a bit complicated.

									// If we have an intent ID, the some intent requirement was solved.
									if(!empty($post_vars['pi_id'])) {
										// Check status.
										$handle_pi_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_payment_intent_status($post_vars['pi_id']);
										// If we get an object, then the charge succeeded!
										if(is_object($handle_pi_status))
											$stripe_intent_succeeded = $handle_pi_status;
									}

									// If the above didn't succeed, and we have a payment method ID.
									if(!isset($stripe_intent_succeeded) && !empty($post_vars['pm_id'])) {
										// Get the Customer object (create or retrieve).
										if(!is_object($stripe_customer = c_ws_plugin__s2member_pro_stripe_utilities::get_customer(0, $post_vars['email'], $post_vars['first_name'], $post_vars['last_name'], array(), $post_vars)))
											$global_response = array('response' => $stripe_customer, 'error' => TRUE);

										// Attach payment method to Customer if needed, or get existing one for this card.
										else if(!is_object($payment_method = c_ws_plugin__s2member_pro_stripe_utilities::attached_card_payment_method($stripe_customer->id, $post_vars['pm_id'])))
											$global_response = array('response' => $payment_method, 'error' => TRUE);

										if (!$global_response) {
											//260828.2016 Once a checkout has a PaymentIntent, an update failure must remain an error; silently creating another intent here can turn a retry into another charge.
											if(!empty($post_vars['pi_id']))
												$stripe_intent = c_ws_plugin__s2member_pro_stripe_utilities::update_payment_intent($post_vars['pi_id'], array('payment_method'=>$payment_method->id));
											else
												$stripe_intent = c_ws_plugin__s2member_pro_stripe_utilities::create_payment_intent($stripe_customer->id, $payment_method->id, $cost_calculations['total'], $cost_calculations['cur'], $cost_calculations['desc'], array(), $post_vars, $cost_calculations);
											if(!is_object($stripe_intent))
												$global_response = array('response' => $stripe_intent, 'error' => TRUE);
											// Let's see now what the status for this intent is.
											// If we get an object, then the charge succeeded!
											else if(is_object($handle_pi_status = c_ws_plugin__s2member_pro_stripe_utilities::handle_payment_intent_status($stripe_intent->id)))
												$stripe_intent_succeeded = $handle_pi_status;
										}
									}

									// If status didn't succeed, let's get the response with the status requirement.
									if(!isset($stripe_intent_succeeded) && !empty($handle_pi_status) && is_array($handle_pi_status))
									{
										//260925.2349 Preserve the validated new-user account before one-time 3DS; the browser remains a guest and resumes through durable Gateway Checkout ownership.
										if(!empty($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret']))
										{
											$stripe_pending_payment = TRUE;
											$stripe_pending_payment_response = $handle_pi_status;
											$stripe_pending_payment_response['pending'] = TRUE;
										}
										else $global_response = $handle_pi_status;
									}

									// If we got here, maybe we don't have a payment intent or method ID, ask for card.
									else if(empty($post_vars['pi_id']) && empty($post_vars['pm_id']))
										$global_response = array('response' => _x('Please submit a card.', 's2member-front', 's2member'), 'error' => TRUE);

									// Rejoice! We have a successful payment intent charge.
									else if(isset($stripe_intent_succeeded) && is_object($stripe_intent_succeeded) && $stripe_intent_succeeded->status == 'succeeded')
									{
										$new__txn_cid = $stripe_intent_succeeded->customer;
										$new__txn_id  = $stripe_intent_succeeded->id;
									}
								}
							if(!$global_response)
							{
								if(empty($new__txn_cid)) $new__txn_cid = strtoupper('free-'.uniqid());
								if(empty($new__txn_id)) $new__txn_id = strtoupper('free-'.uniqid());

								$ipn['txn_type'] = 'web_accept';
								$ipn = array_merge($ipn, c_ws_plugin__s2member_paypal_utilities::calendar_checkout_metadata($post_vars['attr'])); //261209.1734 Save the authenticated calendar offer with the purchase.
								$ipn['txn_cid']  = $new__txn_cid;
								$ipn['txn_id']   = $new__txn_id;
								$ipn['custom']   = $post_vars['attr']['custom'];

								$ipn['mc_gross']    = $cost_calculations['total'];
								$ipn['mc_currency'] = $cost_calculations['cur'];
								$ipn['tax']         = $cost_calculations['tax'];

								$ipn['payer_email'] = $post_vars['email'];
								$ipn['first_name']  = $post_vars['first_name'];
								$ipn['last_name']   = $post_vars['last_name'];

								$ipn['option_name1']      = 'Originating Domain';
								$ipn['option_selection1'] = $_SERVER['HTTP_HOST'];

								$ipn['option_name2']      = 'Customer IP Address';
								$ipn['option_selection2'] = c_ws_plugin__s2member_utils_ip::current();

								$ipn['item_name']   = $cost_calculations['desc'];
								$ipn['item_number'] = $post_vars['attr']['level_ccaps_eotper'];

								$ipn['s2member_paypal_proxy']              = 'stripe';
								$ipn['s2member_paypal_proxy_use']          = 'pro-emails';
								$ipn['s2member_paypal_proxy_coupon']       = array('coupon_code' => $cp_attr['_coupon_code'], 'full_coupon_code' => $cp_attr['_full_coupon_code'], 'affiliate_id' => $cp_attr['_coupon_affiliate_id']);
								$ipn['s2member_paypal_proxy_return_url']   = $post_vars['attr']['success'];

								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_user_pass1'] = @$post_vars['password1'];
								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_first_name'] = $post_vars['first_name'];
								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_last_name']  = $post_vars['last_name'];
								$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_opt_in']     = @$post_vars['custom_fields']['opt_in'];

								if($GLOBALS['WS_PLUGIN__']['s2member']['o']['custom_reg_fields'])
									foreach(json_decode($GLOBALS['WS_PLUGIN__']['s2member']['o']['custom_reg_fields'], TRUE) as $field)
									{
										$field_var      = preg_replace('/[^a-z0-9]/i', '_', strtolower($field['id']));
										$field_id_class = preg_replace('/_/', '-', $field_var);

										if(isset($post_vars['custom_fields'][$field_var]))
											$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_'.$field_var]
												= $post_vars['custom_fields'][$field_var];
									}
								//260925.2349 Create one-time SCA accounts at Level 0 until Stripe confirms the PaymentIntent; final fulfillment upgrades the same durable guest-owned account.
								if(!empty($stripe_pending_payment))
								{
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_level']  = '0';
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_ccaps']  = '';
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_custom'] = $post_vars['attr']['custom'];
								}
								else
								{
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_subscr_gateway'] = 'stripe';
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_subscr_cid']     = $new__txn_cid;
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_subscr_id']      = $new__txn_id;
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_level']          = $post_vars['attr']['level'];
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_ccaps']          = $post_vars['attr']['ccaps'];
									$GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_custom']         = $post_vars['attr']['custom'];
									@list ($level, $ccaps, $eotper) = preg_split('/\:/', $post_vars['attr']['level_ccaps_eotper'], 3);
									if(!empty($eotper)) $GLOBALS['ws_plugin__s2member_registration_vars']['ws_plugin__s2member_custom_reg_field_s2member_auto_eot_time']
										= date('Y-m-d H:i:s', c_ws_plugin__s2member_utils_time::auto_eot_time('', '', '', $eotper));
								}

								$create_user['user_email'] = $post_vars['email']; // Copy this into a separate array for `wp_create_user()`.
								$create_user['user_login'] = $post_vars['username']; // Copy this into a separate array for `wp_create_user()`.
								$create_user['user_pass']  = c_ws_plugin__s2member_registrations::maybe_custom_pass($post_vars["password1"]);
								$has_custom_password       = !empty($post_vars['password1']) && $post_vars['password1'] === $create_user['user_pass'];
								$pending_checkout_user_id  = !empty($post_vars['_gateway_checkout_pending_user_id']) ? abs((int)$post_vars['_gateway_checkout_pending_user_id']) : 0;

								//261002.0228 Preserve pending-new-user-signup semantics when one-time SCA resumes against its durable Level-0 account.
								if(!empty($stripe_pending_payment) || $pending_checkout_user_id)
									$ipn['pending_new_user_signup'] = '1';

								//260925.2349 Reuse the Level-0 account bound to this signed one-time SCA checkout; never authenticate the guest browser merely to preserve the password across 3DS.
								if($pending_checkout_user_id)
									$new__user_id = $pending_checkout_user_id;
								else $new__user_id = (is_multisite() && ($new__user_id = c_ws_plugin__s2member_registrations::ms_create_existing_user($create_user['user_login'], $create_user['user_email'], $create_user['user_pass'])))
									? $new__user_id : wp_create_user($create_user['user_login'], $create_user['user_pass'], $create_user['user_email']);

								if($new__user_id && !is_wp_error($new__user_id))
								{
									if(!$pending_checkout_user_id)
									{
										update_user_option($new__user_id, 'default_password_nag', $has_custom_password ? FALSE : TRUE, TRUE);

										//261002.0228 Keep the pending account at Level 0, but let the admin New User email report the paid level/ccaps selected at checkout.
										if(!empty($stripe_pending_payment))
											$GLOBALS['ws_plugin__s2member_new_user_notification_access'] = array('user_id' => (int)$new__user_id, 'level' => (int)$post_vars['attr']['level'], 'ccaps' => (string)$post_vars['attr']['ccaps']);

										if (version_compare(get_bloginfo("version"), "4.3.1", ">="))
											wp_new_user_notification($new__user_id, null, $has_custom_password ? "admin" : "both", $create_user['user_pass']);
										else if (version_compare(get_bloginfo("version"), "4.3", ">="))
											wp_new_user_notification($new__user_id, $has_custom_password ? "admin" : "both", $create_user['user_pass']);
										else wp_new_user_notification($new__user_id, $create_user['user_pass']);

										if(!empty($stripe_pending_payment))
											unset($GLOBALS['ws_plugin__s2member_new_user_notification_access']);
									}

									if($pending_checkout_user_id && $gateway_checkout_state && array_key_exists('pending_user_has_custom_password', (array)$gateway_checkout_state['context']))
										$has_custom_password = !empty($gateway_checkout_state['context']['pending_user_has_custom_password']);

									if(!empty($stripe_pending_payment))
									{
										$global_response = $stripe_pending_payment_response;
										if($gateway_checkout_state)
										{
											$gateway_checkout_context = array('browser_response' => (string)$global_response['response'], 'pending_user_id' => (int)$new__user_id);
											if(!$pending_checkout_user_id)
												$gateway_checkout_context['pending_user_has_custom_password'] = $has_custom_password ? 1 : 0;
											//261003.0120 Persist only the normalized anti-spam pass record; provider tokens are single-use and must never enter delayed-checkout state.
											if(($antispam_pass = c_ws_plugin__s2member_pro_antispam::current_pass_record()))
												$gateway_checkout_context['antispam_pass'] = $antispam_pass;

											c_ws_plugin__s2member_pro_stripe_utilities::update_gateway_checkout((string)$gateway_checkout_state['id'], array(), '', $gateway_checkout_context, 'pending_gateway');
										}
									}
									else
									{
										if($pending_checkout_user_id)
										{
											$ipn['option_name1']      = 'Referencing Customer ID';
											$ipn['option_selection1'] = $new__user_id;
										}

										$ipn['s2member_stripe_proxy_return_url'] = trim(c_ws_plugin__s2member_pro_stripe_utilities::stripe_notify_body($ipn));

										setcookie('s2member_tracking', ($s2member_tracking = c_ws_plugin__s2member_utils_encryption::encrypt($new__txn_id)), time() + 31556926, COOKIEPATH, COOKIE_DOMAIN).
										setcookie('s2member_tracking', $s2member_tracking, time() + 31556926, SITECOOKIEPATH, COOKIE_DOMAIN).
										($_COOKIE['s2member_tracking'] = $s2member_tracking);

										if($has_custom_password)
											$global_response = array('response' => sprintf(_x('<strong>Thank you.</strong> Your account has been approved.<br />&mdash; Please <a href="%s" rel="nofollow">log in</a>.', 's2member-front', 's2member'), esc_attr(wp_login_url())));
										else $global_response = array('response' => _x('<strong>Thank you.</strong> Your account has been approved.<br />&mdash; You\'ll receive an email momentarily.', 's2member-front', 's2member'));
										$gateway_checkout_fulfilled = TRUE;

										if($post_vars['attr']['success'] && substr($ipn['s2member_stripe_proxy_return_url'], 0, 2) === substr($post_vars['attr']['success'], 0, 2)
										   && ($custom_success_url = str_ireplace(array('%%s_response%%', '%%response%%'), array(urlencode(c_ws_plugin__s2member_utils_encryption::encrypt($global_response['response'])), urlencode($global_response['response'])), $ipn['s2member_stripe_proxy_return_url']))
										   && ($custom_success_url = trim(preg_replace('/%%(.+?)%%/i', '', $custom_success_url)))
										) $gateway_checkout_redirect_url = c_ws_plugin__s2member_utils_urls::add_s2member_sig($custom_success_url, 's2p-v');
									}
								}
								else // Else, an error reponse should be given.
								{
									//260925.2349 Never send a synthetic web_accept while one-time 3DS is still pending; no successful payment exists yet.
									if(empty($stripe_pending_payment))
										c_ws_plugin__s2member_pro_stripe_utilities::stripe_notify_body($ipn);

									$global_response = array('response' => _x('<strong>Oops.</strong> A slight problem. Please contact Support for assistance.', 's2member-front', 's2member'), 'error' => TRUE);
								}
							}
						}
						else $global_response = array('response' => _x('<strong>Unknown error.</strong> Please contact Support for assistance.', 's2member-front', 's2member'), 'error' => TRUE);
					}
					else // Input form field validation errors.
						$global_response = $form_submission_validation_errors;
				}

				//261203.0153 A new invoice confirmation can charge a card; render it only after the exact pending membership and checkout were durably saved.
				if(!empty($use_subscription) && !empty($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_payment_method']))
				{
					$confirmation_state = $gateway_checkout_state ? c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$gateway_checkout_state['id']) : FALSE;
					$confirmation_sub_id = (string)@$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'];
					$confirmation_secret_parts = explode('_secret_', (string)@$GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'], 2);
					$confirmation_details = $confirmation_sub_id ? c_ws_plugin__s2member_pro_stripe_utilities::get_pending_subscr_details($confirmation_sub_id) : FALSE;
					if(!$confirmation_state || $confirmation_state['fulfillment_status'] !== 'pending_gateway' || !$confirmation_details
					   || empty($confirmation_state['gateway_ids']['invoice_id']) || empty($confirmation_details['invoice_id'])
					   || (string)$confirmation_state['gateway_ids']['invoice_id'] !== (string)$confirmation_details['invoice_id']
					   || (string)@$confirmation_details['gateway_checkout_id'] !== (string)$confirmation_state['id']
					   || (string)@$confirmation_state['gateway_ids']['subscription_id'] !== $confirmation_sub_id
					   || count($confirmation_secret_parts) !== 2 || (string)@$confirmation_state['gateway_ids']['payment_intent_id'] !== $confirmation_secret_parts[0])
					{
						unset($GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'], $GLOBALS['ws_plugin__s2member_pro_stripe']['pi_payment_method']);
						$global_response = array('response' => _x('Unable to save your payment checkout. Please contact Support.', 's2member-front', 's2member'), 'error' => TRUE);
					}
				}

				if($gateway_checkout_state && $gateway_checkout_fulfilled && !empty($global_response['response']) && empty($global_response['error']))
				{
					$gateway_checkout_context = array('browser_response' => (string)$global_response['response']);
					if($gateway_checkout_redirect_url)
						$gateway_checkout_context['redirect_url'] = (string)$gateway_checkout_redirect_url;

					//260830.0408 Persist the completed browser result before releasing the processing lock, so a lost success response can be recovered without repeating checkout fulfillment.
					if(!c_ws_plugin__s2member_pro_stripe_utilities::update_gateway_checkout((string)$gateway_checkout_state['id'], array(), '', $gateway_checkout_context, 'fulfilled'))
						c_ws_plugin__s2member_pro_stripe_utilities::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Unable to mark a successful Stripe Gateway Checkout as fulfilled.'), 'gateway_checkout_id' => (string)$gateway_checkout_state['id']));
				}

				if($gateway_checkout_lock && $gateway_checkout_state)
					c_ws_plugin__s2member_gateway_checkouts::processing_unlock((string)$gateway_checkout_state['id'], $gateway_checkout_lock);

				if($gateway_checkout_redirect_url)
					wp_redirect($gateway_checkout_redirect_url).exit();
			}
		}
	}
}
