/**
 * Core JavaScript routines for Stripe.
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
jQuery(document).ready( // DOM ready.
	function($) // Depends on Stripe lib.
	{
		// Load this only if we have a Stripe pro-form on the page.
		if ($('form.s2member-pro-stripe-form').length > 0)
		{
			// Setup the pro-forms only after we managed to load stripe's JS.
			$.ajax({cache: true, dataType: 'script', url: 'https://js.stripe.com/v3/'});
			var stripeCheck = function() {
				if(window.Stripe) // Stripe available?
					clearInterval(stripeCheckInterval),
					setupProForms();
			},
			stripeCheckInterval = setInterval(stripeCheck, 100);

			var setupProForms = function()
			{
				/*
				Initializations.
				*/
				var preloadAjaxLoader, // Loading image.
					$clForm, $upForm, $rgForm, $spForm, $coForm,
					ariaTrue = {'aria-required': 'true'}, ariaFalse = {'aria-required': 'false'},
					ariaFalseDis = {'aria-required': 'false', 'disabled': 'disabled'},
					disabled = {'disabled': 'disabled'},

					taxMayApply = true, calculateTax, cTaxDelay, cTaxTimeout, cTaxReq, cTaxLocation, ajaxTaxDiv,
					optionsSection, optionsSelect, descSection, couponSection, couponApplyButton, registrationSection, customFieldsSection,
					billingMethodSection, handleBillingMethod, sourceTokenButton, sourceTokenSummary, sourceTokenInput, sourceTokenSummaryInput, billingAddressSection, captchaSection,
					submissionSection, submissionButton, submissionNonceVerification;

				preloadAjaxLoader = new Image(), preloadAjaxLoader.src = '<?php echo /*d*/ $vars["i"] /*b*/; ?>/ajax-loader.gif';

				/*
				Check for more than a single form on this page.
				*/
				if($('form.s2member-pro-stripe-cancellation-form').length > 1
					|| $('form.s2member-pro-stripe-registration-form').length > 1 || $('form.s2member-pro-stripe-update-form').length > 1
					|| $('form.s2member-pro-stripe-sp-checkout-form').length > 1 || $('form.s2member-pro-stripe-checkout-form').length > 1)
				{
					return alert('Detected more than one s2Member Pro-Form.\n\nPlease use only ONE s2Member Pro-Form Shortcode on each Post/Page.' +
											' Attempting to serve more than one Pro-Form on each Post/Page (even w/ DHTML) may result in unexpected/broken functionality.');
				}
				/*
				Cancellation form handler.
				*/
				if(($clForm = $('form#s2member-pro-stripe-cancellation-form')).length === 1)
				{
					captchaSection = 'div#s2member-pro-stripe-cancellation-form-captcha-section',
						submissionSection = 'div#s2member-pro-stripe-cancellation-form-submission-section',
						submissionButton = submissionSection + ' button#s2member-pro-stripe-cancellation-submit';

					$(submissionButton).removeAttr('disabled'),
						ws_plugin__s2member_animateProcessing($(submissionButton), 'reset');

					$clForm.on('submit', function(/* Form validation. */)
					{
						var context = this, label = '', error = '', errors = '',
							$recaptchaResponse = $(captchaSection + ' input#recaptcha_response_field, '+captchaSection+' #g-recaptcha-response');

						$(':input', context)
							.each(function(/* Go through them all together. */)
										{
											var id = $.trim($(this).attr('id')).replace(/---[0-9]+$/g, ''/* Remove numeric suffixes. */);

											if(id && (label = $.trim($('label[for="' + id + '"]', context).first().children('span').first().text().replace(/[\r\n\t]+/g, ' '))))
											{
												if(error = ws_plugin__s2member_validationErrors(label, this, context))
													errors += error + '\n\n'/* Collect errors. */;
											}
										});
						if((errors = $.trim(errors)))
						{
							alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + errors);
							return false; // Error; cannot continue in this scenario.
						}
						else if($recaptchaResponse.length && !$recaptchaResponse.val())
						{
							alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Security Verification missing. Please try again.", "s2member-front", "s2member") /*b*/); ?>');
							return false; // Error; cannot continue in this scenario.
						}
						$(submissionButton).attr(disabled),
							ws_plugin__s2member_animateProcessing($(submissionButton));
						return true; // Allow submission.
					});
				}
				/*
				Registration form handler.
				*/
				else if(($rgForm = $('form#s2member-pro-stripe-registration-form')).length === 1)
				{
					optionsSection = 'div#s2member-pro-stripe-registration-form-options-section',
						optionsSelect = optionsSection + ' select#s2member-pro-stripe-registration-options',

						descSection = 'div#s2member-pro-stripe-registration-form-description-section',

						registrationSection = 'div#s2member-pro-stripe-registration-form-registration-section',
						captchaSection = 'div#s2member-pro-stripe-registration-form-captcha-section',
						submissionSection = 'div#s2member-pro-stripe-registration-form-submission-section',
						submissionButton = submissionSection + ' button#s2member-pro-stripe-registration-submit',
						submissionNonceVerification = submissionSection + ' input#s2member-pro-stripe-registration-nonce';

					$(submissionButton).removeAttr('disabled'),
						ws_plugin__s2member_animateProcessing($(submissionButton), 'reset');

					if(!$(optionsSelect + ' option').length)
						$(optionsSection).hide(), $(descSection).show();

					else $(optionsSection).show(), $(descSection).hide(),
						$(optionsSelect).on('change', function(/* Handle checkout option changes. */)
						{
							$(submissionNonceVerification).val('option'),
								$rgForm.attr('action', $rgForm.attr('action').replace(/#.*$/, '') + '#s2p-form'),
								$rgForm.submit(); // Submit form with a new checkout option.
						});
					if($(submissionSection + ' input#s2member-pro-stripe-registration-names-not-required-or-not-possible').length)
					{
						$(registrationSection + ' > div#s2member-pro-stripe-registration-form-first-name-div').hide(),
							$(registrationSection + ' > div#s2member-pro-stripe-registration-form-first-name-div :input').attr(ariaFalseDis);

						$(registrationSection + ' > div#s2member-pro-stripe-registration-form-last-name-div').hide(),
							$(registrationSection + ' > div#s2member-pro-stripe-registration-form-last-name-div :input').attr(ariaFalseDis);
					}
					if($(submissionSection + ' input#s2member-pro-stripe-registration-password-not-required-or-not-possible').length)
					{
						$(registrationSection + ' > div#s2member-pro-stripe-registration-form-password-div').hide(),
							$(registrationSection + ' > div#s2member-pro-stripe-registration-form-password-div :input').attr(ariaFalseDis);
					}
					$(registrationSection + ' > div#s2member-pro-stripe-registration-form-password-div :input').on('keyup initialize.s2', function()
					{
						ws_plugin__s2member_passwordStrength(
							$(registrationSection + ' input#s2member-pro-stripe-registration-username'),
							$(registrationSection + ' input#s2member-pro-stripe-registration-password1'),
							$(registrationSection + ' input#s2member-pro-stripe-registration-password2'),
							$(registrationSection + ' div#s2member-pro-stripe-registration-form-password-strength')
						);
					}).trigger('initialize.s2');
					$rgForm.on('submit', function(/* Form validation. */)
					{
						if($.inArray($(submissionNonceVerification).val(), ['option']) === -1)
						{
							var context = this, label = '', error = '', errors = '',
								$recaptchaResponse = $(captchaSection + ' input#recaptcha_response_field, '+captchaSection+' #g-recaptcha-response'),
								$password1 = $(registrationSection + ' input#s2member-pro-stripe-registration-password1[aria-required="true"]'),
								$password2 = $(registrationSection + ' input#s2member-pro-stripe-registration-password2');

							$(':input', context)
								.each(function(/* Go through them all together. */)
											{
												var id = $.trim($(this).attr('id')).replace(/---[0-9]+$/g, ''/* Remove numeric suffixes. */);

												if(id && (label = $.trim($('label[for="' + id + '"]', context).first().children('span').first().text().replace(/[\r\n\t]+/g, ' '))))
												{
													if(error = ws_plugin__s2member_validationErrors(label, this, context))
														errors += error + '\n\n'/* Collect errors. */;
												}
											});
							if((errors = $.trim(errors)))
							{
								alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + errors);
								return false; // Error; cannot continue in this scenario.
							}
							else if($password1.length && $.trim($password1.val()) !== $.trim($password2.val()))
							{
								alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Passwords do not match up. Please try again.", "s2member-front", "s2member") /*b*/); ?>');
								return false; // Error; cannot continue in this scenario.
							}
							else if($password1.length && $.trim($password1.val()).length < ws_plugin__s2member_passwordMinLength())
							{
								alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ sprintf(_x("Password MUST be at least %s characters. Please try again.", "s2member-front", "s2member"), c_ws_plugin__s2member_user_securities::min_password_length()) /*b*/); ?>');
								return false;
							}
							else if($password1.length && ws_plugin__s2member_passwordStrengthMeter($.trim($password1.val()), $.trim($password2.val()), true) < ws_plugin__s2member_passwordMinStrengthScore())
							{
								alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ sprintf(_x("Password strength MUST be %s. Please try again.", "s2member-front", "s2member"), c_ws_plugin__s2member_user_securities::min_password_strength_label()) /*b*/); ?>');
								return false;
							}
							else if($recaptchaResponse.length && !$recaptchaResponse.val())
							{
								alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Security Verification missing. Please try again.", "s2member-front", "s2member") /*b*/); ?>');
								return false; // Error; cannot continue in this scenario.
							}
							// $(optionsSelect).attr(disabled); // Not an option selection.
							// Bug fix. Don't disable, because that prevents it from being submitted.
						}
						$(submissionButton).attr(disabled),
							ws_plugin__s2member_animateProcessing($(submissionButton));
						return true; // Allow submission.
					});
				}
				/*
				Update form handler.
				*/
				else if(($upForm = $('form#s2member-pro-stripe-update-form')).length === 1)
				{
					billingMethodSection = 'div#s2member-pro-stripe-update-form-billing-method-section',
						sourceTokenButton = billingMethodSection + ' button#s2member-pro-stripe-update-form-source-token-button',
						sourceTokenSummary = billingMethodSection + ' div#s2member-pro-stripe-update-form-source-token-summary',

						billingAddressSection = 'div#s2member-pro-stripe-update-form-billing-address-section',

						captchaSection = 'div#s2member-pro-stripe-update-form-captcha-section',

						submissionSection = 'div#s2member-pro-stripe-update-form-submission-section',
						sourceTokenInput = submissionSection + ' input[name="' + ws_plugin__s2member_escjQAttr('s2member_pro_stripe_update[source_token]') + '"]',
						sourceTokenSummaryInput = submissionSection + ' input[name="' + ws_plugin__s2member_escjQAttr('s2member_pro_stripe_update[source_token_summary]') + '"]',
						submissionButton = submissionSection + ' button#s2member-pro-stripe-update-submit';

					$(submissionButton).removeAttr('disabled'),
						ws_plugin__s2member_animateProcessing($(submissionButton), 'reset');

					handleBillingMethod = function(eventTrigger /* eventTrigger is passed by jQuery for DOM events. */)
					{
						var sourceToken = $(sourceTokenInput).val(/* Source token from Stripe. */);

						if(sourceToken/* They have now supplied a source token? */)
						{
							$(billingMethodSection).show(), // Show billing method section.
								$(billingMethodSection + ' > div.s2member-pro-stripe-update-form-div').show(),
								$(billingMethodSection + ' > div.s2member-pro-stripe-update-form-div :input').attr(ariaTrue);

							if(taxMayApply/* If tax may apply, we need to collect a tax location. */)
							{
								$(billingAddressSection).show(), // Show billing address section.
									$(billingAddressSection + ' > div.s2member-pro-stripe-update-form-div').show(),
									$(billingAddressSection + ' > div.s2member-pro-stripe-update-form-div :input').attr(ariaTrue);
							}
							else // There is no reason to collect tax information in this case.
							{
								$(billingAddressSection).hide(), // Hide billing address section.
									$(billingAddressSection + ' > div.s2member-pro-stripe-update-form-div').hide(),
									$(billingAddressSection + ' > div.s2member-pro-stripe-update-form-div :input').attr(ariaFalse);
							}
							if(eventTrigger) $(submissionSection + ' button#s2member-pro-stripe-update-submit').focus();
						}
						else if(!sourceToken/* Else there is no Billing Method supplied. */)
						{
							$(billingMethodSection).show(), // Show billing method section.
								$(billingMethodSection + ' > div.s2member-pro-stripe-update-form-div').show(),
								$(billingMethodSection + ' > div.s2member-pro-stripe-update-form-div :input').attr(ariaTrue);

							$(billingAddressSection).hide(), // Hide billing address section.
								$(billingAddressSection + ' > div.s2member-pro-stripe-update-form-div').hide(),
								$(billingAddressSection + ' > div.s2member-pro-stripe-update-form-div :input').attr(ariaFalse);
						}
					};
					handleBillingMethod(); // Handle billing method immediately to deal with fields already filled in.

					$(sourceTokenButton).on('click', function() // Stripe integration.
					{
						var validateZipCode = $(submissionSection + ' input#s2member-pro-stripe-update-should-validate-zipcode').val() == '1',
							collectBillingAddress = $(submissionSection + ' input#s2member-pro-stripe-update-should-collect-billing-address').val() == '1',
							collectShippingAddress = $(submissionSection + ' input#s2member-pro-stripe-update-should-collect-shipping-address').val() == '1',
							stripeImage = '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_image"] /*b*/); ?>';

						var getSourceToken = StripeCheckout.configure
						({
							bitcoin: false, // Accept Bitcoin as a funding source in this instance?

							image          : stripeImage ? stripeImage : undefined,
							locale         : 'auto', // Based on visitor's country.

							key            : '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_publishable_key"] /*b*/); ?>',
							allowRememberMe: '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_allow_remember_me"] /*b*/); ?>' == '1',
							panelLabel     : '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Add", "s2member-front", "s2member") /*b*/); ?>',
							zipCode        : validateZipCode, billingAddress : collectBillingAddress, shippingAddress: collectShippingAddress,
							email          : typeof S2MEMBER_CURRENT_USER_EMAIL === 'string' ? S2MEMBER_CURRENT_USER_EMAIL : '',

							token: function(token) // Callback handler.
							{
								$(sourceTokenInput).val(token.id), $(sourceTokenSummaryInput).val(buildSourceTokenTextSummary(token)),
									$(sourceTokenSummary).html(ws_plugin__s2member_escHtml(buildSourceTokenTextSummary(token))),
									handleBillingMethod(); // Adjust billing methods fields now also.
							}
						});
						getSourceToken.open(); // Open Stripe overlay.
					});
					$upForm.on('submit', function(/* Form validation. */)
					{
						var context = this, label = '', error = '', errors = '',
							$recaptchaResponse = $(captchaSection + ' input#recaptcha_response_field, '+captchaSection+' #g-recaptcha-response');

						//!!! if(!$(sourceTokenInput).val())
						// {
						// 	alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("No Billing Method; please try again.", "s2member-front", "s2member") /*b*/); ?>');
						// 	return false; // Error; cannot continue in this scenario.
						// }
						$(':input', context)
							.each(function(/* Go through them all together. */)
										{
											var id = $.trim($(this).attr('id')).replace(/---[0-9]+$/g, ''/* Remove numeric suffixes. */);

											if(id && (label = $.trim($('label[for="' + id.replace(/-(month|year)/, '') + '"]', context).first().children('span').first().text().replace(/[\r\n\t]+/g, ' '))))
											{
												if(error = ws_plugin__s2member_validationErrors(label, this, context))
													errors += error + '\n\n'/* Collect errors. */;
											}
										});
						if((errors = $.trim(errors)))
						{
							alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + errors);
							return false; // Error; cannot continue in this scenario.
						}
						else if($recaptchaResponse.length && !$recaptchaResponse.val())
						{
							alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Security Verification missing. Please try again.", "s2member-front", "s2member") /*b*/); ?>');
							return false; // Error; cannot continue in this scenario.
						}
						$(submissionButton).attr(disabled),
							ws_plugin__s2member_animateProcessing($(submissionButton));
						return true; // Allow submission.
					});
				}
				/*
				Handles both types of checkout forms.
				*/
				else if(($coForm = $('form#s2member-pro-stripe-sp-checkout-form')).length === 1 || ($coForm = $('form#s2member-pro-stripe-checkout-form')).length === 1)
				{
					(function($coForm)// Handles both types of checkout forms; i.e., Specific Post/Page and also Checkout/Modification forms.
					{
						var coTypeWithDashes = $coForm[0].id.replace(/^s2member\-pro\-stripe\-/, '').replace(/\-form$/, ''),
							coTypeWithUnderscores = coTypeWithDashes.replace(/[^a-z0-9]/gi, '_'); // e.g., `sp_checkout`.

						optionsSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-options-section',
							optionsSelect = optionsSection + ' select#s2member-pro-stripe-' + coTypeWithDashes + '-options',

							descSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-description-section',

							couponSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-coupon-section',
							couponApplyButton = couponSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-coupon-apply',

							registrationSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-registration-section',
							customFieldsSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-custom-fields-section',

							billingMethodSection = 'div#s2member-pro-stripe-form-billing-method-section',
							sourceTokenButton = billingMethodSection + ' button#s2member-pro-stripe-' + coTypeWithDashes + '-form-source-token-button',
							sourceTokenSummary = billingMethodSection + ' div#s2member-pro-stripe-' + coTypeWithDashes + '-form-source-token-summary',

							billingAddressSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-billing-address-section',
							ajaxTaxDiv = billingAddressSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-ajax-tax-div',

							captchaSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-captcha-section',

							submissionSection = 'div#s2member-pro-stripe-' + coTypeWithDashes + '-form-submission-section',
							sourceTokenInput = submissionSection + ' input[name="' + ws_plugin__s2member_escjQAttr('s2member_pro_stripe_' + coTypeWithUnderscores + '[source_token]') + '"]',
							sourceTokenSummaryInput = submissionSection + ' input[name="' + ws_plugin__s2member_escjQAttr('s2member_pro_stripe_' + coTypeWithUnderscores + '[source_token_summary]') + '"]',
							gatewayCheckoutIdInput = submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-gateway-checkout-id',
							gatewayCheckoutTokenInput = submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-gateway-checkout-token',
							gatewayCheckoutOperationInput = submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-gateway-checkout-operation',
							gatewayCheckoutResetInput = submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-gateway-checkout-reset',
							gatewayCheckoutRequestIdInput = submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-request-id',
							submissionNonceVerification = submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-nonce',
							submissionButton = submissionSection + ' button#s2member-pro-stripe-' + coTypeWithDashes + '-submit';

						/*
						Reset button states; in case of a back button.
						*/
						$(optionsSelect).removeAttr('disabled'), $(couponApplyButton).removeAttr('disabled'),
							$(submissionButton).removeAttr('disabled'), ws_plugin__s2member_animateProcessing($(submissionButton), 'reset');

						//260830.0052 Preserve one logical Gateway Checkout across reload/back-forward of this history entry, while a fresh navigation/tab receives a new checkout identity.
						if(window.history && window.history.replaceState && $(gatewayCheckoutIdInput).length && $(gatewayCheckoutTokenInput).length && $(gatewayCheckoutOperationInput).length)
						{
							var gatewayCheckoutHistoryState = (window.history.state && typeof window.history.state === 'object') ? window.history.state : {},
								gatewayCheckouts = (gatewayCheckoutHistoryState.s2memberGatewayCheckouts && typeof gatewayCheckoutHistoryState.s2memberGatewayCheckouts === 'object') ? gatewayCheckoutHistoryState.s2memberGatewayCheckouts : {},
								renderedGatewayCheckout = {
									id: $(gatewayCheckoutIdInput).val(),
									token: $(gatewayCheckoutTokenInput).val(),
									operation: $(gatewayCheckoutOperationInput).val()
								},
								storedGatewayCheckout = gatewayCheckouts[coTypeWithDashes] || {};

							if(!$(gatewayCheckoutResetInput).length && storedGatewayCheckout.id && storedGatewayCheckout.token && storedGatewayCheckout.operation === renderedGatewayCheckout.operation)
							{
								$(gatewayCheckoutIdInput).val(storedGatewayCheckout.id);
								$(gatewayCheckoutTokenInput).val(storedGatewayCheckout.token);
								$(gatewayCheckoutRequestIdInput).val(storedGatewayCheckout.id);
							}
							else
							{
								gatewayCheckouts[coTypeWithDashes] = renderedGatewayCheckout;
								gatewayCheckoutHistoryState.s2memberGatewayCheckouts = gatewayCheckouts;
								window.history.replaceState(gatewayCheckoutHistoryState, document.title, window.location.href);
							}
						}
						/*
						Handle checkout options. Does this form have checkout options?
						*/
						if(!$(optionsSelect + ' option').length)
							$(optionsSection).hide(), $(descSection).show();

						else $(optionsSection).show(), $(descSection).hide(),
							$(optionsSelect).on('change', function(/* Handle checkout option changes. */)
							{
								$(submissionNonceVerification).val('option'),
									$coForm.attr('action', $coForm.attr('action').replace(/#.*$/, '') + '#s2p-form'),
									$coForm.submit(); // Submit form with a new checkout option.
							});
						/*
						Handle the coupon code section. Enabled on this form?
						*/
						if($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-coupons-not-required-or-not-possible').length)
							$(couponSection).hide(); // Not accepting coupons on this particular form.

						else $(couponSection).show(), $(couponApplyButton).on('click', function(/* Submit coupon code upon clicking apply button. */)
						{
							$(submissionNonceVerification).val('apply-coupon'),
								$coForm.attr('action', $coForm.attr('action').replace(/#.*$/, '') + '#s2p-form'),
								$coForm.submit(); // Submit form with hash positioning.
						});
						/*
						Handle a user that is already logged into their account.
						*/
						if(S2MEMBER_CURRENT_USER_IS_LOGGED_IN/* User is already logged in? */)
						{
							$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-first-name')
								.each(function()
											{
												var $this = $(this), val = $this.val();
												if(!val) $this.val(S2MEMBER_CURRENT_USER_FIRST_NAME);
											});
							$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-last-name')
								.each(function()
											{
												var $this = $(this), val = $this.val();
												if(!val) $this.val(S2MEMBER_CURRENT_USER_LAST_NAME);
											});
							$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-email').val(S2MEMBER_CURRENT_USER_EMAIL).attr(ariaFalseDis),
								$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-username').val(S2MEMBER_CURRENT_USER_LOGIN).attr(ariaFalseDis);

							if(coTypeWithDashes === 'sp-checkout') // Specific Post/Page Access requires an email address.
								$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-email').attr(ariaTrue).removeAttr('disabled');

							$(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-password-div').hide(),
								$(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-password-div :input').attr(ariaFalseDis);

							if($.trim($(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-registration-section-title').html()) === '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Create Profile", "s2member-front", "s2member") /*b*/); ?>')
								$(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-registration-section-title').html('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Your Profile", "s2member-front", "s2member") /*b*/); ?>');

							$(customFieldsSection).hide(), $(customFieldsSection + ' :input').attr(ariaFalseDis);
						}
						/*
						Handle the password input field in various scenarios.
						*/
						if($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-password-not-required-or-not-possible').length)
						{
							$(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-password-div').hide(),
								$(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-password-div :input').attr(ariaFalseDis);
						}
						else $(registrationSection + ' > div#s2member-pro-stripe-' + coTypeWithDashes + '-form-password-div :input').on('keyup initialize.s2', function()
						{
							ws_plugin__s2member_passwordStrength(
								$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-username'),
								$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-password1'),
								$(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-password2'),
								$(registrationSection + ' div#s2member-pro-stripe-' + coTypeWithDashes + '-form-password-strength')
							);
						}).trigger('initialize.s2');
						/*
						Handle tax calulations via tax-related input fields.
						*/
						if($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-tax-not-required-or-not-possible').length)
							$(ajaxTaxDiv).hide(), taxMayApply = false; // Tax does NOT even apply.

						else // We need to setup a few handlers.
						{
							cTaxDelay = function(eventTrigger)
							{
								setTimeout(function(){ calculateTax(eventTrigger); }, 10);
							};
							calculateTax = function(eventTrigger) // Calculates tax.
							{
								if(!taxMayApply) return; // Not applicable.

								if(eventTrigger && eventTrigger.interval && document.activeElement
									&& document.activeElement.id === 's2member-pro-stripe-' + coTypeWithDashes + '-country')
									return; // Nothing to do in this special case.

								var attr = $(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-attr').val(),
									state = $.trim($(billingAddressSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-state').val()),
									country = $.trim($(billingAddressSection + ' select#s2member-pro-stripe-' + coTypeWithDashes + '-country').val()),
									zip = $.trim($(billingAddressSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-zip').val()),
									thisTaxLocation = state + '|' + country + '|' + zip, // Three part location.
									isBitcoin = $.trim($(sourceTokenInput).val()).indexOf('btcrcv_') === 0;

								if(state && country && zip && thisTaxLocation && !isBitcoin && (!cTaxLocation || cTaxLocation !== thisTaxLocation))
								{
									clearTimeout(cTaxTimeout), cTaxTimeout = 0,
										cTaxLocation = thisTaxLocation; // Set current location.
									if(cTaxReq) cTaxReq.abort(); // Abort any existing connections.

									var verifier = '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ c_ws_plugin__s2member_utils_encryption::encrypt("ws-plugin--s2member-pro-stripe-ajax-tax") /*b*/); ?>',
										calculating = '<div><img src="' + ws_plugin__s2member_escAttr(preloadAjaxLoader.src) + '" alt="" /> <?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("calculating sales tax...", "s2member-front", "s2member") /*b*/); ?></div>',
										ajaxTaxHandler = function(/* Create a new cTaxTimeout with a one second delay. */)
										{
											cTaxReq = $.post('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ admin_url("/admin-ajax.php") /*b*/); ?>',
																			{
																				'action'                                               : 'ws_plugin__s2member_pro_stripe_ajax_tax',
																				'ws_plugin__s2member_pro_stripe_ajax_tax'              : verifier,
																				'ws_plugin__s2member_pro_stripe_ajax_tax_vars[attr]'   : attr,
																				'ws_plugin__s2member_pro_stripe_ajax_tax_vars[state]'  : state,
																				'ws_plugin__s2member_pro_stripe_ajax_tax_vars[country]': country,
																				'ws_plugin__s2member_pro_stripe_ajax_tax_vars[zip]'    : zip
																			},
																			function(response, textStatus)
																			{
																				clearTimeout(cTaxTimeout), cTaxTimeout = 0;
																				if(typeof response === 'object' && response.hasOwnProperty('tax'))
																				/* translators: `Sales Tax (Today)` and `Total (Today)`. The word `Today` is displayed when/if a trial period is offered. The word `Today` is translated elsewhere. */
																					$(ajaxTaxDiv).html('<div>' + $.sprintf('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("<strong>Sales Tax%s:</strong> %s<br /><strong>— Total%s:</strong> %s", "s2member-front", "s2member") /*b*/); ?>', ((response.trial) ? ' ' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Today", "s2member-front", "s2member") /*b*/); ?>' : ''), ((response.tax_per) ? '<em>' + response.tax_per + '</em> ( ' + response.cur_symbol + '' + response.tax + ' )' : response.cur_symbol + '' + response.tax), ((response.trial) ? ' ' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Today", "s2member-front", "s2member") /*b*/); ?>' : ''), response.cur_symbol + '' + response.total) + '</div>');
																			}, 'json');
										};
									$(ajaxTaxDiv).html(calculating), cTaxTimeout = setTimeout(ajaxTaxHandler, ((eventTrigger && eventTrigger.keyCode) ? 1000 : 100));
								}
								else if(!state || !country || !zip || !thisTaxLocation || isBitcoin)
								{
									clearTimeout(cTaxTimeout), cTaxTimeout = 0,
										cTaxLocation = ''; // Reset the current location.
									if(cTaxReq) cTaxReq.abort(); // Abort any existing connections.
									$(ajaxTaxDiv).html(''); // Empty the tax calculation div here also.
								}
							};
							setInterval(function(){ calculateTax({interval: true}); }, 1000), // Helps with things like Google's Autofill feature.
								$(billingAddressSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-state').on('keyup blur', calculateTax).on('cut paste', cTaxDelay),
								$(billingAddressSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-zip').on('keyup blur', calculateTax).on('cut paste', cTaxDelay),
								$(billingAddressSection + ' select#s2member-pro-stripe-' + coTypeWithDashes + '-country').on('change', calculateTax),
								calculateTax(); // Calculate immediately to deal with fields already filled in.
						}
						handleBillingMethod = function(eventTrigger /* eventTrigger is passed by jQuery for DOM events. */)
						{
							if($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-payment-not-required-or-not-possible').length)
								$(sourceTokenInput).val('free'); // No payment required in this very special case.

							var sourceToken = $(sourceTokenInput).val(/* Source token from Stripe. */);

							if(sourceToken/* They have now supplied a source token? */)
							{
								if(sourceToken === 'free' /* Special source token value. */)
								{
									$(billingMethodSection).hide(), // Hide billing method section.
										$(billingMethodSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').hide(),
										$(billingMethodSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaFalse);
								}
								else // We need to display the billing method section in all other cases.
								{
									$(billingMethodSection).show(), // Show billing method section.
										$(billingMethodSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').show(),
										$(billingMethodSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaTrue);
								}
								if(sourceToken !== 'free' && taxMayApply && sourceToken.indexOf('btcrcv_') !== 0)
								{
									$(billingAddressSection).show(), // Show billing address section.
										$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').show(),
										$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaTrue);
								}
								else // There is no reason to collect tax information in this case.
								{
									$(billingAddressSection).hide(), // Hide billing address section.
										$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').hide(),
										$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaFalse);
								}
								if(eventTrigger) $(submissionSection + ' button#s2member-pro-stripe-' + coTypeWithDashes + '-submit').focus();
							}
							else if(!sourceToken/* Else there is no Billing Method supplied. */)
							{
								$(billingMethodSection).show(), // Show billing method section.
									$(billingMethodSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').show(),
									$(billingMethodSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaTrue);

								$(billingAddressSection).hide(), // Hide billing address section.
									$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').hide(),
									$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaFalse);
							}
						};
						handleBillingMethod(); // Handle billing method immediately to deal with fields already filled in.

						//!!! ^^^We don't use tokens anymore... 
						if(taxMayApply)
						{
							$(billingAddressSection).show(), // Show billing address section.
								$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').show(),
								$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaTrue);
						}
						else // There is no reason to collect tax information in this case.
						{
							$(billingAddressSection).hide(), // Hide billing address section.
								$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').hide(),
								$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaFalse);
						}

						//!!! "free" check to hide the billing method when 100% off coupons.
						if($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-payment-not-required-or-not-possible').length)
						{
							var isFree = true;
							$(billingMethodSection).hide(), // Hide billing method section.
								$(billingMethodSection + ' > div').hide(),
								$(billingMethodSection + ' > label').hide();

							$(billingAddressSection).hide(), // Hide billing address section.
								$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div').hide(),
								$(billingAddressSection + ' > div.s2member-pro-stripe-' + coTypeWithDashes + '-form-div :input').attr(ariaFalse);
						}

						$(sourceTokenButton).on('click', function() // Stripe integration.
						{
							var isBuyNow = $(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-is-buy-now-amount-in-cents').length > 0,
								validateZipCode = $(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-should-validate-zipcode').val() == '1',
								collectBillingAddress = $(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-should-collect-billing-address').val() == '1',
								collectShippingAddress = $(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-should-collect-shipping-address').val() == '1',
								acceptBitcoin = isBuyNow && $(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-is-buy-now-bitcoin-accepted').length > 0,
								isBuyNowAmountInCents = isBuyNow ? parseInt($.trim($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-is-buy-now-amount-in-cents').val())) : 0,
								isBuyNowCurrency = isBuyNow ? $.trim($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-is-buy-now-currency').val()).toUpperCase() : '',
								isBuyNowDesc = isBuyNow ? $.trim($(submissionSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-is-buy-now-desc').val()) : '',
								stripeImage = '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_image"] /*b*/); ?>';

							if(isBuyNow && (isNaN(isBuyNowAmountInCents) || isBuyNowAmountInCents <= 0))
								isBuyNow = false, acceptBitcoin = false, isBuyNowAmountInCents = 0, isBuyNowCurrency = '', isBuyNowDesc = '';

							var getSourceToken = StripeCheckout.configure
							({
								image      : stripeImage ? stripeImage : undefined,
								locale     : 'auto', // Based on visitor's country.

								amount     : isBuyNow ? isBuyNowAmountInCents : undefined,
								currency   : isBuyNow ? isBuyNowCurrency : undefined,
								description: isBuyNow ? isBuyNowDesc : undefined,
								bitcoin    : isBuyNow && acceptBitcoin,

								key            : '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_publishable_key"] /*b*/); ?>',
								allowRememberMe: '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_allow_remember_me"] /*b*/); ?>' == '1',
								panelLabel     : '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Add", "s2member-front", "s2member") /*b*/); ?>',
								zipCode        : validateZipCode, billingAddress : collectBillingAddress, shippingAddress: collectShippingAddress,
								email          : $(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-email').val(),

								token: function(token) // Callback handler.
								{
									$(sourceTokenInput).val(token.id), $(sourceTokenSummaryInput).val(buildSourceTokenTextSummary(token)),
										$(sourceTokenSummary).html(ws_plugin__s2member_escHtml(buildSourceTokenTextSummary(token))),
										handleBillingMethod(); // Adjust billing methods fields now also.
								}
							});
							getSourceToken.open(); // Open Stripe overlay.
						});
						$coForm.on('submit', function(/* Form validation. */)
						{
							if($.inArray($(submissionNonceVerification).val(), ['option', 'apply-coupon']) === -1)
							{
								var context = this, label = '', error = '', errors = '',
									$recaptchaResponse = $(captchaSection + ' input#recaptcha_response_field, '+captchaSection+' #g-recaptcha-response'),
									$password1 = $(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-password1[aria-required="true"]'),
									$password2 = $(registrationSection + ' input#s2member-pro-stripe-' + coTypeWithDashes + '-password2');

								$(':input', context)
									.each(function(/* Go through them all together. */)
												{
													var id = $.trim($(this).attr('id')).replace(/---[0-9]+$/g, ''/* Remove numeric suffixes. */);
													if(id && (label = $.trim($('label[for="' + id.replace(/-(month|year)/, '') + '"]', context).first().children('span').first().text().replace(/[\r\n\t]+/g, ' '))))
													{
														if(error = ws_plugin__s2member_validationErrors(label, this, context))
															errors += error + '\n\n'/* Collect errors. */;
													}
												});
								if((errors = $.trim(errors)))
								{
									alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + errors);
									return false; // Error; cannot continue in this scenario.
								}
								else if($password1.length && $.trim($password1.val()) !== $.trim($password2.val()))
								{
									alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Passwords do not match up. Please try again.", "s2member-front", "s2member") /*b*/); ?>');
									return false; // Error; cannot continue in this scenario.
								}
								else if($password1.length && $.trim($password1.val()).length < ws_plugin__s2member_passwordMinLength())
								{
									alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ sprintf(_x("Password MUST be at least %s characters. Please try again.", "s2member-front", "s2member"), c_ws_plugin__s2member_user_securities::min_password_length()) /*b*/); ?>');
									return false;
								}
								else if($password1.length && ws_plugin__s2member_passwordStrengthMeter($.trim($password1.val()), $.trim($password2.val()), true) < ws_plugin__s2member_passwordMinStrengthScore())
								{
									alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ sprintf(_x("Password strength MUST be %s. Please try again.", "s2member-front", "s2member"), c_ws_plugin__s2member_user_securities::min_password_strength_label()) /*b*/); ?>');
									return false;
								}
								else if($recaptchaResponse.length && !$recaptchaResponse.val())
								{
									alert('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("— Oops, you missed something: —", "s2member-front", "s2member") /*b*/); ?>' + '\n\n' + '<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Security Verification missing. Please try again.", "s2member-front", "s2member") /*b*/); ?>');
									return false; // Error; cannot continue in this scenario.
								}
								// $(optionsSelect).attr(disabled); // Not an option selection.
								//!!! Bug fix. Don't disable, because that prevents it from being submitted.
							}
							$(couponApplyButton).attr(disabled),
								$(submissionButton).attr(disabled), ws_plugin__s2member_animateProcessing($(submissionButton));
							return true; // Allow submission.
						});
					})($coForm);
				}
				var buildSourceTokenTextSummary = function(token, args)
				{
					if(typeof token !== 'object') return '';
					// `args` contains billing/shipping address.

					if(token.type === 'card' && token.card && token.card.brand && token.card.last4)
						return token.card.brand + ': xxxx-xxxx-xxxx-' + token.card.last4;

					if(token.type === 'alipay_account' && token.alipay_account && token.alipay_account.username)
						return 'Alipay: ' + token.alipay_account.username;

					if(token.type === 'bank_account' && token.bank_account && token.bank_account.bank_name && token.bank_account.last4)
						return token.bank_account.bank_name + ': xxxx...' + token.bank_account.last4;

					if(token.type === 'source_bitcoin' && token.bitcoin && token.bitcoin.address)
						return 'Bitcoin: ' + token.bitcoin.address;

					return 'Token: ' + token.id;
				};
				/*
				Jump to responses.
				*/
				$('div#s2member-pro-stripe-form-response')
					.each(function()
								{
									scrollTo(0, $(this).offset().top - 100);
								});

				// Stripe SCA update.
				var form = document.getElementsByClassName('s2member-pro-stripe-form')[0];
				var isFree = ($('input#s2member-pro-stripe-sp-checkout-payment-not-required-or-not-possible').length || $('input#s2member-pro-stripe-checkout-payment-not-required-or-not-possible').length) ? true : false;
				if (form && !isFree) {
					var stripe = Stripe('<?php echo /*d*/ $GLOBALS["WS_PLUGIN__"]["s2member"]["o"]["pro_stripe_api_publishable_key"] /*b*/; ?>', {
						apiVersion: '2026-02-25.clover',
					});
					var elements = stripe.elements();
					var piSecret = jQuery('#s2member-pro-stripe-form-pi-secret').val();
					var setiSecret = jQuery('#s2member-pro-stripe-form-seti-secret').val();

					// Do we have a Setup Intent with status require_action?
					if (setiSecret) {
						//261128.2307 Retry the same pending SetupIntent only on an explicit customer action; a rejected Stripe.js promise does not prove that the bank declined or canceled it.
						var authenticateSetupIntent = function() {
							jQuery('#s2member-pro-stripe-retry-setup-intent').remove();
							jQuery('.s2member-pro-stripe-submit').prop('disabled', true);
							stripe.handleCardSetup(
								setiSecret
							).then(function(result) {
								// Handle result.error or result.setupIntent
								if (result.error) {
									var errorElement = document.getElementById('s2member-pro-stripe-form-card-errors');
									errorElement.textContent = result.error.message;

									jQuery('#s2member-pro-stripe-form-response')
										.removeClass('s2member-pro-stripe-form-response-info')
										.addClass('s2member-pro-stripe-form-response-error')
										.text(S2MEMBER_PRO_STRIPE_PAYMENT_FAILED);

									//260926.0332 Round-trip failed SetupIntent authentication through the signed Gateway Checkout before another card attempt, so server cleanup can advance the subscription generation without trusting browser-supplied Stripe IDs.
									jQuery('#s2member-pro-stripe-form-cancel-incomplete-sub-id').val('1');
									jQuery('.s2member-pro-stripe-submit')
										.prop('disabled', true)
										.addClass('ws-plugin--s2member-animate-processing');
									jQuery(form).addClass('s2member-pro-stripe-form-disabled');

									form.submit();
								} else {
									// The SetupIntent has successfully been authorized.
									// Update Setup Intent hidden field with ID.
									jQuery('#s2member-pro-stripe-form-seti-id').val(result.setupIntent.id);

									// Make it more obvious that something is happening, and just wait...
									jQuery('.s2member-pro-stripe-submit')
										.prop('disabled', true)
										.addClass('ws-plugin--s2member-animate-processing');
									jQuery(form).addClass('s2member-pro-stripe-form-disabled');
									jQuery('#s2member-pro-stripe-form-response')
										.removeClass('s2member-pro-stripe-form-response-error')
										.addClass('s2member-pro-stripe-form-response-info')
										.text('Please wait. Don´t close or refresh the window. Processing...');

									// Submit the form
									form.submit();
								}
							}, function() {
								jQuery('#s2member-pro-stripe-form-response')
									.removeClass('s2member-pro-stripe-form-response-info')
									.addClass('s2member-pro-stripe-form-response-error')
									.text('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Card authentication was interrupted. Please try authenticating again.", "s2member-front", "s2member") /*b*/); ?>');
								jQuery('<button type="button" id="s2member-pro-stripe-retry-setup-intent"></button>')
									.text('<?php echo c_ws_plugin__s2member_utils_strings::esc_js_sq(/*d*/ _x("Retry card authentication", "s2member-front", "s2member") /*b*/); ?>')
									.on('click', authenticateSetupIntent)
									.insertAfter('#s2member-pro-stripe-form-response');
							});
						};
						authenticateSetupIntent();
					}

					// Do we have a Payment Intent with status require_action?
					if (piSecret) {
						// If there's a subscription ID, it's a subscription
						// then payment intent's confirmation_method will be set to "automatic", so use handleCardPayment
						// else it's a single payment with confirmation_method set to "manual", so use handleCardAction.
						if (jQuery('#s2member-pro-stripe-form-sub-id').val()) {
							//261203.0153 Stripe Billing owns the invoice PaymentIntent. Confirm it directly with the selected card, or continue its existing authentication without replacing the card.
							var piPaymentMethod = jQuery('#s2member-pro-stripe-form-pi-payment-method').val();
							handleCardResult = piPaymentMethod ? stripe.confirmCardPayment(piSecret, {payment_method: piPaymentMethod}) : stripe.confirmCardPayment(piSecret);
						}	else {
							handleCardResult = stripe.handleCardAction(piSecret);
						}

						handleCardResult.then(function(result) {
							// Handle result.error or result.paymentIntent
							if (result.error) {
								var errorElement = document.getElementById('s2member-pro-stripe-form-card-errors');
								var paymentIntentId = '';

								if (result.error.payment_intent && result.error.payment_intent.id) {
									paymentIntentId = result.error.payment_intent.id;
								} else if (jQuery('#s2member-pro-stripe-form-pi-id').val()) {
									paymentIntentId = jQuery('#s2member-pro-stripe-form-pi-id').val();
								} else if (piSecret && piSecret.indexOf('_secret_') > 0) {
									//260924.0124 StripeError.payment_intent is optional; recover the PaymentIntent ID from the client secret so failed-3DS cleanup can still reach the server.
									paymentIntentId = piSecret.split('_secret_')[0];
								}

								errorElement.textContent = result.error.message;

								jQuery('#s2member-pro-stripe-form-response')
									.removeClass('s2member-pro-stripe-form-response-info')
									.addClass('s2member-pro-stripe-form-response-error')
									.text(S2MEMBER_PRO_STRIPE_PAYMENT_FAILED);

								if (paymentIntentId) {
									jQuery('#s2member-pro-stripe-form-pi-id').val(paymentIntentId);
									jQuery('#s2member-pro-stripe-form-cancel-incomplete-sub-id').val('1');

									jQuery('.s2member-pro-stripe-submit')
										.prop('disabled', true)
										.addClass('ws-plugin--s2member-animate-processing');
									jQuery(form).addClass('s2member-pro-stripe-form-disabled');

									form.submit();
								}
							} else {
								// The PaymentIntent has successfully been authorized.
								// Update Payment Intent hidden field with ID.
								jQuery('#s2member-pro-stripe-form-pi-id').val(result.paymentIntent.id);

								// Make it more obvious that something is happening, and just wait...
								jQuery('.s2member-pro-stripe-submit')
									.prop('disabled', true)
									.addClass('ws-plugin--s2member-animate-processing');
								jQuery(form).addClass('s2member-pro-stripe-form-disabled');
								jQuery('#s2member-pro-stripe-form-response')
									.removeClass('s2member-pro-stripe-form-response-error')
									.addClass('s2member-pro-stripe-form-response-info')
									.text('Please wait. Don´t close or refresh the window. Processing...');
								
								// Submit the form
								form.submit();
							}
						});
					}

					// Options when creating an Element.
					var style = {
						base: {
							fontSize: '17px',
							color: '#333',
						}
					};
					//260807 Respect the Pro-Form's validate_zipcode override instead of only the global Stripe option.
					var validateZipCode = jQuery('input[id$="-should-validate-zipcode"]', form).val() == '1';
					var hideZip = !validateZipCode;
					
					// Create an instance of the card Element.
					var cardElement = elements.create('card', {
						style: style,
						hidePostalCode: hideZip,
					});

					// Add an instance of the card Element into the `card-element` div.
					cardElement.mount('#s2member-pro-stripe-form-card-element');

					// Listen to change events on the card Element and display any errors.
					cardElement.addEventListener('change', function(event) {
						var displayError = document.getElementById('s2member-pro-stripe-form-card-errors');
						if (event.error) {
							displayError.textContent = event.error.message;
						} else {
							displayError.textContent = '';
						}
					});

					//260828.2016 Keep only one Stripe.js submission in flight so a slow createPaymentMethod call cannot turn a double-click/Enter retry into another payment attempt.
					var stripeSubmissionPending = false;

					// Control form submit.
					form.addEventListener('submit', function(event) {
						//260807 The earlier s2Member submit handler may already have rejected missing or invalid fields.
						if (event.defaultPrevented) {
							return;
						}
						event.preventDefault();

						if (stripeSubmissionPending) {
							return;
						}

						var fullName = jQuery('.s2member-pro-stripe-first-name').val() + ' ' + jQuery('.s2member-pro-stripe-last-name').val();
						var emailAddress = jQuery('.s2member-pro-stripe-email').val();
						var addrStreet = jQuery('.s2member-pro-stripe-street').val();
						var addrCity = jQuery('.s2member-pro-stripe-city').val();
						var addrState = jQuery('.s2member-pro-stripe-state').val();
						var addrCountry = jQuery('.s2member-pro-stripe-country').val();
						var addrZip = jQuery('.s2member-pro-stripe-zip').val();
						var billAddr = {
							line1: addrStreet,
							city: addrCity,
							state: addrState,
							country: addrCountry,
							postal_code: addrZip,
						};

						//230503 Payment method update needs the name on card
						if ($('form#s2member-pro-stripe-update-form').length === 1) {
							fullName = jQuery('.s2member-pro-stripe-update-name-on-card').val();
							// Stop if name on card not given, don't get to createPaymentMethod below
							if (!fullName || fullName.trim() === "") {
								console.log('Name on card is empty. Aborting form submission.');
								return false;
							}
						}

						stripeSubmissionPending = true;
						jQuery('.s2member-pro-stripe-submit')
							.prop('disabled', true)
							.addClass('ws-plugin--s2member-animate-processing');

						// Create the Payment Method.
						stripe.createPaymentMethod(
							'card',
							cardElement, 
							{ 
								billing_details: {
									email: emailAddress,
									name: fullName,	
									address: addrState ? billAddr : null,
								}
							}
						).then(function(result) {
							if (result.error) {
								// Display result.error.message in UI.
								jQuery('#s2member-pro-stripe-form-card-errors').text(result.error.message);
								stripeSubmissionPending = false;
								jQuery('.s2member-pro-stripe-submit')
									.prop('disabled', false)
									.removeClass('ws-plugin--s2member-animate-processing');
							} else {
								// The PaymentMethod has successfully been created.
								// Update Payment Method hidden field with ID.
								jQuery('#s2member-pro-stripe-form-pm-id').val(result.paymentMethod.id);
								
								// Submit the form
								form.submit();
							}
						}).catch(function(error) {
							stripeSubmissionPending = false;
							jQuery('.s2member-pro-stripe-submit')
								.prop('disabled', false)
								.removeClass('ws-plugin--s2member-animate-processing');
							console.error(error);
						});
					});
				}
			}
		}
	});
