<?php
// @codingStandardsIgnoreFile
/**
 * Stripe Silent Post *(aka: IPN)* (inner processing routines).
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
	exit ('Do not access this file directly.');

if(!class_exists('c_ws_plugin__s2member_pro_stripe_notify_in'))
{
	/**
	 * Stripe Silent Post *(aka: IPN)* (inner processing routines).
	 *
	 * @package s2Member\Stripe
	 * @since 140617
	 */
	class c_ws_plugin__s2member_pro_stripe_notify_in
	{
		/**
		 * Verify a Stripe webhook's exact raw HTTP body before retrieving its event from the API.
		 * Only a configured endpoint secret enables this gate; malformed or partly configured
		 * lists fail closed. Multiple secrets permit an overlapping Stripe secret rotation.
		 *
		 * @since 261117.0221
		 * @param string $payload Exact raw HTTP request body, unmodified by WordPress.
		 * @param string $header Stripe-Signature request header.
		 * @param string|array $secrets Endpoint signing secret(s), not the Stripe API secret key.
		 * @return bool Whether the body has a current, valid Stripe signature.
		 */
		public static function stripe_webhook_origin_verified($payload, $header, $secrets)
		{
			if(!is_string($payload) || $payload === '' || !is_string($header) || $header === ''
			|| strlen($header) > 4096
			|| !preg_match('/(?:^|,)t=[0-9]{10,12}(?:,|$)/D', $header)
			|| !preg_match('/(?:^|,)v1=[a-f0-9]{64}(?:,|$)/D', $header))
				return FALSE;
			//261117.0221 Validate header fields before the bundled Stripe SDK indexes them; malformed fields must not emit PHP warnings.
			foreach(explode(',', $header) as $part)
				if(strpos($part, '=') === FALSE)
					return FALSE;
			if(!is_array($secrets))
				$secrets = array($secrets);
			if(!$secrets)
				return FALSE;
			foreach($secrets as $secret)
				if(!is_string($secret) || strpos($secret, 'whsec_') !== 0 || strlen($secret) <= 6)
					return FALSE;
			foreach($secrets as $secret)
			{
				try
				{
					if(\S2MemberPro\Stripe\WebhookSignature::verifyHeader($payload, $header, $secret, 300))
						return TRUE;
				}
				catch(\Exception $exception) {} //261117.0221 Invalid signature; try another configured secret without logging the body or secret.
			}
			return FALSE;
		}

		/**
		 * Handles Stripe Webhook/IPN event processing.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @attaches-to ``add_action('init');``
		 */
		public static function stripe_notify()
		{
			global $current_site, $current_blog;

			if(!empty($_GET['s2member_pro_stripe_notify']) && $GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_secret_key'])
			{
				$stripe = array(); // Initialize array of Webhook/IPN event data and s2Member log details.
				@ignore_user_abort(TRUE); // Continue processing even if/when connection is broken.

				c_ws_plugin__s2member_pro_stripe_utilities::init_stripe_sdk();

				//261117.0221 Authenticate Stripe's original signed HTTP body before its untrusted event ID reaches the Stripe API.
				//261117.0221 Empty filter retains the historical API-retrieval path; a configured invalid secret/header never falls back.
				//261118.0632 TO-DO: Offer a protected Stripe webhook signing-secret setting with test/live distinction, validation, masked storage/display, and rotation guidance. Keep signature enforcement opt-in until provider webhook validation and a clear rollout are available.
				$webhook_secrets = apply_filters('ws_plugin__s2member_pro_stripe_webhook_signing_secrets', '');
				if($webhook_secrets !== '')
				{
					$raw_payload = @file_get_contents('php://input');
					$signature_header = isset($_SERVER['HTTP_STRIPE_SIGNATURE']) ? $_SERVER['HTTP_STRIPE_SIGNATURE'] : NULL;
					if(!self::stripe_webhook_origin_verified($raw_payload, $signature_header, $webhook_secrets))
					{
						//261117.0221 Do not log rejected request bodies, headers or signing secrets; never retrieve or process an event after rejection.
						c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Stripe webhook signature verification failed. No event was processed.')));
						status_header(403);
						header('Content-Type: text/plain; charset=UTF-8');
						while(@ob_end_clean());
						exit();
					}
				}

				if(is_object($event = c_ws_plugin__s2member_pro_stripe_utilities::get_event($webhook_secrets !== '' ? $raw_payload : NULL)) && ($stripe['event'] = $event))
				{
					foreach(array_keys(get_defined_vars()) as $__v) $__refs[$__v] =& $$__v;
					do_action('ws_plugin__s2member_pro_before_stripe_notify_event_switch', get_defined_vars());
					unset($__refs, $__v);

					$event_id                         = !empty($event->id) ? (string)$event->id : '';
					$stripe_event_lock               = '';
					$stripe_event_lock_owner         = FALSE;
					$stripe_event_processed_key      = '';
					$stripe_event_processed          = FALSE;
					$skip_event_switch               = FALSE;
					$stripe_retry_required           = FALSE;

					if($event_id)
					{
						$stripe_event_lock          = 's2m_stripe_wh_lock_'.md5($event_id);
						$stripe_event_processed_key = 's2m_stripe_wh_done_'.md5($event_id);

						if(get_transient($stripe_event_processed_key))
						{
							$processing        = TRUE;
							$skip_event_switch = TRUE;

							$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
							$stripe['s2member_log'][] = 'Ignoring duplicate Stripe Webhook/IPN event. s2Member has already processed Stripe event ID: `'.$event_id.'`.';
						}
						else if(!is_string($stripe_event_lock_owner = self::_acquire_event_lock($stripe_event_lock)))
						{
							$processing        = TRUE;
							$skip_event_switch = TRUE;
							//261115.2020 A concurrent delivery needs a Stripe retry unless its predecessor finished durably.
							$stripe_retry_required = !get_transient($stripe_event_processed_key);

							$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
							$stripe['s2member_log'][] = 'A concurrent Stripe Webhook/IPN event is still in progress; retry is required unless its event ID is complete: `'.$event_id.'`.';
						}
						else if(get_transient($stripe_event_processed_key))
						{
							//261115.2020 Recheck after the lock: a previous owner may have finished since the initial read.
							$processing        = TRUE;
							$skip_event_switch = TRUE;
							$stripe['s2member_log'][] = 'Ignoring completed Stripe Webhook/IPN event after lock acquisition: `'.$event_id.'`.';
						}
					}
					else
					{
						$processing        = TRUE;
						$skip_event_switch = TRUE;
						$stripe_retry_required = TRUE;
						$stripe['s2member_log'][] = 'Verified Stripe event has no usable event ID; no fulfillment was attempted.';
					}

					try
					{
					//261202.2214 Resolve the original event's invoice relationship without modifying the signed/retrieved payload or requiring an endpoint API-version change.
					$stripe_invoice_subscr_id = !empty($event->data->object) ? c_ws_plugin__s2member_pro_stripe_utilities::invoice_subscription_id($event->data->object) : '';
					//261206.0755 Capture confirmed coverage before the existing monetary-notification age/amount filters. invoice.paid also includes legitimate zero-amount and out-of-band settlements.
					if(!$skip_event_switch && in_array($event->type, array('invoice.payment_succeeded', 'invoice.paid'), TRUE)
					   && !empty($event->data->object) && $stripe_invoice_subscr_id
					   && !c_ws_plugin__s2member_pro_stripe_utilities::record_current_subscription_invoice($event->data->object))
					{
						$processing = $skip_event_switch = $stripe_retry_required = TRUE;
						$stripe['s2member_log'][] = 'Unable to record verified subscription access-through; retry required.';
					}
					//261206.0920 Reconcile a paid final regular invoice before forwarding any payment notification. Unlike monetary notifications, this must also work for zero-amount and on-session invoices.
					$current_paid_subscription = NULL;
					if(!$skip_event_switch && in_array($event->type, array('invoice.payment_succeeded', 'invoice.paid'), TRUE)
					   && !empty($event->data->object) && $event->data->object instanceof \S2MemberPro\Stripe\Invoice)
					{
						if(($maybe_end_subscription = self::reconcile_current_finite_invoice($event->data->object, $current_paid_subscription, $stripe_retry_required)))
							$stripe['s2member_log'][] = $maybe_end_subscription;
						if($stripe_retry_required)
							$processing = $skip_event_switch = TRUE;
					}
					//261206.1106 Keep the agreed final invoice collectible, but prevent later billing cycles after a failed payment or required authentication.
					if(!$skip_event_switch && in_array($event->type, array('invoice.payment_failed', 'invoice.payment_action_required'), TRUE)
					   && !empty($event->data->object) && $event->data->object instanceof \S2MemberPro\Stripe\Invoice)
					{
						if(($finite_collection = self::reconcile_failed_finite_invoice($event->data->object, $stripe_retry_required)))
							$stripe['s2member_log'][] = $finite_collection;
						if($stripe_retry_required)
							$processing = $skip_event_switch = TRUE;
					}
					//261206.0920 A pending signup may have completed on an earlier subscription.updated delivery before its final-payment cancellation request failed.
					if(!$skip_event_switch && $event->type === 'customer.subscription.updated' && !empty($event->data->object)
					   && ($updated_subscription = $event->data->object) instanceof \S2MemberPro\Stripe\Subscription
					   && self::finite_final_period($updated_subscription)
					   && (self::current_stripe_member((string)$updated_subscription->id, (string)$updated_subscription->customer) || self::finite_collection_invoice_id($updated_subscription)))
					{
						if(($maybe_end_subscription = self::_maybe_end_subscription_after_payment((string)$updated_subscription->customer, $updated_subscription, '', $stripe_retry_required)))
							$stripe['s2member_log'][] = $maybe_end_subscription;
						if($stripe_retry_required)
							$processing = $skip_event_switch = TRUE;
					}
					if(!$skip_event_switch)
						switch($event->type)
					{
						case 'invoice.payment_succeeded': // Subscription payments.

							//260619 Process pending subscriptions before the on-session duplicate-prevention window.
							if(!empty($event->data->object)
							   && ($stripe_invoice = $event->data->object) instanceof \S2MemberPro\Stripe\Invoice
							   && !empty($stripe_invoice->customer) && !empty($stripe_invoice_subscr_id)
							   && ($pending_subscr_details = c_ws_plugin__s2member_pro_stripe_utilities::get_pending_subscr_details($stripe_invoice_subscr_id))
							   && is_object($stripe_subscription = c_ws_plugin__s2member_pro_stripe_utilities::get_customer_subscription($stripe_invoice->customer, $stripe_invoice_subscr_id))
							)
							{
								$processing = TRUE;

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Pending Stripe subscription found for subscription ID: `'.$stripe_invoice_subscr_id.'`.';

								if(c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_ready_to_process($stripe_subscription, $pending_subscr_details))
								{
									if(($pending_subscr_result = c_ws_plugin__s2member_pro_stripe_utilities::process_pending_subscr($stripe_invoice_subscr_id)))
									{
										$stripe_event_processed = TRUE;
										$stripe['s2member_log'][] = $pending_subscr_result;

										if(($maybe_end_subscription = self::_maybe_end_subscription_after_payment($stripe_invoice->customer, $stripe_subscription, (string)$stripe_invoice->id, $stripe_retry_required)))
											$stripe['s2member_log'][] = $maybe_end_subscription;
									}
									else $stripe['s2member_log'][] = 'Pending Stripe subscription could not be processed yet for subscription ID: `'.$stripe_invoice_subscr_id.'`.';
								}
								else
								{
									$stripe_event_processed = TRUE;
									$stripe['s2member_log'][] = 'Pending Stripe subscription not processed yet because it is not ready for activation; subscription status: `'.$stripe_subscription->status.'`.';
								}

								break;
							}

							if(!empty($event->data->object)
							   && ($stripe_invoice = $event->data->object) instanceof \S2MemberPro\Stripe\Invoice
							   && !empty($stripe_invoice->customer) && !empty($stripe_invoice_subscr_id)
							   && ($stripe_invoice_total = number_format(c_ws_plugin__s2member_pro_stripe_utilities::cents_to_dollar_amount($stripe_invoice->total, $stripe_invoice->currency), 2, '.', '')) > 0
							   && is_object($stripe_subscription = $current_paid_subscription ? $current_paid_subscription : c_ws_plugin__s2member_pro_stripe_utilities::get_customer_subscription($stripe_invoice->customer, $stripe_invoice_subscr_id))
							   // Ignore webhook for on-session payment, only act on off-session payments.
							   && ((time() - $stripe_subscription->created) > (12 * 60 * 60))
							   && ($ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars(0, $stripe_subscription->id))
							)
							{
								$processing = TRUE;

								//261206.0923 Old webhook API versions may omit paid-invoice fields. Retain the fresh-invoice final-payment check for an exactly associated member.
								if(!$current_paid_subscription && self::current_stripe_member($stripe_invoice_subscr_id, (string)$stripe_invoice->customer))
								{
									if(($maybe_end_subscription = self::_maybe_end_subscription_after_payment($stripe_invoice->customer, $stripe_subscription, (string)$stripe_invoice->id, $stripe_retry_required)))
										$stripe['s2member_log'][] = $maybe_end_subscription;
									if($stripe_retry_required) break;
								}

								$ipn['txn_type']   = 'subscr_payment';
								$ipn['txn_id']     = $stripe_invoice->id;
								$ipn['txn_cid']    = $ipn_signup_vars['subscr_cid'];
								$ipn['subscr_cid'] = $ipn_signup_vars['subscr_cid'];
								$ipn['subscr_id']  = $ipn_signup_vars['subscr_id'];
								$ipn['custom']     = $ipn_signup_vars['custom'];

								$ipn['mc_gross']    = $stripe_invoice_total;
								$ipn['mc_currency'] = strtoupper($stripe_invoice->currency);
								$ipn['tax']         = number_format(0, 2, '.', '');

								$ipn['period1'] = $ipn_signup_vars['period1'];
								$ipn['period3'] = $ipn_signup_vars['period3'];

								$ipn['payer_email'] = $ipn_signup_vars['payer_email'];
								$ipn['first_name']  = $ipn_signup_vars['first_name'];
								$ipn['last_name']   = $ipn_signup_vars['last_name'];

								$ipn['option_name1']      = $ipn_signup_vars['option_name1'];
								$ipn['option_selection1'] = $ipn_signup_vars['option_selection1'];

								$ipn['option_name2']      = $ipn_signup_vars['option_name2'];
								$ipn['option_selection2'] = $ipn_signup_vars['option_selection2'];

								$ipn['item_name']   = $ipn_signup_vars['item_name'];
								$ipn['item_number'] = $ipn_signup_vars['item_number'];

								$ipn['s2member_paypal_proxy']              = 'stripe';
								$ipn['s2member_paypal_proxy_use']          = 'pro-emails';

								$stripe_event_processed = self::_proxy_event_to_paypal($ipn, $stripe);

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');

								$stripe['s2member_log'][] = 'Webhook/IPN event `'.$event->type.'` reformulated. Piping through s2Member\'s core gateway processor as `txn_type` (`'.$ipn['txn_type'].'`).';
								$stripe['s2member_log'][] = 'Please check core IPN logs for further processing details.';
							}
							break; // Break switch handler.

						case 'invoice.payment_failed': // Subscription payment failures.

							//260619 Log failed first-payment pending subscriptions explicitly.
							if(!empty($event->data->object)
							   && ($stripe_invoice = $event->data->object) instanceof \S2MemberPro\Stripe\Invoice
							   && !empty($stripe_invoice->customer) && !empty($stripe_invoice_subscr_id)
							   && ($pending_subscr_details = c_ws_plugin__s2member_pro_stripe_utilities::get_pending_subscr_details($stripe_invoice_subscr_id))
							)
							{
								$processing = TRUE;

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Pending Stripe subscription found for subscription ID: `'.$stripe_invoice_subscr_id.'`; first payment failed or is incomplete. No paid access is being granted by this event.';

								if(is_object($stripe_subscription = c_ws_plugin__s2member_pro_stripe_utilities::get_customer_subscription($stripe_invoice->customer, $stripe_invoice_subscr_id)))
									$stripe['s2member_log'][] = 'Pending Stripe subscription status after failed first payment: `'.$stripe_subscription->status.'`.';
								else
									$stripe['s2member_log'][] = 'Unable to retrieve pending Stripe subscription after failed first payment.';

								$stripe_event_processed = TRUE;
								break;
							}

							if(!empty($event->data->object)
							   && ($stripe_invoice = $event->data->object) instanceof \S2MemberPro\Stripe\Invoice
							   && !empty($stripe_invoice->customer) && !empty($stripe_invoice_subscr_id)
							   && ($stripe_invoice_total = number_format(c_ws_plugin__s2member_pro_stripe_utilities::cents_to_dollar_amount($stripe_invoice->total, $stripe_invoice->currency), 2, '.', '')) > 0
							   && is_object($stripe_subscription = c_ws_plugin__s2member_pro_stripe_utilities::get_customer_subscription($stripe_invoice->customer, $stripe_invoice_subscr_id))
							   && ($ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars(0, $stripe_subscription->id))
							)
							{
								$processing = TRUE;

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');

								//261206.1106 Finite collection was reconciled before the switch. Ordinary failed payments still do not change access.
								$stripe['s2member_log'][] = 'No membership access change for `'.$event->type.'`; Stripe manages payment recovery.';
								$stripe['s2member_log'][] = 'You may control the behavior(s) associated w/ subscription payment failures from your Stripe Dashboard please.';
								$stripe_event_processed = TRUE;
							}
							else if(empty($processing)
							   && !empty($event->data->object)
							   && ($stripe_invoice = $event->data->object) instanceof \S2MemberPro\Stripe\Invoice
							   && !empty($stripe_invoice->customer) && !empty($stripe_invoice_subscr_id)
							)
							{
								$processing = TRUE;

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'No pending Stripe subscription found for subscription ID: `'.$stripe_invoice_subscr_id.'`.';
								$stripe['s2member_log'][] = 'Ignoring `'.$event->type.'`; no pending subscription matched, or no active s2Member signup vars were found for this subscription.';
								$stripe_event_processed = TRUE;
							}
							break; // Break switch handler.

						case 'customer.deleted': // Customer deletions.

							if(!empty($event->data->object)
							   && ($stripe_customer = $event->data->object) instanceof \S2MemberPro\Stripe\Customer
							   && ($ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars(0, $stripe_customer->id))
							)
							{
								$processing = TRUE;

								$ipn['txn_type']   = 'subscr_eot';
								$ipn['subscr_cid'] = $ipn_signup_vars['subscr_cid'];
								$ipn['subscr_id']  = $ipn_signup_vars['subscr_id'];
								$ipn['custom']     = $ipn_signup_vars['custom'];

								$ipn['period1'] = $ipn_signup_vars['period1'];
								$ipn['period3'] = $ipn_signup_vars['period3'];

								$ipn['payer_email'] = $ipn_signup_vars['payer_email'];
								$ipn['first_name']  = $ipn_signup_vars['first_name'];
								$ipn['last_name']   = $ipn_signup_vars['last_name'];

								$ipn['option_name1']      = $ipn_signup_vars['option_name1'];
								$ipn['option_selection1'] = $ipn_signup_vars['option_selection1'];

								$ipn['option_name2']      = $ipn_signup_vars['option_name2'];
								$ipn['option_selection2'] = $ipn_signup_vars['option_selection2'];

								$ipn['item_name']   = $ipn_signup_vars['item_name'];
								$ipn['item_number'] = $ipn_signup_vars['item_number'];

								$ipn['s2member_paypal_proxy']              = 'stripe';
								$ipn['s2member_paypal_proxy_use']          = 'pro-emails';

								$stripe_event_processed = self::_proxy_event_to_paypal($ipn, $stripe);

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Webhook/IPN event `'.$event->type.'` reformulated. Piping through s2Member\'s core gateway processor as `txn_type` (`'.$ipn['txn_type'].'`).';
								$stripe['s2member_log'][] = 'Please check core IPN logs for further processing details.';
							}
							break; // Break switch handler.

						case 'setup_intent.setup_failed': // Failed off-session payment-method authentication for a pending subscription.

							//260925.1847 A failed SetupIntent can leave a trialing pending subscription alive indefinitely; cancel only the subscription durably bound to this exact SetupIntent and Gateway Checkout.
							if(!empty($event->data->object)
							   && ($stripe_setup_intent = $event->data->object) instanceof \S2MemberPro\Stripe\SetupIntent
							   && !empty($stripe_setup_intent->id) && !empty($stripe_setup_intent->customer)
							)
							{
								$processing = TRUE;

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');

								try
								{
									$stripe_subscriptions = \S2MemberPro\Stripe\Subscription::all(array('customer' => (string)$stripe_setup_intent->customer, 'status' => 'all', 'limit' => 100));
									$stripe_event_processed = TRUE; // A verified SetupIntent failure with no matching s2Member pending subscription requires no local action.

									if(!empty($stripe_subscriptions->data) && is_array($stripe_subscriptions->data))
										foreach($stripe_subscriptions->data as $stripe_subscription)
										{
											$pending_setup_intent_id = is_object($stripe_subscription->pending_setup_intent) && !empty($stripe_subscription->pending_setup_intent->id) ? (string)$stripe_subscription->pending_setup_intent->id : (string)$stripe_subscription->pending_setup_intent;
											$gateway_checkout_id = !empty($stripe_subscription->metadata->s2member_gateway_checkout_id) ? (string)$stripe_subscription->metadata->s2member_gateway_checkout_id : '';

											if(!$pending_setup_intent_id || !hash_equals((string)$stripe_setup_intent->id, $pending_setup_intent_id)
											   || !$gateway_checkout_id || !c_ws_plugin__s2member_pro_stripe_utilities::get_pending_subscr_details((string)$stripe_subscription->id)
											   || !($gateway_checkout_state = c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id))
											   || empty($gateway_checkout_state['gateway_ids']['subscription_id']) || !hash_equals((string)$stripe_subscription->id, (string)$gateway_checkout_state['gateway_ids']['subscription_id'])
											   || empty($gateway_checkout_state['gateway_ids']['setup_intent_id']) || !hash_equals((string)$stripe_setup_intent->id, (string)$gateway_checkout_state['gateway_ids']['setup_intent_id']))
												continue;

											//260926.0433 Browser cleanup can win this race first; use the shared SetupIntent cleanup helper so an already-canceled/gone subscription is treated as successful convergence instead of an error.
											$canceled_subscription_id = '';
											if(!c_ws_plugin__s2member_pro_stripe_utilities::cancel_pending_subscription_by_setup_intent((string)$stripe_setup_intent->customer, (string)$stripe_subscription->id, (string)$stripe_setup_intent->id, $canceled_subscription_id))
											{
												$stripe['s2member_log'][] = 'Unable to clean up pending Stripe subscription after failed SetupIntent authentication: `'.$stripe_subscription->id.'`.';
												break;
											}
											if(!$canceled_subscription_id)
											{
												$stripe['s2member_log'][] = 'Pending Stripe subscription no longer requires failed-SetupIntent cleanup: `'.$stripe_subscription->id.'`.';
												break;
											}

											//260926.0332 A browser failed-auth cleanup can race this webhook; advance only while the latest durable checkout still points at this exact failed subscription/SetupIntent generation.
											$latest_gateway_checkout_state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached($gateway_checkout_id);
											if($latest_gateway_checkout_state && !empty($latest_gateway_checkout_state['gateway_ids']['subscription_id']) && !empty($latest_gateway_checkout_state['gateway_ids']['setup_intent_id'])
											   && hash_equals((string)$stripe_subscription->id, (string)$latest_gateway_checkout_state['gateway_ids']['subscription_id'])
											   && hash_equals((string)$stripe_setup_intent->id, (string)$latest_gateway_checkout_state['gateway_ids']['setup_intent_id']))
											{
												if(!c_ws_plugin__s2member_pro_stripe_utilities::advance_gateway_checkout_generation($gateway_checkout_id, 'subscription', array('subscription_id', 'payment_intent_id', 'setup_intent_id', 'invoice_item_id', 'invoice_id')))
													$stripe['s2member_log'][] = 'Pending Stripe subscription was canceled after failed SetupIntent authentication, but its Gateway Checkout generation could not be advanced.';
											}
											else $stripe['s2member_log'][] = 'Gateway Checkout generation was already advanced by concurrent failed-auth cleanup.';

											$stripe['s2member_log'][] = 'Pending Stripe subscription cleanup completed after failed SetupIntent authentication: `'.$stripe_subscription->id.'`.';
											break;
										}
								}
								catch(exception $exception)
								{
									$stripe['s2member_log'][] = 'Unable to clean up a pending Stripe subscription after failed SetupIntent authentication: `'.$exception->getMessage().'`.';
								}
							}
							break; // Break switch handler.

						case 'customer.subscription.updated': // Customer subscription update.

							//260619 Process or discard pending subscriptions when Stripe changes their status.
							if(!empty($event->data->object)
							   && ($stripe_subscription = $event->data->object) instanceof \S2MemberPro\Stripe\Subscription
							   && ($pending_subscr_details = c_ws_plugin__s2member_pro_stripe_utilities::get_pending_subscr_details($stripe_subscription->id))
							)
							{
								$processing = TRUE;

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Pending Stripe subscription found for subscription ID: `'.$stripe_subscription->id.'`; subscription status: `'.$stripe_subscription->status.'`.';

								if(c_ws_plugin__s2member_pro_stripe_utilities::pending_subscr_is_ready_to_process($stripe_subscription, $pending_subscr_details))
								{
									if(($pending_subscr_result = c_ws_plugin__s2member_pro_stripe_utilities::process_pending_subscr($stripe_subscription->id)))
									{
										$stripe_event_processed = TRUE;
										$stripe['s2member_log'][] = $pending_subscr_result;

										if(($maybe_end_subscription = self::_maybe_end_subscription_after_payment($stripe_subscription->customer, $stripe_subscription, '', $stripe_retry_required)))
											$stripe['s2member_log'][] = $maybe_end_subscription;
									}
									else $stripe['s2member_log'][] = 'Pending Stripe subscription could not be processed yet for subscription ID: `'.$stripe_subscription->id.'`.';
								}
								else if((string)$stripe_subscription->status === 'incomplete_expired')
								{
									$stripe_event_processed = TRUE;
									c_ws_plugin__s2member_pro_stripe_utilities::delete_pending_subscr_details($stripe_subscription->id);
									$stripe['s2member_log'][] = 'Pending Stripe subscription discarded because it expired incomplete.';
								}
								else
								{
									$stripe_event_processed = TRUE;
									$stripe['s2member_log'][] = 'Pending Stripe subscription not processed yet because it is not ready for activation.';
								}
							}
							break; // Break switch handler.

						case 'customer.subscription.deleted': // Customer subscription deletion.

							//260619 Discard pending subscription details when Stripe deletes the subscription before activation.
							if(!empty($event->data->object)
							   && ($stripe_subscription = $event->data->object) instanceof \S2MemberPro\Stripe\Subscription
							   && c_ws_plugin__s2member_pro_stripe_utilities::get_pending_subscr_details($stripe_subscription->id)
							)
							{
								$processing = TRUE;
								$stripe_event_processed = TRUE;

								c_ws_plugin__s2member_pro_stripe_utilities::delete_pending_subscr_details($stripe_subscription->id);

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Pending Stripe subscription discarded because the subscription was deleted before activation.';

								break;
							}

							if(!empty($event->data->object)
							   && ($stripe_subscription = $event->data->object) instanceof \S2MemberPro\Stripe\Subscription
							   && ($ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars(0, $stripe_subscription->id))
							)
							{
								$processing = TRUE;

								if(c_ws_plugin__s2member_pro_stripe_utilities::has_replacement_cancellation_guard($stripe_subscription->id))
								{
									$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
									$stripe['s2member_log'][] = 'Ignoring `'.$event->type.'` for old Stripe subscription ID `'.$stripe_subscription->id.'` because it was cancelled as part of a subscription replacement/modification flow.';
									$stripe_event_processed = TRUE;
								}
								else
								{
									//261206.0755 Preserve the existing EOT notification type; Core can defer expiration until confirmed coverage plus grace. A deleted subscription's current period alone is not payment evidence.
									if(!c_ws_plugin__s2member_pro_stripe_utilities::refresh_subscription_access_through($stripe_subscription))
									{
										$stripe['s2member_log'][] = 'Unable to refresh subscription access-through before EOT; retry required.';
										break;
									}
									$ipn['txn_type']   = 'subscr_eot';
									$ipn['subscr_cid'] = $ipn_signup_vars['subscr_cid'];
									$ipn['subscr_id']  = $ipn_signup_vars['subscr_id'];
									$ipn['custom']     = $ipn_signup_vars['custom'];

									$ipn['period1'] = $ipn_signup_vars['period1'];
									$ipn['period3'] = $ipn_signup_vars['period3'];

									$ipn['payer_email'] = $ipn_signup_vars['payer_email'];
									$ipn['first_name']  = $ipn_signup_vars['first_name'];
									$ipn['last_name']   = $ipn_signup_vars['last_name'];

									$ipn['option_name1']      = $ipn_signup_vars['option_name1'];
									$ipn['option_selection1'] = $ipn_signup_vars['option_selection1'];

									$ipn['option_name2']      = $ipn_signup_vars['option_name2'];
									$ipn['option_selection2'] = $ipn_signup_vars['option_selection2'];

									$ipn['item_name']   = $ipn_signup_vars['item_name'];
									$ipn['item_number'] = $ipn_signup_vars['item_number'];

									$ipn['s2member_paypal_proxy']              = 'stripe';
									$ipn['s2member_paypal_proxy_use']          = 'pro-emails';

									$stripe_event_processed = self::_proxy_event_to_paypal($ipn, $stripe);

									$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
									$stripe['s2member_log'][] = 'Webhook/IPN event `'.$event->type.'` reformulated. Piping through s2Member\'s core gateway processor as `txn_type` (`'.$ipn['txn_type'].'`).';
									$stripe['s2member_log'][] = 'Please check core IPN logs for further processing details.';
								}
							}
							break; // Break switch handler.

						case 'charge.refunded': // Customer refund (partial or full).

							if(!empty($event->data->object)
							   && ($stripe_charge = $event->data->object) instanceof \S2MemberPro\Stripe\Charge
							   && !empty($stripe_charge->amount_refunded) && !empty($stripe_charge->customer)
							   && ($ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars(0, $stripe_charge->customer))
							)
							{
								$processing = TRUE;

								$ipn['payment_status'] = 'refunded';
								$ipn['subscr_cid'] = $ipn_signup_vars['subscr_cid'];
								$ipn['subscr_id']  = $ipn_signup_vars['subscr_id'];
								$ipn['parent_txn_id'] = $ipn_signup_vars['subscr_id'];

								$ipn['custom'] = $ipn_signup_vars['custom'];

								$ipn['mc_fee']      = '-'.number_format('0.00', 2, '.', '');
								$ipn['mc_gross']    = '-'.number_format(c_ws_plugin__s2member_pro_stripe_utilities::cents_to_dollar_amount(abs($stripe_charge->amount_refunded), $stripe_charge->currency), 2, '.', '');
								$ipn['mc_currency'] = strtoupper($stripe_charge->currency);
								$ipn['tax']         = '-'.number_format('0.00', 2, '.', '');

								$ipn['period1'] = $ipn_signup_vars['period1'];
								$ipn['period3'] = $ipn_signup_vars['period3'];

								$ipn['payer_email'] = $ipn_signup_vars['payer_email'];
								$ipn['first_name']  = $ipn_signup_vars['first_name'];
								$ipn['last_name']   = $ipn_signup_vars['last_name'];

								$ipn['option_name1']      = $ipn_signup_vars['option_name1'];
								$ipn['option_selection1'] = $ipn_signup_vars['option_selection1'];

								$ipn['option_name2']      = $ipn_signup_vars['option_name2'];
								$ipn['option_selection2'] = $ipn_signup_vars['option_selection2'];

								$ipn['item_name']   = $ipn_signup_vars['item_name'];
								$ipn['item_number'] = $ipn_signup_vars['item_number'];

								$ipn['s2member_paypal_proxy']              = 'stripe';
								$ipn['s2member_paypal_proxy_use']          = 'pro-emails';

								$stripe_event_processed = self::_proxy_event_to_paypal($ipn, $stripe);

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Webhook/IPN event `'.$event->type.'` reformulated. Piping through s2Member\'s core gateway processor.';
								$stripe['s2member_log'][] = 'Please check core IPN logs for further processing details.';
							}
							break; // Break switch handler.

						case 'charge.dispute.created': // Customer dispute (chargeback).

							if(!empty($event->data->object->charge)
							   && ($stripe_charge = c_ws_plugin__s2member_pro_stripe_utilities::get_charge($event->data->object->charge)) instanceof \S2MemberPro\Stripe\Charge
							   && !empty($stripe_charge->customer) // The charge that is being disputed must be associated with a customer that we know of.
							   && ($ipn_signup_vars = c_ws_plugin__s2member_utils_users::get_user_ipn_signup_vars(0, $stripe_charge->customer))
							)
							{
								$processing = TRUE;

								$ipn['payment_status'] = 'reversed';
								$ipn['subscr_cid'] = $ipn_signup_vars['subscr_cid'];
								$ipn['subscr_id']  = $ipn_signup_vars['subscr_id'];
								$ipn['parent_txn_id'] = $ipn_signup_vars['subscr_id'];

								$ipn['custom'] = $ipn_signup_vars['custom'];

								$ipn['mc_fee']      = '-'.number_format('0.00', 2, '.', '');
								$ipn['mc_gross']    = '-'.number_format(c_ws_plugin__s2member_pro_stripe_utilities::cents_to_dollar_amount(abs($stripe_charge->amount), $stripe_charge->currency), 2, '.', '');
								$ipn['mc_currency'] = strtoupper($stripe_charge->currency);
								$ipn['tax']         = '-'.number_format('0.00', 2, '.', '');

								$ipn['period1'] = $ipn_signup_vars['period1'];
								$ipn['period3'] = $ipn_signup_vars['period3'];

								$ipn['payer_email'] = $ipn_signup_vars['payer_email'];
								$ipn['first_name']  = $ipn_signup_vars['first_name'];
								$ipn['last_name']   = $ipn_signup_vars['last_name'];

								$ipn['option_name1']      = $ipn_signup_vars['option_name1'];
								$ipn['option_selection1'] = $ipn_signup_vars['option_selection1'];

								$ipn['option_name2']      = $ipn_signup_vars['option_name2'];
								$ipn['option_selection2'] = $ipn_signup_vars['option_selection2'];

								$ipn['item_name']   = $ipn_signup_vars['item_name'];
								$ipn['item_number'] = $ipn_signup_vars['item_number'];

								$ipn['s2member_paypal_proxy']              = 'stripe';
								$ipn['s2member_paypal_proxy_use']          = 'pro-emails';

								$stripe_event_processed = self::_proxy_event_to_paypal($ipn, $stripe);

								$stripe['s2member_log'][] = 'Stripe Webhook/IPN event type identified as: `'.$event->type.'` on: '.date('D M j, Y g:i:s a T');
								$stripe['s2member_log'][] = 'Webhook/IPN event `'.$event->type.'` reformulated. Piping through s2Member\'s core gateway processor.';
								$stripe['s2member_log'][] = 'Please check core IPN logs for further processing details.';
							}
							break; // Break switch handler.
					}
					foreach(array_keys(get_defined_vars()) as $__v) $__refs[$__v] =& $$__v;
					do_action('ws_plugin__s2member_pro_after_stripe_notify_event_switch', get_defined_vars());
					unset($__refs, $__v);

					if(empty($processing))
					{
						$stripe['s2member_log'][] = 'Ignoring this Webhook/IPN. The event does NOT require any action on the part of s2Member.';
						$stripe_event_processed = TRUE;
					}
					//261206.0920 A fulfilled signup may still need to retry final-payment cancellation. Do not persist its completed event marker until both steps succeed.
					if($stripe_event_processed && $stripe_event_processed_key && !$skip_event_switch && !$stripe_retry_required)
					{
						//261115.2020 A failed completion marker must not be reported as a durable event acknowledgment.
						if(!set_transient($stripe_event_processed_key, time(), 31556952))
							$stripe_retry_required = TRUE;
					}
					if(!empty($processing) && !$stripe_event_processed && !$skip_event_switch)
						$stripe_retry_required = TRUE;
					}
					catch(\Exception $exception)
					{
						$stripe_retry_required = TRUE;
						$stripe['s2member_log'][] = 'Stripe processing interrupted: `'.get_class($exception).'`; fulfillment outcome may require reconciliation.';
					}
					catch(\Error $error)
					{
						$stripe_retry_required = TRUE;
						$stripe['s2member_log'][] = 'Stripe processing interrupted: `'.get_class($error).'`; fulfillment outcome may require reconciliation.';
					}
					finally
					{
						if(is_string($stripe_event_lock_owner))
							self::_release_event_lock($stripe_event_lock, $stripe_event_lock_owner);
					}
				}
				else // Extensive log reporting here. This is an area where many site owners find trouble. Depending on server configuration; remote HTTPS connections may fail.
				{
					$stripe['s2member_log'][] = 'Unable to verify Webhook/IPN event ID. This is most likely related to an invalid Stripe configuration. Please check: s2Member → Stripe Options.';
					$stripe['s2member_log'][] = 'If you\'re absolutely SURE that your Stripe configuration is valid, you may want to run some tests on your server, just to be sure \$_POST variables (and php://input) are populated; and that your server is able to connect to Stripe over an HTTPS connection.';
					$stripe['s2member_log'][] = 's2Member uses the Stripe SDK for remote connections; which relies upon the cURL extension for PHP. Please make sure that your installation of PHP has the cURL extension; and that it\'s configured together with OpenSSL for HTTPS communication.';
					$stripe['s2member_log'][] = var_export($_REQUEST, TRUE)."\n".var_export(json_decode(@file_get_contents('php://input')), TRUE);
				}
				c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', $stripe);

				//261115.2020 Do not acknowledge a verified event that must be retried after contention or failed processing.
				status_header(!empty($stripe_retry_required) ? 503 : 200);
				if(!empty($stripe_retry_required))
					header('Retry-After: 30');
				header('Content-Type: text/plain; charset=UTF-8');
				while(@ob_end_clean()); exit();
			}
		}

		/**
		 * Check old timestamp locks before allowing a migrated Stripe event worker to proceed.
		 *
		 * @since 261115.2020
		 * @return bool Whether an old active or unknown lock prevents safe processing.
		 */
		private static function _legacy_event_lock_active($stripe_event_lock, $lock_timeout)
		{
			global $wpdb;

			$raw = $wpdb->get_var($wpdb->prepare("SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s LIMIT 1", $stripe_event_lock));
			if($wpdb->last_error !== '')
				return TRUE;
			if($raw === NULL)
				return FALSE;
			if(!is_string($raw) || !preg_match('/^[1-9][0-9]{0,12}$/D', $raw))
				return TRUE;
			return (int)$raw > time() - $lock_timeout;
		}

		/**
		 * Claim one owner-aware Stripe webhook lease while respecting old timestamp locks.
		 *
		 * @since 261115.2020
		 * @param string $stripe_event_lock Historical event key retained as the lock identity.
		 * @param int $lock_timeout Lease lifetime in seconds.
		 * @return string|bool Owner token on success; FALSE on contention or database failure.
		 */
		public static function _acquire_event_lock($stripe_event_lock, $lock_timeout = 900)
		{
			if(!is_string($stripe_event_lock) || !preg_match('/^s2m_stripe_wh_lock_[a-f0-9]{32}$/D', $stripe_event_lock)
			   || !is_int($lock_timeout) || $lock_timeout < 1 || $lock_timeout > 86400)
				return FALSE;
			if(self::_legacy_event_lock_active($stripe_event_lock, $lock_timeout))
				return FALSE;

			$resource = 'stripe-webhook/'.$stripe_event_lock;
			$owner = c_ws_plugin__s2member_database::lock_acquire($resource, $lock_timeout);
			if(!is_string($owner))
				return FALSE;
			//261115.2020 The second check fences a still-running legacy worker during a rolling deployment.
			if(self::_legacy_event_lock_active($stripe_event_lock, $lock_timeout))
			{
				c_ws_plugin__s2member_database::lock_release($resource, $owner);
				return FALSE;
			}
			return $owner;
		}

		/**
		 * Release an event lease only when the caller owns the exact database lock.
		 *
		 * @since 261115.2020
		 * @param string $stripe_event_lock Event lock key.
		 * @param string $owner Owner token returned by _acquire_event_lock().
		 * @return bool Whether the exact lease was released.
		 */
		public static function _release_event_lock($stripe_event_lock, $owner = '')
		{
			if(!is_string($stripe_event_lock) || !preg_match('/^s2m_stripe_wh_lock_[a-f0-9]{32}$/D', $stripe_event_lock))
				return FALSE;
			return c_ws_plugin__s2member_database::lock_release('stripe-webhook/'.$stripe_event_lock, $owner) === TRUE;
		}

		/**
		 * Proxies a Stripe webhook event into s2Member's PayPal notify handler.
		 *
		 * @package s2Member\Stripe
		 * @since 260318
		 *
		 * @param array $ipn    PayPal-proxy payload.
		 * @param array $stripe Stripe log accumulator.
		 *
		 * @return bool TRUE on success; else FALSE.
		 */
		public static function _proxy_event_to_paypal($ipn, &$stripe)
		{
			if(!is_array($ipn) || empty($ipn['s2member_paypal_proxy']) || $ipn['s2member_paypal_proxy'] !== 'stripe')
				return FALSE;

			//261115.2110 Verified Stripe webhook forwarding avoids loopback HTTP; the opt-out retains signed HTTP support.
			$local_dispatch = apply_filters('ws_plugin__s2member_pro_stripe_notify_local_dispatch', TRUE, $ipn);
			//261117.0417 Internal PHP must not use a bearer key; only an explicitly selected HTTP fallback receives a signed credential.
			unset($ipn['s2member_paypal_proxy_verification']);
			$use_proxy_v2 = !$local_dispatch && apply_filters('ws_plugin__s2member_pro_stripe_notify_use_proxy_v2', FALSE, $ipn);
			if($use_proxy_v2)
			{
				//261111.0034 Sign the final POST body here rather than at individual call sites; later additions to the payload must never invalidate the HMAC.
				if(!is_array($ipn) || empty($ipn['s2member_paypal_proxy']) || $ipn['s2member_paypal_proxy'] !== 'stripe'
				|| !method_exists('c_ws_plugin__s2member_paypal_utilities', 'paypal_proxy_v2_sign')
				|| !is_string($signature = c_ws_plugin__s2member_paypal_utilities::paypal_proxy_v2_sign($ipn)))
				{
					$stripe['s2member_log'][] = 'Unable to sign the Stripe gateway notification for internal processing. No proxy request was sent.';
					return FALSE;
				}
				$ipn['s2member_paypal_proxy_verification'] = $signature;
			}
			else if(!$local_dispatch)
			{
				//261117.0417 Retain the old credential only for opted-out, non-v2 HTTP transport; a missing key cannot authenticate a fallback.
				$key = c_ws_plugin__s2member_paypal_utilities::paypal_proxy_key_gen();
				if(!is_string($key) || $key === '')
					return FALSE;
				$ipn['s2member_paypal_proxy_verification'] = $key;
			}

			try
			{
				$r = $local_dispatch
					? c_ws_plugin__s2member_paypal_utilities::paypal_checkout_notify_inprocess($ipn)
					: c_ws_plugin__s2member_utils_urls::remote(home_url('/?s2member_paypal_notify=1'), $ipn, array('timeout' => 20), TRUE);
			}
			catch(\Exception $e)
			{
				$r = array('code' => 0, 'message' => get_class($e), 'body' => '');
			}
			catch(\Error $e)
			{
				$r = array('code' => 0, 'message' => get_class($e), 'body' => '');
			}

			if(!is_array($r))
				$r = array('code' => 0, 'message' => 'request_failed', 'body' => '');

			if(($code = (int)$r['code']) >= 200 && $code <= 299)
				return TRUE;

			$stripe['s2member_log'][] = 'Unable to proxy this Stripe Webhook/IPN event through s2Member\'s core gateway processor.';
			$stripe['s2member_log'][] = 'Proxy response code: `'.$code.'`; message: `'.((string)$r['message']).'`.';
			return FALSE;
		}

		/**
		 * Handles Stripe Webhook/IPN event processing.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @param string              $customer_id Customer's ID in Stripe.
		 * @param Stripe_Subscription $stripe_subscription Customer's subscription object instance.
		 * @param string $event_invoice_id Paid event invoice ID, when present.
		 * @param bool $retry_required Set to TRUE on a provider failure requiring reconciliation; never clears a previous retry requirement.
		 * @param bool $allow_failed Whether an open final invoice may trigger a collection pause.
		 *
		 * @return string Additional log entry if ending subscription; else an empty string.
		 */
		public static function _maybe_end_subscription_after_payment($customer_id, $stripe_subscription, $event_invoice_id = '', &$retry_required = FALSE, $allow_failed = FALSE)
		{
			//261206.1106 Serialize payment-success and failure reconciliation by subscription, not by event ID. Re-read Stripe after acquiring the lease.
			if(!$customer_id || !($stripe_subscription instanceof \S2MemberPro\Stripe\Subscription)
			   || !self::finite_final_period($stripe_subscription))
				return '';

			$u = 'c_ws_plugin__s2member_pro_stripe_utilities';
			$input_time = time();
			$resource = 'stripe-finite-collection/'.(string)$stripe_subscription->id;
			if(!is_string($owner = c_ws_plugin__s2member_database::lock_acquire($resource, 900)))
			{
				$retry_required = TRUE;
				return '';
			}
			try
			{
				$u::init_stripe_sdk();
				$subscription = \S2MemberPro\Stripe\Subscription::retrieve((string)$stripe_subscription->id);
				if(!($subscription instanceof \S2MemberPro\Stripe\Subscription) || (string)$subscription->id !== (string)$stripe_subscription->id
				   || (is_object($subscription->customer) ? (string)$subscription->customer->id : (string)$subscription->customer) !== (string)$customer_id
				   || !($period = self::finite_final_period($subscription)))
					return '';

				//261206.1106 Once paused by s2Member, the original final invoice remains the target even if Stripe creates newer void invoices or an earlier invoice is recovered last.
				$marker = self::finite_collection_invoice_id($subscription);
				$latest = isset($subscription->latest_invoice) ? $subscription->latest_invoice : NULL;
				$invoice_id = $marker ? $marker : (is_object($latest) ? (isset($latest->id) ? (string)$latest->id : '') : (string)$latest);
				if(!preg_match('/^in_[A-Za-z0-9_]+$/D', $invoice_id) || (!$marker && $event_invoice_id && $event_invoice_id !== $invoice_id))
					return '';
				$invoice = \S2MemberPro\Stripe\Invoice::retrieve($invoice_id);
				if(!($invoice instanceof \S2MemberPro\Stripe\Invoice) || (string)$invoice->id !== $invoice_id
				   || $u::invoice_subscription_id($invoice) !== (string)$subscription->id || (string)$invoice->customer !== (string)$customer_id
				   || !self::finite_invoice_covers_period($invoice, $period, (string)$subscription->id))
					return '';

				//261206.1240 Repair a missing local finite cutoff after an acknowledged pause, even if the original invoice is still unpaid or a previous response was lost.
				if($marker && !self::schedule_finite_collection_eot($subscription, $period['end']))
				{
					$retry_required = TRUE;
					return '';
				}

				$paid = $u::subscription_invoice_is_paid($invoice, (string)$subscription->id, (string)$customer_id);
				//261206.1106 A failed event may already have recovered by the time it arrives. Use the fresh invoice status; never pause for an unverified or terminal invoice.
				if(!$paid && (!$allow_failed || $invoice->status !== 'open' || empty($invoice->amount_remaining)))
					return '';
				if(!$paid && $marker)
					return ''; //261206.1106 The same final invoice is already protected; leave its retry settings alone.

				//261206.1106 Canceling disables automatic collection of ALL outstanding invoices. If an earlier installment is still open/draft, keep it collectible too.
				$outstanding = $paid && self::finite_has_outstanding_invoices((string)$subscription->id, (string)$customer_id);
				if($outstanding && $marker)
					return '';
				if(c_ws_plugin__s2member_database::lock_is_owned($resource, $owner) !== TRUE)
				{
					$retry_required = TRUE;
					return '';
				}

				if(!$paid || $outstanding)
				{
					//261206.1114 Store the final invoice and site ownership on Stripe so recovery can finish even if the local member reaches EOT. Do not alter the access-through history.
					$result = \S2MemberPro\Stripe\Subscription::update((string)$subscription->id, array('pause_collection' => array('behavior' => 'void'),
						'metadata' => array('s2member_finite_final_invoice' => $invoice_id, 's2member_finite_owner' => self::finite_collection_owner((string)$subscription->id, $invoice_id))));
					$u::log_entry(__FUNCTION__, $input_time, array('subscription_id' => (string)$subscription->id, 'invoice_id' => $invoice_id), time(), $result);
					if($result instanceof \S2MemberPro\Stripe\Subscription && (string)$result->id === (string)$subscription->id
					   && self::finite_collection_invoice_id($result) === $invoice_id && ($confirmed_period = self::finite_final_period($result))
					   && $confirmed_period === $period)
					{
						//261206.1240 Collection can continue after the fixed access period. Schedule Core's ordinary EOT only after the provider has confirmed the pause.
						if(!self::schedule_finite_collection_eot($result, $period['end']))
						{
							$retry_required = TRUE;
							return '';
						}
						return 'Subscription `'.$subscription->id.'` has reached its final regular invoice. Subsequent collection paused; outstanding invoices remain collectible.';
					}
				}
				else
				{
					//261206.1106 Persist the original paid coverage before a late cancellation can dispatch its EOT event. Never extend the period to the recovery date.
					if($marker && !$u::record_current_subscription_invoice($invoice))
					{
						$retry_required = TRUE;
						return '';
					}
					//261206.1106 Compare provider period boundaries (also correct for Test Clocks). Never schedule an additional paid period after late recovery.
					$item = !empty($subscription->items->data[0]) ? $subscription->items->data[0] : NULL;
					$current_start = !empty($item->current_period_start) ? (int)$item->current_period_start : (int)$subscription->current_period_start;
					$late = $marker && $current_start >= $period['end'];
					if(c_ws_plugin__s2member_database::lock_is_owned($resource, $owner) !== TRUE)
					{
						$retry_required = TRUE;
						return '';
					}
					//261205.0756 Do not use the general cancellation helper: it finalizes/voids open invoices.
					$result = $late ? $subscription->cancel(array('invoice_now' => FALSE, 'prorate' => FALSE))
					                : \S2MemberPro\Stripe\Subscription::update((string)$subscription->id, array('cancel_at_period_end' => TRUE));
					$u::log_entry(__FUNCTION__, $input_time, array('subscription_id' => (string)$stripe_subscription->id, 'invoice_id' => $invoice_id), time(), $result);
					if($result instanceof \S2MemberPro\Stripe\Subscription && (string)$result->id === (string)$stripe_subscription->id
					   && ($late ? $result->status === 'canceled' : !empty($result->cancel_at_period_end)))
						return 'Subscription `'.$result->id.'` has completed its final regular payment. '.($late ? 'Auto-cancelled after the original final period ended.' : 'Auto-cancelling subscription after current period ends.');
				}
				//261206.0920 A write without provider acknowledgment is not durable completion. Let the caller request webhook redelivery.
				$retry_required = TRUE;
			}
			catch(\Exception $exception)
			{
				$retry_required = TRUE;
				$u::log_entry(__FUNCTION__, $input_time, array('subscription_id' => (string)$stripe_subscription->id), time(), $exception);
			}
			finally
			{
				c_ws_plugin__s2member_database::lock_release($resource, $owner);
			}
			return '';
		}

		/**
		 * Schedule the fixed contractual end of access independently of outstanding invoice collection.
		 * @since 261206.1240
		 */
		public static function schedule_finite_collection_eot($subscription, $period_end)
		{
			if(!($period = self::finite_final_period($subscription)) || $period['end'] !== (int)$period_end || !self::finite_collection_invoice_id($subscription)) return FALSE;
			$subscription_id = (string)$subscription->id;
			$customer_id = is_object($subscription->customer) ? (string)$subscription->customer->id : (string)$subscription->customer;
			$user_id = (int)c_ws_plugin__s2member_utils_users::get_user_id_with($subscription_id);
			//261206.1240 After EOT or subscription replacement there is no local membership to expire. Collection cleanup must still be allowed to finish.
			if(!$user_id) return TRUE;
			//261206.1240 Coordinate with Core's worker so a redelivery cannot recreate a cutoff between EOT deletion and subscription-association cleanup.
			$resource = 'auto-eot-system';
			if(!is_string($owner = c_ws_plugin__s2member_database::lock_acquire($resource, 60))) return FALSE;
			try
			{
				wp_cache_delete($user_id, 'user_meta');
				if((string)get_user_option('s2member_subscr_gateway', $user_id) !== 'stripe'
				   || (string)get_user_option('s2member_subscr_id', $user_id) !== $subscription_id
				   || (string)get_user_option('s2member_subscr_cid', $user_id) !== $customer_id) return TRUE;
				$user = new \WP_User($user_id);
				if(!$user->ID || $user->has_cap('administrator') || get_user_option('s2member_auto_eot_time', $user_id)) return TRUE;
				//261206.1240 The agreed end plus existing grace is an upper bound, NOT a paid-through record. Auto-EOT's existing enabled/disabled, demote/delete and refund policies still apply.
				$eot = c_ws_plugin__s2member_utils_time::auto_eot_time($user_id, '', '', '', 0, 0, (int)$period_end);
				$details = array('time'=>$eot, 'source'=>'stripe_finite_collection', 'updated_at'=>time(), 'subscr_id'=>$subscription_id);
				if($eot <= 0 || c_ws_plugin__s2member_database::lock_is_owned($resource, $owner) !== TRUE) return FALSE;
				//261206.1240 Write provenance first so a failed EOT write can be retried without mistaking our own cutoff for a manually scheduled EOT.
				if(!update_user_option($user_id, 's2member_auto_eot_details', $details) && get_user_option('s2member_auto_eot_details', $user_id) !== $details) return FALSE;
				wp_cache_delete($user_id, 'user_meta');
				if((string)get_user_option('s2member_subscr_gateway', $user_id) !== 'stripe'
				   || (string)get_user_option('s2member_subscr_id', $user_id) !== $subscription_id
				   || (string)get_user_option('s2member_subscr_cid', $user_id) !== $customer_id || get_user_option('s2member_auto_eot_time', $user_id)) return TRUE;
				if(c_ws_plugin__s2member_database::lock_is_owned($resource, $owner) !== TRUE) return FALSE;
				return (bool)update_user_option($user_id, 's2member_auto_eot_time', $eot) || (int)get_user_option('s2member_auto_eot_time', $user_id) === $eot;
			}
			finally
			{
				c_ws_plugin__s2member_database::lock_release($resource, $owner);
			}
		}

		/**
		 * Reconcile a failed final invoice for a member's current subscription.
		 * @since 261206.1106
		 */
		public static function reconcile_failed_finite_invoice($invoice, &$retry_required)
		{
			$u = 'c_ws_plugin__s2member_pro_stripe_utilities';
			if(!($subscription_id = $u::invoice_subscription_id($invoice)) || empty($invoice->customer) || empty($invoice->id)
			   || !self::current_stripe_member($subscription_id, (string)$invoice->customer)) return '';
			$subscription = $u::get_customer_subscription((string)$invoice->customer, $subscription_id);
			if(!($subscription instanceof \S2MemberPro\Stripe\Subscription))
			{
				$retry_required = TRUE;
				return '';
			}
			return self::_maybe_end_subscription_after_payment((string)$invoice->customer, $subscription, (string)$invoice->id, $retry_required, TRUE);
		}

		/**
		 * Check for any invoice still eligible for collection, including an earlier installment.
		 * @since 261206.1106
		 */
		public static function finite_has_outstanding_invoices($subscription_id, $customer_id)
		{
			//261206.1106 Only existence matters. A one-result query avoids scanning years of paid invoices, and an ambiguous response must not authorize cancellation.
			foreach(array('open', 'draft') as $status)
			{
				$list = \S2MemberPro\Stripe\Invoice::all(array('subscription' => $subscription_id, 'status' => $status, 'limit' => 1));
				if(!isset($list->data, $list->has_more) || !is_array($list->data) || (!count($list->data) && $list->has_more))
					throw new \Exception('Unable to verify outstanding Stripe invoices.');
				foreach($list->data as $invoice)
				{
					if(!($invoice instanceof \S2MemberPro\Stripe\Invoice) || (string)$invoice->customer !== $customer_id
						|| c_ws_plugin__s2member_pro_stripe_utilities::invoice_subscription_id($invoice) !== $subscription_id || $invoice->status !== $status)
						throw new \Exception('Unable to verify ownership of an outstanding Stripe invoice.');
					return TRUE;
				}
			}
			return FALSE;
		}

		/** An s2Member-owned pause is identified by its original final invoice, not just a provider pause flag. */
		public static function finite_collection_invoice_id($subscription)
		{
			$id = !empty($subscription->metadata->s2member_finite_final_invoice) ? (string)$subscription->metadata->s2member_finite_final_invoice : '';
			return !empty($subscription->id) && preg_match('/^in_[A-Za-z0-9_]+$/D', $id) && !empty($subscription->metadata->s2member_finite_owner)
			       && hash_equals(self::finite_collection_owner((string)$subscription->id, $id), (string)$subscription->metadata->s2member_finite_owner) ? $id : '';
		}

		/** Verify which site established the pause, even after Core removes the local subscription IDs during EOT. */
		public static function finite_collection_owner($subscription_id, $invoice_id)
		{
			//261206.1114 Account credentials can be shared by sites. A site-bound marker authorizes only termination of this exact previously protected subscription/invoice pair.
			return hash_hmac('sha256', serialize(array(get_current_blog_id(), home_url('/'), $subscription_id, $invoice_id)), wp_salt('auth'));
		}

		/** Identify s2Member invoice lines for a read-only lookup if local subscription metadata has already been removed. */
		public static function finite_invoice_has_s2member_plan($invoice)
		{
			//261206.1114 Plan identity is only a lookup hint. Provider ownership, signed site marker and exact original final invoice are still required before any mutation.
			if(!isset($invoice->lines->data)) return FALSE;
			foreach($invoice->lines->data as $line)
			{
				$price = !empty($line->pricing->price_details->price) ? $line->pricing->price_details->price : (!empty($line->price) ? $line->price : (!empty($line->plan) ? $line->plan : ''));
				if(is_object($price)) $price = isset($price->id) ? $price->id : '';
				if(is_string($price) && strpos($price, 's2_plan_') === 0) return TRUE;
			}
			return FALSE;
		}

		/**
		 * Whether a verified Stripe object belongs to the member's current subscription.
		 * @since 261206.0920
		 */
		public static function current_stripe_member($subscription_id, $customer_id)
		{
			if(!$subscription_id || !$customer_id || !($user_id = c_ws_plugin__s2member_utils_users::get_user_id_with($subscription_id))) return FALSE;
			return (string)get_user_option('s2member_subscr_gateway', $user_id) === 'stripe'
			       && (string)get_user_option('s2member_subscr_id', $user_id) === $subscription_id
			       && (string)get_user_option('s2member_subscr_cid', $user_id) === $customer_id;
		}

		/**
		 * Reconcile a verified paid invoice independently of the monetary notification filters.
		 * @since 261206.0920
		 */
		public static function reconcile_current_finite_invoice($invoice, &$subscription, &$retry_required)
		{
			$u = 'c_ws_plugin__s2member_pro_stripe_utilities';
			if(!($subscription_id = $u::invoice_subscription_id($invoice)) || empty($invoice->customer) || empty($invoice->id)
			   || !$u::subscription_invoice_is_paid($invoice, $subscription_id, (string)$invoice->customer)) return '';
			$member = self::current_stripe_member($subscription_id, (string)$invoice->customer);
			//261206.1114 After EOT there may be no local member association. Look up only recognizable s2Member invoices, and require this site's authenticated pause marker before acting.
			if(!$member && (c_ws_plugin__s2member_utils_users::get_user_id_with($subscription_id) || !self::finite_invoice_has_s2member_plan($invoice))) return '';
			//261206.0920 A failed provider lookup must not silently acknowledge this payment event.
			$subscription = $u::get_customer_subscription((string)$invoice->customer, $subscription_id);
			if(!($subscription instanceof \S2MemberPro\Stripe\Subscription))
			{
				$subscription = NULL;
				$retry_required = TRUE;
				return '';
			}
			if(!$member && !self::finite_collection_invoice_id($subscription)) { $subscription = NULL; return ''; }
			return self::_maybe_end_subscription_after_payment((string)$invoice->customer, $subscription, (string)$invoice->id, $retry_required);
		}

		/**
		 * The original agreed final regular period, including an s2Member-owned collection pause after that period.
		 * @since 261206.1106
		 */
		public static function finite_final_period($subscription)
		{
			if(!is_object($subscription) || empty($subscription->id) || !isset($subscription->status) || !in_array($subscription->status, array('active', 'past_due'), TRUE)
			   || !empty($subscription->cancel_at_period_end) || !empty($subscription->cancel_at) || !empty($subscription->schedule))
				return FALSE;
			$marker = self::finite_collection_invoice_id($subscription);
			//261206.1106 Never take over an administrator's pause, resume date, cancellation or subscription schedule. A marker without its original pause is also ambiguous.
			if($marker ? (empty($subscription->pause_collection) || $subscription->pause_collection->behavior !== 'void' || !empty($subscription->pause_collection->resumes_at))
			           : (!empty($subscription->pause_collection) || !empty($subscription->metadata->s2member_finite_final_invoice) || !empty($subscription->metadata->s2member_finite_owner))) return FALSE;
			$item = NULL;
			if(isset($subscription->items))
			{
				if(!isset($subscription->items->data) || count($subscription->items->data) !== 1 || !empty($subscription->items->has_more))
					return FALSE;
				$item = $subscription->items->data[0];
				if(empty($item->id)) return FALSE;
			}
			$plan = !empty($item->plan) ? $item->plan : (isset($subscription->plan) ? $subscription->plan : NULL);
			if(!isset($plan->metadata->recurring, $plan->metadata->recurring_times, $plan->interval, $plan->interval_count)) return FALSE;
			$recurring = filter_var($plan->metadata->recurring, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
			if($recurring === NULL || !preg_match('/^-?[0-9]+$/D', (string)$plan->metadata->recurring_times)) return FALSE;
			$cycles = $recurring ? (int)$plan->metadata->recurring_times : 1;
			$count = (int)$plan->interval_count;
			$units = array('day'=>'D', 'week'=>'W', 'month'=>'M', 'year'=>'Y');
			if($cycles < 1 || $cycles > 10000 || $count < 1 || $count > 1095 || !isset($units[$plan->interval])) return FALSE;
			// Stripe's anchor is UTC. Use the original anchor for both boundaries, not repeated clamped month additions.
			$anchor = !empty($subscription->trial_end) ? (int)$subscription->trial_end : (!empty($subscription->billing_cycle_anchor) ? (int)$subscription->billing_cycle_anchor : 0);
			if(!$anchor) $anchor = !empty($subscription->start_date) ? (int)$subscription->start_date : (!empty($subscription->start) ? (int)$subscription->start : 0);
			$start = !empty($item->current_period_start) ? (int)$item->current_period_start : (!empty($subscription->current_period_start) ? (int)$subscription->current_period_start : 0);
			$end = !empty($item->current_period_end) ? (int)$item->current_period_end : (!empty($subscription->current_period_end) ? (int)$subscription->current_period_end : 0);
			if($anchor <= 0 || $start < $anchor || $end <= $start) return FALSE;
			$date = new \DateTimeImmutable('@'.$anchor);
			$expected_start = $cycles === 1 ? $anchor : c_ws_plugin__s2member_pro_utilities::calendar_add_period($date, $count * ($cycles - 1), $units[$plan->interval])->getTimestamp();
			$expected_end = c_ws_plugin__s2member_pro_utilities::calendar_add_period($date, $count * $cycles, $units[$plan->interval])->getTimestamp();
			if(($start !== $expected_start || $end !== $expected_end) && (!$marker || $start < $expected_end)) return FALSE;
			return array('start'=>$expected_start, 'end'=>$expected_end, 'item_id'=>!empty($item->id) ? (string)$item->id : '');
		}

		/** Verify the paid invoice has exactly one matching, non-proration subscription line. */
		public static function finite_invoice_covers_period($invoice, $period, $subscription_id)
		{
			if(!isset($invoice->billing_reason) || !in_array($invoice->billing_reason, array('subscription_create','subscription_cycle','subscription'), TRUE)
			   || !isset($invoice->lines->data, $invoice->lines->has_more) || $invoice->lines->has_more) return FALSE;
			$matches = 0;
			foreach($invoice->lines->data as $line)
			{
				$item_id = ''; $line_sub = '';
				if(isset($line->parent))
				{
					if(!isset($line->parent->type) || $line->parent->type !== 'subscription_item_details' || !isset($line->parent->subscription_item_details)) continue;
					$details = $line->parent->subscription_item_details;
					if(!isset($details->proration) || $details->proration !== FALSE) return FALSE;
					$item_id = isset($details->subscription_item) ? (string)$details->subscription_item : '';
					$line_sub = isset($details->subscription) ? (string)$details->subscription : '';
				}
				else
				{
					if(!isset($line->type) || $line->type !== 'subscription') continue;
					if(!isset($line->proration) || $line->proration !== FALSE) return FALSE;
					$item_id = isset($line->subscription_item) ? (string)$line->subscription_item : '';
					$line_sub = isset($line->subscription) ? (string)$line->subscription : '';
				}
				if(($period['item_id'] && $item_id !== $period['item_id']) || ($line_sub && $line_sub !== $subscription_id)
				   || !isset($line->period->start, $line->period->end) || (int)$line->period->start !== $period['start'] || (int)$line->period->end !== $period['end']) return FALSE;
				$matches++;
			}
			return $matches === 1;
		}
	}
}
