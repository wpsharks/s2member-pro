<?php
// @codingStandardsIgnoreFile
/**
 * Stripe utilities.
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

if(!class_exists('c_ws_plugin__s2member_pro_stripe_utilities'))
{
	/**
	 * Stripe utilities.
	 *
	 * @package s2Member\Stripe
	 * @since 140617
	 */
	class c_ws_plugin__s2member_pro_stripe_utilities
	{
		/**
		 * Load Stripe SDK, set API Key, API Version, and App Info.
		 * 
		 */
		public static function init_stripe_sdk()
		{
			//261203.0153 Pin this integration's requests, not the merchant account or existing webhook endpoints.
			$stripe_api_version = '2026-02-25.clover';

			//261202.0313 Always load our private SDK so other Stripe integrations cannot share or overwrite our API configuration.
			require_once dirname(__FILE__).'/stripe-sdk/init.php';
			\S2MemberPro\Stripe\Stripe::setApiKey($GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_secret_key']);
			\S2MemberPro\Stripe\Stripe::setApiVersion($stripe_api_version);
			\S2MemberPro\Stripe\Stripe::setAppInfo('WordPress s2Member Pro', WS_PLUGIN__S2MEMBER_PRO_VERSION, "https://s2member.com");
		}

		/** One canonical event list, including Stripe's explicit-selection requirement if applicable. */
		public static function stripe_webhook_event_names($explicit_only = FALSE)
		{
			//261213.0120 Mark new Selection required events TRUE; none of the current ten require explicit selection.
			$events = array('invoice.payment_succeeded' => FALSE, 'invoice.paid' => FALSE, 'invoice.payment_failed' => FALSE,
			                'invoice.payment_action_required' => FALSE, 'setup_intent.setup_failed' => FALSE, 'customer.deleted' => FALSE,
			                'customer.subscription.updated' => FALSE, 'customer.subscription.deleted' => FALSE,
			                'charge.refunded' => FALSE, 'charge.dispute.created' => FALSE);
			return array_keys($explicit_only ? array_filter($events) : $events);
		}

		/** Stripe wildcard subscriptions do not necessarily generate events marked Selection required. */
		public static function stripe_webhook_event_plan($required, $explicit, $existing)
		{
			$events = c_ws_plugin__s2member_utils_webhooks::event_union($required, $existing);
			if($events === FALSE)
				return array('reason' => 'invalid_events');
			if(in_array('*', $existing, TRUE) && ($missing = array_values(array_diff($explicit, $existing))))
				//261213.0120 Do not replace a wildcard with a narrower list or assume Stripe accepts mixing it with names.
				return array('reason' => 'explicit_events_required', 'missing_explicit' => $missing);
			return array('events' => $events);
		}

		/** Stripe webhook configuration uses the saved credentials, never submitted unsaved values. */
		public static function stripe_webhook_configured()
		{
			$o = $GLOBALS['WS_PLUGIN__']['s2member']['o'];
			return !empty($o['pro_gateways_enabled']) && in_array('stripe', (array)$o['pro_gateways_enabled'], TRUE)
			       && !empty($o['pro_stripe_api_secret_key']) && !empty($o['pro_stripe_api_publishable_key']);
		}

		/** Account/site identity is independent of the event requirements, including their explicit-selection flags. */
		protected static function stripe_webhook_context()
		{
			$o = $GLOBALS['WS_PLUGIN__']['s2member']['o'];
			$url = home_url('/?s2member_pro_stripe_notify=1');
			$secret = (string)$o['pro_stripe_api_secret_key'];
			$publishable = (string)$o['pro_stripe_api_publishable_key'];
			$mode = preg_match('/^(sk|rk)_test_/', $secret) ? 'test' : 'live';
			$identity = c_ws_plugin__s2member_utils_webhooks::fingerprint(array(), array($url, $secret, $publishable, $mode));
			$fingerprint = c_ws_plugin__s2member_utils_webhooks::fingerprint(self::stripe_webhook_event_names(), array($identity, self::stripe_webhook_event_names(TRUE)));
			return compact('url', 'secret', 'publishable', 'mode', 'identity', 'fingerprint');
		}

		/** Synchronize an explicitly selected or previously verified endpoint; discover only when necessary. */
		public static function stripe_webhook_sync($manual = FALSE, $selected_id = '', $discover = FALSE)
		{
			if(!self::stripe_webhook_configured())
				return array('ok' => FALSE, 'reason' => 'missing_credentials');
			$c = self::stripe_webhook_context();
			$scope = 'stripe_'.$c['mode'];
			return c_ws_plugin__s2member_utils_webhooks::sync($scope, $c['fingerprint'], function() use ($c, $scope, $manual, $selected_id, $discover)
			{
				if(!preg_match('/^(sk|rk)_'.$c['mode'].'_/', $c['secret']) || strpos($c['publishable'], 'pk_'.$c['mode'].'_') !== 0)
					return array('reason' => 'credential_mode_mismatch');
				$state = c_ws_plugin__s2member_utils_webhooks::state($scope);
				if(!isset($state['identity']) || $state['identity'] !== $c['identity'])
					$state = array();
				$bound = !empty($state['bound_id']) ? $state['bound_id'] : '';
				if($selected_id !== '')
				{
					//261213.0120 A selection must originate from a discovery for the same saved credentials and URL.
					if(!$manual || $discover || !is_string($selected_id) || !preg_match('/^we_[A-Za-z0-9_]+$/D', $selected_id)
					   || empty($state['candidates'][$selected_id]))
						return array('reason' => 'invalid_selection');
					$bound = $selected_id;
				}
				return self::stripe_webhook_call(function() use ($c, $manual, $bound, $discover, $selected_id)
				{
					return self::stripe_webhook_reconcile($c['url'], $c['mode'] === 'live', $manual, $bound, $discover, $selected_id !== '');
				});
			}, $manual, $c['identity']);
		}

		/** Return only non-secret endpoint metadata for the status and selection UI. */
		protected static function stripe_webhook_candidate($endpoint, $url, $live)
		{
			if(!isset($endpoint->id, $endpoint->url, $endpoint->livemode, $endpoint->status, $endpoint->enabled_events)
			   || !is_string($endpoint->id) || !preg_match('/^we_[A-Za-z0-9_]+$/D', $endpoint->id)
			   || $endpoint->url !== $url || $endpoint->livemode !== $live || !empty($endpoint->application)
			   || !in_array($endpoint->status, array('enabled', 'disabled'), TRUE))
				return FALSE;
			$events = $endpoint->enabled_events;
			$required = self::stripe_webhook_event_names();
			if(c_ws_plugin__s2member_utils_webhooks::event_union($required, $events) === FALSE)
				return FALSE;
			$covered = in_array('*', $events, TRUE) ? array_diff(self::stripe_webhook_event_names(TRUE), $events) : array_diff($required, $events);
			return array('api_version' => isset($endpoint->api_version) && is_string($endpoint->api_version) ? $endpoint->api_version : '',
			             'status' => $endpoint->status, 'required_count' => count($required) - count($covered));
		}

		/** Find exact URL matches across all pages, including disabled endpoints; never guess among duplicates. */
		protected static function stripe_webhook_discover($url, $live)
		{
			$matches = array();
			$params = array('limit' => 100);
			for($page = 0; $page < 10; $page++)
			{
				self::$stripe_webhook_phase = 'discovery';
				$list = \S2MemberPro\Stripe\WebhookEndpoint::all($params);
				if(!isset($list->data, $list->has_more) || !is_array($list->data))
					return array('reason' => 'discovery_failed');
				foreach($list->data as $endpoint)
					if(isset($endpoint->url) && $endpoint->url === $url)
					{
						$candidate = self::stripe_webhook_candidate($endpoint, $url, $live);
						if($candidate === FALSE)
							return array('reason' => 'endpoint_mismatch_or_disabled');
						$matches[$endpoint->id] = $candidate;
					}
				if(!$list->has_more)
					return array('candidates' => $matches);
				$data = $list->data;
				$last = end($data);
				if(!isset($last->id) || (isset($params['starting_after']) && $params['starting_after'] === $last->id))
					return array('reason' => 'discovery_failed');
				$params['starting_after'] = $last->id;
			}
			return array('reason' => 'discovery_incomplete');
		}

		/** Re-read the chosen endpoint before any mutation; creation is always explicit. */
		protected static function stripe_webhook_reconcile($url, $live, $allow_create, $bound, $discover, $selected)
		{
			self::init_stripe_sdk();
			$required = self::stripe_webhook_event_names();
			$explicit = self::stripe_webhook_event_names(TRUE);
			$op = 'verified';
			$id = $bound;
			//261213.0120 Automatic maintenance of a known ID avoids enumeration. Manual discovery is read-only.
			if($discover || !$id || ($allow_create && !$selected))
			{
				$found = self::stripe_webhook_discover($url, $live);
				if(!isset($found['candidates']))
					return $found;
				$matches = $found['candidates'];
				if($discover)
				{
					//261213.0120 Discovery must not turn a healthy, already maintained endpoint into a failure notice.
					if($id && isset($matches[$id]) && $matches[$id]['status'] === 'enabled' && $matches[$id]['required_count'] === count($required))
						return array('ok' => TRUE, 'id' => $id, 'op' => 'verified', 'api_version' => $matches[$id]['api_version'], 'candidates' => $matches);
					return array('reason' => $matches ? 'selection_required' : 'missing_endpoint', 'candidates' => $matches);
				}
				if($id && !isset($matches[$id]) && $matches)
					return array('reason' => 'selection_required', 'candidates' => $matches);
				if(!$id && count($matches) > 1)
					return array('reason' => 'ambiguous_endpoint', 'candidates' => $matches);
				if(!$matches)
				{
					if(!$allow_create)
						return array('reason' => 'missing_endpoint', 'candidates' => array());
					if(stripos($url, 'https://') !== 0)
						return array('reason' => 'https_required');
					if(apply_filters('ws_plugin__s2member_pro_stripe_webhook_signing_secrets', '') !== '')
						return array('reason' => 'external_signing_secret');
					// A new creation attempt must not replay a deleted endpoint's cached response.
					self::$stripe_webhook_phase = 'create';
					$endpoint = \S2MemberPro\Stripe\WebhookEndpoint::create(array('url' => $url, 'enabled_events' => $required,
					    'connect' => FALSE, 'api_version' => \S2MemberPro\Stripe\Stripe::getApiVersion(), 'description' => 's2Member Pro'),
					    array('idempotency_key' => 's2member-webhook-'.wp_generate_password(48, FALSE, FALSE)));
					$id = isset($endpoint->id) ? $endpoint->id : '';
					$op = 'created';
				}
				else if(!$id)
				{
					reset($matches);
					$id = key($matches);
				}
			}
			if(!is_string($id) || !preg_match('/^we_[A-Za-z0-9_]+$/D', $id))
				return array('reason' => 'invalid_endpoint');
			self::$stripe_webhook_phase = 'retrieve';
			$endpoint = \S2MemberPro\Stripe\WebhookEndpoint::retrieve($id);
			$candidate = self::stripe_webhook_candidate($endpoint, $url, $live);
			if($candidate === FALSE || $endpoint->id !== $id || $candidate['status'] !== 'enabled')
				return array('reason' => 'endpoint_mismatch_or_disabled');
			$existing = $endpoint->enabled_events;
			$plan = self::stripe_webhook_event_plan($required, $explicit, $existing);
			if(!isset($plan['events']))
				return $plan;
			$events = $plan['events'];
			if($events !== $existing)
			{
				self::$stripe_webhook_phase = 'update';
				\S2MemberPro\Stripe\WebhookEndpoint::update($id, array('enabled_events' => $events));
				self::$stripe_webhook_phase = 'verify_update';
				$endpoint = \S2MemberPro\Stripe\WebhookEndpoint::retrieve($id);
				$candidate = self::stripe_webhook_candidate($endpoint, $url, $live);
				if($candidate === FALSE || $endpoint->id !== $id || $candidate['status'] !== 'enabled'
				   || array_diff($events, $endpoint->enabled_events)
				   || $candidate['required_count'] !== count($required))
					return array('reason' => 'verification_failed');
				if($op !== 'created')
					$op = 'updated';
			}
			return array('ok' => TRUE, 'id' => $id, 'op' => $op, 'api_version' => $candidate['api_version']);
		}

		/** Classify Stripe API failures without treating a temporary connection problem like a broken credential. */
		protected static function stripe_webhook_exception_reason($e)
		{
			if($e instanceof \S2MemberPro\Stripe\Exception\AuthenticationException)
				return 'credential_rejected';
			if($e instanceof \S2MemberPro\Stripe\Exception\PermissionException)
				return 'permission_denied';
			if($e instanceof \S2MemberPro\Stripe\Exception\ApiConnectionException || $e instanceof \S2MemberPro\Stripe\Exception\RateLimitException)
				return 'temporary_provider_error';
			if($e instanceof \S2MemberPro\Stripe\Exception\InvalidRequestException)
				return 'provider_request_rejected';
			return 'provider_error';
		}

		/** Run Stripe webhook work with provider failures classified for administrator UX. */
		protected static $stripe_webhook_diagnostic = '';
		protected static $stripe_webhook_phase = '';

		protected static function stripe_webhook_call($callback)
		{
			self::$stripe_webhook_phase = '';
			try { return call_user_func($callback); }
			catch(\Exception $e)
			{
				$reason = self::stripe_webhook_exception_reason($e);
				if($e instanceof \S2MemberPro\Stripe\Exception\ApiErrorException)
				{
					// Never log raw provider messages or response bodies, which may contain credentials.
					$code = $e->getStripeCode();
					$request = $e->getRequestId();
					$details = (self::$stripe_webhook_phase ? self::$stripe_webhook_phase.': ' : '').'HTTP '.(int)$e->getHttpStatus();
					if(is_string($code) && preg_match('/^[a-z][a-z0-9_]{0,79}$/D', $code) && !preg_match('/^(sk|rk|pk|whsec)_/', $code))
						$details .= ', code '.$code;
					if(is_string($request) && preg_match('/^req_[A-Za-z0-9]{1,80}$/D', $request))
						$details .= ', request '.$request;
					// Expose only structured diagnostics in the immediate manual redirect, not persistent state.
					self::$stripe_webhook_diagnostic = $details;
				}
				return array('ok' => FALSE, 'reason' => $reason);
			}
		}

		/** Read-only verification of the configured Stripe webhook; never creates or updates an endpoint. */
		public static function stripe_webhook_test()
		{
			if(!self::stripe_webhook_configured())
				return array('ok' => FALSE, 'reason' => 'missing_credentials');
			$c = self::stripe_webhook_context();
			$scope = 'stripe_'.$c['mode'];
			return c_ws_plugin__s2member_utils_webhooks::sync($scope, $c['fingerprint'], function() use ($c, $scope)
			{
				return self::stripe_webhook_call(function() use ($c, $scope)
				{
					if(!preg_match('/^(sk|rk)_'.$c['mode'].'_/', $c['secret']) || strpos($c['publishable'], 'pk_'.$c['mode'].'_') !== 0)
						return array('reason' => 'credential_mode_mismatch');
					self::init_stripe_sdk();
					$state = c_ws_plugin__s2member_utils_webhooks::state($scope);
					$bound = !empty($state['identity']) && $state['identity'] === $c['identity'] && !empty($state['bound_id']) ? $state['bound_id'] : '';
					if($bound)
					{
						self::$stripe_webhook_phase = 'test_retrieve';
						try { $endpoint = \S2MemberPro\Stripe\WebhookEndpoint::retrieve($bound); }
						catch(\S2MemberPro\Stripe\Exception\InvalidRequestException $e)
						{
							if($e->getHttpStatus() === 404 && $e->getStripeCode() === 'resource_missing')
								return array('reason' => 'missing_endpoint');
							throw $e;
						}
						$candidate = self::stripe_webhook_candidate($endpoint, $c['url'], $c['mode'] === 'live');
						if($candidate === FALSE || $candidate['status'] !== 'enabled')
							return array('reason' => 'endpoint_mismatch_or_disabled');
						if($candidate['required_count'] !== count(self::stripe_webhook_event_names()))
							return array('reason' => 'missing_required_events');
						return array('ok' => TRUE, 'id' => $bound, 'op' => 'tested', 'api_version' => $candidate['api_version']);
					}
					$found = self::stripe_webhook_discover($c['url'], $c['mode'] === 'live');
					if(!isset($found['candidates']))
						return $found;
					if(!$found['candidates'])
						return array('reason' => 'missing_endpoint');
					if(count($found['candidates']) > 1)
						return array('reason' => 'selection_required', 'candidates' => $found['candidates']);
					$id = key($found['candidates']);
					$candidate = $found['candidates'][$id];
					if($candidate['status'] !== 'enabled')
						return array('reason' => 'endpoint_mismatch_or_disabled');
					if($candidate['required_count'] !== count(self::stripe_webhook_event_names()))
						return array('reason' => 'missing_required_events');
					return array('ok' => TRUE, 'id' => $id, 'op' => 'tested', 'api_version' => $candidate['api_version']);
				});
			}, TRUE, $c['identity']);
		}

		/** Human-readable Stripe-specific webhook health reason, without exposing provider secrets. */
		public static function stripe_webhook_reason($reason)
		{
			$messages = array(
				'credential_rejected' => 'Stripe rejected the saved API credentials.',
				'permission_denied' => 'The saved Stripe API credential does not have permission to manage webhooks.',
				'temporary_provider_error' => 'Stripe could not be reached. s2Member will try again automatically.',
				'provider_request_rejected' => 'Stripe rejected the webhook API request. Review the saved webhook configuration.',
				'missing_required_events' => 'The webhook is missing one or more required events.'
			);
			return isset($messages[$reason]) ? $messages[$reason] : c_ws_plugin__s2member_utils_webhooks::reason($reason);
		}

		/** Whether a failed automatic check establishes a configuration problem that needs administrator action. */
		public static function stripe_webhook_reason_needs_attention($reason)
		{
			return !in_array($reason, array('temporary_provider_error', 'provider_error', 'internal_error', 'busy', 'lock_expired', 'discovery_failed', 'discovery_incomplete'), TRUE);
		}

		/** Cheap local check on eligible admin visits; provider requests are rate-limited by state. */
		public static function stripe_webhook_maybe_sync()
		{
			if(c_ws_plugin__s2member_utils_webhooks::admin_request() && !empty($GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_webhook_auto_sync']))
				self::stripe_webhook_sync();
		}

		/** Handle the separate, nonce-protected manual POST without saving unsaved options. */
		public static function stripe_webhook_manual_sync()
		{
			if(!current_user_can('manage_options') || !current_user_can('create_users') || is_network_admin() || (is_multisite() && !is_super_admin())
			   || empty($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST')
				wp_die('Access denied.');
			check_admin_referer('s2member-stripe-webhook-sync');
			//261213.0120 Keep all operations on the separate nonce-protected POST form.
			$action = isset($_POST['s2member-stripe-webhook-operation']) && is_string($_POST['s2member-stripe-webhook-operation']) ? $_POST['s2member-stripe-webhook-operation'] : 'sync';
			$id = isset($_POST['s2member-stripe-webhook-id']) && is_string($_POST['s2member-stripe-webhook-id']) ? wp_unslash($_POST['s2member-stripe-webhook-id']) : '';
			if(!in_array($action, array('sync', 'discover', 'select', 'test'), TRUE) || ($action === 'select' && $id === ''))
				wp_die('Invalid webhook selection.');
			$result = $action === 'test' ? self::stripe_webhook_test() : self::stripe_webhook_sync(TRUE, $action === 'select' ? $id : '', $action === 'discover');
			$url = admin_url('admin.php?page=ws-plugin--s2member-pro-stripe-ops&s2member-open-panel=stripe-webhook');
			$outcome = 'failed';
			if($action === 'discover' && !empty($result['candidates']))
				$outcome = 'select';
			else if($action === 'discover' && isset($result['reason']) && $result['reason'] === 'missing_endpoint')
				$outcome = 'not_found';
			else if(!empty($result['ok']))
				$outcome = $action === 'test' ? 'tested' : (in_array($result['op'], array('created', 'updated', 'verified'), TRUE) ? $result['op'] : 'success');
			else if(!empty($result['candidates']))
				$outcome = 'select';
			wp_safe_redirect(add_query_arg(array('s2member-webhook-result' => $outcome, 's2member-webhook-diagnostic' => self::$stripe_webhook_diagnostic), $url).'#ws-plugin--s2member-pro-stripe-webhook');
			exit;
		}

		/** Read saved status for the currently configured Stripe environment. */
		public static function stripe_webhook_sync_state()
		{
			if(!self::stripe_webhook_configured())
				return array();
			$c = self::stripe_webhook_context();
			$state = c_ws_plugin__s2member_utils_webhooks::state('stripe_'.$c['mode']);
			return !empty($state['fingerprint']) && $state['fingerprint'] === $c['fingerprint'] ? $state : array();
		}

		/**
		 * Forward a server-created Stripe purchase notification and return its body.
		 *
		 * @since 261115.2110
		 * @param array $ipn Verified Stripe checkout's Notify fields.
		 * @return string The Notify response body, or an empty string after failed local forwarding.
		 */
		public static function stripe_notify_body($ipn)
		{
			if(!is_array($ipn) || !isset($ipn['s2member_paypal_proxy']) || $ipn['s2member_paypal_proxy'] !== 'stripe')
				return '';

			//261115.2110 Preserve loopback compatibility for sites depending on custom HTTP transport hooks.
			//261117.0417 The bearer key belongs only to explicit HTTP compatibility, never to a trusted in-process Notify payload.
			unset($ipn['s2member_paypal_proxy_verification']);
			if(!apply_filters('ws_plugin__s2member_pro_stripe_notify_local_dispatch', TRUE, $ipn))
			{
				$key = c_ws_plugin__s2member_paypal_utilities::paypal_proxy_key_gen();
				if(!is_string($key) || $key === '')
					return '';
				$ipn['s2member_paypal_proxy_verification'] = $key;
				return (string)c_ws_plugin__s2member_utils_urls::remote(home_url('/?s2member_paypal_notify=1'), $ipn, array('timeout' => 20));
			}

			try
			{
				$r = c_ws_plugin__s2member_paypal_utilities::paypal_checkout_notify_inprocess($ipn);
			}
			catch(\Exception $e)
			{
				self::log_entry(__FUNCTION__, time(), array(), time(), array('event' => 'notify_local_exception', 'type' => get_class($e)));
				return '';
			}
			catch(\Error $e)
			{
				self::log_entry(__FUNCTION__, time(), array(), time(), array('event' => 'notify_local_error', 'type' => get_class($e)));
				return '';
			}
			return is_array($r) && isset($r['code']) && (int)$r['code'] >= 200 && (int)$r['code'] < 300 && isset($r['body']) ? (string)$r['body'] : '';
		}

		/**
		 * Prepares durable Gateway Checkout state for a Stripe Pro-Form submission.
		 *
		 * @since 260830.0052
		 *
		 * @param array   $post_vars      Stripe Pro-Form post vars, updated with the authoritative Gateway Checkout identity.
		 * @param string  $operation      Gateway Checkout operation; `payment` or `subscription`.
		 * @param array   $purchase_terms Final server-side purchase terms.
		 * @param integer $user_id        WordPress user ID, if known.
		 *
		 * @return array|bool Gateway Checkout state, else FALSE.
		 */
		public static function prepare_gateway_checkout(&$post_vars, $operation = '', $purchase_terms = array(), $user_id = 0)
		{
			$post_vars = (array)$post_vars;
			$gateway_checkout_id = !empty($post_vars['gateway_checkout_id']) ? (string)$post_vars['gateway_checkout_id'] : '';
			$gateway_checkout_token = !empty($post_vars['gateway_checkout_token']) ? (string)$post_vars['gateway_checkout_token'] : '';
			//260907.2110 TO-DO: Move generic post-Notify fulfillment checkpoints into shared Gateway Checkout and apply them to Stripe so recovered successful checkouts cannot repeat outer side effects such as notifications, list processing, cancellations, or equivalent fulfillment work.
			$fingerprint = c_ws_plugin__s2member_gateway_checkouts::purchase_fingerprint((array)$purchase_terms);
			$existing_state = ($gateway_checkout_id && $gateway_checkout_token && c_ws_plugin__s2member_gateway_checkouts::browser_token_verify($gateway_checkout_id, $gateway_checkout_token))
				? c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id) : FALSE;
			$state = c_ws_plugin__s2member_gateway_checkouts::create_or_resume('stripe', $operation, $gateway_checkout_id, $gateway_checkout_token, $fingerprint, $user_id);

			if(!$state && $existing_state && (string)$existing_state['gateway'] === 'stripe' && (string)$existing_state['operation'] === (string)$operation
			   && empty($existing_state['gateway_ids']) && empty($existing_state['gateway_status']) && (string)$existing_state['fulfillment_status'] === 'pending')
			{
				//260830.0052 Purchase terms may change before gateway work begins (e.g., checkout option/coupon changes); only a pristine checkout can be replaced automatically.
				$state = c_ws_plugin__s2member_gateway_checkouts::create('stripe', $operation, $fingerprint, $user_id);
			}
			if(!$state)
				return FALSE;

			//260830.0059 If server validation replaced a stale/mismatched browser identity, prevent history.state from restoring the superseded checkout on the retry form.
			if($gateway_checkout_id && !hash_equals((string)$gateway_checkout_id, (string)$state['id']))
				$post_vars['gateway_checkout_reset'] = '1';

			$post_vars['gateway_checkout_id']    = (string)$state['id'];
			$post_vars['gateway_checkout_token'] = c_ws_plugin__s2member_gateway_checkouts::browser_token($state['id']);
			$post_vars['request_id']              = (string)$state['id']; //260830.0052 Compatibility alias for the v260829 same-render idempotency field.
			//260830.0052 Once durable state exists, only Stripe object IDs recovered from that signed checkout are authoritative; never trust independently posted intent/subscription IDs.
			$post_vars['pi_id']   = !empty($state['gateway_ids']['payment_intent_id']) ? (string)$state['gateway_ids']['payment_intent_id'] : '';
			$post_vars['seti_id'] = !empty($state['gateway_ids']['setup_intent_id']) ? (string)$state['gateway_ids']['setup_intent_id'] : '';
			$post_vars['sub_id']  = !empty($state['gateway_ids']['subscription_id']) ? (string)$state['gateway_ids']['subscription_id'] : '';

			return $state;
		}

		/**
		 * Updates Stripe object IDs/status/context in Gateway Checkout state.
		 *
		 * @since 260830.0052
		 *
		 * @param string $gateway_checkout_id Gateway Checkout ID.
		 * @param array  $gateway_ids         Stripe object IDs to merge into existing state.
		 * @param string $gateway_status      Optional Stripe status.
		 * @param array  $context             Stripe-specific context to merge into existing state.
		 * @param string $fulfillment_status  Optional local fulfillment status.
		 *
		 * @return array|bool Updated state, else FALSE.
		 */
		public static function update_gateway_checkout($gateway_checkout_id = '', $gateway_ids = array(), $gateway_status = '', $context = array(), $fulfillment_status = '')
		{
			$state = c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id);
			if(!$state || (string)$state['gateway'] !== 'stripe')
				return FALSE;

			//260925.0232 Patch only Stripe-owned operational keys against the latest stored checkout version; concurrent browser/webhook writes must not replace each other's context.
			$updates = array('gateway_ids' => (array)$gateway_ids, 'context' => (array)$context);
			if($gateway_status !== '')
				$updates['gateway_status'] = (string)$gateway_status;
			if($fulfillment_status !== '')
				$updates['fulfillment_status'] = (string)$fulfillment_status;

			return c_ws_plugin__s2member_gateway_checkouts::patch($gateway_checkout_id, $updates);
		}

		/**
		 * Resolves a final signed browser success URL from the IPN proxy return and configured Pro-Form success URL.
		 *
		 * @since 260925.0232
		 *
		 * @param string $proxy_return_url       URL returned by the local IPN proxy.
		 * @param string $configured_success_url Original encrypted Pro-Form success URL/template.
		 * @param string $browser_response       Final browser response used for success placeholders.
		 *
		 * @return string Final signed redirect URL, else an empty string.
		 */
		public static function gateway_checkout_success_redirect($proxy_return_url = '', $configured_success_url = '', $browser_response = '')
		{
			$proxy_return_url = trim((string)$proxy_return_url);
			$configured_success_url = trim((string)$configured_success_url);
			if(!$proxy_return_url || !$configured_success_url || substr($proxy_return_url, 0, 2) !== substr($configured_success_url, 0, 2))
				return '';

			$success_url = str_ireplace(array('%%s_response%%', '%%response%%'), array(urlencode(c_ws_plugin__s2member_utils_encryption::encrypt((string)$browser_response)), urlencode((string)$browser_response)), $proxy_return_url);
			$success_url = trim(preg_replace('/%%(.+?)%%/i', '', $success_url));

			return $success_url ? c_ws_plugin__s2member_utils_urls::add_s2member_sig($success_url, 's2p-v') : '';
		}

		/**
		 * Waits briefly for another request to publish terminal Stripe Gateway Checkout fulfillment.
		 *
		 * @since 260925.0411
		 *
		 * @param string  $gateway_checkout_id Gateway Checkout ID.
		 * @param integer $timeout_ms          Maximum wait in milliseconds.
		 *
		 * @return array|bool Fulfilled Gateway Checkout state, else FALSE.
		 */
		public static function wait_for_gateway_checkout_fulfillment($gateway_checkout_id = '', $timeout_ms = 5000)
		{
			$timeout_ms = max(0, min(10000, abs((int)$timeout_ms)));
			$deadline = microtime(TRUE) + ($timeout_ms / 1000);

			do
			{
				//260925.0411 A duplicate browser IPN can finish while the webhook worker is still publishing checkout fulfillment; bypass this request's stale option cache while they converge.
				$state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached($gateway_checkout_id);
				if(!$state || (string)$state['gateway'] !== 'stripe')
					return FALSE;
				if((string)$state['fulfillment_status'] === 'fulfilled')
					return $state;

				if(microtime(TRUE) >= $deadline)
					break;

				usleep(50000);
			}
			while(TRUE);

			return FALSE;
		}

		/**
		 * Gets the Stripe Gateway Checkout state represented by Pro-Form post vars.
		 *
		 * @since 260830.0052
		 *
		 * @param array $post_vars Stripe Pro-Form post vars.
		 *
		 * @return array|bool Gateway Checkout state, else FALSE.
		 */
		public static function gateway_checkout_state($post_vars = array())
		{
			$gateway_checkout_id = !empty($post_vars['gateway_checkout_id']) ? (string)$post_vars['gateway_checkout_id'] : '';
			$gateway_checkout_token = !empty($post_vars['gateway_checkout_token']) ? (string)$post_vars['gateway_checkout_token'] : '';
			$state = ($gateway_checkout_id && $gateway_checkout_token && c_ws_plugin__s2member_gateway_checkouts::browser_token_verify($gateway_checkout_id, $gateway_checkout_token))
				? c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id) : FALSE;

			if(!$state || (string)$state['gateway'] !== 'stripe')
				return FALSE;
			//260830.0135 A browser token cannot resume or mutate a checkout already bound to another logged-in WordPress user.
			if(!empty($state['user_id']) && (int)$state['user_id'] !== get_current_user_id())
				return FALSE;

			return $state;
		}

		/**
		 * Advances a terminal Stripe object's generation while preserving the logical Gateway Checkout.
		 *
		 * @since 260830.0052
		 *
		 * @param string $gateway_checkout_id Gateway Checkout ID.
		 * @param string $object_type         `payment` or `subscription`.
		 * @param array  $clear_gateway_ids   Gateway ID keys to clear for the replacement object.
		 *
		 * @return integer|bool New generation number, else FALSE.
		 */
		public static function advance_gateway_checkout_generation($gateway_checkout_id = '', $object_type = '', $clear_gateway_ids = array())
		{
			$state = c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id);
			if(!$state || (string)$state['gateway'] !== 'stripe' || !$object_type)
				return FALSE;

			$key = 'stripe_'.sanitize_key((string)$object_type).'_generation';
			//261115.0528 Allocate and persist each Stripe generation atomically with its stale gateway-ID reset.
			return c_ws_plugin__s2member_gateway_checkouts::advance_generation($gateway_checkout_id, $key, (array)$clear_gateway_ids);
		}

		/**
		 * Finds a Stripe PaymentIntent previously created for a Gateway Checkout generation.
		 *
		 * @since 260830.0052
		 *
		 * @param string  $customer_id         Stripe Customer ID.
		 * @param string  $gateway_checkout_id Gateway Checkout ID.
		 * @param integer $generation          Gateway Checkout payment generation.
		 *
		 * @return object|bool PaymentIntent, else FALSE.
		 */
		public static function find_gateway_checkout_payment_intent($customer_id = '', $gateway_checkout_id = '', $generation = 1)
		{
			if(!$customer_id || !$gateway_checkout_id)
				return FALSE;

			self::init_stripe_sdk();
			$state = c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id);
			if(!$state || (string)$state['gateway'] !== 'stripe')
				return FALSE;

			if(!empty($state['gateway_ids']['payment_intent_id']))
			{
				try
				{
					$intent = \S2MemberPro\Stripe\PaymentIntent::retrieve((string)$state['gateway_ids']['payment_intent_id']);
					$metadata_generation = !empty($intent->metadata->s2member_gateway_checkout_generation) ? (int)$intent->metadata->s2member_gateway_checkout_generation : 1;
					if((string)$intent->customer === (string)$customer_id && !empty($intent->metadata->s2member_gateway_checkout_id)
					   && hash_equals((string)$gateway_checkout_id, (string)$intent->metadata->s2member_gateway_checkout_id) && $metadata_generation === (int)$generation)
						return $intent;
				}
				catch(exception $exception)
				{
					//260830.0135 A stale locally stored Stripe ID must not suppress metadata-based recovery of the object created for this Gateway Checkout.
				}
			}

			$params = array('customer' => $customer_id, 'limit' => 100);
			if(!empty($state['created_at']))
				$params['created'] = array('gte' => max(0, (int)$state['created_at'] - 60));
			$intents = \S2MemberPro\Stripe\PaymentIntent::all($params); //260830.0308 Let lookup failures abort checkout instead of risking a duplicate object.
			if(!empty($intents->data) && is_array($intents->data))
				foreach($intents->data as $intent)
				{
					$metadata_generation = !empty($intent->metadata->s2member_gateway_checkout_generation) ? (int)$intent->metadata->s2member_gateway_checkout_generation : 1;
					if(!empty($intent->metadata->s2member_gateway_checkout_id) && hash_equals((string)$gateway_checkout_id, (string)$intent->metadata->s2member_gateway_checkout_id) && $metadata_generation === (int)$generation)
						return $intent;
				}
			return FALSE;
		}

		/**
		 * Finds a Stripe Subscription previously created for a Gateway Checkout generation.
		 *
		 * @since 260830.0052
		 *
		 * @param string  $customer_id         Stripe Customer ID.
		 * @param string  $gateway_checkout_id Gateway Checkout ID.
		 * @param integer $generation          Gateway Checkout subscription generation.
		 *
		 * @return object|bool Subscription, else FALSE.
		 */
		public static function find_gateway_checkout_subscription($customer_id = '', $gateway_checkout_id = '', $generation = 1)
		{
			if(!$customer_id || !$gateway_checkout_id)
				return FALSE;

			self::init_stripe_sdk();
			$state = c_ws_plugin__s2member_gateway_checkouts::load_state($gateway_checkout_id);
			if(!$state || (string)$state['gateway'] !== 'stripe')
				return FALSE;

			$subscription = FALSE;
			if(!empty($state['gateway_ids']['subscription_id']))
			{
				try
				{
					$subscription = \S2MemberPro\Stripe\Subscription::retrieve((string)$state['gateway_ids']['subscription_id']);
					$metadata_generation = !empty($subscription->metadata->s2member_gateway_checkout_generation) ? (int)$subscription->metadata->s2member_gateway_checkout_generation : 1;
					if((string)$subscription->customer !== (string)$customer_id || empty($subscription->metadata->s2member_gateway_checkout_id)
					   || !hash_equals((string)$gateway_checkout_id, (string)$subscription->metadata->s2member_gateway_checkout_id) || $metadata_generation !== (int)$generation)
						$subscription = FALSE;
				}
				catch(exception $exception)
				{
					$subscription = FALSE; // A stale local ID must still fall through to metadata recovery.
				}
			}

			if(!$subscription)
			{
				$params = array('customer' => $customer_id, 'status' => 'all', 'limit' => 100);
				if(!empty($state['created_at']))
					$params['created'] = array('gte' => max(0, (int)$state['created_at'] - 60));
				$subscriptions = \S2MemberPro\Stripe\Subscription::all($params); //260830.0308 Let lookup failures abort checkout instead of risking a duplicate object.
				if(!empty($subscriptions->data) && is_array($subscriptions->data))
					foreach($subscriptions->data as $_subscription)
					{
						$metadata_generation = !empty($_subscription->metadata->s2member_gateway_checkout_generation) ? (int)$_subscription->metadata->s2member_gateway_checkout_generation : 1;
						if(!empty($_subscription->metadata->s2member_gateway_checkout_id) && hash_equals((string)$gateway_checkout_id, (string)$_subscription->metadata->s2member_gateway_checkout_id) && $metadata_generation === (int)$generation)
						{
							$subscription = \S2MemberPro\Stripe\Subscription::retrieve((string)$_subscription->id);
							break;
						}
					}
			}
			if(!$subscription)
				return FALSE;

			//260830.0308 Subscription creation requests expand these objects; recovered subscriptions need equivalent expansion for the existing checkout handlers.
			if(!empty($subscription->latest_invoice) && !is_object($subscription->latest_invoice))
				$subscription->latest_invoice = \S2MemberPro\Stripe\Invoice::retrieve((string)$subscription->latest_invoice);
			//261202.2259 Normalize the payment relationship only on the in-memory checkout response, not on a Stripe write request.
			if(self::uses_invoice_payments() && (string)$subscription->status !== 'incomplete_expired')
			{
				if(empty($subscription->latest_invoice) || self::invoice_subscription_id($subscription->latest_invoice) !== (string)$subscription->id)
					throw new \UnexpectedValueException('Stripe subscription checkout invoice mismatch.');
				//261203.0153 Never recover a renewal invoice as the original checkout payment.
				if(!empty($state['gateway_ids']['invoice_id']) && (string)$state['gateway_ids']['invoice_id'] !== (string)$subscription->latest_invoice->id)
					throw new \UnexpectedValueException('Stripe checkout no longer references the first invoice.');
				$subscription->latest_invoice->payment_intent = self::invoice_default_payment_intent($subscription->latest_invoice);
				if(empty($subscription->latest_invoice->payment_intent) && !self::subscription_invoice_is_paid($subscription->latest_invoice, (string)$subscription->id, (string)$customer_id))
					throw new \UnexpectedValueException('Stripe checkout invoice is not paid.');
			}
			else if(!self::uses_invoice_payments() && !empty($subscription->latest_invoice->payment_intent) && !is_object($subscription->latest_invoice->payment_intent))
				$subscription->latest_invoice->payment_intent = \S2MemberPro\Stripe\PaymentIntent::retrieve((string)$subscription->latest_invoice->payment_intent);
			if(!empty($subscription->pending_setup_intent) && !is_object($subscription->pending_setup_intent))
				$subscription->pending_setup_intent = \S2MemberPro\Stripe\SetupIntent::retrieve((string)$subscription->pending_setup_intent);

			return $subscription;
		}

		/**
		 * Get a Stripe customer object instance.
		 *
		 * @param integer $user_id If it's for an existing user; pass the user's ID (optional).
		 * @param string  $email Customer's email address (optional).
		 * @param string  $fname Customer's first name (optional).
		 * @param string  $lname Customer's last name (optional).
		 * @param array   $metadata Any metadata (optional).
		 * @param array   $post_vars Pro-Form post vars (optional).
		 *
		 * @return Stripe_Customer|string Customer object; else error message.
		 */
		public static function get_customer($user_id = 0, $email = '', $fname = '', $lname = '', $metadata = array(), $post_vars = array())
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$metadata = array_merge(self::_additional_customer_metadata($post_vars), (array)$metadata);
			$gateway_checkout_state = self::gateway_checkout_state($post_vars);
			$gateway_checkout_id = $gateway_checkout_state ? (string)$gateway_checkout_state['id'] : '';
			$customer = '';

			try // Obtain existing customer object; else create a new one.
			{
				if($gateway_checkout_state)
				{
					//260830.0308 Recover the exact Customer already tied to this checkout before falling back to s2Member's normal stored-ID/email lookup.
					if(!empty($gateway_checkout_state['gateway_ids']['customer_id']))
					{
						try
						{
							$customer = \S2MemberPro\Stripe\Customer::retrieve((string)$gateway_checkout_state['gateway_ids']['customer_id']);
						}
						catch(exception $exception)
						{
							$customer = ''; // A stale local ID must still fall through to metadata recovery.
						}
					}
					if((empty($customer) || !is_object($customer)) && $email && is_object($customers = \S2MemberPro\Stripe\Customer::all(array('email' => (string)$email, 'limit' => 100))) && !empty($customers->data) && is_array($customers->data))
						foreach($customers->data as $_customer)
							if(empty($_customer->deleted) && !empty($_customer->metadata->s2member_gateway_checkout_id)
							   && hash_equals($gateway_checkout_id, (string)$_customer->metadata->s2member_gateway_checkout_id))
							{
								$customer = $_customer;
								break;
							}
				}

				//260408 First try the stored Stripe customer id, but still fall back to email lookup if that id is stale or no longer retrievable.
				if((empty($customer) || !is_object($customer)) && $user_id && ($customer_id = get_user_option('s2member_subscr_cid', $user_id)))
				{
					try
					{
						$customer = \S2MemberPro\Stripe\Customer::retrieve($customer_id);
					}
					catch(exception $exception)
					{
						$customer = '';
					}
				}

				//260830.1632 !!! TO-DO: Reuse the earlier checkout email lookup here when available, preserving precedence: exact checkout metadata match -> stored customer ID -> ordinary email fallback. This can avoid a second Stripe Customer::all() call without weakening lost-response recovery.
				//260408 A stale stored customer id should not prevent reusing an existing customer found by email.
				if((empty($customer) || !is_object($customer)) && !empty($email))
				{
					try
					{
						if(is_object($customers = \S2MemberPro\Stripe\Customer::all(array('email' => $email, 'limit' => 1))))
							$customer = (isset($customers->data[0])) ? $customers->data[0] : '';
					}
					catch(exception $exception)
					{
						$customer = '';
					}
				}

				if(!empty($customer) && is_object($customer) && $metadata)
				{
					foreach($metadata as $_key => $_value)
						$customer->metadata->{$_key} = $_value;
					unset($_key, $_value); // Housekeeping.

					$customer->save(); // Update.
				}

				// If we don't have a Customer, let's create one.
				if(empty($customer) || !is_object($customer)) {
					$args = array(
						'email'    => $email,
						'name'     => trim($fname.' '.$lname),
						'metadata' => $metadata,
					);
					if($gateway_checkout_id)
						$args['metadata']['s2member_gateway_checkout_id'] = $gateway_checkout_id;
					// if we don't have a state, we didn't collect billing address.
					if (!empty($post_vars['state'])) {
						$args['address'] = array(
							'line1'       => $post_vars['street'],
							'city'        => $post_vars['city'],
							'state'       => $post_vars['state'],
							'country'     => $post_vars['country'],
							'postal_code' => $post_vars['zip'],
						);
					}
					//260830.0135 Customer creation is part of the same durable checkout; retry it idempotently if Stripe created the Customer but its response was lost.
					$customer = \S2MemberPro\Stripe\Customer::create($args, $gateway_checkout_id ? array('idempotency_key' => 's2member-cus-'.$gateway_checkout_id) : array());
				}
				if($gateway_checkout_state && is_object($customer) && !empty($customer->id))
					self::update_gateway_checkout((string)$gateway_checkout_state['id'], array('customer_id' => (string)$customer->id));

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $customer);

				return $customer;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		public static function _additional_customer_metadata($post_vars = array())
		{
			$post_vars = (array)$post_vars;
			$metadata  = array(); // Initialize.

			if(!empty($post_vars['first_name']) || !empty($post_vars['last_name']))
				$metadata['name'] = trim((string)@$post_vars['first_name'].' '.(string)@$post_vars['last_name']);

			if(c_ws_plugin__s2member_utils_ip::current())
				$metadata['ip'] = c_ws_plugin__s2member_utils_ip::current();

			return $metadata;
		}

		/**
		 * Set a Stripe customer source.
		 *
		 * @param string $customer_id Customer ID in Stripe.
		 * @param string $source_token Stripe source card/bank/bitcoin token.
		 * @param array  $post_vars Pro-Form post vars (optional).
		 * @param null|string $reject_prepaid Any non-empty value (or `false` or `0`)
		 * 	will override the global default setting for this instance.
		 *
		 * @return Stripe_Customer|string Customer object; else error message.
		 */
		public static function set_customer_source($customer_id, $source_token, $post_vars = array(), $reject_prepaid = null)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$metadata       = self::_additional_customer_metadata($post_vars);
			$source_details = self::_additional_customer_source_details($post_vars);

			try // Attempt to update the customer's source token.
			{
				$customer         = \S2MemberPro\Stripe\Customer::retrieve($customer_id);
				$customer->source = $source_token; // Update.

				if($metadata) // Customer metadata?
				{
					foreach($metadata as $_key => $_value)
						$customer->metadata->{$_key} = $_value;
					unset($_key, $_value); // Housekeeping.
				}
				$customer->save(); // Update.

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $customer);

				if($source_details) // Additional details we should save?
					{
						try // Fail gracefully if a simple card update fails here.
						{
							$source = $customer->sources->data[0]; // Just one source.
							/** @var Stripe_Card|Stripe_BitcoinReceiver $source */

							if($source instanceof Card)
							{
								foreach($source_details as $_key => $_value)
									$source->{$_key} = $_value;
								unset($_key, $_value);

								$source->save(); // Update.
							}
							else if($source instanceof BitcoinReceiver)
							{
								foreach($source_details as $_key => $_value)
									$source->metadata->{$_key} = $_value;
								unset($_key, $_value);

								$source->save(); // Update.
							}
						}
						catch(exception $source_details_exception)
						{
							self::log_entry(__FUNCTION__, $input_time, $source_details, time(), $source_details_exception);
							// Fail silently in this case. It's just a simple update for tax reporting.
						}
					}
				$reject_prepaid = !empty($reject_prepaid) || $reject_prepaid === false || $reject_prepaid === '0'
					? filter_var($reject_prepaid, FILTER_VALIDATE_BOOLEAN) // Use the value passed in.
					: (bool)$GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_reject_prepaid'];

				if($reject_prepaid && !empty($customer->sources->data[0]->funding) && $customer->sources->data[0]->funding === 'prepaid')
				{ // Reject prepaid cards in this case.
					return self::error_message(_x('Error: <strong>prepaid</strong> cards not accepted at this time. Please use a different card and try again.', 's2member-front', 's2member'));
				}
				return $customer;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		public static function _additional_customer_source_details($post_vars = array())
		{
			$post_vars = (array)$post_vars;
			$details   = array(); // Initialize.

			if(!empty($post_vars['first_name']) || !empty($post_vars['last_name']))
				$details['name'] = trim((string)@$post_vars['first_name'].' '.(string)@$post_vars['last_name']);

			if(!empty($post_vars['city']))
				$details['address_city'] = (string)$post_vars['city'];

			if(!empty($post_vars['state']))
				$details['address_state'] = (string)$post_vars['state'];

			if(!empty($post_vars['zip']))
				$details['address_zip'] = (string)$post_vars['zip'];

			if(!empty($post_vars['country']))
				$details['address_country'] = (string)$post_vars['country'];

			return $details;
		}

		/**
		 * Create a Stripe customer subscription.
		 *
		 * @param string               $customer_id Customer ID in Stripe.
		 * @param integer|float|string $amount The amount to charge.
		 * @param string               $currency Three character currency code.
		 * @param string               $description Description of the charge.
		 * @param array                $metadata Any additional metadata (optional).
		 * @param array                $post_vars Pro-Form post vars (optional).
		 * @param array                $cost_calculations Pro-Form cost calculations (optional).
		 *
		 * @return Stripe_Charge|string Charge object; else error message.
		 */
		public static function create_customer_charge($customer_id, $amount, $currency, $description, $metadata = array(), $post_vars = array(), $cost_calculations = array())
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$metadata = array_merge(self::_additional_charge_metadata($post_vars, $cost_calculations), (array)$metadata);

			if($customer_id && !self::cancel_incomplete_customer_subscriptions($customer_id))
			{
				$error = 'Unable to cancel incomplete Stripe subscription(s) before creating a new charge.';

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $error);

				return $error;
			}

			try // Attempt to charge the customer.
			{
				$charge = array(
					'customer'                    => $customer_id,
					'description'                 => $description, 
					'metadata'                    => $metadata,
					'amount'                      => self::dollar_amount_to_cents($amount, $currency),
					'currency'                    => $currency,
					'statement_descriptor_suffix' => $GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_statement_description'],
				);
				if(!trim($charge['statement_descriptor_suffix']))
					unset($charge['statement_descriptor_suffix']);

				$charge = \S2MemberPro\Stripe\Charge::create($charge);
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $charge);

				return $charge; // Stripe charge object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		public static function _additional_charge_metadata($post_vars = array(), $cost_calculations = array())
		{
			$post_vars         = (array)$post_vars;
			$cost_calculations = (array)$cost_calculations;
			$metadata          = array(); // Initialize.

			if(!empty($post_vars['coupon']))
				$coupon['code'] = $post_vars['coupon'];

			if(isset($cost_calculations['trial_tax'], $cost_calculations['trial_tax_per'])
			   && isset($post_vars['attr']['tp'], $cost_calculations['trial_total'])
			   && $post_vars['attr']['tp'] && $cost_calculations['trial_total'] > 0
			) // Charge is for a trial amount in this case.
			{
				$tax_info['tax']     = $cost_calculations['trial_tax'];
				$tax_info['tax_per'] = $cost_calculations['trial_tax_per'];
			}
			else if(isset($cost_calculations['tax'], $cost_calculations['tax_per']))
			{
				$tax_info['tax']     = $cost_calculations['tax'];
				$tax_info['tax_per'] = $cost_calculations['tax_per'];
			}
			if(!empty($coupon)) // JSON encode this data.
				$metadata['coupon'] = json_encode($coupon);

			if(!empty($tax_info)) // JSON encode this data.
				$metadata['tax_info'] = json_encode($tax_info);

			return $metadata;
		}

		/**
		 * Get a Stripe charge object instance.
		 *
		 * @param string $charge_id Charge ID in Stripe.
		 *
		 * @return Stripe_Charge|string Charge object; else error message.
		 */
		public static function get_charge($charge_id)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			try // Obtain charge object; if possible.
			{
				$charge = \S2MemberPro\Stripe\Charge::retrieve($charge_id);

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $charge);

				return $charge; // Stripe charge object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Get a Stripe Billing Plan object instance.
		 *
		 * @param array $shortcode_attrs An array of shortcode attributes.
		 * @param array $metadata Any additional metadata.
		 *
		 * @return Plan|string Plan object; else error message.
		 */
		public static function get_plan($shortcode_attrs, $metadata = array())
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$amount                      = $shortcode_attrs['ra'];
			$currency                    = $shortcode_attrs['cc'];
			$name                        = $shortcode_attrs['desc'];
			$metadata['recurring']       = $shortcode_attrs['rr'] && $shortcode_attrs['rr'] !== 'BN';
			// rrt installments are not managed by Stripe, it's a regular subscription ended by s2 after number of payments.
			// This gets tricky with Jason's shift of first regular to a separate charge when there's an unused trial period.
			$metadata['recurring_times'] = $shortcode_attrs['rr'] && $shortcode_attrs['rrt'] ? (int)$shortcode_attrs['rrt'] : -1;
			$trial_period_days           = self::per_term_2_days($shortcode_attrs['tp'], $shortcode_attrs['tt']);
			$interval_days               = self::per_term_2_days($shortcode_attrs['rp'], $shortcode_attrs['rt']);
			//261205.1746 Native intervals for newly created modern subscriptions; never change a legacy plan.
			$calendar_billing = self::uses_invoice_payments();
			try { $interval = self::subscription_plan_interval($shortcode_attrs, $calendar_billing); }
			catch(\Exception $exception) { return self::error_message($exception); }

			// The access is more correct for the product's name, and will avoid duplicate products,
			// but the shortcode's description is probably better in this case...
			// $product_name = trim('level'$shortcode_attrs['level'].':'.$shortcode_attrs['ccaps']);
			$product      = self::get_product($name);
			if(!($product instanceof \S2MemberPro\Stripe\Product))
				return self::error_message($product);

			$plan_id      = 's2_plan_'.md5($amount.$currency.$name.$trial_period_days.$interval_days.serialize($metadata).$GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_statement_description']);
			if($calendar_billing)
				$plan_id = 's2_plan_cal_'.md5(serialize(array($amount, $currency, $name, $interval, $metadata, $GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_statement_description'])));

			try // Attempt to get an existing plan; else create a new one.
			{
				try // Try to find an existing plan.
				{
					$plan = \S2MemberPro\Stripe\Plan::retrieve($plan_id);
				}
				catch(exception $exception) // Else create one.
				{
					$plan = array(
						'id'                => $plan_id,
						'product'           => $product->id,
						'metadata'          => $metadata,
						'amount'            => self::dollar_amount_to_cents($amount, $currency),
						'currency'          => $currency,
						'interval'          => $interval['interval'],
						'interval_count'    => $interval['interval_count'],
						// This condition in the argument below moves the first regular period out of the subscription when there's an unused trial period.
						// Basically, if there's an unused trial, it'll use it, it will always set a trial, even when the site owner didn't mean it.
						// This trial will be "free" in the subscription (trialing...). The period is still charged, but separately.
						// 'trial_period_days' => $trial_period_days ? $trial_period_days : $interval_days,
					);
					// Stop adding the trial for subscriptions that didn't mean to have it.
					// To allow paid trials (initial period, different from the regular ones), create invoice item for it right before the subscription,
					// so it gets charged in the trial's invoice. https://stripe.com/docs/billing/subscriptions/trials
					if(!$calendar_billing && $trial_period_days)
						$plan['trial_period_days'] = $trial_period_days;

					$plan = \S2MemberPro\Stripe\Plan::create($plan);
				}
				if($calendar_billing && (!($plan instanceof \S2MemberPro\Stripe\Plan) || (string)$plan->id !== $plan_id
				   || (string)$plan->interval !== $interval['interval'] || (int)$plan->interval_count !== $interval['interval_count']
				   || (int)$plan->amount !== self::dollar_amount_to_cents($amount, $currency) || strtolower((string)$plan->currency) !== strtolower($currency)
				   || !empty($plan->trial_period_days) || empty($plan->active) || (string)$plan->product !== (string)$product->id
				   || !isset($plan->metadata->recurring, $plan->metadata->recurring_times)
				   || filter_var($plan->metadata->recurring, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== $metadata['recurring']
				   || (int)$plan->metadata->recurring_times !== $metadata['recurring_times']))
					throw new \UnexpectedValueException('Stripe calendar billing plan does not match the requested terms.');
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $plan);

				return $plan; // Stripe plan object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Stripe plan interval. The legacy API path retains its original day-based plan identity.
		 * @since 261205.1746
		 */
		public static function subscription_plan_interval($attrs, $calendar_billing = TRUE)
		{
			if(!$calendar_billing)
				return array('interval'=>'day', 'interval_count'=>self::per_term_2_days($attrs['rp'], $attrs['rt']));
			$units = array('D'=>'day', 'W'=>'week', 'M'=>'month', 'Y'=>'year');
			if(!isset($units[$attrs['rt']]) || (int)$attrs['rp'] < 1)
				throw new \UnexpectedValueException('Invalid Stripe billing interval.');
			return array('interval'=>$units[$attrs['rt']], 'interval_count'=>(int)$attrs['rp']);
		}

		/**
		 * Restores a card authenticated by a pre-subscription SetupIntent after browser 3DS.
		 *
		 * @since 261119.1845
		 * @param array $post_vars Checkout data, updated only with a Stripe-verified PaymentMethod ID.
		 * @param array $gateway_checkout_state Server-validated signed checkout state.
		 * @return bool|string TRUE when not applicable or verified; a user-facing error otherwise.
		 */
		public static function resume_authenticated_subscription_payment_method(&$post_vars, $gateway_checkout_state)
		{
			//261119.1845 A SetupIntent with no subscription authenticates a card; the browser may not POST pm_id again after 3DS.
			if(empty($post_vars['seti_id']) || !empty($post_vars['sub_id']))
				return TRUE;
			if(!is_array($gateway_checkout_state) || empty($gateway_checkout_state['gateway_ids']['setup_intent_id']) || empty($gateway_checkout_state['gateway_ids']['customer_id'])
			   || !hash_equals((string)$gateway_checkout_state['gateway_ids']['setup_intent_id'], (string)$post_vars['seti_id']))
				return _x('Card authentication does not match this checkout. Please reload and try again.', 's2member-front', 's2member');

			self::init_stripe_sdk();
			try
			{
				$setup_intent = \S2MemberPro\Stripe\SetupIntent::retrieve((string)$gateway_checkout_state['gateway_ids']['setup_intent_id']);
				$payment_method_id = is_object($setup_intent) && !empty($setup_intent->payment_method)
					? (is_object($setup_intent->payment_method) ? (string)$setup_intent->payment_method->id : (string)$setup_intent->payment_method) : '';
				if(!is_object($setup_intent) || (string)$setup_intent->customer !== (string)$gateway_checkout_state['gateway_ids']['customer_id'])
					return _x('Card authentication does not match this checkout. Please reload and try again.', 's2member-front', 's2member');

				//261128.2307 A fresh card may retry a failed pre-subscription setup; it must still pass the normal provider authentication path before Subscription::create().
				if(in_array((string)$setup_intent->status, array('requires_payment_method', 'requires_confirmation', 'canceled'), TRUE)
				   && !empty($post_vars['pm_id']) && strpos((string)$post_vars['pm_id'], 'pm_') === 0
				   && !hash_equals($payment_method_id, (string)$post_vars['pm_id']))
					return TRUE;

				//261119.1845 Never let a succeeded *setup* stand in for a paid subscription; recover only its authenticated card.
				if((string)$setup_intent->status !== 'succeeded' || strpos($payment_method_id, 'pm_') !== 0)
					return _x('Card authentication is not complete for this checkout. Please try again.', 's2member-front', 's2member');
				if(!empty($post_vars['pm_id']) && !hash_equals($payment_method_id, (string)$post_vars['pm_id']))
					return _x('The card used for authentication does not match this checkout. Please reload and try again.', 's2member-front', 's2member');
				$payment_method = \S2MemberPro\Stripe\PaymentMethod::retrieve($payment_method_id);
				if(!is_object($payment_method) || (string)$payment_method->customer !== (string)$gateway_checkout_state['gateway_ids']['customer_id'])
					return _x('Stripe has not saved the authenticated card for this checkout. Please try again.', 's2member-front', 's2member');
				$post_vars['pm_id'] = $payment_method_id;
				return TRUE;
			}
			catch(exception $exception)
			{
				//261119.1845 Leave the purchase unpaid on provider failure; log only the checkout/intent identifiers, not credentials.
				self::log_entry(__FUNCTION__, time(), array('gateway_checkout_id' => (string)$gateway_checkout_state['id']), time(), $exception);
				return self::error_message($exception);
			}
		}


		/**
		 * Reads the result of a failed browser SetupIntent continuation without changing provider state.
		 *
		 * @since 261128.2307
		 * @param array $state Signed Gateway Checkout state.
		 * @return string Safe customer-facing response, or an empty string when not applicable.
		 */
		public static function pre_subscription_setup_failure_response($state)
		{
			if(!is_array($state) || empty($state['gateway_ids']['customer_id']) || empty($state['gateway_ids']['setup_intent_id'])
			   || !empty($state['gateway_ids']['subscription_id']) || !empty($state['gateway_ids']['payment_intent_id'])
			   || (string)$state['operation'] !== 'subscription')
				return '';

			self::init_stripe_sdk();
			try
			{
				$intent = \S2MemberPro\Stripe\SetupIntent::retrieve((string)$state['gateway_ids']['setup_intent_id']);
				if(!is_object($intent) || (string)$intent->customer !== (string)$state['gateway_ids']['customer_id'])
					return '';
				$code = !empty($intent->last_setup_error->code) ? (string)$intent->last_setup_error->code : '';
				$decline_code = !empty($intent->last_setup_error->decline_code) ? (string)$intent->last_setup_error->decline_code : '';
				//261204.1521 Record only provider-supplied diagnostics and bound IDs; never accept browser-reported errors as authoritative.
				self::log_failed_intent(__FUNCTION__, time(), array('gateway_checkout_id' => (string)$state['id'], 'setup_intent_id' => (string)$intent->id), $intent);
				if((string)$intent->status === 'requires_payment_method' && ($code === 'card_declined' || $decline_code !== ''))
					return _x('Your card was declined. Please try again with a different card.', 's2member-front', 's2member');
				if(in_array((string)$intent->status, array('requires_payment_method', 'canceled'), TRUE))
					return _x('Card authentication failed. Please try again with a different card.', 's2member-front', 's2member');
				return _x('Card authentication could not be confirmed. Please return to checkout and try again.', 's2member-front', 's2member');
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, time(), array('gateway_checkout_id' => (string)$state['id']), time(), 'Unable to retrieve SetupIntent status.', $exception);
				return '';
			}
		}

		/**
		 * Authenticates a new subscription card before it can be attached or used for billing.
		 *
		 * @since 261119.1642
		 * @param string $customer_id Stripe customer ID.
		 * @param object $payment_method Unattached Stripe PaymentMethod.
		 * @param array  $gateway_checkout_state Server-verified durable checkout state.
		 * @return object|string Attached PaymentMethod, or a user-facing error (including a 3DS continuation).
		 */
		public static function authenticate_subscription_payment_method($customer_id, $payment_method, $gateway_checkout_state)
		{
			//261119.1642 Bind the SetupIntent to the signed checkout before returning a browser challenge, so a retry cannot invent a Customer/Intent identity.
			if(!is_array($gateway_checkout_state) || empty($gateway_checkout_state['id']) || empty($payment_method->id))
				return _x('Unable to prepare card authentication. Please reload checkout and try again.', 's2member-front', 's2member');
			if(!empty($payment_method->customer))
				return (string)$payment_method->customer === (string)$customer_id ? $payment_method : _x('This card belongs to another Stripe customer.', 's2member-front', 's2member');

			self::init_stripe_sdk();
			try
			{
				$setup_intent_id = !empty($gateway_checkout_state['gateway_ids']['setup_intent_id']) ? (string)$gateway_checkout_state['gateway_ids']['setup_intent_id'] : '';
				$setup_intent = $setup_intent_id ? \S2MemberPro\Stripe\SetupIntent::retrieve($setup_intent_id) : self::create_setup_intent($customer_id, (string)$payment_method->id);
				if(!is_object($setup_intent))
					return is_string($setup_intent) ? $setup_intent : _x('Unable to prepare card authentication. Please try again.', 's2member-front', 's2member');

				//261119.1642 Do not reuse an authenticated SetupIntent for a different customer or card. Only an unconfirmed/failed attempt may accept a replacement card.
				if(empty($setup_intent->id) || (string)$setup_intent->customer !== (string)$customer_id)
					return _x('Card authentication does not match this checkout. Please reload and try again.', 's2member-front', 's2member');
				//261128.2307 Stripe cannot update a canceled SetupIntent. Replace it only after verifying its customer and only within the normal locked checkout path.
				if($setup_intent_id && (string)$setup_intent->status === 'canceled')
				{
					$setup_intent = self::create_setup_intent($customer_id, (string)$payment_method->id);
					if(!is_object($setup_intent) || empty($setup_intent->id) || (string)$setup_intent->customer !== (string)$customer_id)
						return is_string($setup_intent) ? $setup_intent : _x('Unable to prepare card authentication. Please try again.', 's2member-front', 's2member');
					$setup_intent_id = ''; // Publish the replacement identity before returning its challenge.
				}
				if($setup_intent_id && (string)$setup_intent->payment_method !== (string)$payment_method->id)
				{
					if(!in_array((string)$setup_intent->status, array('requires_payment_method', 'requires_confirmation'), TRUE))
						return _x('This checkout is awaiting authentication of a different card. Please finish or restart checkout.', 's2member-front', 's2member');
					$setup_intent = self::update_setup_intent((string)$setup_intent->id, array('payment_method' => (string)$payment_method->id));
					if(!is_object($setup_intent))
						return is_string($setup_intent) ? $setup_intent : _x('Unable to update card authentication.', 's2member-front', 's2member');
				}
				if(!$setup_intent_id && !self::update_gateway_checkout((string)$gateway_checkout_state['id'], array('customer_id' => (string)$customer_id, 'setup_intent_id' => (string)$setup_intent->id)))
					return _x('Unable to save card authentication for this checkout. Please try again.', 's2member-front', 's2member');

				//261119.1642 Existing checkout JavaScript handles the 3DS secret and resubmits; only a succeeded SetupIntent can lead to Subscription::create.
				//261119.1651 A pre-subscription setup must not replace the customer-wide default card before this purchase completes.
				$authenticated = self::handle_setup_intent_status((string)$setup_intent->id, $setup_intent, FALSE);
				if(!is_object($authenticated) || (string)$authenticated->status !== 'succeeded')
					return is_array($authenticated) && isset($authenticated['response']) ? (string)$authenticated['response'] : _x('Card authentication did not complete. Please try again.', 's2member-front', 's2member');

				$attached = \S2MemberPro\Stripe\PaymentMethod::retrieve((string)$payment_method->id);
				if(!is_object($attached) || (string)$attached->customer !== (string)$customer_id)
					return _x('Stripe did not attach the authenticated card to this customer. Please try again.', 's2member-front', 's2member');
				return $attached;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, time(), array('customer_id' => $customer_id), time(), $exception);
				return self::error_message($exception);
			}
		}

		/**
		 * Whether the purchase terms require an immediate payment rather than a free trial.
		 * @since 261203.0153
		 */
		public static function subscription_has_initial_payment($post_vars, $cost_calculations)
		{
			$amount = !empty($post_vars['attr']['tp']) ? @$cost_calculations['trial_total'] : @$cost_calculations['total'];
			return isset($cost_calculations['cur']) && self::dollar_amount_to_cents($amount, $cost_calculations['cur']) > 0;
		}

		/**
		 * Whether an unattached subscription card needs preliminary authentication.
		 * @since 261203.0507
		 */
		public static function subscription_requires_card_setup($payment_method, $post_vars, $cost_calculations)
		{
			if(!empty($payment_method->customer))
				return FALSE;
			if(!self::uses_invoice_payments() || !self::subscription_has_initial_payment($post_vars, $cost_calculations))
				return TRUE;

			//261203.0507 Stripe requires an India-issued card to be attached before creating a non-INR subscription to register its e-mandate. Use the provider's card country, not the submitted billing address. The existing authenticated SetupIntent path attaches the card; the subscription still creates its own mandate and collects its first invoice.
			return !empty($payment_method->card->country) && strtoupper((string)$payment_method->card->country) === 'IN' && strtolower((string)$cost_calculations['cur']) !== 'inr';
		}

		/**
		 * Use explicit subscription settings for the modern API, preserving classic billing.
		 * @since 261203.0153
		 */
		public static function modern_subscription_parameters($subscription, $post_vars, $cost_calculations, $plan = NULL, $trial_end = 0)
		{
			unset($subscription['trial_from_plan']);
			$subscription['billing_mode'] = array('type' => 'classic');
			$subscription['payment_behavior'] = 'default_incomplete';
			$subscription['payment_settings'] = array('payment_method_types' => array('card'), 'save_default_payment_method' => 'on_subscription');
			if(!empty($post_vars['attr']['tp']))
			{
				//261205.1746 Months and years are calendar periods; days and weeks retain their exact relative duration.
				if(!empty($post_vars['attr']['s2cal_start']) || in_array($post_vars['attr']['tt'], array('M','Y'), TRUE))
				{
					if((int)$trial_end <= 0)
						throw new \UnexpectedValueException('Missing Stripe calendar trial end.');
					unset($subscription['trial_period_days']);
					$subscription['trial_end'] = (int)$trial_end;
				}
				else
				{
					if(!self::subscription_trial_period_supported($post_vars['attr']['tp'], $post_vars['attr']['tt']))
						throw new \UnexpectedValueException('Invalid Stripe subscription trial period.');
					$subscription['trial_period_days'] = self::per_term_2_days($post_vars['attr']['tp'], $post_vars['attr']['tt']);
				}
				if(self::subscription_has_initial_payment($post_vars, $cost_calculations))
				{
					//261203.0153 Include the paid trial in the same idempotent subscription request; a loose pending invoice item could be billed by another subscription.
					if(!($plan instanceof \S2MemberPro\Stripe\Plan) || empty($plan->product) || !is_string($plan->product))
						throw new \UnexpectedValueException('Unable to resolve the Stripe paid trial product.');
					$subscription['add_invoice_items'] = array(array('price_data' => array(
						'product' => $plan->product,
						'currency' => $cost_calculations['cur'],
						'unit_amount' => self::dollar_amount_to_cents($cost_calculations['trial_total'], $cost_calculations['cur']),
					), 'quantity' => 1));
				}
			}
			return $subscription;
		}

		/**
		 * Calculate an introductory calendar period in UTC, matching Stripe's billing timezone.
		 * @since 261205.1746
		 */
		public static function calendar_trial_end($anchor, $period, $term)
		{
			if((int)$anchor <= 0 || (int)$period < 1 || !in_array($term, array('M','Y'), TRUE)
			   || ($term === 'M' && (int)$period > 24) || ($term === 'Y' && (int)$period > 2))
				throw new \UnexpectedValueException('Invalid Stripe calendar trial period.');
			$end = c_ws_plugin__s2member_pro_utilities::calendar_add_period(new \DateTimeImmutable('@'.(int)$anchor), (int)$period, $term)->getTimestamp();
			//261205.1813 Stripe limits trials to 730 days, even when two calendar years contain a leap day. Never silently shorten an offer.
			if($end - (int)$anchor > 730 * 86400)
				throw new \UnexpectedValueException('The Stripe trial period exceeds 730 days.');
			return $end;
		}

		/**
		 * Validate a nonzero subscription trial before payment or plan creation.
		 * @since 261205.1813
		 */
		public static function subscription_trial_period_supported($period, $term, $anchor = 0)
		{
			if(!is_numeric($period) || (float)$period < 1 || (float)$period !== (float)(int)$period)
				return FALSE;
			if($term === 'D') return (int)$period <= 730;
			if($term === 'W') return (int)$period <= 104;
			if(!in_array($term, array('M','Y'), TRUE)) return FALSE;
			try { self::calendar_trial_end($anchor ? (int)$anchor : time(), (int)$period, $term); }
			catch(\Exception $exception) { return FALSE; }
			return TRUE;
		}

		/**
		 * Resolve a signed rs quote to an absolute timestamp on the requested site and UTC date.
		 * @since 261209.1734
		 */
		public static function calendar_rs_trial_end($attr, $now = NULL)
		{
			$now = $now === NULL ? time() : (int)$now;
			$zone = new \DateTimeZone($attr['s2cal_timezone']);
			$local_now = (new \DateTimeImmutable('@'.$now))->setTimezone($zone);
			//261209.1734 Do not silently sell a stale calendar quote with the old price or duration.
			if($local_now->format('Y-m-d') !== $attr['s2cal_quote_date'])
				throw new \UnexpectedValueException('This calendar checkout has expired. Please refresh the page and try again.');
			$date = (string)$attr['s2cal_start'];
			$local_day = new \DateTimeImmutable($date.' 00:00:00', $zone);
			$utc_day = new \DateTimeImmutable($date.' 00:00:00', new \DateTimeZone('UTC'));
			if($local_day->format('Y-m-d') !== $date || $utc_day->format('Y-m-d') !== $date)
				throw new \UnexpectedValueException('Invalid Stripe calendar start date.');
			if(empty($attr['tp']))
			{
				if($date !== $local_now->format('Y-m-d')) throw new \UnexpectedValueException('Invalid Stripe calendar start date.');
				return 0;
			}
			//261209.1734 Use the first instant shared by the site's requested day and Stripe's UTC billing day.
			$end = max($local_day->getTimestamp(), $utc_day->getTimestamp());
			if($end <= $now || $end - $now > 730 * 86400 || $end >= min($local_day->modify('+1 day')->getTimestamp(), $utc_day->modify('+1 day')->getTimestamp()))
				throw new \UnexpectedValueException('The Stripe calendar start date is outside the supported trial period.');
			return $end;
		}

		/**
		 * Save the absolute trial end before the first create request. A retry of the same generation must reuse it.
		 * The compare-and-swap operation preserves the first value even across concurrent or lost-response retries.
		 * @since 261205.1746
		 */
		public static function checkout_calendar_trial_end($checkout_id, $generation, $attr)
		{
			$calendar_rs = !empty($attr['s2cal_start']) && (!empty($attr['tp']) || empty($attr['s2cal_tp']));
			if(!$calendar_rs && (empty($attr['tp']) || !in_array($attr['tt'], array('M','Y'), TRUE)))
				return 0;
			$key = 'stripe_calendar_trial_end_'.(int)$generation;
			//261209.1734 A lost-response retry must reuse the first request's timestamp even after the quote date changes.
			$state = $calendar_rs ? c_ws_plugin__s2member_gateway_checkouts::load_state_uncached($checkout_id) : FALSE;
			if($calendar_rs && isset($state['context'][$key])) $proposed_end = (int)$state['context'][$key];
			else if($calendar_rs) $proposed_end = self::calendar_rs_trial_end($attr);
			else $proposed_end = self::calendar_trial_end(time(), $attr['tp'], $attr['tt']);
			if($calendar_rs && !$proposed_end) return 0;
			$end = (int)c_ws_plugin__s2member_gateway_checkouts::remember_generation_context($checkout_id, 'stripe', 'stripe_subscription_generation', $generation, $key, $proposed_end);
			if($end <= time())
				throw new \UnexpectedValueException('The Stripe calendar trial checkout has expired.');
			return $end;
		}

		/**
		 * Create a Stripe customer subscription.
		 *
		 * @param string $customer_id Customer ID in Stripe.
		 * @param string $plan_id Subscription plan ID in Stripe.
		 * @param array  $metadata Any additional metadata (optional).
		 * @param array  $post_vars Pro-Form post vars (optional).
		 * @param array  $cost_calculations Pro-Form cost calculations (optional).
		 *
		 * @return Stripe_Subscription|string Subscription object; else error message.
		 */
		public static function create_customer_subscription($customer_id, $plan_id, $metadata = array(), $post_vars = array(), $cost_calculations = array())
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$metadata = array_merge(self::_additional_subscription_metadata($post_vars, $cost_calculations), (array)$metadata);
			$gateway_checkout_state = self::gateway_checkout_state($post_vars);
			$gateway_checkout_id = $gateway_checkout_state ? (string)$gateway_checkout_state['id'] : '';
			$generation = $gateway_checkout_state ? max(1, (int)@$gateway_checkout_state['context']['stripe_subscription_generation']) : 1;
			if($gateway_checkout_id)
			{
				$metadata['s2member_gateway_checkout_id'] = $gateway_checkout_id;
				$metadata['s2member_gateway_checkout_generation'] = (string)$generation;
			}
			//260830.0052 Gateway Checkout IDs survive reloads and are the preferred Stripe idempotency identity; retain request_id for pre-upgrade rendered forms.
			$stripe_request_id = $gateway_checkout_id ? $gateway_checkout_id : (!empty($post_vars['request_id']) && preg_match('/^[A-Za-z0-9-]{20,64}$/', (string)$post_vars['request_id']) ? (string)$post_vars['request_id'] : '');

			//260830.0052 Recover this checkout's subscription before the legacy incomplete-subscription cleanup, or that cleanup could cancel the object a lost-response retry needs.
			$existing_subscription = FALSE;
			if($gateway_checkout_id)
			{
				try
				{
					$existing_subscription = self::find_gateway_checkout_subscription($customer_id, $gateway_checkout_id, $generation);
				}
				catch(exception $exception)
				{
					//260830.0308 A failed reconciliation lookup must stop checkout instead of falling through to another subscription creation.
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);
					return self::error_message($exception);
				}
			}
			if(is_object($existing_subscription))
			{
				if((string)$existing_subscription->status === 'incomplete_expired')
				{
					$generation = self::advance_gateway_checkout_generation($gateway_checkout_id, 'subscription', array('subscription_id', 'payment_intent_id', 'setup_intent_id', 'invoice_item_id', 'invoice_id'));
					if(!$generation)
						return _x('Unable to prepare this subscription retry. Please try again.', 's2member-front', 's2member');
					$metadata['s2member_gateway_checkout_generation'] = (string)$generation;
				}
				else
				{
					$gateway_ids = array('customer_id' => (string)$customer_id, 'subscription_id' => (string)$existing_subscription->id);
					if(!empty($existing_subscription->latest_invoice->id) && empty($gateway_checkout_state['gateway_ids']['invoice_id']))
						$gateway_ids['invoice_id'] = (string)$existing_subscription->latest_invoice->id; //261203.0153 Preserve the first invoice for pending fulfillment.
					if(!empty($existing_subscription->latest_invoice->payment_intent->id))
						$gateway_ids['payment_intent_id'] = (string)$existing_subscription->latest_invoice->payment_intent->id;
					if(!empty($existing_subscription->pending_setup_intent->id))
						$gateway_ids['setup_intent_id'] = (string)$existing_subscription->pending_setup_intent->id;
					if(!self::update_gateway_checkout($gateway_checkout_id, $gateway_ids, !empty($existing_subscription->status) ? (string)$existing_subscription->status : ''))
						return _x('Unable to save the recovered Stripe checkout. Please contact Support.', 's2member-front', 's2member');
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $existing_subscription);
					return $existing_subscription;
				}
			}

			if(!self::cancel_incomplete_customer_subscriptions($customer_id, $gateway_checkout_id))
			{
				$error = 'Unable to cancel incomplete Stripe subscription(s) before creating a new subscription.';
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $error);
				return $error;
			}

			//261203.0153 A pre-upgrade pending trial item must be reconciled, not combined with a new inline trial charge.
			if(self::uses_invoice_payments() && !empty($gateway_checkout_state['gateway_ids']['invoice_item_id']))
				return _x('This checkout has a pending initial payment from an earlier version. Please contact Support before retrying.', 's2member-front', 's2member');

			// Legacy API paid-trial item; modern subscriptions include it atomically below.
			if(!self::uses_invoice_payments() && !empty($post_vars['attr']['tp']) && !empty($cost_calculations['trial_total']) && $cost_calculations['trial_total'] > 0)
			{
				// Create an invoice item for it, so it gets added to the trial's invoice.
				$item = array(
					'customer'    => $customer_id,
					'amount'      => self::dollar_amount_to_cents($cost_calculations['trial_total'], $cost_calculations['cur']),
					'currency'    => $cost_calculations['cur'],
					'description' => 'Initial period',
					'metadata'    => $gateway_checkout_id ? array(
						's2member_gateway_checkout_id'         => $gateway_checkout_id,
						's2member_gateway_checkout_generation' => (string)$generation,
					) : array(),
				);
				$invoice_item = FALSE;
				if($gateway_checkout_state)
				{
					if(!empty($gateway_checkout_state['gateway_ids']['invoice_item_id']))
					{
						try
						{
							$_invoice_item = \S2MemberPro\Stripe\InvoiceItem::retrieve((string)$gateway_checkout_state['gateway_ids']['invoice_item_id']);
							$_generation = !empty($_invoice_item->metadata->s2member_gateway_checkout_generation) ? (int)$_invoice_item->metadata->s2member_gateway_checkout_generation : 1;
							if((string)$_invoice_item->customer === (string)$customer_id && empty($_invoice_item->invoice) && !empty($_invoice_item->metadata->s2member_gateway_checkout_id)
							   && hash_equals($gateway_checkout_id, (string)$_invoice_item->metadata->s2member_gateway_checkout_id) && $_generation === (int)$generation)
								$invoice_item = $_invoice_item;
						}
						catch(exception $exception)
						{
							$invoice_item = FALSE;
						}
					}
					if(!$invoice_item)
					{
						try
						{
							$invoice_items = \S2MemberPro\Stripe\InvoiceItem::all(array('customer' => $customer_id, 'pending' => TRUE, 'limit' => 100));
						}
						catch(exception $exception)
						{
							//260830.0308 A failed reconciliation lookup must stop checkout instead of risking a duplicate paid-trial item.
							self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);
							return self::error_message($exception);
						}
						if(!empty($invoice_items->data) && is_array($invoice_items->data))
							foreach($invoice_items->data as $_invoice_item)
							{
								$_generation = !empty($_invoice_item->metadata->s2member_gateway_checkout_generation) ? (int)$_invoice_item->metadata->s2member_gateway_checkout_generation : 1;
								if(!empty($_invoice_item->metadata->s2member_gateway_checkout_id) && hash_equals($gateway_checkout_id, (string)$_invoice_item->metadata->s2member_gateway_checkout_id) && $_generation === (int)$generation)
								{
									$invoice_item = $_invoice_item;
									break;
								}
							}
					}
				}
				if($invoice_item)
					self::update_gateway_checkout($gateway_checkout_id, array('invoice_item_id' => (string)$invoice_item->id));
				else
				{
					$idempotency_key = $gateway_checkout_id ? 's2member-trial-'.$gateway_checkout_id.'-'.$generation : ($stripe_request_id ? 's2member-trial-'.$stripe_request_id : md5(serialize($item)));
					$invoice_item = \S2MemberPro\Stripe\InvoiceItem::create($item, array('idempotency_key' => $idempotency_key));
					if($gateway_checkout_id && is_object($invoice_item) && !empty($invoice_item->id))
						self::update_gateway_checkout($gateway_checkout_id, array('invoice_item_id' => (string)$invoice_item->id));
				}
			}

			try // Attempt to create a new subscription for this customer.
			{
				$customer = \S2MemberPro\Stripe\Customer::retrieve($customer_id);

				if(!empty($post_vars['pm_id']))
				{
					if(!is_object($payment_method = self::attached_card_payment_method($customer_id, $post_vars['pm_id'])))
					{
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $payment_method);

						return $payment_method;
					}
					//261203.0507 First-invoice authentication remains the default for paid subscriptions; preserve preliminary setup only for free trials, legacy API behavior, and the India non-INR mandate prerequisite.
					if(self::subscription_requires_card_setup($payment_method, $post_vars, $cost_calculations))
					{
						//261119.1642 Prepare a new card with Stripe's SCA-aware SetupIntent before subscription creation; attaching it directly cannot authenticate an issuer challenge.
						$payment_method = self::authenticate_subscription_payment_method($customer_id, $payment_method, $gateway_checkout_state);
						if(!is_object($payment_method))
						{
							self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $payment_method);
							return $payment_method;
						}
					}
					//261203.0153 Stripe cannot use an unattached card as a subscription default. The browser will confirm the first invoice with that card.
					$default_payment_method = !empty($payment_method->customer) ? (string)$payment_method->id : '';
				}
				else if(!empty($customer->invoice_settings->default_payment_method))
					$default_payment_method = (string)$customer->invoice_settings->default_payment_method;
				else $default_payment_method = '';

				$subscription = array(
					'customer'               => $customer_id,
					'items'                  => array(
						array(
							'plan' => $plan_id,
						),
					),
					'default_payment_method' => $default_payment_method,
					'trial_from_plan'        => true,
					'metadata'               => $metadata,
					'expand'                 => array(
						self::uses_invoice_payments() ? 'latest_invoice' : 'latest_invoice.payment_intent',
						'pending_setup_intent',
					),
				);
				if(!$subscription['default_payment_method'])
					unset($subscription['default_payment_method']);

				if(self::uses_invoice_payments())
				{
					$paid_trial = !empty($post_vars['attr']['tp']) && self::subscription_has_initial_payment($post_vars, $cost_calculations);
					$trial_end = self::checkout_calendar_trial_end($gateway_checkout_id, $generation, $post_vars['attr']);
					$subscription = self::modern_subscription_parameters($subscription, $post_vars, $cost_calculations, $paid_trial ? \S2MemberPro\Stripe\Plan::retrieve($plan_id) : NULL, $trial_end);
				}

				$idempotency_key = $gateway_checkout_id ? 's2member-sub-'.$gateway_checkout_id.'-'.$generation : ($stripe_request_id ? 's2member-sub-'.$stripe_request_id : md5(serialize($subscription)));
				$subscription = \S2MemberPro\Stripe\Subscription::create($subscription, array('idempotency_key' => $idempotency_key));
				//261202.2259 Persist the created subscription before any additional payment lookup; recovery must not create another subscription if that lookup fails.
				if(self::uses_invoice_payments() && $gateway_checkout_id && is_object($subscription) && !empty($subscription->id))
				{
					$created_ids = array('customer_id' => (string)$customer_id, 'subscription_id' => (string)$subscription->id);
					if(!empty($subscription->latest_invoice->id))
						$created_ids['invoice_id'] = (string)$subscription->latest_invoice->id;
					if(!self::update_gateway_checkout($gateway_checkout_id, $created_ids, (string)$subscription->status))
						throw new \UnexpectedValueException('Unable to save the Stripe subscription checkout.');
				}
				if(self::uses_invoice_payments())
				{
					if(empty($subscription->latest_invoice) || self::invoice_subscription_id($subscription->latest_invoice) !== (string)$subscription->id)
						throw new \UnexpectedValueException('Stripe subscription checkout invoice mismatch.');
					$subscription->latest_invoice->payment_intent = self::invoice_default_payment_intent($subscription->latest_invoice);
					if(empty($subscription->latest_invoice->payment_intent) && !self::subscription_invoice_is_paid($subscription->latest_invoice, (string)$subscription->id, (string)$customer_id))
						throw new \UnexpectedValueException('Stripe checkout invoice is not paid.');
					if(isset($payment_method) && empty($payment_method->customer) && empty($subscription->latest_invoice->payment_intent) && empty($subscription->pending_setup_intent))
						throw new \UnexpectedValueException('Stripe did not return an intent for the selected new subscription card.');
				}
				if($gateway_checkout_id && is_object($subscription) && !empty($subscription->id))
				{
					$gateway_ids = array('customer_id' => (string)$customer_id, 'subscription_id' => (string)$subscription->id);
					if(!empty($subscription->latest_invoice->id))
						$gateway_ids['invoice_id'] = (string)$subscription->latest_invoice->id; //261203.0153 Verify the first invoice, not a later renewal.
					if(!empty($subscription->latest_invoice->payment_intent->id))
						$gateway_ids['payment_intent_id'] = (string)$subscription->latest_invoice->payment_intent->id;
					if(!empty($subscription->pending_setup_intent->id))
						$gateway_ids['setup_intent_id'] = (string)$subscription->pending_setup_intent->id;
					if(!self::update_gateway_checkout($gateway_checkout_id, $gateway_ids, !empty($subscription->status) ? (string)$subscription->status : ''))
						throw new \UnexpectedValueException('Unable to save the Stripe checkout payment identity.');
				}

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $subscription);

				return $subscription; // Stripe subscription object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		public static function _additional_subscription_metadata($post_vars = array(), $cost_calculations = array())
		{
			$post_vars         = (array)$post_vars;
			$cost_calculations = (array)$cost_calculations;
			$metadata          = array(); // Initialize.

			if(!empty($post_vars['coupon']))
				$coupon['code'] = $post_vars['coupon'];

			if(isset($cost_calculations['trial_tax'], $cost_calculations['trial_tax_per'])
			   && isset($post_vars['attr']['tp'], $cost_calculations['trial_total'])
			   && $post_vars['attr']['tp'] && $cost_calculations['trial_total'] > 0
			) // Charge is for a trial amount in this case.
			{
				$tax_info['trial_tax']     = $cost_calculations['trial_tax'];
				$tax_info['trial_tax_per'] = $cost_calculations['trial_tax_per'];
			}
			if(isset($cost_calculations['tax'], $cost_calculations['tax_per']))
			{
				$tax_info['tax']     = $cost_calculations['tax'];
				$tax_info['tax_per'] = $cost_calculations['tax_per'];
			}
			if(!empty($coupon)) // JSON encode this data.
				$metadata['coupon'] = json_encode($coupon);

			if(!empty($tax_info)) // JSON encode this data.
				$metadata['tax_info'] = json_encode($tax_info);

			return $metadata;
		}

		/**
		 * Get a Stripe customer subscription object instance.
		 *
		 * @param string $customer_id Customer ID in Stripe.
		 * @param string $subscription_id Subscription ID in Stripe.
		 *
		 * @return Stripe_Subscription|string Subscription object; else error message.
		 */
		public static function get_customer_subscription($customer_id, $subscription_id)
		{
			// Subscription IDs start with 'sub_', don't continue if not a sub ID.
			if (strpos($subscription_id, 'sub_') !== 0)
				return false;

			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();
			
			try // Obtain existing subscription object.
			{
				//260828.2016 Modern Stripe SDKs no longer expose subscriptions through Customer; retrieve directly and still verify the expected customer owns it.
				$subscription = \S2MemberPro\Stripe\Subscription::retrieve($subscription_id);
				$subscription_customer = $subscription->customer;
				$subscription_customer_id = is_object($subscription_customer) && !empty($subscription_customer->id) ? (string)$subscription_customer->id : (string)$subscription_customer;
				if($subscription_customer_id !== (string)$customer_id)
					throw new \Exception('Stripe subscription does not belong to the expected customer.');

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $subscription);

				return $subscription; // Stripe subscription object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Resolves the subscription ID of a legacy or modern Stripe invoice.
		 *
		 * @since 261202.2214
		 * @param object $invoice Stripe Invoice object.
		 * @return string Subscription ID, or an empty string for an unrelated or inconsistent invoice.
		 */
		public static function invoice_subscription_id($invoice)
		{
			if(!($invoice instanceof \S2MemberPro\Stripe\Invoice))
				return '';

			//261202.2214 Stripe Basil moved the invoice's subscription reference into parent.subscription_details. Historical webhook events retain their original API-version shape.
			$legacy = !empty($invoice->subscription) ? $invoice->subscription : '';
			$modern = '';
			if(!empty($invoice->parent))
			{
				if(!is_object($invoice->parent) || empty($invoice->parent->type) || $invoice->parent->type !== 'subscription_details')
					return '';
				if(empty($invoice->parent->subscription_details->subscription))
					return '';
				$modern = $invoice->parent->subscription_details->subscription;
			}
			if(is_object($legacy))
				$legacy = !empty($legacy->id) ? $legacy->id : NULL;
			if(is_object($modern))
				$modern = !empty($modern->id) ? $modern->id : NULL;

			//261202.2214 Never select an unrelated subscription when references are malformed or contradictory; accept both expanded and unexpanded references.
			if(!is_string($legacy) || !is_string($modern)
			   || ($legacy !== '' && !preg_match('/^sub_[A-Za-z0-9_]+$/D', $legacy))
			   || ($modern !== '' && !preg_match('/^sub_[A-Za-z0-9_]+$/D', $modern))
			   || ($legacy !== '' && $modern !== '' && !hash_equals($legacy, $modern)))
				return '';

			return $modern !== '' ? $modern : $legacy;
		}

		/**
		 * Checks whether the initialized Stripe API uses InvoicePayment relationships.
		 *
		 * @since 261202.2259
		 * @return bool
		 */
		public static function uses_invoice_payments()
		{
			return strcmp(substr((string)\S2MemberPro\Stripe\Stripe::getApiVersion(), 0, 10), '2025-03-31') >= 0;
		}

		/**
		 * Resolves the default PaymentIntent for a checkout invoice (SDK already initialized).
		 *
		 * @since 261202.2259
		 * @param object $invoice Stripe Invoice.
		 * @return object|null PaymentIntent, or NULL when no payment is due.
		 * @throws \UnexpectedValueException If the payment relationship is ambiguous or incomplete.
		 */
		public static function invoice_default_payment_intent($invoice)
		{
			if(!($invoice instanceof \S2MemberPro\Stripe\Invoice) || empty($invoice->id))
				throw new \UnexpectedValueException('Unable to resolve the Stripe checkout invoice.');

			if(!self::uses_invoice_payments())
			{
				if(empty($invoice->payment_intent))
					return NULL;
				return is_object($invoice->payment_intent) ? $invoice->payment_intent : \S2MemberPro\Stripe\PaymentIntent::retrieve((string)$invoice->payment_intent);
			}

			//261202.2259 Basil removed invoice.payment_intent; only Stripe's default InvoicePayment represents the automatic payment for this invoice. Never choose an arbitrary partial payment.
			$payments = \S2MemberPro\Stripe\InvoicePayment::all(array('invoice' => (string)$invoice->id, 'limit' => 100));
			if(!isset($payments->data) || !is_array($payments->data) || !isset($payments->has_more) || $payments->has_more)
				throw new \UnexpectedValueException('Incomplete Stripe invoice payment list.');

			$payment_intent_id = '';
			foreach($payments->data as $payment)
			{
				if(empty($payment->is_default))
					continue;
				if($payment_intent_id || !($payment instanceof \S2MemberPro\Stripe\InvoicePayment)
				   || empty($payment->invoice) || (string)$payment->invoice !== (string)$invoice->id
				   || empty($payment->status) || !in_array($payment->status, array('open', 'paid'), TRUE)
				   || empty($payment->payment->type) || $payment->payment->type !== 'payment_intent'
				   || empty($payment->payment->payment_intent) || !is_string($payment->payment->payment_intent)
				   || !preg_match('/^pi_[A-Za-z0-9_]+$/D', $payment->payment->payment_intent))
					throw new \UnexpectedValueException('Ambiguous Stripe default invoice payment.');
				$payment_intent_id = $payment->payment->payment_intent;
			}
			if(!$payment_intent_id)
			{
				//261202.2259 A free trial may have no PaymentIntent. A nonzero or unknown amount must not fall through to a successful checkout without verified payment.
				if(isset($invoice->amount_due) && is_int($invoice->amount_due) && $invoice->amount_due === 0)
					return NULL;
				throw new \UnexpectedValueException('No default Stripe payment found for the checkout invoice.');
			}

			$intent = \S2MemberPro\Stripe\PaymentIntent::retrieve($payment_intent_id);
			if(!($intent instanceof \S2MemberPro\Stripe\PaymentIntent) || (string)$intent->id !== $payment_intent_id
			   || empty($invoice->customer) || empty($intent->customer) || (string)$invoice->customer !== (string)$intent->customer)
				throw new \UnexpectedValueException('Stripe invoice payment customer mismatch.');
			return $intent;
		}

		/**
		 * Resolves a PaymentIntent's invoice for incomplete-subscription cleanup (SDK already initialized).
		 *
		 * @since 261202.2259
		 * @param object $intent Stripe PaymentIntent.
		 * @return object|null Invoice, or NULL for a standalone payment.
		 * @throws \UnexpectedValueException If the payment is shared across invoices or otherwise ambiguous.
		 */
		public static function payment_intent_invoice($intent)
		{
			if(!($intent instanceof \S2MemberPro\Stripe\PaymentIntent) || empty($intent->id))
				throw new \UnexpectedValueException('Unable to resolve the Stripe PaymentIntent.');

			if(!self::uses_invoice_payments())
				return empty($intent->invoice) ? NULL : \S2MemberPro\Stripe\Invoice::retrieve((string)$intent->invoice);

			//261202.2259 Modern PaymentIntents can be associated with more than one invoice. Cleanup must not guess which subscription to cancel.
			$payments = \S2MemberPro\Stripe\InvoicePayment::all(array('payment' => array('type' => 'payment_intent', 'payment_intent' => (string)$intent->id), 'limit' => 100));
			if(!isset($payments->data) || !is_array($payments->data) || !isset($payments->has_more) || $payments->has_more)
				throw new \UnexpectedValueException('Incomplete Stripe PaymentIntent invoice list.');
			if(!$payments->data)
				return NULL;
			if(count($payments->data) !== 1)
				throw new \UnexpectedValueException('Stripe PaymentIntent is linked to multiple invoice payments.');

			$data = $payments->data;
			$payment = reset($data);
			if(!($payment instanceof \S2MemberPro\Stripe\InvoicePayment) || empty($payment->is_default)
			   || empty($payment->status) || !in_array($payment->status, array('open', 'paid'), TRUE)
			   || empty($payment->payment->type) || $payment->payment->type !== 'payment_intent'
			   || empty($payment->payment->payment_intent) || (string)$payment->payment->payment_intent !== (string)$intent->id
			   || empty($payment->invoice) || !is_string($payment->invoice) || !preg_match('/^in_[A-Za-z0-9_]+$/D', $payment->invoice))
				throw new \UnexpectedValueException('Stripe PaymentIntent invoice relationship is not unambiguous.');

			$invoice = \S2MemberPro\Stripe\Invoice::retrieve($payment->invoice);
			if(!($invoice instanceof \S2MemberPro\Stripe\Invoice) || (string)$invoice->id !== $payment->invoice
			   || empty($intent->customer) || empty($invoice->customer) || (string)$intent->customer !== (string)$invoice->customer)
				throw new \UnexpectedValueException('Stripe PaymentIntent invoice customer mismatch.');
			return $invoice;
		}

		/**
		 * Gets the User ID associated with a pending Stripe subscription.
		 *
		 * @since 260619
		 *
		 * @param string $subscr_id Stripe Subscription ID.
		 *
		 * @return integer|bool A WordPress User ID on success; else FALSE.
		 */
		public static function get_user_id_with_pending_subscr_id($subscr_id)
		{
			global $wpdb;
			/** @var wpdb $wpdb */

			if(!$subscr_id || !is_string($subscr_id))
				return FALSE;

			if(($user_id = $wpdb->get_var($wpdb->prepare("SELECT `user_id` FROM `".$wpdb->usermeta."` WHERE `meta_key` = %s AND `meta_value` = %s LIMIT 1", $wpdb->prefix.'s2member_stripe_pending_subscr_id', (string)$subscr_id))))
				return (int)$user_id;

			return FALSE;
		}

		/**
		 * Stores pending Stripe subscription details.
		 *
		 * Used when Stripe creates a subscription but the first payment is not final yet.
		 * A later browser return or webhook can process these details to grant paid access.
		 *
		 * @since 260619
		 *
		 * @param string  $subscr_id Stripe Subscription ID.
		 * @param array   $details Pending subscription details.
		 * @param integer $expiration Optional expiration time in seconds.
		 *
		 * @return boolean TRUE if successful; else FALSE.
		 */
		public static function store_pending_subscr_details($subscr_id, $details = array(), $expiration = WEEK_IN_SECONDS)
		{
			if(!$subscr_id || !is_string($subscr_id))
				return FALSE;

			$details = array_merge(array(
				'gateway'         => 'stripe',
				'subscription_id' => (string)$subscr_id,
				'user_id'         => 0,
				'ipn'             => array(),
				'created'         => time(),
				'expires'         => time() + abs((int)$expiration),
			), (array)$details);

			$details['subscription_id'] = (string)$subscr_id;
			//261203.0153 Pending fulfillment must verify this purchase's invoice, including a paid trial whose subscription can already be trialing.
			if(!empty($details['gateway_checkout_id']) && ($state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$details['gateway_checkout_id']))
			   && !empty($state['gateway_ids']['invoice_id']) && !empty($state['gateway_ids']['subscription_id']) && (string)$state['gateway_ids']['subscription_id'] === (string)$subscr_id)
				$details['invoice_id'] = (string)$state['gateway_ids']['invoice_id'];
			$user_id = !empty($details['user_id']) ? (int)$details['user_id'] : 0;

			if(!$user_id || !get_userdata($user_id) || empty($details['ipn']) || !is_array($details['ipn']))
			{
				self::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array('Pending Stripe subscription details could not be stored because the details were invalid.'), 'subscr_id' => $subscr_id, 'user_id' => $user_id));

				return FALSE;
			}

			update_user_option($user_id, 's2member_stripe_pending_subscr_id', (string)$subscr_id);
			update_user_option($user_id, 's2member_stripe_pending_subscr_details', $details);

			$stored_details = get_user_option('s2member_stripe_pending_subscr_details', $user_id);
			$stored         = (string)get_user_option('s2member_stripe_pending_subscr_id', $user_id) === (string)$subscr_id && is_array($stored_details) && !empty($stored_details['subscription_id']) && (string)$stored_details['subscription_id'] === (string)$subscr_id;

			self::log_entry(__FUNCTION__, time(), array(), time(), array('s2member_log' => array($stored ? 'Pending Stripe subscription details stored.' : 'Pending Stripe subscription details could not be verified after storage.'), 'subscr_id' => $subscr_id, 'user_id' => $user_id));

			return $stored;
		}

		/**
		 * Gets pending Stripe subscription details.
		 *
		 * @since 260619
		 *
		 * @param string $subscr_id Stripe Subscription ID.
		 *
		 * @return array|bool Pending subscription details; else FALSE.
		 */
		public static function get_pending_subscr_details($subscr_id)
		{
			if(!($user_id = self::get_user_id_with_pending_subscr_id($subscr_id)))
				return FALSE;

			$details = get_user_option('s2member_stripe_pending_subscr_details', $user_id);

			if(!is_array($details) || empty($details['subscription_id']) || (string)$details['subscription_id'] !== (string)$subscr_id)
			{
				c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Pending Stripe subscription lookup exists, but details are missing, invalid, or mismatched.'), 'subscr_id' => $subscr_id, 'user_id' => $user_id, 'stored_subscr_id' => is_array($details) && !empty($details['subscription_id']) ? $details['subscription_id'] : '', 'details_type' => gettype($details)));

				return FALSE;
			}

			if(empty($details['user_id']))
				$details['user_id'] = $user_id;

			if(!empty($details['expires']) && time() > (int)$details['expires'])
			{
				c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Pending Stripe subscription details expired and were deleted.'), 'subscr_id' => $subscr_id, 'user_id' => $user_id));
				self::delete_pending_subscr_details($subscr_id);

				return FALSE;
			}

			return $details;
		}

		/**
		 * Checks whether a pending Stripe SetupIntent has succeeded.
		 *
		 * @since 260619
		 *
		 * @param string|object $pending_setup_intent Pending SetupIntent ID or object.
		 *
		 * @return boolean TRUE if there is no pending SetupIntent, or it has succeeded.
		 */
		public static function pending_setup_intent_succeeded($pending_setup_intent)
		{
			if(empty($pending_setup_intent))
				return TRUE;

			$input_vars   = array('pending_setup_intent' => is_object($pending_setup_intent) && !empty($pending_setup_intent->id) ? $pending_setup_intent->id : $pending_setup_intent);
			$setup_intent = NULL;

			if(is_object($pending_setup_intent) && !empty($pending_setup_intent->status))
				$setup_intent = $pending_setup_intent;
			else if(is_string($pending_setup_intent) && strpos($pending_setup_intent, 'seti_') === 0)
			{
				self::init_stripe_sdk();

				try
				{
					$setup_intent = \S2MemberPro\Stripe\SetupIntent::retrieve($pending_setup_intent);
				}
				catch(exception $exception)
				{
					c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Unable to verify pending SetupIntent status.'), 'input_vars' => $input_vars, 'exception' => $exception));

					return FALSE;
				}
			}

			if(!is_object($setup_intent) || empty($setup_intent->status))
			{
				c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Unable to verify pending SetupIntent status.'), 'input_vars' => $input_vars));

				return FALSE;
			}

			$status = (string)$setup_intent->status;
			c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Pending SetupIntent status: `'.$status.'`.'), 'input_vars' => $input_vars));

			if($status !== 'succeeded')
				return FALSE;

			//260619 Mirror browser-return handling by setting the customer default payment method after a successful SetupIntent.
			if(!empty($setup_intent->customer) && !empty($setup_intent->payment_method))
			{
				$set_customer_default_payment_method = self::set_customer_default_payment_method($setup_intent->customer, $setup_intent->payment_method);

				if(!is_object($set_customer_default_payment_method))
					c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Non-fatal: unable to set customer default payment method after successful pending SetupIntent.'), 'input_vars' => $input_vars, 'set_customer_default_payment_method' => $set_customer_default_payment_method));
			}

			return TRUE;
		}

		/**
		 * Checks whether a pending Stripe subscription is ready to be processed.
		 *
		 * @since 260619
		 *
		 * @param object $stripe_subscription Stripe Subscription object.
		 *
		 * @return boolean TRUE if ready to process.
		 */
		public static function pending_subscr_is_ready_to_process($stripe_subscription, $details = array())
		{
			//261206.0752 Apply the same paid-invoice guard to webhook recovery, including pending records created before invoice IDs were stored.
			if(!self::subscription_fulfillment_invoice($stripe_subscription, (string)@$details['invoice_id']))
				return FALSE;

			if(!empty($stripe_subscription->pending_setup_intent) && !self::pending_setup_intent_succeeded($stripe_subscription->pending_setup_intent))
			{
				c_ws_plugin__s2member_utils_logs::log_entry('stripe-ipn', array('s2member_log' => array('Pending Stripe subscription is not ready because its SetupIntent has not succeeded yet.'), 'subscr_id' => $stripe_subscription->id, 'status' => $stripe_subscription->status));

				return FALSE;
			}

			return TRUE;
		}

		/**
		 * Deletes pending Stripe subscription details.
		 *
		 * @since 260619
		 *
		 * @param string $subscr_id Stripe Subscription ID.
		 *
		 * @return boolean TRUE if deleted; else FALSE.
		 */
		public static function delete_pending_subscr_details($subscr_id)
		{
			if(!($user_id = self::get_user_id_with_pending_subscr_id($subscr_id)))
				return FALSE;

			delete_user_option($user_id, 's2member_stripe_pending_subscr_details');
			delete_user_option($user_id, 's2member_stripe_pending_subscr_id');

			return TRUE;
		}

		/**
		 * Checks whether a pending Stripe subscription has already been processed.
		 *
		 * @since 260619
		 *
		 * @param string  $subscr_id Stripe Subscription ID.
		 * @param integer $user_id Optional WordPress User ID.
		 *
		 * @return boolean TRUE if already processed.
		 */
		public static function pending_subscr_is_processed($subscr_id, $user_id = 0)
		{
			if(!$subscr_id || !is_string($subscr_id))
				return FALSE;

			if(!$user_id && !($user_id = c_ws_plugin__s2member_utils_users::get_user_id_with($subscr_id)))
				return FALSE;

			if((string)get_user_option('s2member_subscr_id', $user_id) === (string)$subscr_id && is_array($ipn_signup_vars = get_user_option('s2member_ipn_signup_vars', $user_id)) && !empty($ipn_signup_vars['subscr_id']) && (string)$ipn_signup_vars['subscr_id'] === (string)$subscr_id)
				return TRUE;

			return FALSE;
		}

		/**
		 * Processes a pending Stripe subscription by replaying the saved s2Member IPN proxy.
		 *
		 * @since 260619
		 *
		 * @param string $subscr_id Stripe Subscription ID.
		 *
		 * @return string|bool Log message if handled; else FALSE.
		 */
		public static function process_pending_subscr($subscr_id)
		{
			if(!is_string($subscr_id) || $subscr_id === '')
				return FALSE;

			$lock_key = 's2m_stripe_pending_subscr_lock_'.md5($subscr_id);
			$resource = 'stripe-pending-subscription/'.$lock_key;
			//261117.0357 Preserve active old transient locks on upgrade; coordinate new workers atomically via the shared SQL lease.
			if(get_transient($lock_key))
				return FALSE;
			$owner = c_ws_plugin__s2member_database::lock_acquire($resource, 10 * MINUTE_IN_SECONDS);
			if(!is_string($owner)) //261117.0357 Contention AND database failure must stop subscription side effects.
				return FALSE;

			try
			{
				if(get_transient($lock_key))
					return FALSE;
				set_transient($lock_key, $owner, 10 * MINUTE_IN_SECONDS);
				if(get_transient($lock_key) !== $owner || c_ws_plugin__s2member_database::lock_is_owned($resource, $owner) !== TRUE)
					return FALSE;

				//261117.0410 Read or expire pending details only after this worker owns the subscription's lease.
				if(!($details = self::get_pending_subscr_details($subscr_id)))
					return FALSE;

				$user_id = !empty($details['user_id']) ? (int)$details['user_id'] : 0;
				$ipn     = !empty($details['ipn']) && is_array($details['ipn']) ? $details['ipn'] : array();

				if(!$user_id || empty($ipn['subscr_id']) || (string)$ipn['subscr_id'] !== (string)$subscr_id)
					return FALSE;

				if(self::pending_subscr_is_processed($subscr_id, $user_id))
				{
					if(!empty($details['gateway_checkout_id']))
						self::update_gateway_checkout((string)$details['gateway_checkout_id'], array(), '', array('browser_response' => _x('<strong>Thank you.</strong> Your payment has been confirmed and your account has been updated.', 's2member-front', 's2member')), 'fulfilled');

					self::delete_pending_subscr_details($subscr_id);

					return 'Pending Stripe subscription already processed for subscription ID: `'.$subscr_id.'`.';
				}

				//261206.0752 Recheck under the fulfillment lease: an old webhook snapshot or a successful SetupIntent alone cannot grant access.
				if(empty($ipn['subscr_cid']) || !($subscription = self::get_customer_subscription((string)$ipn['subscr_cid'], $subscr_id))
				   || !($subscription instanceof \S2MemberPro\Stripe\Subscription) || (string)$subscription->id !== $subscr_id
				   || !($invoice = self::subscription_fulfillment_invoice($subscription, (string)@$details['invoice_id'])))
					return FALSE;
				if(!empty($details['gateway_checkout_id']))
				{
					$state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$details['gateway_checkout_id']);
					if($state && ($state['gateway'] !== 'stripe' || $state['operation'] !== 'subscription'
					   || (string)@$state['gateway_ids']['subscription_id'] !== $subscr_id
					   || (string)@$state['gateway_ids']['customer_id'] !== (string)$ipn['subscr_cid']
					   || (!empty($state['gateway_ids']['invoice_id']) && (string)$state['gateway_ids']['invoice_id'] !== (string)$invoice->id)))
						return FALSE;
				}

				$ipn['s2member_paypal_proxy']              = 'stripe';

				//261115.2222 Reuse isolated Notify during pending subscription reconciliation; keep the subsequent fulfillment check.
				$proxy_return_url = trim(self::stripe_notify_body($ipn));
				//260924.2239 The synchronous IPN request can update this user's metadata in another PHP request; clear this request's stale user-meta cache before checking fulfillment.
				wp_cache_delete($user_id, 'user_meta');

				if(!self::pending_subscr_is_processed($subscr_id, $user_id))
					return FALSE;

				//261206.0752 Keep coverage separate from the signup vars and from EOT policy.
				if(!self::record_subscription_invoice_access_through($user_id, $invoice, $subscr_id, (string)$ipn['subscr_cid']))
					self::log_entry(__FUNCTION__, time(), array('subscription_id' => $subscr_id, 'invoice_id' => (string)$invoice->id), time(), 'Unable to record subscription access-through.');

				//261117.0357 Stop before cancellation, emails/list updates or checkout completion if ownership was lost during Notify.
				if(get_transient($lock_key) !== $owner || c_ws_plugin__s2member_database::lock_is_owned($resource, $owner) !== TRUE)
					return FALSE;

				if(!empty($details['old_subscr_id']) && apply_filters('s2member_pro_cancels_old_rp_before_new_rp', ((string)$details['old_subscr_id'] !== (string)$ipn['subscr_id']), array('pending_subscr_details' => $details, 'ipn' => $ipn)))
					c_ws_plugin__s2member_utilities::cancel_gateway_subscription(!empty($details['old_subscr_gateway']) ? $details['old_subscr_gateway'] : '', $details['old_subscr_id'], !empty($details['old_subscr_baid']) ? $details['old_subscr_baid'] : '', !empty($details['old_subscr_cid']) ? $details['old_subscr_cid'] : '', !empty($details['old_ipn_signup_vars']) && is_array($details['old_ipn_signup_vars']) ? $details['old_ipn_signup_vars'] : array());

				if(array_key_exists('list_server_opt_in', $details))
				{
					$previous_user_id = get_current_user_id();

					wp_set_current_user($user_id);
					try
					{
						c_ws_plugin__s2member_list_servers::process_list_servers_against_current_user((bool)$details['list_server_opt_in'], TRUE, TRUE);
					}
					finally
					{
						wp_set_current_user($previous_user_id); //261117.0411 An interrupted list-server hook must not leak the subscriber identity into the worker context.
					}
				}

				//260830.0408 The asynchronous gateway confirmation completes the same Gateway Checkout, so later browser retries should recover success instead of the earlier pending message.
				if(!empty($details['gateway_checkout_id']))
				{
					$browser_response = _x('<strong>Thank you.</strong> Your payment has been confirmed and your account has been updated.', 's2member-front', 's2member');
					$gateway_checkout_context = array('browser_response' => $browser_response);
					//260925.0232 Persist one unambiguous redirect value: the final signed browser destination, not the raw IPN proxy-return URL.
					if(($redirect_url = self::gateway_checkout_success_redirect($proxy_return_url, (string)@$ipn['s2member_paypal_proxy_return_url'], $browser_response)))
						$gateway_checkout_context['redirect_url'] = $redirect_url;

					self::update_gateway_checkout((string)$details['gateway_checkout_id'], array(), '', $gateway_checkout_context, 'fulfilled');
				}

				self::delete_pending_subscr_details($subscr_id);

				return 'Pending Stripe subscription processed for subscription ID: `'.$subscr_id.'`.';
			}
			finally
			{
				//261117.0357 Never erase a replacement worker's legacy marker; shared lease removal is owner-checked separately.
				if(get_transient($lock_key) === $owner)
					delete_transient($lock_key);
				c_ws_plugin__s2member_database::lock_release($resource, $owner);
			}
		}

		/**
		 * Gets the transient key for a Stripe replacement-cancellation guard.
		 *
		 * @since 260319
		 *
		 * @param string $subscription_id Subscription ID in Stripe.
		 *
		 * @return string Transient key.
		 */
		public static function replacement_cancellation_guard_key($subscription_id)
		{
			return 's2m_stripe_rpl_sub_'.md5((string)$subscription_id);
		}

		/**
		 * Sets a short-lived guard for a Stripe replacement-cancellation.
		 *
		 * @since 260319
		 *
		 * @param string  $subscription_id Subscription ID in Stripe.
		 * @param integer $expiration Optional. Guard expiration time in seconds.
		 *
		 * @return boolean TRUE if successful; else FALSE.
		 */
		public static function set_replacement_cancellation_guard($subscription_id, $expiration = 21600)
		{
			if(!$subscription_id || !is_string($subscription_id))
				return FALSE;

			return set_transient(self::replacement_cancellation_guard_key($subscription_id), time(), abs((int)$expiration));
		}

		/**
		 * Checks for a short-lived guard for a Stripe replacement-cancellation.
		 *
		 * @since 260319
		 *
		 * @param string $subscription_id Subscription ID in Stripe.
		 *
		 * @return boolean TRUE if guard exists; else FALSE.
		 */
		public static function has_replacement_cancellation_guard($subscription_id)
		{
			if(!$subscription_id || !is_string($subscription_id))
				return FALSE;

			return (bool)get_transient(self::replacement_cancellation_guard_key($subscription_id));
		}

		/**
		 * Clears a short-lived guard for a Stripe replacement-cancellation.
		 *
		 * @since 260319
		 *
		 * @param string $subscription_id Subscription ID in Stripe.
		 *
		 * @return boolean TRUE if successful; else FALSE.
		 */
		public static function clear_replacement_cancellation_guard($subscription_id)
		{
			if(!$subscription_id || !is_string($subscription_id))
				return FALSE;

			return delete_transient(self::replacement_cancellation_guard_key($subscription_id));
		}

		/**
		 * Cancel a Stripe customer subscription.
		 *
		 * @param string  $customer_id Customer ID in Stripe.
		 * @param string  $subscription_id Subscription ID in Stripe.
		 *
		 * @param boolean $cancel_at_period_end Defaults to a `TRUE` value (optional).
		 *    If `TRUE`, cancellation is delayed until the end of the current period.
		 *    If `FALSE`, cancellation is NOT delayed; i.e., it occurs immediately.
		 *
		 * @return Stripe_Subscription|string Subscription object; else error message.
		 */
		public static function cancel_customer_subscription($customer_id, $subscription_id, $cancel_at_period_end = TRUE)
		{
			// Subscription IDs start with 'sub_', don't continue if not a sub ID.
			if (strpos($subscription_id, 'sub_') !== 0)
				return false;

			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			try // Attempt to cancel the subscription for this customer.
			{
				// Check for draft/open invoice and void.
				$subscription = \S2MemberPro\Stripe\Subscription::retrieve($subscription_id);
				//261205.0637 Verify the supplied customer before any invoice finalization, void, or subscription cancellation.
				$subscription_customer = $subscription->customer;
				$subscription_customer_id = is_object($subscription_customer) && !empty($subscription_customer->id) ? (string)$subscription_customer->id : (string)$subscription_customer;
				if(!$customer_id || $subscription_customer_id !== (string)$customer_id)
					throw new \UnexpectedValueException('Stripe subscription does not belong to the expected customer.');
				if (!empty($subscription->latest_invoice)) {
					$latest_invoice = \S2MemberPro\Stripe\Invoice::retrieve($subscription->latest_invoice);
					// If draft, finalize to change status to "open".
					if ($latest_invoice->status == 'draft') {
						$latest_invoice = $latest_invoice->finalizeInvoice([
							'auto_advance' => false
						]);
					}
					if ($latest_invoice->status == 'open') {
						$latest_invoice = $latest_invoice->voidInvoice();
					}
				}

				// Delete subscription if cancel now, update if at period end.
				if ($cancel_at_period_end) {
					$subscription = \S2MemberPro\Stripe\Subscription::update(
						$subscription_id, 
						array('cancel_at_period_end' => true)
					);
				} else {
					$subscription = \S2MemberPro\Stripe\Subscription::retrieve($subscription_id);
					//261202.2158 SDK 19 uses cancel() for the same immediate subscription cancellation endpoint.
					$subscription = $subscription->cancel();
				}

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $subscription);

				return $subscription; // Stripe subscription object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Receives a Stripe Webhook event object instance.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @return Stripe_Event|string Stripe event object; else error message.
		 */
		public static function get_event($verified_input = NULL)
		{
			if(empty($_REQUEST['s2member_pro_stripe_notify']))
				return ''; // Not applicable.

			//261117.0227 Use the exact bytes that passed Stripe's signature check; preserve the old no-argument request-body path.
			$input = $verified_input !== NULL ? $verified_input : @file_get_contents('php://input');
			$event = json_decode($input);

			$input_time = time(); // Initialize.
			//260903.1455 Malformed webhook payloads are rejected below; avoid reading an event property before validating the decoded object.
			$input_vars = array('event_id' => (is_object($event) && isset($event->id)) ? $event->id : '');

			self::init_stripe_sdk();

			try // Acquire the event from the Stripe servers.
			{
				if(!is_object($event) || empty($event->id))
					throw new exception('Missing event ID.');

				$event = \S2MemberPro\Stripe\Event::retrieve($event->id);

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $event);

				return $event; // Stripe event object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Converts a dollar amount into a Stripe amount (usually in cents); based on currency code.
		 *
		 * @param integer|float|string $amount The amount.
		 * @param string               $currency Three character currency code.
		 *
		 * @return integer Amount represented as an integer (always).
		 *
		 * @see https://support.stripe.com/questions/which-zero-decimal-currencies-does-stripe-support
		 */
		public static function dollar_amount_to_cents($amount, $currency)
		{
			switch(strtoupper($currency))
			{
				case 'BIF':
				case 'DJF':
				case 'JPY':
				case 'KRW':
				case 'PYG':
				case 'VUV':
				case 'XOF':
				case 'CLP':
				case 'GNF':
				case 'KMF':
				case 'MGA':
				case 'RWF':
				case 'XAF':
				case 'XPF':
					return (int)$amount;

				default: // In cents.
					return (int)number_format($amount * 100, 0, '.', '');
			}
		}

		/**
		 * Converts a Stripe amount (usually in cents) into a dollar amount; based on currency code.
		 *
		 * @param integer|float|string $amount The amount.
		 * @param string               $currency Three character currency code.
		 *
		 * @return integer|float Amount represented as an integer or float.
		 *
		 * @see https://support.stripe.com/questions/which-zero-decimal-currencies-does-stripe-support
		 */
		public static function cents_to_dollar_amount($amount, $currency)
		{
			switch(strtoupper($currency))
			{
				case 'BIF':
				case 'DJF':
				case 'JPY':
				case 'KRW':
				case 'PYG':
				case 'VUV':
				case 'XOF':
				case 'CLP':
				case 'GNF':
				case 'KMF':
				case 'MGA':
				case 'RWF':
				case 'XAF':
				case 'XPF':
					return (int)$amount;

				default: // In dollars.
					return (float)number_format($amount / 100, 2, '.', '');
			}
		}

		/**
		 * Converts a Stripe exception into an error message.
		 *
		 * @param string|exception $exception
		 *
		 * @return string Error message.
		 */
		public static function error_message($exception)
		{
			if($exception && is_string($exception))
				return $exception;

			if($exception instanceof S2MemberPro\Stripe\Exception\CardException)
			{
				$body  = $exception->getJsonBody();
				$error = $body['error'];
				return sprintf(_x('Error code: <code>%1$s</code>. %2$s.', 's2member-front', 's2member'), esc_html(trim($error['code'], '.')), esc_html(trim($error['message'], '.')));
			}
			if($exception instanceof S2MemberPro\Stripe\Exception\InvalidRequestException)
				return _x('Invalid parameters to Stripe; please contact the site owner.', 's2member-front', 's2member');

			if($exception instanceof S2MemberPro\Stripe\Exception\AuthenticationException)
				return _x('Invalid Stripe API keys; please contact the site owner.', 's2member-front', 's2member');

			if($exception instanceof S2MemberPro\Stripe\Exception\ApiConnectionException)
				return _x('Network communication failure with Stripe; please try again.', 's2member-front', 's2member');

			if($exception instanceof S2MemberPro\Stripe\Exception\ApiErrorException)
				return _x('Stripe API error; please try again.', 's2member-front', 's2member');

			return _x('Stripe error; please try again.', 's2member-front', 's2member');
		}

		/**
		 * Logs Stripe API communication and local Stripe integration diagnostics.
		 * 261204.1521 Keep local Pro-Form diagnostics in the same log, not a separate stripe-checkout log.
		 *
		 * @param string  $function Name of the caller.
		 *
		 * @param integer $input_time Input time.
		 * @param mixed   $input_vars Input data/vars.
		 *
		 * @param integer $output_time Output time.
		 * @param mixed   $output_vars Output data/vars.
		 * @param object|null $response_object Optional SDK response/exception for request ID correlation only.
		 */
		public static function log_entry($function, $input_time, $input_vars, $output_time, $output_vars, $response_object = NULL)
		{
			global $current_site, $current_blog;

			if(!$GLOBALS['WS_PLUGIN__']['s2member']['o']['gateway_debug_logs'])
				return; // Nothing to do in this case.

			//261202.0313 Identify the SDK actually loaded without exposing its filesystem location or any credentials.
			$sdk_details = 'stripe_sdk_version: not_loaded' . "\n" . 'stripe_sdk_source: not_loaded' . "\n" . 'stripe_api_version: not_loaded';
			if(class_exists('S2MemberPro\Stripe\Stripe', FALSE))
			{
				$sdk_class = new ReflectionClass('S2MemberPro\Stripe\Stripe');
				$sdk_source = realpath($sdk_class->getFileName()) === realpath(dirname(__FILE__).'/stripe-sdk/lib/Stripe.php') ? 'bundled' : 'unexpected';
				$sdk_details = 'stripe_sdk_version: '.\S2MemberPro\Stripe\Stripe::VERSION."\n".'stripe_sdk_source: '.$sdk_source."\n".'stripe_api_version: '.\S2MemberPro\Stripe\Stripe::getApiVersion();
			}
			//261202.0313 Correlate only the specific response or exception; never reuse a previous request ID or dump HTTP headers.
			$response_object = $response_object === NULL ? $output_vars : $response_object;
			$request_id = '';
			if($response_object instanceof \S2MemberPro\Stripe\Exception\ApiErrorException)
				$request_id = $response_object->getRequestId();
			else if($response_object instanceof \S2MemberPro\Stripe\StripeObject && ($response = $response_object->getLastResponse()) && isset($response->headers['request-id']))
				$request_id = $response->headers['request-id'];
			if(is_string($request_id) && preg_match('/\Areq_[A-Za-z0-9_]{1,128}\z/', $request_id))
				$sdk_details .= "\n".'stripe_request_id: '.$request_id;

			$logt = c_ws_plugin__s2member_utilities::time_details();
			$logv = c_ws_plugin__s2member_utilities::ver_details();
			$logm = c_ws_plugin__s2member_utilities::mem_details();
			$log4 = @$_SERVER['HTTP_HOST'].@$_SERVER['REQUEST_URI']."\n".'User-Agent: '.@$_SERVER['HTTP_USER_AGENT'];
			$log4 = (is_multisite() && !is_main_site()) ? ($_log4 = $current_blog->domain.$current_blog->path)."\n".$log4 : $log4;
			//261204.1521 Preserve the generic log writer's request-URL redaction when consolidating local diagnostics.
			$log4 = c_ws_plugin__s2member_utils_logs::conceal_private_info($log4);
			$log2 = (is_multisite() && !is_main_site()) ? 'stripe-api-4-'.trim(preg_replace('/[^a-z0-9]/i', '-', (!empty($_log4) ? $_log4 : '')), '-').'.log' : 'stripe-api.log';

			if(is_dir($logs_dir = $GLOBALS['WS_PLUGIN__']['s2member']['c']['logs_dir']))
				if(is_writable($logs_dir) && c_ws_plugin__s2member_utils_logs::archive_oversize_log_files())
					if(($log = '-------- Function/Caller: ( '.$function.' ) --------'."\n"))
						if(($log .= '-------- Input vars: ( '.date(DATE_RFC822, $input_time).' ) --------'."\n".print_r($input_vars, TRUE)."\n"))
							if(($log .= '-------- Output string/vars: ( '.date(DATE_RFC822, $output_time).' ) --------'."\n".print_r($output_vars, TRUE)))
							{
								//261202.0313 Also conceal Stripe-shaped credentials in existing log data and request URLs before writing; diagnostics do not need them.
								$entry = 'LOG ENTRY: '.$logt."\n".$logv."\n".$logm."\n".$log4."\n".$sdk_details."\n".c_ws_plugin__s2member_utils_logs::conceal_private_info($log)."\n\n";
								$entry = preg_replace('/\b(?:(?:sk|rk|pk)_(?:test|live)_[A-Za-z0-9_]+|whsec_[A-Za-z0-9_]+|(?:pi|seti)_[A-Za-z0-9_]+_secret_[A-Za-z0-9_]+)\b/', 'xxxxxxxx/stripe-secret', $entry);
								if(is_string($entry))
									file_put_contents($logs_dir.'/'.$log2, $entry, FILE_APPEND);
							}
		}

		/**
		 * Selects scalar Stripe diagnostic fields without dumping nested payment or customer objects.
		 * @since 261204.1521
		 */
		private static function diagnostic_fields($object, $fields)
		{
			$data = array();
			if(is_object($object))
				foreach($fields as $field)
					if(isset($object->$field) && is_scalar($object->$field))
						$data[$field] = $object->$field;
			return $data;
		}

		/**
		 * Records provider-confirmed authentication failure details before cleanup can change the intent.
		 * @since 261204.1521
		 */
		private static function log_failed_intent($function, $input_time, $input_vars, $intent)
		{
			if(empty($GLOBALS['WS_PLUGIN__']['s2member']['o']['gateway_debug_logs']))
				return;

			//261204.1521 Diagnostic reads must not decide whether a payment is fulfilled or a subscription is canceled.
			try
			{
				$is_payment = $intent instanceof \S2MemberPro\Stripe\PaymentIntent;
				$error_field = $is_payment ? 'last_payment_error' : 'last_setup_error';
				$error = isset($intent->$error_field) ? $intent->$error_field : NULL;
				$data = self::diagnostic_fields($intent, array('id', 'object', 'status', 'customer', 'amount', 'amount_received', 'currency', 'payment_method', 'latest_attempt', 'latest_charge', 'cancellation_reason', 'livemode'));
				$data['stage'] = 'Before failed-authentication cleanup';
				$data[$error_field] = self::diagnostic_fields($error, array('type', 'code', 'decline_code', 'network_decline_code', 'network_advice_code', 'advice_code', 'message', 'charge'));
				self::log_entry($function, $input_time, $input_vars, time(), $data, $intent);

				//261204.1521 An exact failed Charge can distinguish issuer declines, Radar blocks and 3DS outcomes. No Charge is created for some failures.
				if(!$is_payment || !in_array((string)$intent->status, array('requires_payment_method', 'canceled'), TRUE))
					return;
				$error_charge_id = !empty($error->charge) && is_string($error->charge) ? $error->charge : '';
				$charge_id = $error_charge_id ? $error_charge_id : (!empty($intent->latest_charge) && is_string($intent->latest_charge) ? $intent->latest_charge : '');
				if(!preg_match('/^ch_[A-Za-z0-9_]+$/D', $charge_id))
					return;
				$charge = \S2MemberPro\Stripe\Charge::retrieve($charge_id);
				if(!($charge instanceof \S2MemberPro\Stripe\Charge) || (string)$charge->id !== $charge_id || (string)$charge->payment_intent !== (string)$intent->id)
					return;
				$data = self::diagnostic_fields($charge, array('id', 'payment_intent', 'created', 'status', 'failure_code', 'failure_message', 'paid'));
				$data['charge_relation'] = $error_charge_id ? 'last_payment_error.charge' : 'latest_charge (may be from an earlier attempt)';
				$data['outcome'] = self::diagnostic_fields(isset($charge->outcome) ? $charge->outcome : NULL, array('type', 'reason', 'network_status', 'network_decline_code', 'network_advice_code', 'advice_code', 'risk_level', 'risk_score', 'seller_message'));
				$card = !empty($charge->payment_method_details->card) ? $charge->payment_method_details->card : NULL;
				$data['card'] = self::diagnostic_fields($card, array('brand', 'country', 'funding', 'network', 'last4'));
				$data['three_d_secure'] = self::diagnostic_fields(isset($card->three_d_secure) ? $card->three_d_secure : NULL, array('result', 'result_reason', 'authentication_flow', 'version', 'electronic_commerce_indicator', 'exemption_indicator', 'exemption_indicator_applied'));
				self::log_entry($function, $input_time, array('payment_intent_id' => (string)$intent->id, 'charge_id' => $charge_id), time(), $data, $charge);
			}
			catch(\Exception $e)
			{
				self::log_entry($function, $input_time, $input_vars, time(), array('diagnostic_error' => get_class($e)), $e);
			}
			catch(\Error $e)
			{
				self::log_entry($function, $input_time, $input_vars, time(), array('diagnostic_error' => get_class($e)), $e);
			}
		}

		/**
		 * Calculates start date for a Recurring Payment Profile.
		 *
		 * @param string $period1 Optional. A "Period Term" combination. Defaults to `0 D`.
		 * @param string $period3 Optional. A "Period Term" combination. Defaults to `0 D`.
		 *
		 * @return integer The start time, a Unix timestamp.
		 */
		public static function start_time($period1 = '', $period3 = '')
		{
			if(!($p1_time = 0) && ($period1 = trim(strtoupper($period1))))
			{
				list($num, $span) = preg_split('/\s+/', $period1, 2);

				$days = 0; // Days start at 0.

				if(is_numeric($num) && !is_numeric($span))
				{
					$days = ($span === 'D') ? 1 : $days;
					$days = ($span === 'W') ? 7 : $days;
					$days = ($span === 'M') ? 30 : $days;
					$days = ($span === 'Y') ? 365 : $days;
				}
				$p1_days = (int)$num * (int)$days;
				$p1_time = $p1_days * 86400;
			}
			if(!($p3_time = 0) && ($period3 = trim(strtoupper($period3))))
			{
				list($num, $span) = preg_split('/\s+/', $period3, 2);

				$days = 0; // Days start at 0.

				if(is_numeric($num) && !is_numeric($span))
				{
					$days = ($span === 'D') ? 1 : $days;
					$days = ($span === 'W') ? 7 : $days;
					$days = ($span === 'M') ? 30 : $days;
					$days = ($span === 'Y') ? 365 : $days;
				}
				$p3_days = (int)$num * (int)$days;
				$p3_time = $p3_days * 86400;
			}
			$start_time = strtotime('now') + $p1_time + $p3_time;
			$start_time = ($start_time <= 0) ? strtotime('now') : $start_time;
			$start_time = $start_time + 43200; // + 12 hours.

			return $start_time;
		}

		/**
		 * Calculates period in days for Stripe ARB integration.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @param int|string $period Optional. A numeric Period that coincides with ``$term``.
		 * @param string     $term Optional. A Term that coincides with ``$period``.
		 *
		 * @return int A 'Period Term', in days. Defaults to `0`.
		 */
		public static function per_term_2_days($period = '', $term = '')
		{
			if(is_numeric($period) && !is_numeric($term) && ($term = strtoupper($term)))
			{
				$days = 0; // Days start at 0.

				$days = ($term === 'D') ? 1 : $days;
				$days = ($term === 'W') ? 7 : $days;
				$days = ($term === 'M') ? 30 : $days;
				$days = ($term === 'Y') ? 365 : $days;

				return (int)$period * (int)$days;
			}
			return 0;
		}

		/**
		 * Determines whether or not tax may apply.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @return bool TRUE if Tax may apply.
		 */
		public static function tax_may_apply()
		{
			if((float)$GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_default_tax'] > 0)
				return TRUE;

			if($GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_tax_rates'])
				return TRUE;

			return FALSE;
		}

		/**
		 * Handles the return of Tax for Pro-Forms, via AJAX; through a JSON object.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 */
		public static function stripe_ajax_tax()
		{
			if(!empty($_POST['ws_plugin__s2member_pro_stripe_ajax_tax']) && ($nonce = $_POST['ws_plugin__s2member_pro_stripe_ajax_tax']) && (wp_verify_nonce($nonce, 'ws-plugin--s2member-pro-stripe-ajax-tax') || c_ws_plugin__s2member_utils_encryption::decrypt($nonce) === 'ws-plugin--s2member-pro-stripe-ajax-tax'))
				/* A wp_verify_nonce() won't always work here, because s2member-pro.min.js must be cacheable. The output from wp_create_nonce() would go stale.
						So instead, s2member-pro.min.js should use ``c_ws_plugin__s2member_utils_encryption::encrypt()`` as an alternate form of nonce. */
			{
				status_header(200); // Send a 200 OK status header.
				header('Content-Type: text/plain; charset=UTF-8'); // Content-Type text/plain with UTF-8.
				while(@ob_end_clean()) ; // Clean any existing output buffers.

				if(!empty($_POST['ws_plugin__s2member_pro_stripe_ajax_tax_vars']) && is_array($_p_tax_vars = c_ws_plugin__s2member_utils_strings::trim_deep(stripslashes_deep($_POST['ws_plugin__s2member_pro_stripe_ajax_tax_vars']))))
				{
					//260808 Safely unserialize the tax attributes.
					if(is_array($attr = (!empty($_p_tax_vars['attr'])) ? c_ws_plugin__s2member_utils_arrays::maybe_unserialize(c_ws_plugin__s2member_utils_encryption::decrypt($_p_tax_vars['attr'])) : FALSE))
					{
						$attr = (!empty($attr['coupon'])) ? c_ws_plugin__s2member_pro_stripe_utilities::apply_coupon($attr, $attr['coupon']) : $attr;

						$trial           = ($attr['rr'] !== 'BN' && $attr['tp']) ? TRUE : FALSE; // Is there a trial?
						$sub_total_today = ($trial) ? $attr['ta'] : $attr['ra']; // What is the sub-total today?

						$state    = strip_tags($_p_tax_vars['state']);
						$country  = strip_tags($_p_tax_vars['country']);
						$zip      = strip_tags($_p_tax_vars['zip']);
						$currency = $attr['cc'];
						$desc     = $attr['desc'];

						/* Trial is `null` in this function call. We only need to return what it costs today.
						However, we do tag on a 'trial' element in the array so the ajax routine will know about this. */
						$a = c_ws_plugin__s2member_pro_stripe_utilities::cost(NULL, $sub_total_today, $state, $country, $zip, $currency, $desc);

						echo json_encode(array('trial'      => $trial,
						                       'sub_total'  => $a['sub_total'],

						                       'tax'        => $a['tax'],
						                       'tax_per'    => $a['tax_per'],

						                       'total'      => $a['total'],

						                       'cur'        => $a['cur'],
						                       'cur_symbol' => $a['cur_symbol'],

						                       'desc'       => $a['desc']));
					}
				}
				exit(); // Clean exit.
			}
		}

		/**
		 * Handles all cost calculations for Stripe.
		 *
		 * Returns an associative array with a possible Percentage Rate, along with the calculated Tax Amount.
		 * Tax calculations are based on State/Province, Country, and/or Zip Code.
		 * Updated to support multiple data fields in it's return value.
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @param int|string $trial_sub_total Optional. A numeric Amount/cost of a possible Initial/Trial being offered.
		 * @param int|string $sub_total Optional. A numeric Amount/cost of the purchase and/or Regular Period.
		 * @param string     $state Optional. The State/Province where the Customer is billed.
		 * @param string     $country Optional. The Country where the Customer is billed.
		 * @param int|string $zip Optional. The Postal/Zip Code where the Customer is billed.
		 * @param string     $currency Optional. Expects a 3 character Currency Code.
		 * @param string     $desc Optional. Description of the sale.
		 * @param boolean    $is_bitcoin A Bitcoin transaction?
		 *
		 * @return array Array of calculations.
		 */
		public static function cost($trial_sub_total = '', $sub_total = '', $state = '', $country = '', $zip = '', $currency = '', $desc = '', $is_bitcoin = FALSE)
		{
			$state   = strtoupper(c_ws_plugin__s2member_pro_utilities::full_state($state, ($country = strtoupper($country))));
			$rates   = apply_filters('ws_plugin__s2member_pro_tax_rates_before_cost_calculation', strtoupper($GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_tax_rates']), get_defined_vars());
			$default = $GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_default_tax'];
			$ps      = _x('%', 's2member-front percentage-symbol', 's2member');

			if($is_bitcoin) // Ignore all of these if it's a Bitcoin transaction.
				$rates = $default = $state = $country = $zip = ''; // Not applicable at this time.

			$trial_tax = $tax = $trial_tax_per = $tax_per = $trial_total = $total = NULL; // Initialize.
			foreach(array('trial_sub_total' => $trial_sub_total, 'sub_total' => $sub_total) as $this_key => $this_sub_total)
			{
				$_default = $this_tax = $this_tax_per = $this_total = $configured_rates = $configured_rate = $location = $rate = $m = NULL;

				if(is_numeric($this_sub_total) && $this_sub_total > 0) // Must have a valid sub-total.
				{
					if($default && preg_match('/%$/', $default)) // Percentage-based.
					{
						if(($_default = (float)$default) > 0)
						{
							$this_tax     = round(($this_sub_total / 100) * $_default, 2);
							$this_tax_per = $_default.$ps;
						}
						else // Else the tax is 0.00.
						{
							$this_tax     = 0.00;
							$this_tax_per = $_default.$ps;
						}
					}
					else if(($_default = (float)$default) > 0)
					{
						$this_tax     = round($_default, 2);
						$this_tax_per = ''; // Flat.
					}
					else // Else the tax is 0.00.
					{
						$this_tax     = 0.00; // No tax.
						$this_tax_per = ''; // Flat rate.
					}
					if(strlen($country) === 2) // Must have a valid country.
					{
						foreach(preg_split('/['."\r\n\t".']+/', $rates) as $rate)
						{
							if($rate = trim($rate)) // Do NOT process empty lines.
							{
								//261218.0648 Ignore incomplete rules instead of overriding a valid tax rate or emitting PHP warnings.
								if(strpos($rate, '=') === FALSE)
									continue;

								list($location, $rate) = preg_split('/\=/', $rate, 2);
								$location = trim($location);
								$rate     = trim($rate);

								if($location === $country)
									$configured_rates[1] = $rate;

								else if($state && $location === $state.'/'.$country)
									$configured_rates[2] = $rate;

								else if($state && preg_match('/^([A-Z]{2})\/('.preg_quote($country, '/').')$/', $location, $m) && strtoupper(c_ws_plugin__s2member_pro_utilities::full_state($m[1], $m[2])).'/'.$m[2] === $state.'/'.$country)
									$configured_rates[2] = $rate;

								else if($zip && preg_match('/^([0-9]+)-([0-9]+)\/('.preg_quote($country, '/').')$/', $location, $m) && $zip >= $m[1] && $zip <= $m[2] && $country === $m[3])
									$configured_rates[3] = $rate;

								else if($zip && $location === $zip.'/'.$country)
									$configured_rates[4] = $rate;
							}
						}
						if(is_array($configured_rates) && !empty($configured_rates))
						{
							krsort($configured_rates);
							$configured_rate = array_shift($configured_rates);

							if(preg_match('/%$/', $configured_rate)) // Percentage.
							{
								if(($configured_rate = (float)$configured_rate) > 0)
								{
									$this_tax     = round(($this_sub_total / 100) * $configured_rate, 2);
									$this_tax_per = $configured_rate.$ps;
								}
								else // Else the tax is 0.00.
								{
									$this_tax     = 0.00; // No tax.
									$this_tax_per = $configured_rate.$ps;
								}
							}
							else if(($configured_rate = (float)$configured_rate) > 0)
							{
								$this_tax     = round($configured_rate, 2);
								$this_tax_per = ''; // Flat rate.
							}
							else // Else the tax is 0.00.
							{
								$this_tax     = 0.00; // No tax.
								$this_tax_per = ''; // Flat rate.
							}
						}
					}
					$this_total = $this_sub_total + $this_tax;
				}
				else // Else the tax is 0.00.
				{
					$this_tax       = 0.00; // No tax.
					$this_tax_per   = ''; // Flat rate.
					$this_sub_total = 0.00; // 0.00.
					$this_total     = 0.00; // 0.00.
				}
				if($this_key === 'trial_sub_total')
				{
					$trial_tax       = $this_tax;
					$trial_tax_per   = $this_tax_per;
					$trial_sub_total = $this_sub_total;
					$trial_total     = $this_total;
				}
				else if($this_key === 'sub_total')
				{
					$tax       = $this_tax;
					$tax_per   = $this_tax_per;
					$sub_total = $this_sub_total;
					$total     = $this_total;
				}
			}
			return array(
				'trial_sub_total' => number_format($trial_sub_total, 2, '.', ''),
				'sub_total'       => number_format($sub_total, 2, '.', ''),

				'trial_tax'       => number_format($trial_tax, 2, '.', ''),
				'tax'             => number_format($tax, 2, '.', ''),

				'trial_tax_per'   => $trial_tax_per,
				'tax_per'         => $tax_per,

				'trial_total'     => number_format($trial_total, 2, '.', ''),
				'total'           => number_format($total, 2, '.', ''),

				'cur'             => $currency,
				'cur_symbol'      => c_ws_plugin__s2member_utils_cur::symbol($currency),

				'desc'            => $desc
			);
		}

		/**
		 * Checks to see if a Coupon Code was supplied, and if so; what does it provide?
		 *
		 * @package s2Member\Stripe
		 * @since 140617
		 *
		 * @param array  $attr An array of Pro-Form Attributes (optional).
		 * @param string $coupon_code Optional. A possible Coupon Code supplied by the Customer.
		 * @param string $return Optional. Return type. One of `response|attr`. Defaults to `attr`.
		 * @param array  $process Optional. An array of additional processing routines to run here.
		 *   One or more of these values: `affiliates-1px-response|affiliates-silent-post|notifications`.
		 *
		 * @return array|string Original array, with prices and description modified when/if a Coupon Code is accepted.
		 *   Or, if ``$return === 'response'``, return a string response, indicating status.
		 */
		public static function apply_coupon($attr = array(), $coupon_code = '', $return = '', $process = array())
		{
			$coupons = new c_ws_plugin__s2member_pro_coupons();
			return $coupons->apply($attr, $coupon_code, $return, $process);
		}


		// Since 190914 ------------------------

		/**
		 * Gets a Payment Method.
		 *
		 * @param string $customer_id Customer ID in Stripe.
		 * @param string $payment_method_id Payment Method ID.
		 *
		 * @return object PaymentMethod object, else error message.
		 */
		public static function attached_card_payment_method($customer_id, $payment_method_id)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			try
			{
				$payment_method = \S2MemberPro\Stripe\PaymentMethod::retrieve($payment_method_id);

				if(!empty($payment_method->customer) && (string)$payment_method->customer !== (string)$customer_id)
					throw new \Exception('This payment method is attached to a different Stripe customer and cannot be reused for this customer.');

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $payment_method);

				return $payment_method;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Cancels incomplete Stripe subscriptions for a customer.
		 *
		 * @since 260321
		 *
		 * @param string $customer_id         Stripe customer ID.
		 * @param string $gateway_checkout_id Optional Gateway Checkout ID whose incomplete subscription must be preserved.
		 *
		 * @return bool True on success; else false.
		 */
		public static function cancel_incomplete_customer_subscriptions($customer_id, $gateway_checkout_id = '')
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			try
			{
				$subscriptions = \S2MemberPro\Stripe\Subscription::all(array(
					'customer' => $customer_id,
					'status'   => 'incomplete',
					'limit'    => 100,
				));

				if(!empty($subscriptions->data) && is_array($subscriptions->data))
					foreach($subscriptions->data as $_subscription)
						if(!empty($_subscription->id))
						{
							//260830.0052 Do not cancel the incomplete subscription owned by the Gateway Checkout currently being recovered.
							if($gateway_checkout_id && !empty($_subscription->metadata->s2member_gateway_checkout_id) && (string)$_subscription->metadata->s2member_gateway_checkout_id === (string)$gateway_checkout_id)
								continue;

							$_subscription->cancel();
						}

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), true);

				return true;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return false;
			}
		}

		/**
		 * Cancels the incomplete Stripe subscription associated with a PaymentIntent.
		 *
		 * @since 260321
		 *
		 * @param string $payment_intent_id       Stripe PaymentIntent ID.
		 * @param string $canceled_subscription_id Optional output variable receiving the subscription ID only when this call actually cancels it.
		 *
		 * @return bool True on success; else false.
		 */
		public static function cancel_incomplete_subscription_by_payment_intent($payment_intent_id, &$canceled_subscription_id = '')
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.
			$canceled_subscription_id = '';

			if(strpos((string)$payment_intent_id, 'pi_') !== 0)
				return false;

			self::init_stripe_sdk();

			try
			{
				$payment_intent = \S2MemberPro\Stripe\PaymentIntent::retrieve($payment_intent_id);
				self::log_failed_intent(__FUNCTION__, $input_time, $input_vars, $payment_intent);
				//261203.0153 A browser failure is not proof of a failed payment. Do not void an invoice while its payment is processing, succeeded or awaiting authentication.
				if(self::uses_invoice_payments() && !in_array((string)$payment_intent->status, array('requires_payment_method', 'canceled'), TRUE))
					return TRUE;

				$invoice = self::payment_intent_invoice($payment_intent);
				if(!$invoice)
				{
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260321 Skipped cancellation because the PaymentIntent has no invoice.');

					return true;
				}

				if(!($invoice_subscription_id = self::invoice_subscription_id($invoice)))
				{
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260321 Skipped cancellation because the invoice has no subscription.');

					return true;
				}

				try
				{
					$subscription = \S2MemberPro\Stripe\Subscription::retrieve($invoice_subscription_id);
				}
				catch(exception $exception)
				{
					if((string)$exception->getMessage() && stripos($exception->getMessage(), 'No such subscription') !== false)
					{
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260321 Subscription already gone; treating cleanup as successful.');

						return true;
					}
					throw $exception;
				}

				if((string)$subscription->status !== 'incomplete')
				{
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260321 Skipped cancellation because the subscription is no longer incomplete.');

					return true;
				}

				//261202.2259 Do not void a later invoice if the PaymentIntent is no longer associated with the subscription's current checkout invoice.
				if(self::uses_invoice_payments() && (empty($subscription->latest_invoice) || (string)$subscription->latest_invoice !== (string)$invoice->id
				   || empty($subscription->customer) || (string)$subscription->customer !== (string)$invoice->customer))
					throw new \UnexpectedValueException('Stripe incomplete subscription invoice mismatch.');

				if(!empty($subscription->latest_invoice))
				{
					$latest_invoice = \S2MemberPro\Stripe\Invoice::retrieve($subscription->latest_invoice);

					if($latest_invoice->status === 'draft')
						$latest_invoice = $latest_invoice->finalizeInvoice(array('auto_advance' => false));

					if($latest_invoice->status === 'open')
						$latest_invoice = $latest_invoice->voidInvoice();
				}

				try
				{
					//261202.2158 SDK 19 uses cancel() for the same immediate subscription cancellation endpoint.
					$subscription = $subscription->cancel();
				}
				catch(exception $exception)
				{
					if((string)$exception->getMessage() && stripos($exception->getMessage(), 'No such subscription') !== false)
					{
						//260830.0620 We already verified this exact subscription was incomplete; voiding its invoice can remove it before cancel(), which is still a successful cleanup and must advance the Gateway Checkout generation.
						$canceled_subscription_id = (string)$invoice_subscription_id;
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260321 Subscription already gone during cancellation; treating cleanup as successful.');

						return true;
					}
					throw $exception;
				}

				$canceled_subscription_id = !empty($subscription->id) ? (string)$subscription->id : (string)$invoice_subscription_id;
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $subscription);

				return true;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return false;
			}
		}

		/**
		 * Cancels the pending Stripe subscription bound to a failed SetupIntent.
		 *
		 * @since 260926.0332
		 *
		 * @param string $customer_id Stripe Customer ID from durable Gateway Checkout state.
		 * @param string $subscription_id Stripe Subscription ID from durable Gateway Checkout state.
		 * @param string $setup_intent_id Stripe SetupIntent ID from durable Gateway Checkout state.
		 * @param string $canceled_subscription_id Optional output variable receiving the subscription ID when cleanup owns that subscription.
		 *
		 * @return bool TRUE when cleanup is complete/not needed; else FALSE.
		 */
		public static function cancel_pending_subscription_by_setup_intent($customer_id, $subscription_id, $setup_intent_id, &$canceled_subscription_id = '')
		{
			$input_time = time();
			$input_vars = get_defined_vars();
			$canceled_subscription_id = '';

			if(strpos((string)$customer_id, 'cus_') !== 0 || strpos((string)$subscription_id, 'sub_') !== 0 || strpos((string)$setup_intent_id, 'seti_') !== 0)
				return FALSE;

			self::init_stripe_sdk();

			try
			{
				$setup_intent = \S2MemberPro\Stripe\SetupIntent::retrieve($setup_intent_id);
				if(!empty($setup_intent->customer) && !hash_equals((string)$customer_id, (string)$setup_intent->customer))
					throw new \Exception('Stripe SetupIntent and Gateway Checkout customer IDs do not match.');

				self::log_failed_intent(__FUNCTION__, $input_time, $input_vars, $setup_intent);

				//260926.0332 A late failed-auth cleanup must never cancel a subscription after the same SetupIntent has already succeeded on a retry.
				if((string)$setup_intent->status === 'succeeded')
				{
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Skipped cancellation because the SetupIntent has already succeeded.');
					return TRUE;
				}

				try
				{
					$subscription = \S2MemberPro\Stripe\Subscription::retrieve($subscription_id);
				}
				catch(exception $exception)
				{
					if((string)$exception->getMessage() && stripos($exception->getMessage(), 'No such subscription') !== FALSE)
					{
						$canceled_subscription_id = (string)$subscription_id;
						self::delete_pending_subscr_details((string)$subscription_id);
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Pending SetupIntent subscription is already gone; treating cleanup as successful.');
						return TRUE;
					}
					throw $exception;
				}

				if(!empty($subscription->customer) && !hash_equals((string)$customer_id, (string)$subscription->customer))
					throw new \Exception('Stripe subscription and Gateway Checkout customer IDs do not match.');

				$pending_setup_intent_id = is_object($subscription->pending_setup_intent) && !empty($subscription->pending_setup_intent->id) ? (string)$subscription->pending_setup_intent->id : (string)$subscription->pending_setup_intent;
				if($pending_setup_intent_id && !hash_equals((string)$setup_intent_id, $pending_setup_intent_id))
				{
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Skipped cancellation because the subscription is now bound to another SetupIntent.');
					return TRUE;
				}

				if(in_array((string)$subscription->status, array('canceled', 'incomplete_expired'), TRUE))
				{
					$canceled_subscription_id = (string)$subscription_id;
					self::delete_pending_subscr_details((string)$subscription_id);
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Pending SetupIntent subscription was already canceled; treating cleanup as successful.');
					return TRUE;
				}

				if(!in_array((string)$subscription->status, array('incomplete', 'trialing'), TRUE))
				{
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Skipped cancellation because the subscription is no longer pending authentication.');
					return TRUE;
				}

				$canceled_subscription = self::cancel_customer_subscription((string)$customer_id, (string)$subscription_id, FALSE);
				if(!is_object($canceled_subscription))
				{
					//260926.0457 Browser/webhook cleanup can race between retrieval and cancellation; accept either a provider-missing subscription or one that is still retrievable in a terminal canceled state.
					try
					{
						$subscription_after_cancel = \S2MemberPro\Stripe\Subscription::retrieve((string)$subscription_id);
						if(is_object($subscription_after_cancel) && in_array((string)$subscription_after_cancel->status, array('canceled', 'incomplete_expired'), TRUE))
						{
							$canceled_subscription_id = (string)$subscription_id;
							self::delete_pending_subscr_details((string)$subscription_id);
							self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Pending SetupIntent subscription was already canceled during concurrent cleanup; treating cleanup as successful.');
							return TRUE;
						}
					}
					catch(\S2MemberPro\Stripe\Exception\InvalidRequestException $exception)
					{
						if($exception->getStripeCode() === 'resource_missing')
						{
							$canceled_subscription_id = (string)$subscription_id;
							self::delete_pending_subscr_details((string)$subscription_id);
							self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Pending SetupIntent subscription disappeared during concurrent cleanup; treating cleanup as successful.');
							return TRUE;
						}
					}
					return FALSE;
				}

				$canceled_subscription_id = (string)$subscription_id;
				self::delete_pending_subscr_details((string)$subscription_id);
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $canceled_subscription);

				return TRUE;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);
				return FALSE;
			}
		}

		public static function set_customer_default_payment_method($customer_id, $payment_method_id)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			try
			{
				$customer_update = array(
					'invoice_settings' => array(
						'default_payment_method' => $payment_method_id,
					),
				);
				$customer = \S2MemberPro\Stripe\Customer::update($customer_id, $customer_update);

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $customer);

				return $customer;
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Remove card from subscription, so customer's default is used
		 * @since 230504
		 * @param string $subscr_id Subscription ID in Stripe.
		 * @return bool true after removed
		 */
		public static function subscr_remove_default_card($subscr_id) {
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.
			self::init_stripe_sdk();

			// Just let it catch the exeption if not a sub id? 
			// if (strpos($subscr_id, 'sub_') !== 0)
			// 	return false;

			try {
				// https://stripe.com/docs/api/subscriptions/update#update_subscription
				$subscription = \S2MemberPro\Stripe\Subscription::update(
					$subscr_id,
					['default_payment_method' => '']
				);

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $subscription);
				return true;
			}
			catch (exception $exception) {
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);
				return false;
			}
		}

		/**
		 * Create a Payment Intent.
		 *
		 * @param string               $cus_id Customer ID in Stripe.
		 * @param string               $pm_id Payment Method ID in Stripe.
		 * @param integer|float|string $amount The amount to charge.
		 * @param string               $currency Three character currency code.
		 * @param string               $description Description of the charge.
		 * @param array                $metadata Any additional metadata (optional).
		 * @param array                $post_vars Pro-Form post vars (optional).
		 * @param array                $cost_calculations Pro-Form cost calculations (optional).
		 *
		 * @return object|string PaymentIntent object; else error message.
		 */
		public static function create_payment_intent($cus_id, $pm_id, $amount, $currency, $description, $metadata = array(), $post_vars = array(), $cost_calculations = array())
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$metadata = array_merge(self::_additional_intent_metadata($post_vars, $cost_calculations), (array)$metadata);
			$gateway_checkout_state = self::gateway_checkout_state($post_vars);
			$gateway_checkout_id = $gateway_checkout_state ? (string)$gateway_checkout_state['id'] : '';
			$generation = $gateway_checkout_state ? max(1, (int)@$gateway_checkout_state['context']['stripe_payment_generation']) : 1;
			if($gateway_checkout_id)
			{
				$metadata['s2member_gateway_checkout_id'] = $gateway_checkout_id;
				$metadata['s2member_gateway_checkout_generation'] = (string)$generation;
			}
			//260830.0052 Gateway Checkout IDs survive reloads and are the preferred Stripe idempotency identity; retain request_id for pre-upgrade rendered forms.
			$stripe_request_id = $gateway_checkout_id ? $gateway_checkout_id : (!empty($post_vars['request_id']) && preg_match('/^[A-Za-z0-9-]{20,64}$/', (string)$post_vars['request_id']) ? (string)$post_vars['request_id'] : '');

			if(empty($pm_id))
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), 'Missing payment method.');
				return _x('The payment failed, please try again with a different card.', 's2member-front', 's2member');
			}

			try // Attempt to recover or create the Payment Intent.
			{
				if($gateway_checkout_id && is_object($existing_intent = self::find_gateway_checkout_payment_intent($cus_id, $gateway_checkout_id, $generation)))
				{
					$expected_amount = self::dollar_amount_to_cents($amount, $currency);
					if((int)$existing_intent->amount !== (int)$expected_amount || strtolower((string)$existing_intent->currency) !== strtolower((string)$currency))
					{
						$error = 'Unable to reconcile the existing Stripe PaymentIntent because its amount or currency does not match this Gateway Checkout.';
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $error);
						return $error;
					}

					if((string)$existing_intent->status === 'canceled')
					{
						//260830.0052 A canceled PaymentIntent is terminal; keep the logical checkout but advance its Stripe object generation before creating a replacement.
						$generation = self::advance_gateway_checkout_generation($gateway_checkout_id, 'payment', array('payment_intent_id'));
						if(!$generation)
							return _x('Unable to prepare this payment retry. Please try again.', 's2member-front', 's2member');
						$metadata['s2member_gateway_checkout_generation'] = (string)$generation;
					}
					else
					{
						//260830.0052 Retryable PaymentIntents remain the same checkout object; a new card updates that object instead of creating another charge candidate.
						if(in_array((string)$existing_intent->status, array('requires_payment_method', 'requires_confirmation'), TRUE) && (string)$existing_intent->payment_method !== (string)$pm_id)
							$existing_intent = \S2MemberPro\Stripe\PaymentIntent::update($existing_intent->id, array('payment_method' => $pm_id));

						self::update_gateway_checkout($gateway_checkout_id, array('customer_id' => (string)$cus_id, 'payment_intent_id' => (string)$existing_intent->id), (string)$existing_intent->status);
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $existing_intent);
						return $existing_intent;
					}
				}

				$intent = array(
					'amount'                      => self::dollar_amount_to_cents($amount, $currency),
					'currency'                    => $currency,
					'customer'                    => $cus_id,
					'payment_method'              => $pm_id,
					'confirmation_method'         => 'manual',
					'confirm'                     => true,
					'description'                 => $description, 
					'metadata'                    => $metadata,
					'statement_descriptor_suffix' => $GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_statement_description'],
				);
				//261203.0153 Pro-Forms collect cards, not redirect-based payment methods. Modern API defaults to automatic payment method selection.
				if(self::uses_invoice_payments())
					$intent['payment_method_types'] = array('card');
				if(!trim($intent['statement_descriptor_suffix']))
					unset($intent['statement_descriptor_suffix']);

				$idempotency_key = $gateway_checkout_id ? 's2member-pi-'.$gateway_checkout_id.'-'.$generation : ($stripe_request_id ? 's2member-pi-'.$stripe_request_id : md5(serialize($intent)));
				$intent = \S2MemberPro\Stripe\PaymentIntent::create($intent, array('idempotency_key' => $idempotency_key));
				if($gateway_checkout_id && is_object($intent) && !empty($intent->id))
					self::update_gateway_checkout($gateway_checkout_id, array('customer_id' => (string)$cus_id, 'payment_intent_id' => (string)$intent->id), !empty($intent->status) ? (string)$intent->status : '');

				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent);

				return $intent; // Stripe charge object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		//!!! Based on self::create_customer_charge
		public static function _additional_intent_metadata($post_vars = array(), $cost_calculations = array())
		{
			$post_vars         = (array)$post_vars;
			$cost_calculations = (array)$cost_calculations;
			$metadata          = array(); // Initialize.

			if(!empty($post_vars['coupon']))
				$coupon['code'] = $post_vars['coupon'];

			if(isset($cost_calculations['trial_tax'], $cost_calculations['trial_tax_per'])
			   && isset($post_vars['attr']['tp'], $cost_calculations['trial_total'])
			   && $post_vars['attr']['tp'] && $cost_calculations['trial_total'] > 0
			) // Charge is for a trial amount in this case.
			{
				$tax_info['tax']     = $cost_calculations['trial_tax'];
				$tax_info['tax_per'] = $cost_calculations['trial_tax_per'];
			}
			else if(isset($cost_calculations['tax'], $cost_calculations['tax_per']))
			{
				$tax_info['tax']     = $cost_calculations['tax'];
				$tax_info['tax_per'] = $cost_calculations['tax_per'];
			}
			if(!empty($coupon)) // JSON encode this data.
				$metadata['coupon'] = json_encode($coupon);

			if(!empty($tax_info)) // JSON encode this data.
				$metadata['tax_info'] = json_encode($tax_info);

			return $metadata;
		}

		/**
		 * Create a Setup Intent.
		 *
		 * @param string               $cus_id Customer ID in Stripe.
		 * @param string               $pm_id PaymentMethod ID in Stripe.
		 *
		 * @return object|string SetupIntent object; else error message.
		 */
		public static function create_setup_intent($cus_id, $pm_id)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			try // Attempt to create the Setup Intent.
			{
				$intent = array(
					'customer'       => $cus_id,
					'payment_method' => $pm_id,
					'confirm'        => true,
				);

				//261203.0153 Keep the existing card-only billing-update and free-trial setup flow explicit on the modern API.
				if(self::uses_invoice_payments())
					$intent['payment_method_types'] = array('card');
				$intent = \S2MemberPro\Stripe\SetupIntent::create($intent);
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent);

				return $intent; // Stripe charge object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}

		/**
		 * Check the SetupIntent's status.
		 * 
		 * @param string|int $pi_id SetupIntent id.
		 * @param object $intent Optional. SetupIntent object.
		 * @param bool $set_customer_default_payment_method Optional. Preserve existing behavior unless this is pre-subscription card authentication.
		 * 
		 * @return array|string Response if requires action, else empty string.
		 */
		public static function handle_setup_intent_status($seti_id, $intent='', $set_customer_default_payment_method = TRUE)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			// If we don't have the intent's object, let's get it.
			if (!is_object($intent))
				$intent = \S2MemberPro\Stripe\SetupIntent::retrieve($seti_id);

			// Do we have it?
			if (!is_object($intent))
				return $global_response = array('response' => $intent, 'error' => TRUE);

			//260926.0235 Retrying a failed SetupIntent with a new card can return it to requires_confirmation; confirm it before evaluating the retry outcome.
			if($intent->status == 'requires_confirmation')
				try {
					$intent->confirm();
				}
				catch(exception $exception) {
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);
					return array('response' => self::error_message($exception), 'error' => TRUE);
				}

			self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent->status, $intent);

			// requires_action
			// Pass the intent's client secret for stripe.handleCardStatus.
			if ($intent->status == 'requires_action') {
				$GLOBALS['ws_plugin__s2member_pro_stripe']['seti_secret'] = $intent->client_secret;
				return $global_response = array('response' => _x('Action required: 3D Secure authorization.', 's2member-front', 's2member'), 'error' => TRUE);
			}

			// requires_payment_method
			if ($intent->status == 'requires_payment_method')
				return $global_response = array('response' => _x('Please try again with a different card.', 's2member-front', 's2member'), 'error' => TRUE);

			// succeeded
			if ($intent->status == 'succeeded') {
				//261119.1651 Existing billing-update callers retain default-card updates; subscription pre-authentication may defer them.
				if($set_customer_default_payment_method && !empty($intent->customer) && !empty($intent->payment_method)) {
					$set_customer_default_payment_method = self::set_customer_default_payment_method($intent->customer, $intent->payment_method);
					if(!is_object($set_customer_default_payment_method))
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260317 Non-fatal: unable to set customer default payment method after successful SetupIntent. '.print_r($set_customer_default_payment_method, TRUE));
				}

				return $intent;
			}

			//260617 Block checkout fall-through on unhandled SetupIntent statuses.
			return array('response' => sprintf(_x('The payment method could not be confirmed. Stripe returned status: %s.', 's2member-front', 's2member'), esc_html((string)$intent->status)), 'error' => TRUE);
		}

		/**
		 * Verify the full invoice, not just one PaymentIntent (an invoice may have multiple payments).
		 * @since 261203.0153
		 */
		public static function subscription_invoice_is_paid($invoice, $subscription_id, $customer_id)
		{
			return $invoice instanceof \S2MemberPro\Stripe\Invoice && $subscription_id && $customer_id
			       && self::invoice_subscription_id($invoice) === $subscription_id && !empty($invoice->customer) && (string)$invoice->customer === $customer_id
			       && isset($invoice->status, $invoice->amount_remaining) && $invoice->status === 'paid' && $invoice->amount_remaining === 0;
		}

		/**
		 * Return the verified initial invoice before granting subscription access, or FALSE.
		 * @since 261206.0752
		 */
		public static function subscription_fulfillment_invoice($subscription, $invoice_id = '')
		{
			if(!($subscription instanceof \S2MemberPro\Stripe\Subscription) || empty($subscription->id) || empty($subscription->customer)
			   || !in_array((string)$subscription->status, array('active', 'trialing'), TRUE))
				return FALSE;

			//261206.0752 Older pending checkouts lack a saved first invoice ID. Only accept the latest invoice if Stripe identifies it as the creation invoice, never a renewal.
			$legacy_pending = !$invoice_id;
			if($legacy_pending)
				$invoice_id = is_object($subscription->latest_invoice) ? (string)$subscription->latest_invoice->id : (string)$subscription->latest_invoice;
			if(!preg_match('/^in_[A-Za-z0-9_]+$/D', (string)$invoice_id))
				return FALSE;

			self::init_stripe_sdk();
			$invoice = \S2MemberPro\Stripe\Invoice::retrieve((string)$invoice_id);
			if(!self::subscription_invoice_is_paid($invoice, (string)$subscription->id, (string)$subscription->customer)
			   || (string)$invoice->id !== (string)$invoice_id || (string)$invoice->billing_reason !== 'subscription_create')
				return FALSE;

			//261206.0752 A free or paid trial must still finish any required card setup; a paid zero-amount invoice is legitimate.
			if(!empty($subscription->pending_setup_intent))
			{
				$setup = $subscription->pending_setup_intent;
				if(!is_object($setup))
					$setup = \S2MemberPro\Stripe\SetupIntent::retrieve((string)$setup);
				if(!($setup instanceof \S2MemberPro\Stripe\SetupIntent) || (string)$setup->status !== 'succeeded'
				   || (string)$setup->customer !== (string)$subscription->customer)
					return FALSE;
			}
			return $invoice;
		}

		/**
		 * Verify the exact signed checkout's subscription and first invoice, independently of the browser's intent result.
		 * @since 261206.0752
		 */
		public static function checkout_subscription_fulfillment($checkout_id, $customer_id, $subscription_id)
		{
			$state = c_ws_plugin__s2member_gateway_checkouts::load_state_uncached((string)$checkout_id);
			if(!$state || $state['gateway'] !== 'stripe' || $state['operation'] !== 'subscription'
			   || !$customer_id || !$subscription_id || (string)@$state['gateway_ids']['customer_id'] !== (string)$customer_id
			   || (string)@$state['gateway_ids']['subscription_id'] !== (string)$subscription_id)
				return FALSE;

			try
			{
				$subscription = self::get_customer_subscription((string)$customer_id, (string)$subscription_id);
				if(!($subscription instanceof \S2MemberPro\Stripe\Subscription) || (string)$subscription->id !== (string)$subscription_id
				   || (string)@$subscription->metadata->s2member_gateway_checkout_id !== (string)$checkout_id
				   || max(1, (int)@$subscription->metadata->s2member_gateway_checkout_generation) !== max(1, (int)@$state['context']['stripe_subscription_generation']))
					return FALSE;
				if(!($invoice = self::subscription_fulfillment_invoice($subscription, (string)@$state['gateway_ids']['invoice_id'])))
					return FALSE;
				return array('subscription' => $subscription, 'invoice' => $invoice);
			}
			catch(\Exception $exception)
			{
				self::log_entry(__FUNCTION__, time(), array('subscription_id' => $subscription_id), time(), $exception);
				return FALSE;
			}
		}

		/**
		 * Extract the service period from one unambiguous paid subscription line, including zero-amount invoices.
		 * @since 261206.0752
		 */
		public static function subscription_invoice_access_through_time($invoice, $subscription_id, $customer_id)
		{
			if(!self::subscription_invoice_is_paid($invoice, (string)$subscription_id, (string)$customer_id)
			   || !isset($invoice->billing_reason, $invoice->lines->data, $invoice->lines->has_more)
			   || !in_array($invoice->billing_reason, array('subscription_create', 'subscription_cycle', 'subscription'), TRUE)
			   || $invoice->lines->has_more)
				return 0;

			$end = 0;
			foreach($invoice->lines->data as $line)
			{
				if(isset($line->parent))
				{
					if((string)$line->parent->type !== 'subscription_item_details') continue;
					$details = $line->parent->subscription_item_details;
				}
				else
				{
					if((string)$line->type !== 'subscription') continue;
					$details = $line;
				}
				//261206.0752 Do not interpret prorations, multiple subscription lines or incomplete collections as a full purchased period.
				if($end || !isset($details->proration) || $details->proration !== FALSE
				   || (!empty($details->subscription) && (string)$details->subscription !== (string)$subscription_id)
				   || empty($details->subscription_item) || !isset($line->period->start, $line->period->end)
				   || (int)$line->period->start <= 0 || (int)$line->period->end <= (int)$line->period->start)
					return 0;
				$end = (int)$line->period->end;
			}
			return $end;
		}

		/**
		 * Record a verified invoice's coverage for the currently associated WordPress member.
		 * @since 261206.0752
		 */
		public static function record_subscription_invoice_access_through($user_id, $invoice, $subscription_id, $customer_id)
		{
			if(!($end = self::subscription_invoice_access_through_time($invoice, $subscription_id, $customer_id)))
				return TRUE; // No unambiguous full period; do not guess or block an otherwise valid purchase.
			if(!method_exists('c_ws_plugin__s2member_utils_users', 'record_user_subscr_access_through'))
				return TRUE; //261206.0752 New Pro can still run with an older Framework, without the optional coverage record.
			if((string)get_user_option('s2member_subscr_cid', $user_id) !== (string)$customer_id)
				return FALSE;
			return c_ws_plugin__s2member_utils_users::record_user_subscr_access_through($user_id, 'stripe', (string)$subscription_id, $end, (string)$invoice->id);
		}

		/**
		 * Record a paid invoice for an already associated member; ignore unrelated or replaced subscriptions.
		 * @since 261206.0755
		 */
		public static function record_current_subscription_invoice($invoice)
		{
			if(!($subscr_id = self::invoice_subscription_id($invoice)) || empty($invoice->customer)
			   || !($user_id = c_ws_plugin__s2member_utils_users::get_user_id_with($subscr_id)))
				return TRUE;
			if((string)get_user_option('s2member_subscr_gateway', $user_id) !== 'stripe'
			   || (string)get_user_option('s2member_subscr_id', $user_id) !== $subscr_id
			   || (string)get_user_option('s2member_subscr_cid', $user_id) !== (string)$invoice->customer)
				return TRUE;
			return self::record_subscription_invoice_access_through($user_id, $invoice, $subscr_id, (string)$invoice->customer);
		}

		/**
		 * Opportunistically capture the latest paid invoice on cancellation, including subscriptions created before coverage was stored.
		 * @since 261206.0755
		 */
		public static function refresh_subscription_access_through($subscription)
		{
			if(!($subscription instanceof \S2MemberPro\Stripe\Subscription) || empty($subscription->latest_invoice) || empty($subscription->customer))
				return TRUE;
			try
			{
				self::init_stripe_sdk();
				$invoice_id = is_object($subscription->latest_invoice) ? (string)$subscription->latest_invoice->id : (string)$subscription->latest_invoice;
				$invoice = \S2MemberPro\Stripe\Invoice::retrieve($invoice_id);
				//261206.0755 A current unpaid invoice or unrelated invoice never extends previously confirmed coverage.
				if((string)$invoice->id === $invoice_id && self::subscription_invoice_is_paid($invoice, (string)$subscription->id, (string)$subscription->customer))
					if(!self::record_current_subscription_invoice($invoice))
					{
						self::log_entry(__FUNCTION__, time(), array('subscription_id' => (string)$subscription->id), time(), 'Unable to record subscription access-through.');
						return FALSE;
					}
				return TRUE;
			}
			catch(\Exception $exception)
			{
				self::log_entry(__FUNCTION__, time(), array('subscription_id' => (string)$subscription->id), time(), $exception);
				return FALSE;
			}
		}

		/**
		 * Modern invoice payments are controlled by Stripe Billing. Confirm through Stripe.js,
		 * then retrieve the provider payment and invoice before allowing membership fulfillment.
		 * @since 261203.0153
		 */
		public static function handle_subscription_payment_intent_status($pi_id, $subscription_id, $payment_method_id = '', $expected_invoice_id = '')
		{
			self::init_stripe_sdk();
			if(!self::uses_invoice_payments())
				return self::handle_payment_intent_status($pi_id, TRUE);
			try
			{
				$intent = self::get_payment_intent($pi_id);
				$invoice = self::payment_intent_invoice($intent);
				if(!$invoice || !$subscription_id || self::invoice_subscription_id($invoice) !== (string)$subscription_id
				   || ($expected_invoice_id && (string)$invoice->id !== (string)$expected_invoice_id))
					throw new \UnexpectedValueException('Stripe payment does not belong to this subscription.');
				$status = (string)$intent->status;
				if($status === 'succeeded')
				{
					if(!self::subscription_invoice_is_paid($invoice, (string)$subscription_id, (string)$intent->customer))
						return array('response' => _x('Your payment is being verified. Please wait and reload this page.', 's2member-front', 's2member'), 'error' => TRUE);
					if(!empty($intent->payment_method))
						self::set_customer_default_payment_method((string)$intent->customer, (string)$intent->payment_method);
					return $intent;
				}
				//261203.0153 Never implicitly confirm a stored/default card on reload. Only an explicit, ownership-checked card selection may start a new confirmation.
				if($payment_method_id && in_array($status, array('requires_payment_method', 'requires_confirmation'), TRUE))
				{
					$method = self::attached_card_payment_method((string)$intent->customer, (string)$payment_method_id);
					if(!($method instanceof \S2MemberPro\Stripe\PaymentMethod) || (string)$method->id !== (string)$payment_method_id || (string)$method->type !== 'card')
						throw new \UnexpectedValueException('Unable to verify the selected Stripe card.');
					if(empty($intent->client_secret))
						throw new \UnexpectedValueException('Stripe did not return a payment confirmation secret.');
					$GLOBALS['ws_plugin__s2member_pro_stripe']['pi_payment_method'] = (string)$method->id;
					$GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'] = (string)$intent->client_secret;
					$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'] = (string)$subscription_id;
					return array('response' => _x('Please wait while your payment is confirmed.', 's2member-front', 's2member'), 'error' => TRUE, 'pending' => TRUE);
				}
				if($status === 'requires_action' && !empty($intent->client_secret))
				{
					if($payment_method_id && (string)$intent->payment_method !== (string)$payment_method_id)
						throw new \UnexpectedValueException('A different Stripe card is awaiting authentication.');
					$GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'] = (string)$intent->client_secret;
					$GLOBALS['ws_plugin__s2member_pro_stripe']['sub_id'] = (string)$subscription_id;
					return array('response' => _x('Action required: 3D Secure authorization.', 's2member-front', 's2member'), 'error' => TRUE, 'pending' => TRUE);
				}
				if($status === 'processing')
					return array('response' => _x('Your payment is still processing.', 's2member-front', 's2member'), 'pending' => TRUE);
				return array('response' => _x('The payment has not been confirmed. Please try again with a card or contact Support.', 's2member-front', 's2member'), 'error' => TRUE);
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, time(), array('payment_intent_id' => $pi_id, 'subscription_id' => $subscription_id), time(), $exception);
				return array('response' => self::error_message($exception), 'error' => TRUE);
			}
		}

		/**
		 * Check the PaymentIntent's status.
		 * 
		 * @param string|int $pi_id PaymentIntent id.
		 * @param bool       $set_customer_default_payment_method Optional. Set the customer's default payment method after success.
		 * 
		 * @return object|array PaymentIntent object if succeeded, or response array with error.
		 */
		public static function handle_payment_intent_status($pi_id, $set_customer_default_payment_method = FALSE)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			// Get the intent
			$intent = self::get_payment_intent($pi_id);

			// Do we have it?
			if (!is_object($intent))
				return $global_response = array('response' => $intent, 'error' => TRUE);

			// requires_confirmation
			if ($intent->status == 'requires_confirmation')
				try {
					$intent->confirm();
				}
				catch (exception $exception) {
					self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);
					return $global_response = array('response' => self::error_message($exception), 'error' => TRUE);
				}
		
			self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent->status, $intent);

			// requires_action
			// Pass the intent's client secret for stripe.handleCard...
			if ($intent->status == 'requires_action') {
				$GLOBALS['ws_plugin__s2member_pro_stripe']['pi_secret'] = $intent->client_secret;
				return $global_response = array('response' => _x('Action required: 3D Secure authorization.', 's2member-front', 's2member'), 'error' => TRUE);
			}

			// requires_payment_method
			if ($intent->status == 'requires_payment_method')
				return $global_response = array('response' => _x('The payment failed, please try again with a different card.', 's2member-front', 's2member'), 'error' => TRUE);

			// succeeded
			if ($intent->status == 'succeeded') {
				if($set_customer_default_payment_method && !empty($intent->customer) && !empty($intent->payment_method)) {
					$set_customer_default_payment_method_response = self::set_customer_default_payment_method($intent->customer, $intent->payment_method);
					if(!is_object($set_customer_default_payment_method_response))
						self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), '260317 Non-fatal: unable to set customer default payment method after successful PaymentIntent. '.print_r($set_customer_default_payment_method_response, TRUE));
				}

				return $intent;
			}

			//260617 Block checkout fall-through on unhandled PaymentIntent statuses.
			return array('response' => sprintf(_x('The payment could not be completed. Stripe returned status: %s.', 's2member-front', 's2member'), esc_html((string)$intent->status)), 'error' => TRUE);
		}

		/**
		 * Get an existing PaymentIntent.
		 * 
		 * @param string|int $pi_id 
		 * 
		 * @return object The PaymentIntent object
		 */
		public static function get_payment_intent($pi_id)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			// Get the intent
			$intent = \S2MemberPro\Stripe\PaymentIntent::retrieve(
				array(
					'id'     => $pi_id,
					// Expand this to get the subscription id: $intent->charges->data['0']['invoice']->subscription
					'expand' => self::uses_invoice_payments() ? array() : array('charges.data.invoice'),
				)
			);

			self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent);

			return $intent;
		}

		/**
		 * Update an existing Payment Intent.
		 * 
		 * @param string|int $pi_id 
		 * @param array      $args Array of arguments to update. https://stripe.com/docs/api/payment_intents/update
		 * 
		 * @return object The PaymentIntent object
		 */
		public static function update_payment_intent($pi_id, $args)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			// Get the intent
			$intent = \S2MemberPro\Stripe\PaymentIntent::update($pi_id, $args);

			self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent);

			return $intent;
		}

		public static function udpate_payment_intent($pi_id, $args)
		{
			return self::update_payment_intent($pi_id, $args);
		}

		/**
		 * Update an existing Setup Intent.
		 * 
		 * @param string|int $seti_id 
		 * @param array      $args Array of arguments to update. https://stripe.com/docs/api/setup_intents/update
		 * 
		 * @return object The SetupIntent object
		 */
		public static function update_setup_intent($seti_id, $args)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			// Get the intent
			$intent = \S2MemberPro\Stripe\SetupIntent::update($seti_id, $args);

			self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $intent);

			return $intent;
		}

		public static function udpate_setup_intent($seti_id, $args)
		{
			return self::update_setup_intent($seti_id, $args);
		}

		/**
		 * Get a Stripe Billing Product object instance.
		 *
		 * @param array $name The name for this product ('level:ccaps').
		 *
		 * @return Product|string Product object; else error message.
		 */
		public static function get_product($name)
		{
			$input_time = time(); // Initialize.
			$input_vars = get_defined_vars(); // Arguments.

			self::init_stripe_sdk();

			$product_id = 's2_prod_'.md5($name.$GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_statement_description']);

			try // Attempt to get an existing product; else create a new one.
			{
				try // Try to find an existing product.
				{
					$product = \S2MemberPro\Stripe\Product::retrieve($product_id);
				}
				catch(exception $exception) // Else create one.
				{
					$product = array(
						'id'                   => $product_id,
						'name'                 => $name,
						'type'                 => 'service',
						'statement_descriptor' => $GLOBALS['WS_PLUGIN__']['s2member']['o']['pro_stripe_api_statement_description'],
					);
					if(!trim($product['statement_descriptor']))
						unset($product['statement_descriptor']);

					$product = \S2MemberPro\Stripe\Product::create($product);
				}
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $product);

				return $product; // Stripe product object.
			}
			catch(exception $exception)
			{
				self::log_entry(__FUNCTION__, $input_time, $input_vars, time(), $exception);

				return self::error_message($exception);
			}
		}



	}
}
