/**
 * Neora Core — SMS Auth & Complete User Account System Controller.
 *
 * @package NeoraStudio\NeoraCore
 */
(function (window, document) {
	'use strict';

	function getConfig() {
		return window.neoraAuthAccountConfig || {};
	}

	function normalizeDigits(value) {
		if (window.NeoraUI && typeof window.NeoraUI.normalizeDigits === 'function') {
			return window.NeoraUI.normalizeDigits(value);
		}
		return String(value == null ? '' : value);
	}

	function createEl(tag, className, text) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text !== undefined && text !== null) {
			node.textContent = String(text);
		}
		return node;
	}

	function clearEl(node) {
		if (!node) {
			return;
		}
		while (node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	function syncFileInputLabel(fileInput, filesList) {
		if (!fileInput || typeof fileInput.closest !== 'function') { return; }
		var wrap = fileInput.closest('.neora-ui-file');
		if (!wrap) { return; }
		var label = wrap.querySelector('[data-neora-file-label]');
		if (!label) { return; }
		var count = filesList && filesList.length ? filesList.length : 0;
		if (count <= 0) {
			label.textContent = label.getAttribute('data-neora-file-default') || '';
			return;
		}
		if (count === 1) {
			label.textContent = (filesList[0] && filesList[0].name) ? String(filesList[0].name) : '1 file';
			return;
		}
		label.textContent = String(count) + ' files';
	}

	function isSafeActionUrl(url) {
		if (!url || typeof url !== 'string') {
			return false;
		}
		var clean = url.trim();
		if (!clean || clean.length > 2048 || /[\x00-\x20\\<>"'`]/.test(clean)) {
			return false;
		}
		if (clean.charAt(0) === '/' && clean.indexOf('//') !== 0) {
			return true;
		}
		return /^https?:\/\//i.test(clean);
	}

	function setModalHeader(modal, titleText, subtitleText, statusText, statusVariant) {
		if (!modal) {
			return;
		}
		var titleEl = modal.querySelector('[data-neora-modal-title]');
		var subEl = modal.querySelector('[data-neora-modal-subtitle]');
		var statusEl = modal.querySelector('[data-neora-modal-status]');
		if (titleEl) {
			titleEl.textContent = titleText ? String(titleText) : '';
		}
		if (subEl) {
			if (subtitleText) {
				subEl.textContent = String(subtitleText);
				subEl.removeAttribute('hidden');
			} else {
				subEl.textContent = '';
				subEl.setAttribute('hidden', 'hidden');
			}
		}
		if (statusEl) {
			if (statusText) {
				var variant = ['primary', 'success', 'warning', 'danger', 'neutral'].indexOf(statusVariant) !== -1 ? statusVariant : 'primary';
				statusEl.className = 'neora-ui-badge neora-ui-badge--' + variant;
				statusEl.textContent = String(statusText);
				statusEl.removeAttribute('hidden');
			} else {
				statusEl.textContent = '';
				statusEl.setAttribute('hidden', 'hidden');
			}
		}
	}

	function setAlert(alertEl, message, variant) {
		if (!alertEl) {
			return;
		}
		var msgEl = alertEl.querySelector('.neora-ui-alert__message');
		if (!msgEl && message) {
			clearEl(alertEl);
			var wrap = createEl('div');
			msgEl = createEl('p', 'neora-ui-alert__message');
			wrap.appendChild(msgEl);
			alertEl.appendChild(wrap);
		}
		if (!message) {
			alertEl.setAttribute('hidden', 'hidden');
			if (msgEl) {
				msgEl.textContent = '';
			}
			return;
		}
		alertEl.className = 'neora-ui-alert neora-ui-alert--' + (variant || 'danger');
		alertEl.setAttribute('role', variant === 'danger' ? 'alert' : 'status');
		if (msgEl) {
			msgEl.textContent = String(message);
		}
		alertEl.removeAttribute('hidden');
	}

	function setLoading(button, isLoading) {
		if (!button) {
			return;
		}
		if (isLoading) {
			button.classList.add('is-loading');
			button.setAttribute('disabled', 'disabled');
		} else {
			button.classList.remove('is-loading');
			button.removeAttribute('disabled');
		}
	}

	function toast(message, variant) {
		if (message && window.NeoraUI && typeof window.NeoraUI.toast === 'function') {
			window.NeoraUI.toast(message, variant || 'info');
		}
	}

	function resolveSameOriginUrl(rawUrl) {
		if (!rawUrl || typeof rawUrl !== 'string') {
			return '';
		}
		var clean = rawUrl.trim();
		if (!clean) {
			return '';
		}
		try {
			var parsed = new URL(clean, window.location.href);
			if (
				parsed.origin !== window.location.origin &&
				(parsed.pathname.indexOf('/wp-json/') !== -1 || parsed.search.indexOf('rest_route=') !== -1)
			) {
				return window.location.origin + parsed.pathname + parsed.search;
			}
			return parsed.toString();
		} catch (e) {
			return clean;
		}
	}

	function requestJson(url, method, payload, nonce) {
		var targetUrl = resolveSameOriginUrl(url);
		var headers = { 'Content-Type': 'application/json' };
		if (nonce) {
			headers['X-WP-Nonce'] = nonce;
		}
		var cfg = getConfig();
		if (cfg.lang) {
			headers['X-Neora-Lang'] = cfg.lang;
		}
		var opts = {
			method: method || 'POST',
			credentials: 'same-origin',
			headers: headers
		};
		if (method !== 'GET' && payload !== undefined) {
			opts.body = JSON.stringify(payload || {});
		}
		return window.fetch(targetUrl, opts).then(function (response) {
			return response.json().catch(function () {
				return {};
			}).then(function (data) {
				return { ok: response.ok, status: response.status, data: data || {} };
			});
		});
	}

	function postFormData(url, formData, nonce) {
		var targetUrl = resolveSameOriginUrl(url);
		var headers = {};
		if (nonce) {
			headers['X-WP-Nonce'] = nonce;
		}
		var cfg = getConfig();
		if (cfg.lang) {
			headers['X-Neora-Lang'] = cfg.lang;
		}
		return window.fetch(targetUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: formData
		}).then(function (response) {
			return response.json().catch(function () {
				return {};
			}).then(function (data) {
				return { ok: response.ok, status: response.status, data: data || {} };
			});
		});
	}

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function initAuthForm(root) {
		if (!root || root.getAttribute('data-neora-auth-bound') === '1') {
			return;
		}
		root.setAttribute('data-neora-auth-bound', '1');

		var cfg = getConfig();
		var i18n = cfg.i18n || {};
		var formPhone = root.querySelector('[data-neora-auth-step="phone"]');
		var formOtp = root.querySelector('[data-neora-auth-step="otp"]');
		if (!formPhone || !formOtp) {
			return;
		}

		var alertEl = root.querySelector('[data-neora-auth-alert]');
		var mobileInput = formPhone.querySelector('input[name="mobile"]');
		var countrySelect = formPhone.querySelector('select[name="country"]');
		var sendBtn = formPhone.querySelector('[type="submit"]');
		var otpGroup = formOtp.querySelector('[data-neora-otp-group]');
		var otpHidden = formOtp.querySelector('[data-neora-otp-value]');
		var verifyBtn = formOtp.querySelector('[type="submit"]');
		var editBtn = formOtp.querySelector('[data-neora-auth-edit]');
		var resendBtn = formOtp.querySelector('[data-neora-auth-resend]');
		var targetLabel = formOtp.querySelector('[data-neora-auth-target-label]');
		var timerEl = formOtp.querySelector('[data-neora-auth-timer]');

		var activeMobile = '';
		var activeCountry = countrySelect ? countrySelect.value : (cfg.defaultCountry || 'IR');
		var timerHandle = null;
		var isSubmittingVerify = false;

		function clearTimer() {
			if (timerHandle) {
				window.clearInterval(timerHandle);
				timerHandle = null;
			}
		}

		function startCooldown(seconds) {
			clearTimer();
			var remaining = Math.max(0, parseInt(seconds, 10) || 0);
			function renderTick() {
				if (remaining <= 0) {
					clearTimer();
					if (resendBtn) { resendBtn.removeAttribute('disabled'); }
					if (timerEl) { timerEl.textContent = ''; }
					return;
				}
				if (resendBtn) { resendBtn.setAttribute('disabled', 'disabled'); }
				if (timerEl) {
					timerEl.textContent = (i18n.resendWait || 'Resend available in %ss').replace('%s', String(remaining));
				}
			}
			renderTick();
			if (remaining > 0) {
				timerHandle = window.setInterval(function () {
					remaining -= 1;
					renderTick();
				}, 1000);
			}
		}

		function clearOtpSlots() {
			if (!otpGroup) { return; }
			var slots = otpGroup.querySelectorAll('.neora-ui-otp-digit');
			Array.prototype.forEach.call(slots, function (slot) { slot.value = ''; });
			if (otpHidden) { otpHidden.value = ''; }
			if (slots.length) { slots[0].focus(); }
		}

		function sendOtp(mobileVal, countryVal, triggerBtn) {
			if (!cfg.sendOtpUrl) { return; }
			setAlert(alertEl, '');
			setLoading(triggerBtn, true);
			requestJson(cfg.sendOtpUrl, 'POST', { mobile: mobileVal, country: countryVal, lang: cfg.lang || '' }, cfg.restNonce || '')
				.then(function (res) {
					setLoading(triggerBtn, false);
					if (!res.ok) {
						setAlert(alertEl, res.data.message || i18n.networkError || 'Network error.', 'danger');
						if (res.data && res.data.data && res.data.data.retry_after) {
							startCooldown(res.data.data.retry_after);
						}
						return;
					}
					activeMobile = mobileVal;
					activeCountry = countryVal;
					if (targetLabel) {
						targetLabel.textContent = (res.data && res.data.mobile_e164) ? res.data.mobile_e164 : mobileVal;
					}
					formPhone.setAttribute('hidden', 'hidden');
					formOtp.removeAttribute('hidden');
					clearOtpSlots();
					startCooldown((res.data && res.data.cooldown) ? res.data.cooldown : 60);
					toast((res.data && res.data.message) || i18n.otpSent || 'Verification code sent.', 'info');
				}).catch(function () {
					setLoading(triggerBtn, false);
					setAlert(alertEl, i18n.networkError || 'Network error.', 'danger');
				});
		}

		function submitVerify() {
			if (isSubmittingVerify || !cfg.verifyOtpUrl) { return; }
			var codeVal = otpHidden ? normalizeDigits(otpHidden.value).replace(/\D/g, '') : '';
			if (!/^\d{5}$/.test(codeVal)) {
				setAlert(alertEl, i18n.invalidOtp || 'Please enter the 5-digit verification code.', 'danger');
				return;
			}
			isSubmittingVerify = true;
			setAlert(alertEl, '');
			setLoading(verifyBtn, true);
			requestJson(cfg.verifyOtpUrl, 'POST', { mobile: activeMobile, country: activeCountry, code: codeVal, lang: cfg.lang || '' }, cfg.restNonce || '')
				.then(function (res) {
					isSubmittingVerify = false;
					setLoading(verifyBtn, false);
					if (!res.ok) {
						setAlert(alertEl, (res.data && res.data.message) || i18n.networkError || 'Network error.', 'danger');
						return;
					}
					if (res.data && res.data.rest_nonce) {
						cfg.restNonce = res.data.rest_nonce;
					}
					toast(res.data && res.data.message, 'success');
					root.dispatchEvent(new CustomEvent('neora:auth-success', { bubbles: true, detail: res.data || {} }));
					function isSafeRedirectUrl(candidate) {
						if (!candidate || typeof candidate !== 'string') { return false; }
						var clean = candidate.trim();
						if (!clean || clean.indexOf('//') === 0 || clean.indexOf('\\') !== -1) { return false; }
						if (clean.charAt(0) === '/') { return true; }
						try {
							var parsed = new URL(clean, window.location.href);
							return (parsed.protocol === 'http:' || parsed.protocol === 'https:') && parsed.origin === window.location.origin;
						} catch (e) {
							return false;
						}
					}
					var redirectOverride = root.getAttribute('data-neora-redirect') || '';
					var candidateUrl = redirectOverride || (res.data && res.data.redirect_url) || '';
					if (isSafeRedirectUrl(candidateUrl)) {
						window.location.assign(candidateUrl);
					} else {
						window.location.reload();
					}
				}).catch(function () {
					isSubmittingVerify = false;
					setLoading(verifyBtn, false);
					setAlert(alertEl, i18n.networkError || 'Network error.', 'danger');
				});
		}

		formPhone.addEventListener('submit', function (event) {
			event.preventDefault();
			var rawMobile = mobileInput ? normalizeDigits(mobileInput.value).trim() : '';
			var selectedCountry = countrySelect ? countrySelect.value : activeCountry;
			if (!rawMobile || rawMobile.replace(/\D/g, '').length < 7) {
				setAlert(alertEl, i18n.invalidPhone || 'Please enter a valid mobile number.', 'danger');
				if (mobileInput) { mobileInput.focus(); }
				return;
			}
			sendOtp(rawMobile, selectedCountry, sendBtn);
		});

		formOtp.addEventListener('submit', function (event) {
			event.preventDefault();
			submitVerify();
		});

		if (otpGroup) {
			otpGroup.addEventListener('neora:otp-complete', submitVerify);
		}
		if (editBtn) {
			editBtn.addEventListener('click', function () {
				clearTimer();
				setAlert(alertEl, '');
				formOtp.setAttribute('hidden', 'hidden');
				formPhone.removeAttribute('hidden');
				if (mobileInput) { mobileInput.focus(); }
			});
		}
		if (resendBtn) {
			resendBtn.addEventListener('click', function () {
				if (!resendBtn.hasAttribute('disabled') && activeMobile) {
					sendOtp(activeMobile, activeCountry, resendBtn);
				}
			});
		}

		function b64uToBuf(b64u) {
			var pad = b64u.length % 4 ? '='.repeat(4 - (b64u.length % 4)) : '';
			var b64 = b64u.replace(/-/g, '+').replace(/_/g, '/') + pad;
			var bin = window.atob(b64);
			var buf = new Uint8Array(bin.length);
			for (var i = 0; i < bin.length; i += 1) { buf[i] = bin.charCodeAt(i); }
			return buf.buffer;
		}
		function bufToB64u(buf) {
			var bytes = new Uint8Array(buf);
			var bin = '';
			for (var i = 0; i < bytes.byteLength; i += 1) { bin += String.fromCharCode(bytes[i]); }
			return window.btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
		}
		function completeAuthRedirect(data) {
			if (data && data.rest_nonce) { cfg.restNonce = data.rest_nonce; }
			toast(data && data.message, 'success');
			root.dispatchEvent(new CustomEvent('neora:auth-success', { bubbles: true, detail: data || {} }));
			var redirectOverride = root.getAttribute('data-neora-redirect') || '';
			var candidate = redirectOverride || (data && data.redirect_url) || '';
			if (candidate && candidate.charAt(0) === '/') {
				window.location.assign(candidate);
				return;
			}
			try {
				var p = new URL(candidate, window.location.href);
				if ((p.protocol === 'http:' || p.protocol === 'https:') && p.origin === window.location.origin) {
					window.location.assign(candidate);
					return;
				}
			} catch (e) {}
			window.location.reload();
		}

		var steps = root.querySelectorAll('[data-neora-auth-step]');
		var tabs = root.querySelectorAll('[data-neora-auth-tab]');
		var formEmail = root.querySelector('[data-neora-auth-step="email"]');
		var formEmailOtp = root.querySelector('[data-neora-auth-step="email-otp"]');
		var stepPasskey = root.querySelector('[data-neora-auth-step="passkey"]');
		var formRecovery = root.querySelector('[data-neora-auth-step="recovery"]');
		var formStepUp = root.querySelector('[data-neora-auth-step="stepup"]');
		var activeStepUpToken = '';
		var activeEmailTarget = '';
		var emailPasswordMode = false;
		var recoveryStage = 'request';

		function showStep(stepName) {
			setAlert(alertEl, '');
			Array.prototype.forEach.call(steps, function (el) {
				if (el.getAttribute('data-neora-auth-step') === stepName) {
					el.removeAttribute('hidden');
				} else {
					el.setAttribute('hidden', 'hidden');
				}
			});
			Array.prototype.forEach.call(tabs, function (btn) {
				var active = btn.getAttribute('data-neora-auth-tab') === stepName;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-selected', active ? 'true' : 'false');
			});
		}

		function handleAuthResponse(res, btn) {
			setLoading(btn, false);
			if (!res.ok) {
				var errMsg = (res.data && res.data.message) ? res.data.message : '';
				if (!errMsg && res.status >= 500) {
					errMsg = 'Authentication service unavailable (HTTP ' + res.status + '). Check server connectivity.';
				}
				setAlert(alertEl, errMsg || i18n.networkError || 'Error', 'danger');
				return;
			}
			if (res.data && res.data.requires_step_up && res.data.challenge_token) {
				activeStepUpToken = res.data.challenge_token;
				var hintEl = formStepUp ? formStepUp.querySelector('[data-neora-stepup-hint]') : null;
				if (hintEl) {
					hintEl.textContent = (res.data.message || '') + (res.data.masked_target ? ' (' + res.data.masked_target + ')' : '');
				}
				showStep('stepup');
				return;
			}
			completeAuthRedirect(res.data || {});
		}

		Array.prototype.forEach.call(tabs, function (tabBtn) {
			tabBtn.addEventListener('click', function () {
				clearTimer();
				showStep(tabBtn.getAttribute('data-neora-auth-tab') || 'phone');
			});
		});

		if (formEmail) {
			var idInput = formEmail.querySelector('input[name="identifier"]');
			var pwWrap = formEmail.querySelector('[data-neora-email-password-wrap]');
			var pwInput = formEmail.querySelector('input[name="password"]');
			var togglePwBtn = formEmail.querySelector('[data-neora-toggle-pw-mode]');
			var emailSubmitBtn = formEmail.querySelector('[data-neora-email-submit]');
			var openRecoveryBtn = formEmail.querySelector('[data-neora-open-recovery]');

			if (togglePwBtn && pwWrap) {
				togglePwBtn.addEventListener('click', function () {
					emailPasswordMode = !emailPasswordMode;
					if (emailPasswordMode) {
						pwWrap.removeAttribute('hidden');
						togglePwBtn.textContent = 'Use One-Time Email Code';
						if (emailSubmitBtn) { emailSubmitBtn.textContent = 'Sign In with Password'; }
					} else {
						pwWrap.setAttribute('hidden', 'hidden');
						togglePwBtn.textContent = 'Use Password Instead';
						if (emailSubmitBtn) { emailSubmitBtn.textContent = 'Continue with Email'; }
					}
				});
			}

			if (openRecoveryBtn) {
				openRecoveryBtn.addEventListener('click', function () {
					recoveryStage = 'request';
					var recConfirm = formRecovery ? formRecovery.querySelector('[data-neora-recovery-confirm-fields]') : null;
					if (recConfirm) { recConfirm.setAttribute('hidden', 'hidden'); }
					showStep('recovery');
				});
			}

			formEmail.addEventListener('submit', function (event) {
				event.preventDefault();
				var idVal = idInput ? idInput.value.trim() : '';
				if (!idVal) {
					setAlert(alertEl, 'Please enter your email or mobile number.', 'danger');
					return;
				}
				if (emailPasswordMode) {
					if (!cfg.passwordLoginUrl) { return; }
					var pwVal = pwInput ? pwInput.value : '';
					if (!pwVal) {
						setAlert(alertEl, 'Please enter your password.', 'danger');
						return;
					}
					setAlert(alertEl, '');
					setLoading(emailSubmitBtn, true);
					requestJson(cfg.passwordLoginUrl, 'POST', { identifier: idVal, password: pwVal }, cfg.restNonce || '')
						.then(function (res) { handleAuthResponse(res, emailSubmitBtn); })
						.catch(function () { setLoading(emailSubmitBtn, false); setAlert(alertEl, i18n.networkError || 'Network error.', 'danger'); });
					return;
				}
				if (!cfg.emailLoginSendUrl) { return; }
				setAlert(alertEl, '');
				setLoading(emailSubmitBtn, true);
				requestJson(cfg.emailLoginSendUrl, 'POST', { email: idVal }, cfg.restNonce || '')
					.then(function (res) {
						setLoading(emailSubmitBtn, false);
						if (!res.ok) {
							setAlert(alertEl, (res.data && res.data.message) || i18n.networkError || 'Error', 'danger');
							return;
						}
						activeEmailTarget = idVal;
						var lbl = formEmailOtp ? formEmailOtp.querySelector('[data-neora-email-target-label]') : null;
						if (lbl) { lbl.textContent = idVal; }
						showStep('email-otp');
						toast(res.data && res.data.message, 'info');
					}).catch(function () {
						setLoading(emailSubmitBtn, false);
						setAlert(alertEl, i18n.networkError || 'Network error.', 'danger');
					});
			});
		}

		if (formEmailOtp) {
			var emailEditBtn = formEmailOtp.querySelector('[data-neora-email-edit]');
			var emailCodeInput = formEmailOtp.querySelector('input[name="email_code"]');
			var emailVerifyBtn = formEmailOtp.querySelector('[type="submit"]');
			if (emailEditBtn) {
				emailEditBtn.addEventListener('click', function () { showStep('email'); });
			}
			formEmailOtp.addEventListener('submit', function (event) {
				event.preventDefault();
				if (!cfg.emailLoginVerifyUrl) { return; }
				var code = emailCodeInput ? normalizeDigits(emailCodeInput.value).replace(/\D/g, '') : '';
				if (!/^\d{6}$/.test(code)) {
					setAlert(alertEl, 'Please enter the 6-digit verification code.', 'danger');
					return;
				}
				setAlert(alertEl, '');
				setLoading(emailVerifyBtn, true);
				requestJson(cfg.emailLoginVerifyUrl, 'POST', { email: activeEmailTarget, code: code }, cfg.restNonce || '')
					.then(function (res) { handleAuthResponse(res, emailVerifyBtn); })
					.catch(function () { setLoading(emailVerifyBtn, false); setAlert(alertEl, i18n.networkError || 'Network error.', 'danger'); });
			});
		}

		if (stepPasskey) {
			var pkBtn = stepPasskey.querySelector('[data-neora-passkey-login]');
			var pkIdInput = stepPasskey.querySelector('input[name="passkey_identifier"]');
			if (pkBtn) {
				pkBtn.addEventListener('click', function () {
					if (!window.PublicKeyCredential || !navigator.credentials || !cfg.passkeyLoginOptsUrl || !cfg.passkeyLoginVerifyUrl) {
						setAlert(alertEl, 'Passkeys are not supported by this browser.', 'danger');
						return;
					}
					setAlert(alertEl, '');
					setLoading(pkBtn, true);
					requestJson(cfg.passkeyLoginOptsUrl, 'POST', { identifier: pkIdInput ? pkIdInput.value.trim() : '' }, cfg.restNonce || '')
						.then(function (res) {
							if (!res.ok || !res.data || !res.data.publicKey) {
								throw new Error((res.data && res.data.message) || 'Unable to start passkey login.');
							}
							var chToken = res.data.challengeToken;
							var pk = res.data.publicKey;
							pk.challenge = b64uToBuf(pk.challenge);
							if (Array.isArray(pk.allowCredentials)) {
								pk.allowCredentials = pk.allowCredentials.map(function (c) {
									return { type: c.type, id: b64uToBuf(c.id), transports: c.transports };
								});
							}
							return navigator.credentials.get({ publicKey: pk }).then(function (cred) {
								return requestJson(cfg.passkeyLoginVerifyUrl, 'POST', {
									challengeToken: chToken,
									credential: {
										id: cred.id,
										rawId: bufToB64u(cred.rawId),
										type: cred.type,
										response: {
											clientDataJSON: bufToB64u(cred.response.clientDataJSON),
											authenticatorData: bufToB64u(cred.response.authenticatorData),
											signature: bufToB64u(cred.response.signature),
											userHandle: cred.response.userHandle ? bufToB64u(cred.response.userHandle) : ''
										}
									}
								}, cfg.restNonce || '');
							});
						})
						.then(function (verifyRes) { handleAuthResponse(verifyRes, pkBtn); })
						.catch(function (err) {
							setLoading(pkBtn, false);
							setAlert(alertEl, (err && err.message) || i18n.networkError || 'Passkey sign-in failed.', 'danger');
						});
				});
			}
		}

		if (formRecovery) {
			var recIdInput = formRecovery.querySelector('input[name="recovery_identifier"]');
			var recCodeInput = formRecovery.querySelector('input[name="recovery_code"]');
			var recPwInput = formRecovery.querySelector('input[name="recovery_password"]');
			var recConfirmBox = formRecovery.querySelector('[data-neora-recovery-confirm-fields]');
			var recSubmit = formRecovery.querySelector('[data-neora-recovery-submit]');
			formRecovery.addEventListener('submit', function (event) {
				event.preventDefault();
				var idVal = recIdInput ? recIdInput.value.trim() : '';
				if (!idVal) { setAlert(alertEl, 'Please enter your email or mobile number.', 'danger'); return; }
				setAlert(alertEl, '');
				setLoading(recSubmit, true);
				if (recoveryStage === 'request') {
					requestJson(cfg.recoveryRequestUrl, 'POST', { identifier: idVal }, cfg.restNonce || '')
						.then(function (res) {
							setLoading(recSubmit, false);
							if (!res.ok) { setAlert(alertEl, (res.data && res.data.message) || 'Error', 'danger'); return; }
							recoveryStage = 'confirm';
							if (recConfirmBox) { recConfirmBox.removeAttribute('hidden'); }
							if (recSubmit) { recSubmit.textContent = 'Reset Password & Sign In'; }
							toast(res.data && res.data.message, 'info');
						}).catch(function () { setLoading(recSubmit, false); setAlert(alertEl, i18n.networkError || 'Network error.', 'danger'); });
				} else {
					requestJson(cfg.recoveryConfirmUrl, 'POST', {
						identifier: idVal,
						code: recCodeInput ? normalizeDigits(recCodeInput.value) : '',
						new_password: recPwInput ? recPwInput.value : ''
					}, cfg.restNonce || '')
						.then(function (res) { handleAuthResponse(res, recSubmit); })
						.catch(function () { setLoading(recSubmit, false); setAlert(alertEl, i18n.networkError || 'Network error.', 'danger'); });
				}
			});
		}

		if (formStepUp) {
			var suCode = formStepUp.querySelector('input[name="stepup_code"]');
			var suBtn = formStepUp.querySelector('[type="submit"]');
			formStepUp.addEventListener('submit', function (event) {
				event.preventDefault();
				if (!cfg.stepUpVerifyUrl || !activeStepUpToken) { return; }
				setAlert(alertEl, '');
				setLoading(suBtn, true);
				requestJson(cfg.stepUpVerifyUrl, 'POST', {
					challenge_token: activeStepUpToken,
					code: suCode ? normalizeDigits(suCode.value) : ''
				}, cfg.restNonce || '')
					.then(function (res) { handleAuthResponse(res, suBtn); })
					.catch(function () { setLoading(suBtn, false); setAlert(alertEl, i18n.networkError || 'Network error.', 'danger'); });
			});
		}

		var magicToken = root.getAttribute('data-neora-magic-token') || '';
		var initialStepUp = root.getAttribute('data-neora-stepup-token') || '';
		var initialAuthError = root.getAttribute('data-neora-auth-error') || '';

		if (window.history && typeof window.history.replaceState === 'function' && (magicToken || initialStepUp || initialAuthError)) {
			try {
				var cleanUrl = new URL(window.location.href);
				cleanUrl.searchParams.delete('neora_magic');
				cleanUrl.searchParams.delete('neora_stepup');
				cleanUrl.searchParams.delete('neora_auth_error');
				window.history.replaceState({}, document.title, cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
			} catch (e) {}
		}

		if (initialAuthError) {
			var errMap = {
				google_cancelled: i18n.googleCancelled || 'Google sign-in was cancelled.',
				google_expired: i18n.googleExpired || 'Your Google sign-in session expired. Please try again.',
				google_failed: i18n.googleFailed || 'Google sign-in could not be completed. Please try again.',
				google_disabled: i18n.googleFailed || 'Google sign-in is disabled.',
				google_role_blocked: i18n.googleRoleBlocked || 'Google Sign-In is not permitted for this account role.',
				google_sub_mismatch: i18n.googleSubMismatch || 'This email is already linked to a different Google account.',
				registration_disabled: i18n.registrationDisabled || 'New account registration is currently disabled.',
				stepup_unavailable: i18n.stepupUnavailable || 'Additional verification is required.',
				rate_limited: i18n.rateLimited || 'Too many requests. Please wait a moment and try again.'
			};
			setAlert(alertEl, errMap[initialAuthError] || i18n.googleFailed || 'Sign-in failed.', 'danger');
		}

		if (initialStepUp && formStepUp) {
			activeStepUpToken = initialStepUp;
			var suHint = formStepUp.querySelector('[data-neora-stepup-hint]');
			if (suHint) {
				suHint.textContent = i18n.stepupPrompt || 'Unusual sign-in detected. Please enter the verification code sent to your secondary contact.';
			}
			showStep('stepup');
		}

		if (magicToken && cfg.emailLoginVerifyUrl) {
			requestJson(cfg.emailLoginVerifyUrl, 'POST', { magic_token: magicToken }, cfg.restNonce || '')
				.then(function (res) { handleAuthResponse(res, null); });
		}

		var googleOAuthBtn = root.querySelector('[data-neora-google-oauth-btn]');
		var googleSlot = root.querySelector('[data-neora-google-btn]');

		if (googleOAuthBtn && cfg.googleStartUrl) {
			googleOAuthBtn.addEventListener('click', function () {
				var redirectOverride = root.getAttribute('data-neora-redirect') || '';
				var currentUrl = window.location ? String(window.location.href || '').split('#')[0] : '';
				setAlert(alertEl, '');
				setLoading(googleOAuthBtn, true);
				requestJson(cfg.googleStartUrl, 'POST', {
					redirect_to: redirectOverride,
					return_url: currentUrl,
					lang: cfg.lang || ''
				}, cfg.restNonce || '').then(function (res) {
					if (!res.ok || !res.data || !res.data.auth_url) {
						setLoading(googleOAuthBtn, false);
						setAlert(alertEl, (res.data && res.data.message) || i18n.googleFailed || 'Unable to start Google sign-in.', 'danger');
						return;
					}
					var targetAuthUrl = String(res.data.auth_url);
					if (targetAuthUrl.indexOf('https://accounts.google.com/') !== 0) {
						setLoading(googleOAuthBtn, false);
						setAlert(alertEl, i18n.googleFailed || 'Invalid Google authorization URL.', 'danger');
						return;
					}
					window.location.assign(targetAuthUrl);
				}).catch(function () {
					setLoading(googleOAuthBtn, false);
					setAlert(alertEl, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}

		var useOAuthRedirect = cfg.googleAuthMode === 'oauth_redirect' && Boolean(cfg.googleStartUrl);
		if (useOAuthRedirect) {
			if (googleOAuthBtn) { googleOAuthBtn.removeAttribute('hidden'); }
			if (googleSlot) { googleSlot.setAttribute('hidden', 'hidden'); }
		} else if (googleSlot && cfg.googleClientId && cfg.googleLoginUrl) {
			var gisLoaded = false;
			function showOAuthFallback() {
				if (cfg.googleStartUrl && googleOAuthBtn) {
					googleSlot.setAttribute('hidden', 'hidden');
					googleOAuthBtn.removeAttribute('hidden');
				}
			}
			function renderGoogleBtn() {
				if (!window.google || !window.google.accounts || !window.google.accounts.id) {
					showOAuthFallback();
					return;
				}
				gisLoaded = true;
				try {
					window.google.accounts.id.initialize({
						client_id: cfg.googleClientId,
						callback: function (resp) {
							if (!resp || !resp.credential) { return; }
							setAlert(alertEl, '');
							requestJson(cfg.googleLoginUrl, 'POST', { credential: resp.credential }, cfg.restNonce || '')
								.then(function (res) { handleAuthResponse(res, null); })
								.catch(function () { setAlert(alertEl, i18n.networkError || 'Google sign-in failed.', 'danger'); });
						}
					});
					window.google.accounts.id.renderButton(googleSlot, { theme: 'outline', size: 'large', width: 320 });
					googleSlot.removeAttribute('hidden');
					if (googleOAuthBtn) { googleOAuthBtn.setAttribute('hidden', 'hidden'); }
				} catch (e) {
					showOAuthFallback();
				}
			}
			if (window.google && window.google.accounts && window.google.accounts.id) {
				renderGoogleBtn();
			} else {
				var gScript = document.querySelector('script[data-neora-gis]');
				if (!gScript) {
					gScript = document.createElement('script');
					gScript.src = 'https://accounts.google.com/gsi/client';
					gScript.async = true;
					gScript.defer = true;
					gScript.setAttribute('data-neora-gis', '1');
					document.head.appendChild(gScript);
				}
				gScript.addEventListener('load', renderGoogleBtn);
				gScript.addEventListener('error', showOAuthFallback);
				window.setTimeout(function () {
					if (!gisLoaded) { showOAuthFallback(); }
				}, 4000);
			}
		}
	}

	function initProfileSection(scope) {
		var cfg = getConfig();
		var i18n = cfg.i18n || {};

		var profileForm = scope.querySelector('[data-neora-profile-form]');
		var pendingBox = scope.querySelector('[data-neora-pending-email-box]');
		if (profileForm && profileForm.getAttribute('data-neora-bound') !== '1') {
			profileForm.setAttribute('data-neora-bound', '1');
			var pAlert = profileForm.querySelector('[data-neora-profile-alert]');
			var pBtn = profileForm.querySelector('[type="submit"]');
			var pEmailInput = profileForm.querySelector('input[name="user_email"]');
			var pStepUpBox = profileForm.querySelector('[data-neora-email-step-up]');
			var pCurrPw = profileForm.querySelector('input[name="current_password"]');
			var pOtpInput = profileForm.querySelector('input[name="otp_code"]');
			var pSendOtpBtn = profileForm.querySelector('[data-neora-email-send-otp]');
			function getInitialEmail() {
				return (profileForm.getAttribute('data-neora-initial-email') || '').trim().toLowerCase();
			}

			function syncEmailBadges(hasEmail, hasPending) {
				Array.prototype.forEach.call(document.querySelectorAll('[data-neora-email-badge]'), function (b) {
					b.className = 'neora-ui-badge neora-ui-badge--' + (hasEmail ? 'success' : 'neutral');
					b.textContent = hasEmail ? (i18n.emailVerified || 'Email Verified') : (i18n.noEmailAdded || 'No Email Added');
				});
				Array.prototype.forEach.call(document.querySelectorAll('[data-neora-pending-email-badge]'), function (b) {
					if (hasPending) {
						b.removeAttribute('hidden');
					} else {
						b.setAttribute('hidden', 'hidden');
					}
				});
			}

			function toggleEmailStepUp() {
				if (!pStepUpBox || !pEmailInput) { return; }
				var cur = pEmailInput.value.trim().toLowerCase();
				if (cur !== '' && cur !== getInitialEmail()) {
					pStepUpBox.removeAttribute('hidden');
				} else {
					pStepUpBox.setAttribute('hidden', 'hidden');
				}
			}

			if (pEmailInput) {
				pEmailInput.addEventListener('input', toggleEmailStepUp);
				toggleEmailStepUp();
			}

			if (pSendOtpBtn) {
				pSendOtpBtn.addEventListener('click', function () {
					if (!cfg.emailSendOtpUrl) { return; }
					setAlert(pAlert, '');
					setLoading(pSendOtpBtn, true);
					requestJson(cfg.emailSendOtpUrl, 'POST', {}, cfg.restNonce || '').then(function (res) {
						setLoading(pSendOtpBtn, false);
						if (!res.ok) {
							setAlert(pAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						setAlert(pAlert, res.data.message || i18n.otpSent || 'Code sent.', 'info');
						if (pOtpInput) { pOtpInput.focus(); }
					}).catch(function () {
						setLoading(pSendOtpBtn, false);
						setAlert(pAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}

			profileForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.profileUpdateUrl) { return; }
				var dynCurrPw = profileForm.querySelector('input[name="current_password"]');
				var dynOtpInput = profileForm.querySelector('input[name="otp_code"]');
				var payload = {
					first_name: (profileForm.querySelector('[name="first_name"]') || {}).value || '',
					last_name: (profileForm.querySelector('[name="last_name"]') || {}).value || '',
					display_name: (profileForm.querySelector('[name="display_name"]') || {}).value || '',
					user_email: pEmailInput ? pEmailInput.value : ''
				};
				if (dynCurrPw && dynCurrPw.value) {
					payload.current_password = dynCurrPw.value;
				}
				if (dynOtpInput && dynOtpInput.value) {
					payload.otp_code = normalizeDigits(dynOtpInput.value).replace(/\D/g, '');
				}
				setAlert(pAlert, '');
				setLoading(pBtn, true);
				requestJson(cfg.profileUpdateUrl, 'POST', payload, cfg.restNonce || '').then(function (res) {
					setLoading(pBtn, false);
					if (!res.ok) {
						setAlert(pAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					setAlert(pAlert, res.data.message || 'Saved.', 'success');
					toast(res.data.message, 'success');
					if (dynCurrPw) { dynCurrPw.value = ''; }
					if (dynOtpInput) { dynOtpInput.value = ''; }
					if (res.data.email_pending && res.data.pending_email && pendingBox) {
						var lbl = pendingBox.querySelector('[data-neora-pending-email-label]');
						if (lbl) { lbl.textContent = String(res.data.pending_email); }
						pendingBox.removeAttribute('hidden');
						if (pEmailInput) { pEmailInput.value = getInitialEmail(); }
						syncEmailBadges(Boolean(getInitialEmail()), true);
						toggleEmailStepUp();
					} else if (res.data.profile) {
						var savedEmail = String(res.data.profile.user_email || '').trim();
						profileForm.setAttribute('data-neora-initial-email', savedEmail.toLowerCase());
						Array.prototype.forEach.call(document.querySelectorAll('[data-neora-account-email]'), function (n) {
							n.textContent = savedEmail;
							if (savedEmail) {
								var mobEl = document.querySelector('[data-neora-account-mobile]');
								if (!mobEl || mobEl.hasAttribute('hidden')) {
									n.removeAttribute('hidden');
								}
							} else {
								n.setAttribute('hidden', 'hidden');
							}
						});
						syncEmailBadges(Boolean(savedEmail), Boolean(res.data.profile.pending_email));
						toggleEmailStepUp();
					}
					if (res.data.profile && res.data.profile.display_name) {
						var newName = String(res.data.profile.display_name);
						Array.prototype.forEach.call(document.querySelectorAll('[data-neora-account-display-name]'), function (n) { n.textContent = newName; });
						Array.prototype.forEach.call(document.querySelectorAll('[data-neora-account-monogram]'), function (n) { n.textContent = newName.trim().charAt(0).toUpperCase() || 'N'; });
					}
				}).catch(function () {
					setLoading(pBtn, false);
					setAlert(pAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}

		if (pendingBox && pendingBox.getAttribute('data-neora-bound') !== '1') {
			pendingBox.setAttribute('data-neora-bound', '1');
			var ecAlert = pendingBox.querySelector('[data-neora-email-confirm-alert]');
			var ecInput = pendingBox.querySelector('input[name="email_verification_code"]');
			var ecBtn = pendingBox.querySelector('[data-neora-email-confirm]');
			var ecCancel = pendingBox.querySelector('[data-neora-email-cancel]');

			if (ecBtn) {
				ecBtn.addEventListener('click', function () {
					if (!cfg.emailConfirmUrl) { return; }
					var code = ecInput ? normalizeDigits(ecInput.value).replace(/\D/g, '') : '';
					setAlert(ecAlert, '');
					setLoading(ecBtn, true);
					requestJson(cfg.emailConfirmUrl, 'POST', { code: code }, cfg.restNonce || '').then(function (res) {
						setLoading(ecBtn, false);
						if (!res.ok) {
							setAlert(ecAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						toast(res.data.message, 'success');
						if (ecInput) { ecInput.value = ''; }
						pendingBox.setAttribute('hidden', 'hidden');
						if (res.data.user_email) {
							var verifiedEmail = String(res.data.user_email).trim();
							if (profileForm) {
								var emInput = profileForm.querySelector('input[name="user_email"]');
								if (emInput) { emInput.value = verifiedEmail; }
								profileForm.setAttribute('data-neora-initial-email', verifiedEmail.toLowerCase());
								var curStepBox = profileForm.querySelector('[data-neora-email-step-up]');
								if (curStepBox) { curStepBox.setAttribute('hidden', 'hidden'); }
							}
							Array.prototype.forEach.call(document.querySelectorAll('[data-neora-account-email]'), function (n) {
								n.textContent = verifiedEmail;
							});
							Array.prototype.forEach.call(document.querySelectorAll('[data-neora-email-badge]'), function (b) {
								b.className = 'neora-ui-badge neora-ui-badge--success';
								b.textContent = i18n.emailVerified || 'Email Verified';
							});
							Array.prototype.forEach.call(document.querySelectorAll('[data-neora-pending-email-badge]'), function (b) {
								b.setAttribute('hidden', 'hidden');
							});
						}
					}).catch(function () {
						setLoading(ecBtn, false);
						setAlert(ecAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}

			if (ecCancel) {
				ecCancel.addEventListener('click', function () {
					if (!cfg.emailCancelUrl) { return; }
					setLoading(ecCancel, true);
					requestJson(cfg.emailCancelUrl, 'POST', {}, cfg.restNonce || '').then(function (res) {
						setLoading(ecCancel, false);
						if (!res.ok) {
							setAlert(ecAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						pendingBox.setAttribute('hidden', 'hidden');
						if (ecInput) { ecInput.value = ''; }
						Array.prototype.forEach.call(document.querySelectorAll('[data-neora-pending-email-badge]'), function (b) {
							b.setAttribute('hidden', 'hidden');
						});
						toast(res.data.message || 'Cancelled.', 'info');
					}).catch(function () {
						setLoading(ecCancel, false);
						setAlert(ecAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}
		}

		var avatarForm = scope.querySelector('[data-neora-avatar-form]');
		if (avatarForm && avatarForm.getAttribute('data-neora-bound') !== '1') {
			avatarForm.setAttribute('data-neora-bound', '1');
			var aAlert = avatarForm.querySelector('[data-neora-avatar-alert]');
			var aBtn = avatarForm.querySelector('[type="submit"]');
			var aRemoveBtn = avatarForm.querySelector('[data-neora-avatar-remove]');
			var aFileInput = avatarForm.querySelector('input[type="file"]');

			var lastAvatarBlobUrl = '';

			function isSafeAvatarPreviewUrl(url) {
				if (!url || typeof url !== 'string') { return false; }
				var trimmed = url.trim();
				return /^https?:\/\//i.test(trimmed) || /^blob:/i.test(trimmed);
			}

			function renderAvatarPreviews(url, monogram) {
				var safeUrl = isSafeAvatarPreviewUrl(url) ? url.trim() : '';
				if (lastAvatarBlobUrl && lastAvatarBlobUrl !== safeUrl && window.URL && typeof window.URL.revokeObjectURL === 'function') {
					window.URL.revokeObjectURL(lastAvatarBlobUrl);
					lastAvatarBlobUrl = '';
				}
				if (/^blob:/i.test(safeUrl)) {
					lastAvatarBlobUrl = safeUrl;
				}
				Array.prototype.forEach.call(document.querySelectorAll('[data-neora-avatar-preview]'), function (box) {
					clearEl(box);
					if (safeUrl) {
						var img = createEl('img');
						img.setAttribute('src', safeUrl);
						img.setAttribute('alt', '');
						box.appendChild(img);
					} else {
						var mono = createEl('span', null, monogram || 'N');
						mono.setAttribute('data-neora-account-monogram', '1');
						box.appendChild(mono);
					}
				});
			}

			if (aFileInput) {
				aFileInput.addEventListener('change', function () {
					setAlert(aAlert, '');
					if (!aFileInput.files || !aFileInput.files.length) { return; }
					var file = aFileInput.files[0];
					var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
					if (file.type && allowedTypes.indexOf(file.type) === -1) {
						setAlert(aAlert, i18n.invalidImageType || 'Only JPG, PNG, and WebP images are allowed.', 'danger');
						aFileInput.value = '';
						syncFileInputLabel(aFileInput, []);
						return;
					}
					if (file.size > 2097152) {
						setAlert(aAlert, i18n.imageTooLarge || 'Profile image must be 2 MB or smaller.', 'danger');
						aFileInput.value = '';
						syncFileInputLabel(aFileInput, []);
						return;
					}
					if (window.URL && typeof window.URL.createObjectURL === 'function') {
						var previewUrl = window.URL.createObjectURL(file);
						renderAvatarPreviews(previewUrl, '');
					}
				});
			}

			avatarForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.avatarUrl) { return; }
				if (!aFileInput || !aFileInput.files || !aFileInput.files.length) {
					setAlert(aAlert, i18n.selectImage || 'Please choose an image file.', 'danger');
					return;
				}
				var chosen = aFileInput.files[0];
				if (chosen.size > 2097152) {
					setAlert(aAlert, i18n.imageTooLarge || 'Profile image must be 2 MB or smaller.', 'danger');
					return;
				}
				var fd = new window.FormData();
				fd.append('avatar', chosen);
				setAlert(aAlert, '');
				setLoading(aBtn, true);
				postFormData(cfg.avatarUrl, fd, cfg.restNonce || '').then(function (res) {
					setLoading(aBtn, false);
					if (!res.ok) {
						setAlert(aAlert, res.data.message || i18n.networkError || 'Upload failed.', 'danger');
						return;
					}
					aFileInput.value = '';
					syncFileInputLabel(aFileInput, []);
					setAlert(aAlert, res.data.message || 'Updated.', 'success');
					toast(res.data.message, 'success');
					if (res.data.avatar_url) {
						renderAvatarPreviews(res.data.avatar_url, '');
					}
					if (aRemoveBtn) {
						aRemoveBtn.removeAttribute('hidden');
					}
				}).catch(function () {
					setLoading(aBtn, false);
					setAlert(aAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});

			if (aRemoveBtn) {
				aRemoveBtn.addEventListener('click', function () {
					if (!cfg.avatarRemoveUrl) { return; }
					setAlert(aAlert, '');
					setLoading(aRemoveBtn, true);
					requestJson(cfg.avatarRemoveUrl, 'POST', {}, cfg.restNonce || '').then(function (res) {
						setLoading(aRemoveBtn, false);
						if (!res.ok) {
							setAlert(aAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						if (aFileInput) { aFileInput.value = ''; syncFileInputLabel(aFileInput, []); }
						renderAvatarPreviews(res.data.avatar_url || '', aRemoveBtn.getAttribute('data-neora-monogram') || 'N');
						aRemoveBtn.setAttribute('hidden', 'hidden');
						setAlert(aAlert, res.data.message || 'Removed.', 'success');
						toast(res.data.message, 'success');
					}).catch(function () {
						setLoading(aRemoveBtn, false);
						setAlert(aAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}
		}

		var mobileBox = scope.querySelector('[data-neora-mobile-change]');
		if (mobileBox && mobileBox.getAttribute('data-neora-bound') !== '1') {
			mobileBox.setAttribute('data-neora-bound', '1');
			var mAlert = mobileBox.querySelector('[data-neora-mobile-alert]');
			var mSendBtn = mobileBox.querySelector('[data-neora-mobile-send]');
			var mVerifyWrap = mobileBox.querySelector('[data-neora-mobile-otp-step]');
			var mVerifyBtn = mobileBox.querySelector('[data-neora-mobile-verify]');
			var mPhone = mobileBox.querySelector('input[name="new_mobile"]');
			var mCountry = mobileBox.querySelector('select[name="new_country"]');
			var mCurrPw = mobileBox.querySelector('input[name="current_password"]');
			var mCode = mobileBox.querySelector('[data-neora-otp-value]');

			if (mSendBtn) {
				mSendBtn.addEventListener('click', function () {
					if (!cfg.mobileSendOtpUrl) { return; }
					var raw = mPhone ? normalizeDigits(mPhone.value).trim() : '';
					var cty = mCountry ? mCountry.value : (cfg.defaultCountry || 'IR');
					var sendPayload = { mobile: raw, country: cty };
					if (mCurrPw) {
						sendPayload.current_password = mCurrPw.value || '';
					}
					setAlert(mAlert, '');
					setLoading(mSendBtn, true);
					requestJson(cfg.mobileSendOtpUrl, 'POST', sendPayload, cfg.restNonce || '').then(function (res) {
						setLoading(mSendBtn, false);
						if (!res.ok) {
							setAlert(mAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						if (mVerifyWrap) {
							mVerifyWrap.removeAttribute('hidden');
							Array.prototype.forEach.call(mVerifyWrap.querySelectorAll('.neora-ui-otp-digit'), function (s) { s.value = ''; });
							if (mCode) { mCode.value = ''; }
							var firstSlot = mVerifyWrap.querySelector('.neora-ui-otp-digit');
							if (firstSlot) { firstSlot.focus(); }
						}
						setAlert(mAlert, res.data.message || i18n.otpSent || 'Code sent.', 'info');
					}).catch(function () {
						setLoading(mSendBtn, false);
						setAlert(mAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}

			if (mVerifyBtn) {
				mVerifyBtn.addEventListener('click', function () {
					if (!cfg.mobileVerifyOtpUrl) { return; }
					var raw = mPhone ? normalizeDigits(mPhone.value).trim() : '';
					var cty = mCountry ? mCountry.value : (cfg.defaultCountry || 'IR');
					var code = mCode ? normalizeDigits(mCode.value).replace(/\D/g, '') : '';
					var verifyPayload = { mobile: raw, country: cty, code: code };
					if (mCurrPw) {
						verifyPayload.current_password = mCurrPw.value || '';
					}
					setAlert(mAlert, '');
					setLoading(mVerifyBtn, true);
					requestJson(cfg.mobileVerifyOtpUrl, 'POST', verifyPayload, cfg.restNonce || '').then(function (res) {
						setLoading(mVerifyBtn, false);
						if (!res.ok) {
							setAlert(mAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						setAlert(mAlert, res.data.message || 'Updated.', 'success');
						toast(res.data.message, 'success');
						if (mCurrPw) { mCurrPw.value = ''; }
						if (mVerifyWrap) { mVerifyWrap.setAttribute('hidden', 'hidden'); }
						if (res.data.mobile_local || res.data.mobile_e164) {
							Array.prototype.forEach.call(document.querySelectorAll('[data-neora-account-mobile]'), function (n) {
								n.textContent = res.data.mobile_local || res.data.mobile_e164;
								n.removeAttribute('hidden');
							});
						}
					}).catch(function () {
						setLoading(mVerifyBtn, false);
						setAlert(mAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}
		}
	}

	function initSecuritySection(scope) {
		var cfg = getConfig();
		var i18n = cfg.i18n || {};

		var pwForm = scope.querySelector('[data-neora-password-form]');
		if (pwForm && pwForm.getAttribute('data-neora-bound') !== '1') {
			pwForm.setAttribute('data-neora-bound', '1');
			var pwAlert = pwForm.querySelector('[data-neora-password-alert]');
			var pwBtn = pwForm.querySelector('[type="submit"]');
			var pwSendOtpBtn = pwForm.querySelector('[data-neora-pw-send-otp]');
			var pwOtpInput = pwForm.querySelector('[name="otp_code"]');
			if (pwSendOtpBtn) {
				pwSendOtpBtn.addEventListener('click', function () {
					if (!cfg.passwordSendOtpUrl) { return; }
					setAlert(pwAlert, '');
					setLoading(pwSendOtpBtn, true);
					requestJson(cfg.passwordSendOtpUrl, 'POST', {}, cfg.restNonce || '').then(function (res) {
						setLoading(pwSendOtpBtn, false);
						if (!res.ok) {
							setAlert(pwAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						setAlert(pwAlert, res.data.message || i18n.otpSent || 'Code sent.', 'info');
						if (pwOtpInput) { pwOtpInput.focus(); }
					}).catch(function () {
						setLoading(pwSendOtpBtn, false);
						setAlert(pwAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}
			pwForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.passwordUrl) { return; }
				var curr = (pwForm.querySelector('[name="current_password"]') || {}).value || '';
				var next = (pwForm.querySelector('[name="new_password"]') || {}).value || '';
				var conf = (pwForm.querySelector('[name="confirm_password"]') || {}).value || '';
				var curOtpInput = pwForm.querySelector('[name="otp_code"]');
				var otpCode = curOtpInput ? normalizeDigits(curOtpInput.value).replace(/\D/g, '') : '';
				if (next !== conf) {
					setAlert(pwAlert, i18n.passwordMismatch || 'Passwords do not match.', 'danger');
					return;
				}
				setAlert(pwAlert, '');
				setLoading(pwBtn, true);
				requestJson(cfg.passwordUrl, 'POST', { current_password: curr, new_password: next, confirm_password: conf, otp_code: otpCode }, cfg.restNonce || '')
					.then(function (res) {
						setLoading(pwBtn, false);
						if (!res.ok) {
							setAlert(pwAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						if (res.data && res.data.rest_nonce) {
							cfg.restNonce = res.data.rest_nonce;
							if (!window.neoraAuthAccountConfig) {
								window.neoraAuthAccountConfig = cfg;
							} else {
								window.neoraAuthAccountConfig.restNonce = res.data.rest_nonce;
							}
						}
						pwForm.reset();
						if (pwForm.getAttribute('data-neora-pw-initialized') === '0') {
							pwForm.setAttribute('data-neora-pw-initialized', '1');
							var wrap = pwForm.querySelector('[data-neora-pw-verify-wrap]');
							if (wrap) {
								wrap.removeAttribute('data-neora-pw-setup-otp');
								clearEl(wrap);
								var lbl = createEl('label', 'neora-ui-label', i18n.currentPasswordLabel || 'Current Password');
								lbl.setAttribute('for', 'neora-curr-pw');
								var inp = createEl('input', 'neora-ui-input neora-ui-ltr');
								inp.setAttribute('type', 'password');
								inp.setAttribute('id', 'neora-curr-pw');
								inp.setAttribute('name', 'current_password');
								inp.setAttribute('dir', 'ltr');
								inp.setAttribute('required', 'required');
								inp.setAttribute('autocomplete', 'current-password');
								wrap.appendChild(lbl);
								wrap.appendChild(inp);
							}
							if (pwBtn) {
								pwBtn.textContent = i18n.updatePassword || 'Update Password';
							}
							var sessionsPanel = scope.querySelector('[data-neora-sessions-panel]');
							if (sessionsPanel) {
								var list = sessionsPanel.querySelector('[data-neora-session-list]');
								if (list) {
									Array.prototype.forEach.call(list.querySelectorAll('[data-neora-session-row]'), function (r) {
										if (r.getAttribute('data-neora-session-current') !== '1') {
											r.remove();
										}
									});
								}
								var othersBtn = sessionsPanel.querySelector('[data-neora-revoke-session="__others__"]');
								if (othersBtn) { othersBtn.remove(); }
							}
						}
						setAlert(pwAlert, res.data.message || 'Password updated.', 'success');
						toast(res.data.message, 'success');
					}).catch(function () {
						setLoading(pwBtn, false);
						setAlert(pwAlert, i18n.networkError || 'Network error.', 'danger');
					});
			});
		}

		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-revoke-session]'), function (btn) {
			if (btn.getAttribute('data-neora-bound') === '1') { return; }
			btn.setAttribute('data-neora-bound', '1');
			btn.addEventListener('click', function () {
				if (!cfg.sessionRevokeUrl) { return; }
				var verifier = btn.getAttribute('data-neora-revoke-session') || '';
				var allOthers = verifier === '__others__';
				setLoading(btn, true);
				requestJson(cfg.sessionRevokeUrl, 'POST', { verifier: allOthers ? '' : verifier, all_others: allOthers }, cfg.restNonce || '')
					.then(function (res) {
						setLoading(btn, false);
						if (!res.ok) {
							toast(res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						toast(res.data.message, 'success');
						var panel = scope.querySelector('[data-neora-sessions-panel]');
						var list = panel ? panel.querySelector('[data-neora-session-list]') : null;
						if (allOthers) {
							if (list) {
								Array.prototype.forEach.call(list.querySelectorAll('[data-neora-session-row]'), function (row) {
									if (row.getAttribute('data-neora-session-current') !== '1') {
										row.remove();
									}
								});
							}
							btn.remove();
						} else {
							var row = btn.closest('[data-neora-session-row]');
							if (row) { row.remove(); }
						}
						if (list && panel) {
							var remaining = list.querySelectorAll('[data-neora-session-row]');
							if (remaining.length <= 1) {
								var othersBtn = panel.querySelector('[data-neora-revoke-session="__others__"]');
								if (othersBtn) { othersBtn.remove(); }
							}
							if (!remaining.length) {
								list.remove();
								panel.appendChild(createEl('p', 'neora-account-subpanel__desc', i18n.noSessions || 'No session metadata available.'));
							}
						}
					}).catch(function () {
						setLoading(btn, false);
						toast(i18n.networkError || 'Network error.', 'danger');
					});
			});
		});

		var pkList = scope.querySelector('[data-neora-passkey-list]');
		function appendPasskeyRow(pk) {
			if (!pkList || !pk || !pk.id) { return; }
			var emptyEl = pkList.querySelector('[data-neora-passkey-empty]');
			if (emptyEl) { emptyEl.remove(); }
			var pkId = String(pk.id);
			var existing = pkList.querySelector('[data-neora-passkey-row="' + pkId.replace(/"/g, '') + '"]');
			if (existing) { return; }
			var row = createEl('div', 'neora-account-list-item');
			row.setAttribute('data-neora-passkey-row', pkId);
			var info = createEl('div');
			info.appendChild(createEl('p', 'neora-account-list-item__title', (pk.label && String(pk.label)) || 'Passkey'));
			info.appendChild(createEl('p', 'neora-account-list-item__meta neora-ui-ltr', (pk.created_at && String(pk.created_at)) || ''));
			row.appendChild(info);
			var delBtn = createEl('button', 'neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm', i18n.remove || 'Remove');
			delBtn.setAttribute('type', 'button');
			delBtn.setAttribute('data-neora-delete-passkey', pkId);
			row.appendChild(delBtn);
			if (pkList.firstChild) {
				pkList.insertBefore(row, pkList.firstChild);
			} else {
				pkList.appendChild(row);
			}
		}

		var regPkBtn = scope.querySelector('[data-neora-register-passkey]');
		if (regPkBtn && regPkBtn.getAttribute('data-neora-bound') !== '1') {
			regPkBtn.setAttribute('data-neora-bound', '1');
			var pkAlert = scope.querySelector('[data-neora-passkey-alert]');
			regPkBtn.addEventListener('click', function () {
				if (!window.PublicKeyCredential || !navigator.credentials || !cfg.passkeyRegOptsUrl || !cfg.passkeyRegVerifyUrl) {
					setAlert(pkAlert, 'Passkeys are not supported in this browser.', 'danger');
					return;
				}
				function b64uToBufSec(b64u) {
					var pad = b64u.length % 4 ? '='.repeat(4 - (b64u.length % 4)) : '';
					var bin = window.atob(b64u.replace(/-/g, '+').replace(/_/g, '/') + pad);
					var buf = new Uint8Array(bin.length);
					for (var i = 0; i < bin.length; i += 1) { buf[i] = bin.charCodeAt(i); }
					return buf.buffer;
				}
				function bufToB64uSec(buf) {
					var bytes = new Uint8Array(buf);
					var bin = '';
					for (var i = 0; i < bytes.byteLength; i += 1) { bin += String.fromCharCode(bytes[i]); }
					return window.btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
				}
				setAlert(pkAlert, '');
				setLoading(regPkBtn, true);
				requestJson(cfg.passkeyRegOptsUrl, 'POST', {}, cfg.restNonce || '')
					.then(function (res) {
						if (!res.ok || !res.data || !res.data.publicKey) { throw new Error((res.data && res.data.message) || 'Error'); }
						var chToken = res.data.challengeToken;
						var pk = res.data.publicKey;
						pk.challenge = b64uToBufSec(pk.challenge);
						pk.user.id = b64uToBufSec(pk.user.id);
						if (Array.isArray(pk.excludeCredentials)) {
							pk.excludeCredentials = pk.excludeCredentials.map(function (c) { return { type: c.type, id: b64uToBufSec(c.id) }; });
						}
						return navigator.credentials.create({ publicKey: pk }).then(function (cred) {
							return requestJson(cfg.passkeyRegVerifyUrl, 'POST', {
								challengeToken: chToken,
								label: (navigator.platform || 'Passkey'),
								credential: {
									id: cred.id,
									rawId: bufToB64uSec(cred.rawId),
									type: cred.type,
									response: {
										clientDataJSON: bufToB64uSec(cred.response.clientDataJSON),
										attestationObject: bufToB64uSec(cred.response.attestationObject),
										transports: typeof cred.response.getTransports === 'function' ? cred.response.getTransports() : []
									}
								}
							}, cfg.restNonce || '');
						});
					})
					.then(function (saveRes) {
						setLoading(regPkBtn, false);
						if (!saveRes.ok) { setAlert(pkAlert, (saveRes.data && saveRes.data.message) || 'Failed to save passkey.', 'danger'); return; }
						var msg = i18n.passkeyRegistered || 'Passkey registered successfully.';
						setAlert(pkAlert, msg, 'success');
						toast(msg, 'success');
						if (saveRes.data && saveRes.data.passkey) {
							appendPasskeyRow(saveRes.data.passkey);
						}
					}).catch(function (err) {
						setLoading(regPkBtn, false);
						setAlert(pkAlert, (err && err.message) || 'Passkey registration cancelled.', 'danger');
					});
			});
		}

		if (pkList && pkList.getAttribute('data-neora-bound') !== '1') {
			pkList.setAttribute('data-neora-bound', '1');
			pkList.addEventListener('click', function (e) {
				var btn = e.target.closest('[data-neora-delete-passkey]');
				if (!btn) { return; }
				var id = btn.getAttribute('data-neora-delete-passkey');
				if (!id || !cfg.passkeysUrl) { return; }
				setLoading(btn, true);
				requestJson(cfg.passkeysUrl + '/' + encodeURIComponent(id), 'DELETE', undefined, cfg.restNonce || '')
					.then(function (res) {
						setLoading(btn, false);
						if (!res.ok) { toast((res.data && res.data.message) || 'Error', 'danger'); return; }
						var row = btn.closest('[data-neora-passkey-row]');
						if (row) { row.remove(); }
						toast(i18n.passkeyRemoved || 'Passkey removed.', 'success');
						if (!pkList.querySelector('[data-neora-passkey-row]') && !pkList.querySelector('[data-neora-passkey-empty]')) {
							var emptyP = createEl('p', 'neora-account-subpanel__desc', i18n.noPasskeys || 'No passkeys registered yet.');
							emptyP.setAttribute('data-neora-passkey-empty', '1');
							pkList.appendChild(emptyP);
						}
					}).catch(function () { setLoading(btn, false); });
			});
		}

		var deviceList = scope.querySelector('[data-neora-device-list]');
		if (deviceList && deviceList.getAttribute('data-neora-bound') !== '1') {
			deviceList.setAttribute('data-neora-bound', '1');
			deviceList.addEventListener('click', function (e) {
				var btn = e.target.closest('[data-neora-revoke-device]');
				if (!btn) { return; }
				var devId = btn.getAttribute('data-neora-revoke-device');
				if (!devId || !cfg.deviceRevokeUrl) { return; }
				setLoading(btn, true);
				requestJson(cfg.deviceRevokeUrl, 'POST', { device_id: devId }, cfg.restNonce || '')
					.then(function (res) {
						setLoading(btn, false);
						if (!res.ok) { return; }
						var row = btn.closest('[data-neora-device-row]');
						if (row) { row.remove(); }
						if (!deviceList.querySelector('[data-neora-device-row]') && !deviceList.querySelector('[data-neora-device-empty]')) {
							var emptyDev = createEl('p', 'neora-account-subpanel__desc', i18n.noDevices || 'No trusted devices recorded yet.');
							emptyDev.setAttribute('data-neora-device-empty', '1');
							deviceList.appendChild(emptyDev);
						}
					}).catch(function () { setLoading(btn, false); });
			});
		}

		var exportBtn = scope.querySelector('[data-neora-privacy-export]');
		if (exportBtn && exportBtn.getAttribute('data-neora-bound') !== '1') {
			exportBtn.setAttribute('data-neora-bound', '1');
			var exAlert = scope.querySelector('[data-neora-privacy-alert]');
			exportBtn.addEventListener('click', function () {
				if (!cfg.privacyExportUrl) { return; }
				setAlert(exAlert, '');
				setLoading(exportBtn, true);
				requestJson(cfg.privacyExportUrl, 'POST', {}, cfg.restNonce || '').then(function (res) {
					setLoading(exportBtn, false);
					if (!res.ok) {
						setAlert(exAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					setAlert(exAlert, res.data.message || 'Export ready.', 'success');
					toast(res.data.message, 'success');
					if (res.data.export_payload) {
						var blob = new window.Blob([JSON.stringify(res.data.export_payload, null, 2)], { type: 'application/json' });
						var dlUrl = window.URL.createObjectURL(blob);
						var a = document.createElement('a');
						a.href = dlUrl;
						a.download = 'neora-personal-data.json';
						document.body.appendChild(a);
						a.click();
						document.body.removeChild(a);
						window.URL.revokeObjectURL(dlUrl);
					}
				}).catch(function () {
					setLoading(exportBtn, false);
					setAlert(exAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}
	}

	function initCommerceSections(scope) {
		var cfg = getConfig();
		var i18n = cfg.i18n || {};

		var modal = scope.querySelector('#neora-order-detail-modal') || document.getElementById('neora-order-detail-modal');
		var modalBody = modal ? modal.querySelector('[data-neora-order-detail-body]') : scope.querySelector('[data-neora-order-detail-body]');
		if (modal && window.NeoraUI && typeof window.NeoraUI.promoteModal === 'function') {
			window.NeoraUI.promoteModal(modal);
		}

		var ordersRoot = scope.querySelector('[data-neora-orders-page]');
		var currentOrderFilter = 'all';

		function buildOrderCard(o) {
			var card = createEl('article', 'neora-order-card neora-account-order');
			card.setAttribute('data-neora-order-card', String(o.id || ''));

			var head = createEl('div', 'neora-order-card__head');
			var idGroup = createEl('div', 'neora-order-card__id-group');
			var idTitle = (i18n.orderLabel || 'Order #%s').replace('%s', String(o.number || o.id || ''));
			idGroup.appendChild(createEl('p', 'neora-account-order__id', idTitle));

			var hasDate = !!(o.date && String(o.date).trim());
			var hasPayMethod = !!(o.payment_method && String(o.payment_method).trim());
			if (hasDate || hasPayMethod) {
				var metaP = createEl('p', 'neora-account-order__meta');
				if (hasDate) {
					metaP.appendChild(createEl('span', 'neora-ui-ltr', String(o.date)));
				}
				if (hasDate && hasPayMethod) {
					metaP.appendChild(document.createTextNode(' · '));
				}
				if (hasPayMethod) {
					metaP.appendChild(createEl('span', null, String(o.payment_method)));
				}
				idGroup.appendChild(metaP);
			}
			head.appendChild(idGroup);
			var variant = ['primary', 'success', 'warning', 'danger', 'neutral'].indexOf(o.status_variant) !== -1 ? o.status_variant : 'primary';
			head.appendChild(createEl('span', 'neora-ui-badge neora-ui-badge--' + variant, String(o.status_label || o.status || '')));
			card.appendChild(head);

			var preview = Array.isArray(o.preview_items) ? o.preview_items : [];
			var shownQty = 0;
			var firstTitle = '';
			if (preview.length || o.item_count) {
				var body = createEl('div', 'neora-order-card__body');
				if (preview.length) {
					var thumbs = createEl('div', 'neora-order-thumbs');
					preview.forEach(function (it, idx) {
						if (idx === 0 && it.name) {
							firstTitle = String(it.name);
						}
						shownQty += parseInt(it.qty, 10) || 1;
						if (it.image_url && isSafeActionUrl(it.image_url)) {
							var thumbWrap = createEl('span', 'neora-order-thumb');
							var thumbImg = createEl('img');
							thumbImg.setAttribute('src', it.image_url.trim());
							thumbImg.setAttribute('alt', '');
							thumbWrap.appendChild(thumbImg);
							thumbs.appendChild(thumbWrap);
						} else {
							thumbs.appendChild(createEl('span', 'neora-order-thumb neora-order-thumb--placeholder', '#'));
						}
					});
					var totalQty = Math.max(shownQty, parseInt(o.item_count, 10) || 0);
					var extraQty = Math.max(0, totalQty - shownQty);
					if (extraQty > 0) {
						thumbs.appendChild(createEl('span', 'neora-order-thumb neora-order-thumb--more neora-ui-nums', (i18n.moreItems || '+%d more').replace('%d', String(extraQty))));
					}
					body.appendChild(thumbs);
				}
				var finalQty = Math.max(shownQty, parseInt(o.item_count, 10) || 0);
				var qtyLabel = '';
				if (finalQty > 0) {
					qtyLabel = (finalQty === 1 ? (i18n.itemSingular || '%d item') : (i18n.itemPlural || '%d items')).replace('%d', String(finalQty));
				}
				var summaryText = firstTitle ? (qtyLabel ? firstTitle + ' · ' + qtyLabel : firstTitle) : qtyLabel;
				if (summaryText) {
					body.appendChild(createEl('p', 'neora-order-card__summary', summaryText));
				}
				card.appendChild(body);
			}

			var foot = createEl('div', 'neora-order-card__foot');
			var totalWrap = createEl('div', 'neora-order-card__total');
			totalWrap.appendChild(createEl('span', 'neora-order-card__total-label', i18n.total || 'Total'));
			totalWrap.appendChild(createEl('strong', 'neora-ui-nums', String(o.total_formatted || '')));
			foot.appendChild(totalWrap);

			var actions = createEl('div', 'neora-order-card__actions');
			if (o.can_pay && o.pay_url && isSafeActionUrl(o.pay_url)) {
				var payA = createEl('a', 'neora-ui-btn neora-ui-btn--primary neora-ui-btn--sm', i18n.payNow || 'Pay Now');
				payA.setAttribute('href', o.pay_url.trim());
				actions.appendChild(payA);
			}
			var viewBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm', i18n.detailsInvoice || 'Details & Invoice');
			viewBtn.setAttribute('type', 'button');
			viewBtn.setAttribute('data-neora-order-view', String(o.id || ''));
			actions.appendChild(viewBtn);

			if (o.can_reorder && o.reorder_url && isSafeActionUrl(o.reorder_url)) {
				var reorderA = createEl('a', 'neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm', i18n.orderAgain || 'Order Again');
				reorderA.setAttribute('href', o.reorder_url.trim());
				actions.appendChild(reorderA);
			}
			if (o.can_cancel) {
				var cancelBtn = createEl('button', 'neora-ui-btn neora-ui-btn--danger neora-ui-btn--sm', i18n.cancelOrder || 'Cancel Order');
				cancelBtn.setAttribute('type', 'button');
				cancelBtn.setAttribute('data-neora-order-cancel', String(o.id || ''));
				actions.appendChild(cancelBtn);
			}
			foot.appendChild(actions);
			card.appendChild(foot);
			return card;
		}

		function loadOrders(page, append) {
			if (!ordersRoot || !cfg.ordersBaseUrl) { return; }
			var list = ordersRoot.querySelector('[data-neora-order-list]');
			var moreWrap = ordersRoot.querySelector('[data-neora-orders-more-wrap]');
			var moreBtn = ordersRoot.querySelector('[data-neora-orders-load-more]');
			if (!list) { return; }
			if (moreBtn) { setLoading(moreBtn, true); }

			requestJson(cfg.ordersBaseUrl + '?status=' + encodeURIComponent(currentOrderFilter) + '&page=' + String(page) + '&per_page=10', 'GET', undefined, cfg.restNonce || '')
				.then(function (res) {
					if (moreBtn) { setLoading(moreBtn, false); }
					if (!res.ok || !res.data.orders) {
						toast((res.data && res.data.message) || i18n.unableToLoadOrders || i18n.networkError || 'Unable to load orders.', 'danger');
						return;
					}
					var d = res.data.orders;
					if (!append) {
						clearEl(list);
					}
					var items = Array.isArray(d.items) ? d.items : [];
					if (!items.length && !append) {
						var empty = createEl('div', 'neora-ui-empty');
						empty.appendChild(createEl('p', 'neora-ui-empty__desc', i18n.noFilteredOrders || 'No orders match this filter.'));
						list.appendChild(empty);
					} else {
						items.forEach(function (o) {
							list.appendChild(buildOrderCard(o));
						});
					}

					ordersRoot.setAttribute('data-neora-order-page', String(d.page || page));
					var totalEl = ordersRoot.querySelector('[data-neora-order-total]');
					if (totalEl) {
						totalEl.textContent = (i18n.ordersCount || '%d order(s)').replace('%d', String(d.total || 0));
					}
					if (d.counts) {
						Array.prototype.forEach.call(ordersRoot.querySelectorAll('[data-neora-order-count]'), function (badge) {
							var k = badge.getAttribute('data-neora-order-count');
							if (k && Object.prototype.hasOwnProperty.call(d.counts, k)) {
								badge.textContent = String(d.counts[k]);
							}
						});
					}
					if (moreWrap) {
						if (Number(d.page || page) >= Number(d.pages || 0)) {
							moreWrap.setAttribute('hidden', 'hidden');
						} else {
							moreWrap.removeAttribute('hidden');
						}
					}
				}).catch(function () {
					if (moreBtn) { setLoading(moreBtn, false); }
					toast(i18n.networkError || 'Network error.', 'danger');
				});
		}

		function openOrderInvoiceModal(orderId, triggerBtn) {
			if (!orderId || !cfg.ordersBaseUrl || !modal || !modalBody) { return; }
			if (triggerBtn) { setLoading(triggerBtn, true); }
			requestJson(cfg.ordersBaseUrl + '/' + encodeURIComponent(orderId), 'GET', undefined, cfg.restNonce || '')
				.then(function (res) {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					if (!res.ok || !res.data.order) {
						toast((res.data && res.data.message) || i18n.networkError || 'Failed to load order.', 'danger');
						return;
					}
					var o = res.data.order;
					var orderMeta = String(o.date || '').trim();
					var paymentLabel = String(o.payment_method || '').trim();
					if (paymentLabel) {
						orderMeta += (orderMeta ? ' · ' : '') + paymentLabel;
					}
					if (o.transaction_id) {
						orderMeta += (orderMeta ? ' (' + String(o.transaction_id) + ')' : String(o.transaction_id));
					}

					var headerTitle = (o.brand_name ? String(o.brand_name) + ' — ' : '') + '#' + String(o.number || o.id || '');
					var statusVar = ['primary', 'success', 'warning', 'danger', 'neutral'].indexOf(o.status_variant) !== -1 ? o.status_variant : 'primary';
					setModalHeader(modal, headerTitle, orderMeta, o.status_label || o.status || '', statusVar);

					clearEl(modalBody);
					var box = createEl('div', 'neora-invoice-box');

					if (Array.isArray(o.status_timeline) && o.status_timeline.length) {
						var timeline = createEl('ol', 'neora-order-timeline');
						timeline.setAttribute('aria-label', i18n.orderTimeline || 'Order Status Timeline');
						o.status_timeline.forEach(function (step) {
							var cls = 'neora-order-timeline__step';
							if (step.state === 'danger') { cls += ' is-danger'; }
							else if (step.done) { cls += ' is-done'; }
							else if (step.active) { cls += ' is-active'; }
							var li = createEl('li', cls);
							var dot = createEl('span', 'neora-order-timeline__dot', step.state === 'danger' ? '!' : (step.done ? '✓' : '•'));
							li.appendChild(dot);
							li.appendChild(createEl('span', null, String(step.label || '')));
							timeline.appendChild(li);
						});
						box.appendChild(timeline);
					}

					if (Array.isArray(o.tracking) && o.tracking.length) {
						var trPanel = createEl('div', 'neora-invoice-panel neora-order-tracking');
						trPanel.appendChild(createEl('h4', 'neora-invoice-panel__title', i18n.shippingTracking || 'Shipping Tracking'));
						o.tracking.forEach(function (t) {
							var rowP = createEl('p');
							var txt = String(t.label || i18n.trackShipment || 'Track Shipment');
							if (t.code) {
								txt += ' · ' + String(t.code);
							}
							if (t.url && isSafeActionUrl(t.url)) {
								var tLink = createEl('a', null, txt);
								tLink.setAttribute('href', t.url.trim());
								tLink.setAttribute('target', '_blank');
								tLink.setAttribute('rel', 'noopener noreferrer');
								rowP.appendChild(tLink);
							} else {
								rowP.textContent = txt;
							}
							trPanel.appendChild(rowP);
						});
						box.appendChild(trPanel);
					}

					if (Array.isArray(o.refunds) && o.refunds.length) {
						var refundAlert = createEl('div', 'neora-ui-alert neora-ui-alert--warning');
						var refundWrap = createEl('div');
						refundWrap.appendChild(createEl('p', 'neora-ui-alert__message', o.refund_summary || ''));
						var rList = createEl('ul');
						o.refunds.forEach(function (rf) {
							var rTxt = String(rf.amount_formatted || rf.amount || '');
							if (rf.reason) {
								rTxt += (rTxt ? ' — ' : '') + String(rf.reason);
							}
							rList.appendChild(createEl('li', null, rTxt));
						});
						refundWrap.appendChild(rList);
						refundAlert.appendChild(refundWrap);
						box.appendChild(refundAlert);
					}

					var tableWrap = createEl('div', 'neora-account-table-wrap');
					var table = createEl('table', 'neora-account-table');
					var thead = createEl('thead');
					var headRow = createEl('tr');
					headRow.appendChild(createEl('th', null, i18n.item || 'Item'));
					headRow.appendChild(createEl('th', null, i18n.qty || 'Qty'));
					headRow.appendChild(createEl('th', null, i18n.total || 'Total'));
					thead.appendChild(headRow);
					table.appendChild(thead);

					var tbody = createEl('tbody');
					(o.items || []).forEach(function (it) {
						var tr = createEl('tr');
						var itemCell = createEl('td');
						var prodWrap = createEl('div', 'neora-invoice-product');
						if (it.image_url && isSafeActionUrl(it.image_url)) {
							var img = createEl('img', 'neora-invoice-product-image');
							img.setAttribute('src', it.image_url.trim());
							img.setAttribute('alt', '');
							prodWrap.appendChild(img);
						}
						var metaCol = createEl('div', 'neora-invoice-product__meta');
						if (it.product_url && isSafeActionUrl(it.product_url)) {
							var link = createEl('a', null, it.name || '');
							link.setAttribute('href', it.product_url.trim());
							metaCol.appendChild(link);
						} else {
							metaCol.appendChild(createEl('span', null, it.name || ''));
						}
						if (it.sku) {
							metaCol.appendChild(createEl('small', 'neora-ui-ltr', (i18n.sku || 'SKU:') + ' ' + String(it.sku)));
						}
						if (it.variation) {
							metaCol.appendChild(createEl('small', null, String(it.variation)));
						}
						prodWrap.appendChild(metaCol);
						itemCell.appendChild(prodWrap);
						tr.appendChild(itemCell);
						tr.appendChild(createEl('td', 'neora-ui-nums', String(it.qty != null ? it.qty : 1)));
						tr.appendChild(createEl('td', 'neora-ui-nums', String(it.total_formatted || '')));
						tbody.appendChild(tr);
					});
					table.appendChild(tbody);
					tableWrap.appendChild(table);
					box.appendChild(tableWrap);

					var grid = createEl('div', 'neora-invoice-grid');
					if (o.billing_address || o.customer_email || o.customer_phone) {
						var billPanel = createEl('div', 'neora-invoice-panel');
						billPanel.appendChild(createEl('h4', 'neora-invoice-panel__title', i18n.billingAddress || 'Billing Address'));
						if (o.billing_address) {
							billPanel.appendChild(createEl('p', null, String(o.billing_address)));
						}
						var contactBits = [o.customer_email, o.customer_phone].filter(Boolean);
						if (contactBits.length) {
							billPanel.appendChild(createEl('p', 'neora-ui-ltr', contactBits.join(' · ')));
						}
						grid.appendChild(billPanel);
					}
					if (o.shipping_address) {
						var shipPanel = createEl('div', 'neora-invoice-panel');
						shipPanel.appendChild(createEl('h4', 'neora-invoice-panel__title', i18n.shippingAddress || 'Shipping Address'));
						shipPanel.appendChild(createEl('p', null, String(o.shipping_address)));
						grid.appendChild(shipPanel);
					}

					var totalsPanel = createEl('div', 'neora-invoice-panel neora-invoice-breakdown');
					totalsPanel.appendChild(createEl('h4', 'neora-invoice-panel__title', i18n.financialSummary || 'Financial Summary'));
					function addTotalRow(label, val, isFinal) {
						var row = createEl('div', 'neora-invoice-row' + (isFinal ? ' neora-invoice-row--total' : ''));
						row.appendChild(createEl('span', null, label));
						row.appendChild(createEl('span', 'neora-ui-nums', val));
						totalsPanel.appendChild(row);
					}
					if (o.subtotal_formatted) {
						addTotalRow(i18n.subtotal || 'Subtotal', String(o.subtotal_formatted), false);
					}
					if (Number(o.discount_total || 0) > 0 && o.discount_formatted) {
						var discLbl = i18n.discount || 'Discount';
						if (Array.isArray(o.coupon_codes) && o.coupon_codes.length) {
							discLbl += ' (' + o.coupon_codes.join(', ') + ')';
						}
						addTotalRow(discLbl, '-' + String(o.discount_formatted), false);
					}
					if (o.shipping_formatted && (Number(o.shipping_total || 0) > 0 || o.shipping_method)) {
						var shipLbl = i18n.shipping || 'Shipping';
						if (o.shipping_method) {
							shipLbl += ' (' + String(o.shipping_method) + ')';
						}
						addTotalRow(shipLbl, String(o.shipping_formatted), false);
					}
					if (Number(o.tax_total || 0) > 0 && o.tax_formatted) {
						addTotalRow(i18n.tax || 'Tax', String(o.tax_formatted), false);
					}
					addTotalRow(i18n.total || 'Total', String(o.total_formatted || ''), true);
					grid.appendChild(totalsPanel);
					box.appendChild(grid);

					if (Array.isArray(o.customer_notes) && o.customer_notes.length) {
						var notesPanel = createEl('div', 'neora-invoice-panel neora-order-notes');
						notesPanel.appendChild(createEl('h4', 'neora-invoice-panel__title', i18n.orderUpdates || 'Order Updates'));
						o.customer_notes.forEach(function (note) {
							var np = createEl('p', null, String(note.content || '') + (note.date ? ' (' + String(note.date) + ')' : ''));
							notesPanel.appendChild(np);
						});
						box.appendChild(notesPanel);
					}

					if (Array.isArray(o.downloads) && o.downloads.length) {
						var dlPanel = createEl('div', 'neora-invoice-panel neora-order-downloads neora-no-print');
						dlPanel.appendChild(createEl('h4', 'neora-invoice-panel__title', i18n.downloads || 'Downloadable Files'));
						o.downloads.forEach(function (dl) {
							if (!dl.url || !isSafeActionUrl(dl.url)) { return; }
							var dlRow = createEl('div', 'neora-invoice-row');
							dlRow.appendChild(createEl('span', null, String(dl.name || dl.product || '')));
							var dlBtn = createEl('a', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm', i18n.download || 'Download');
							dlBtn.setAttribute('href', dl.url.trim());
							dlRow.appendChild(dlBtn);
							dlPanel.appendChild(dlRow);
						});
						box.appendChild(dlPanel);
					}

					var footer = createEl('div', 'neora-account-meta-row neora-auth-meta-row neora-no-print');
					footer.appendChild(createEl('strong', 'neora-ui-nums', (i18n.total || 'Total') + ': ' + String(o.total_formatted || '')));
					var actionGroup = createEl('div', 'neora-order-card__actions');

					if (o.can_pay && o.pay_url && isSafeActionUrl(o.pay_url)) {
						var mPay = createEl('a', 'neora-ui-btn neora-ui-btn--primary neora-ui-btn--sm', i18n.payNow || 'Pay Now');
						mPay.setAttribute('href', o.pay_url.trim());
						actionGroup.appendChild(mPay);
					}
					if (o.can_reorder && o.reorder_url && isSafeActionUrl(o.reorder_url)) {
						var mReorder = createEl('a', 'neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm', i18n.orderAgain || 'Order Again');
						mReorder.setAttribute('href', o.reorder_url.trim());
						actionGroup.appendChild(mReorder);
					}
					if (o.can_cancel) {
						var mCancel = createEl('button', 'neora-ui-btn neora-ui-btn--danger neora-ui-btn--sm', i18n.cancelOrder || 'Cancel Order');
						mCancel.setAttribute('type', 'button');
						mCancel.setAttribute('data-neora-order-cancel', String(o.id || ''));
						actionGroup.appendChild(mCancel);
					}

					var printBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm', i18n.printInvoice || 'Print Invoice');
					printBtn.setAttribute('type', 'button');
					printBtn.addEventListener('click', function () {
						document.body.classList.add('neora-printing-invoice');
						var cleanupPrint = function () {
							document.body.classList.remove('neora-printing-invoice');
							window.removeEventListener('afterprint', cleanupPrint);
						};
						window.addEventListener('afterprint', cleanupPrint);
						window.print();
						window.setTimeout(cleanupPrint, 1000);
					});
					actionGroup.appendChild(printBtn);
					footer.appendChild(actionGroup);
					box.appendChild(footer);

					modalBody.appendChild(box);
					if (window.NeoraUI && typeof window.NeoraUI.openModal === 'function') {
						window.NeoraUI.openModal(modal);
					}
				}).catch(function () {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					toast(i18n.networkError || 'Network error.', 'danger');
				});
		}

		var confirmModal = scope.querySelector('#neora-confirm-modal') || document.getElementById('neora-confirm-modal');
		if (confirmModal && window.NeoraUI && typeof window.NeoraUI.promoteModal === 'function') {
			window.NeoraUI.promoteModal(confirmModal);
		}
		var pendingCancelAction = null;
		if (confirmModal && confirmModal.getAttribute('data-neora-confirm-bound') !== '1') {
			confirmModal.setAttribute('data-neora-confirm-bound', '1');
			var acceptBtn = confirmModal.querySelector('[data-neora-confirm-accept]');
			if (acceptBtn) {
				acceptBtn.addEventListener('click', function () {
					var action = pendingCancelAction;
					pendingCancelAction = null;
					if (window.NeoraUI && typeof window.NeoraUI.closeModal === 'function') {
						window.NeoraUI.closeModal(confirmModal);
					}
					if (typeof action === 'function') {
						action();
					}
				});
			}
		}

		function executeOrderCancel(orderId, triggerBtn) {
			if (triggerBtn) { setLoading(triggerBtn, true); }
			requestJson(cfg.ordersBaseUrl + '/' + encodeURIComponent(orderId) + '/cancel', 'POST', {}, cfg.restNonce || '')
				.then(function (res) {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					if (!res.ok) {
						toast((res.data && res.data.message) || i18n.networkError || 'Unable to cancel order.', 'danger');
						return;
					}
					toast((res.data && res.data.message) || i18n.orderCancelled || 'Order cancelled successfully.', 'success');
					if (modal && !modal.hasAttribute('hidden') && window.NeoraUI && typeof window.NeoraUI.closeModal === 'function') {
						window.NeoraUI.closeModal(modal);
					}
					loadOrders(1, false);
				}).catch(function () {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					toast(i18n.networkError || 'Network error.', 'danger');
				});
		}

		function handleOrderCancel(orderId, triggerBtn) {
			if (!orderId || !cfg.ordersBaseUrl) { return; }
			var confirmText = i18n.confirmCancelOrder || 'Are you sure you want to cancel this order?';
			if (confirmModal && window.NeoraUI && typeof window.NeoraUI.confirm === 'function') {
				window.NeoraUI.confirm({
					modal: confirmModal,
					message: confirmText,
					confirmLabel: i18n.cancelOrder || 'Cancel Order',
					triggerEl: triggerBtn
				}).then(function (confirmed) {
					if (confirmed) {
						executeOrderCancel(orderId, triggerBtn);
					}
				});
				return;
			}
			if (confirmModal && window.NeoraUI && typeof window.NeoraUI.openModal === 'function') {
				var msgEl = confirmModal.querySelector('[data-neora-confirm-message]');
				if (msgEl) { msgEl.textContent = confirmText; }
				pendingCancelAction = function () {
					executeOrderCancel(orderId, triggerBtn);
				};
				window.NeoraUI.openModal(confirmModal, triggerBtn);
				return;
			}
			executeOrderCancel(orderId, triggerBtn);
		}

		if (ordersRoot && ordersRoot.getAttribute('data-neora-orders-bound') !== '1') {
			ordersRoot.setAttribute('data-neora-orders-bound', '1');
			ordersRoot.addEventListener('click', function (e) {
				var filterBtn = e.target.closest('[data-neora-order-filter]');
				if (filterBtn) {
					currentOrderFilter = filterBtn.getAttribute('data-neora-order-filter') || 'all';
					Array.prototype.forEach.call(ordersRoot.querySelectorAll('[data-neora-order-filter]'), function (b) {
						var active = b === filterBtn;
						b.classList.toggle('is-active', active);
						b.setAttribute('aria-selected', active ? 'true' : 'false');
					});
					loadOrders(1, false);
					return;
				}
				var moreBtn = e.target.closest('[data-neora-orders-load-more]');
				if (moreBtn) {
					var curPage = parseInt(ordersRoot.getAttribute('data-neora-order-page') || '1', 10) || 1;
					loadOrders(curPage + 1, true);
					return;
				}
				var viewBtn = e.target.closest('[data-neora-order-view]');
				if (viewBtn) {
					openOrderInvoiceModal(viewBtn.getAttribute('data-neora-order-view'), viewBtn);
					return;
				}
				var cancelBtn = e.target.closest('[data-neora-order-cancel]');
				if (cancelBtn) {
					handleOrderCancel(cancelBtn.getAttribute('data-neora-order-cancel'), cancelBtn);
				}
			});

			var autoOrderId = ordersRoot.getAttribute('data-neora-auto-order');
			if (autoOrderId && /^\d+$/.test(autoOrderId)) {
				openOrderInvoiceModal(autoOrderId, null);
			}
		}

		if (modalBody && modalBody.getAttribute('data-neora-cancel-bound') !== '1') {
			modalBody.setAttribute('data-neora-cancel-bound', '1');
			modalBody.addEventListener('click', function (e) {
				var cBtn = e.target.closest('[data-neora-order-cancel]');
				if (cBtn) {
					handleOrderCancel(cBtn.getAttribute('data-neora-order-cancel'), cBtn);
				}
			});
		}

		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-order-view]'), function (btn) {
			if (ordersRoot && ordersRoot.contains(btn)) { return; }
			if (btn.getAttribute('data-neora-bound') === '1') { return; }
			btn.setAttribute('data-neora-bound', '1');
			btn.addEventListener('click', function () {
				openOrderInvoiceModal(btn.getAttribute('data-neora-order-view'), btn);
			});
		});

		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-address-form]'), function (form) {
			if (form.getAttribute('data-neora-bound') === '1') { return; }
			form.setAttribute('data-neora-bound', '1');
			var addrAlert = form.querySelector('[data-neora-address-alert]');
			var btn = form.querySelector('[type="submit"]');
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.addressesUrl) { return; }
				var type = form.getAttribute('data-neora-address-form') || 'billing';
				var payload = { type: type };
				Array.prototype.forEach.call(form.querySelectorAll('input[name], select[name]'), function (el) {
					payload[el.name] = el.value;
				});
				setAlert(addrAlert, '');
				setLoading(btn, true);
				requestJson(cfg.addressesUrl, 'POST', payload, cfg.restNonce || '').then(function (res) {
					setLoading(btn, false);
					if (!res.ok) {
						setAlert(addrAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					setAlert(addrAlert, res.data.message || 'Address saved.', 'success');
					toast(res.data.message, 'success');
				}).catch(function () {
					setLoading(btn, false);
					setAlert(addrAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		});
	}

	function initNotificationsAndSupport(scope) {
		var cfg = getConfig();
		var i18n = cfg.i18n || {};

		function syncUnreadBadge(unread) {
			var navBadges = document.querySelectorAll('.neora-account-nav__badge');
			if (typeof unread !== 'number') { return; }
			Array.prototype.forEach.call(navBadges, function (badge) {
				if (unread <= 0) {
					badge.remove();
				} else {
					badge.textContent = String(unread);
				}
			});
		}

		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-notif-read]'), function (btn) {
			if (btn.getAttribute('data-neora-bound') === '1') { return; }
			btn.setAttribute('data-neora-bound', '1');
			btn.addEventListener('click', function () {
				if (!cfg.notificationsReadUrl) { return; }
				var nid = btn.getAttribute('data-neora-notif-read') || '';
				setLoading(btn, true);
				requestJson(cfg.notificationsReadUrl, 'POST', { notification_id: nid === 'all' ? '' : nid }, cfg.restNonce || '')
					.then(function (res) {
						setLoading(btn, false);
						if (!res.ok) { return; }
						if (nid === 'all') {
							Array.prototype.forEach.call(scope.querySelectorAll('.neora-account-list-item.is-unread'), function (row) {
								row.classList.remove('is-unread');
							});
							Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-notif-read]'), function (b) {
								b.remove();
							});
						} else {
							var row = btn.closest('.neora-account-list-item');
							if (row) { row.classList.remove('is-unread'); }
							btn.remove();
						}
						syncUnreadBadge(res.data && typeof res.data.unread === 'number' ? res.data.unread : undefined);
						toast(res.data.message, 'success');
					}).catch(function () { setLoading(btn, false); });
			});
		});

		var prefsForm = scope.querySelector('[data-neora-notif-prefs-form]');
		if (prefsForm && prefsForm.getAttribute('data-neora-bound') !== '1') {
			prefsForm.setAttribute('data-neora-bound', '1');
			var npAlert = prefsForm.querySelector('[data-neora-notif-prefs-alert]');
			var npBtn = prefsForm.querySelector('[type="submit"]');
			prefsForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.notificationsPrefsUrl) { return; }
				var payload = {};
				Array.prototype.forEach.call(prefsForm.querySelectorAll('input[type="checkbox"][name]'), function (cb) {
					payload[cb.name] = !!cb.checked;
				});
				setAlert(npAlert, '');
				setLoading(npBtn, true);
				requestJson(cfg.notificationsPrefsUrl, 'POST', payload, cfg.restNonce || '').then(function (res) {
					setLoading(npBtn, false);
					if (!res.ok) {
						setAlert(npAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					setAlert(npAlert, res.data.message || 'Preferences saved.', 'success');
					toast(res.data.message, 'success');
				}).catch(function () {
					setLoading(npBtn, false);
					setAlert(npAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}

		var ticketsPanel = scope.querySelector('[data-neora-tickets-panel]');
		var ticketList = ticketsPanel ? ticketsPanel.querySelector('[data-neora-ticket-list]') : scope.querySelector('[data-neora-ticket-list]');
		var ticketsEmpty = ticketsPanel ? ticketsPanel.querySelector('[data-neora-tickets-empty]') : scope.querySelector('[data-neora-tickets-empty]');
		var ticketsMoreWrap = ticketsPanel ? ticketsPanel.querySelector('[data-neora-tickets-more-wrap]') : scope.querySelector('[data-neora-tickets-more-wrap]');
		var ticketsMoreBtn = ticketsPanel ? ticketsPanel.querySelector('[data-neora-tickets-load-more]') : scope.querySelector('[data-neora-tickets-load-more]');
		var ticketCatFilter = ticketsPanel ? ticketsPanel.querySelector('[data-neora-ticket-filter-cat]') : null;
		var ticketSearchInput = ticketsPanel ? ticketsPanel.querySelector('[data-neora-ticket-search]') : null;
		var ticketScopeTabs = ticketsPanel ? ticketsPanel.querySelector('[data-neora-ticket-scope-tabs]') : null;
		var ticketStatusFilters = ticketsPanel ? ticketsPanel.querySelector('[data-neora-ticket-status-filters]') : null;
		var maxTicketFiles = parseInt(cfg.maxAttachments || 3, 10) || 3;
		var maxTicketFileBytes = parseInt(cfg.maxAttachmentBytes || (5 * 1024 * 1024), 10) || (5 * 1024 * 1024);
		var allowedTicketExts = ['jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif', 'pdf', 'txt', 'csv', 'zip'];
		var ticketFilterState = {
			scope: ticketsPanel ? (ticketsPanel.getAttribute('data-neora-tickets-scope') || 'mine') : 'mine',
			status: ticketsPanel ? (ticketsPanel.getAttribute('data-neora-tickets-status') || 'all') : 'all',
			category: ticketCatFilter ? (ticketCatFilter.value || '') : '',
			search: ticketSearchInput ? (ticketSearchInput.value || '') : '',
			page: ticketsPanel ? (parseInt(ticketsPanel.getAttribute('data-neora-tickets-page') || '1', 10) || 1) : 1
		};

		function withRestNonce(url) {
			if (!url) { return '#'; }
			if (!cfg.restNonce) { return url; }
			return url + (url.indexOf('?') === -1 ? '?' : '&') + '_wpnonce=' + encodeURIComponent(cfg.restNonce);
		}

		function formatBytesLabel(bytes) {
			var b = Number(bytes || 0);
			if (b >= 1048576) { return (b / 1048576).toFixed(1) + ' MB'; }
			if (b >= 1024) { return String(Math.max(1, Math.round(b / 1024))) + ' KB'; }
			return String(Math.max(0, b)) + ' B';
		}

		function validatePendingFiles(files) {
			if (files.length > maxTicketFiles) {
				return i18n.tooManyFiles || ('You can attach up to ' + maxTicketFiles + ' files per message.');
			}
			for (var i = 0; i < files.length; i++) {
				var file = files[i];
				if (file.size > maxTicketFileBytes) {
					return i18n.fileTooLarge || 'Each attached file must be 5 MB or smaller.';
				}
				var ext = (String(file.name || '').split('.').pop() || '').toLowerCase();
				if (allowedTicketExts.indexOf(ext) === -1) {
					return i18n.invalidFileType || 'Invalid attachment type.';
				}
			}
			return '';
		}

		function renderPendingFileChips(container, files, onRemove) {
			if (!container) { return; }
			clearEl(container);
			if (!files.length) {
				container.setAttribute('hidden', 'hidden');
				return;
			}
			files.forEach(function (file, idx) {
				var chip = createEl('span', 'neora-ticket-file-chip');
				chip.appendChild(createEl('span', null, String(file.name || '') + ' (' + formatBytesLabel(file.size) + ')'));
				var rm = createEl('button', 'neora-ticket-file-chip__remove', '×');
				rm.setAttribute('type', 'button');
				rm.setAttribute('aria-label', i18n.removeFile || 'Remove');
				rm.addEventListener('click', function () {
					onRemove(idx);
				});
				chip.appendChild(rm);
				container.appendChild(chip);
			});
			container.removeAttribute('hidden');
		}

		function bindAttachmentPicker(fileInput, chipsWrap, onError) {
			var selectedFiles = [];
			function syncInput() {
				if (typeof DataTransfer === 'function' && fileInput) {
					try {
						var dt = new DataTransfer();
						selectedFiles.forEach(function (f) { dt.items.add(f); });
						fileInput.files = dt.files;
					} catch (err) {
						/* fallback: we still read selectedFiles array directly */
					}
				}
			}
			function redraw() {
				syncFileInputLabel(fileInput, selectedFiles);
				renderPendingFileChips(chipsWrap, selectedFiles, function (rmIdx) {
					selectedFiles.splice(rmIdx, 1);
					syncInput();
					redraw();
				});
			}
			if (fileInput) {
				fileInput.addEventListener('change', function () {
					var picked = Array.prototype.slice.call(fileInput.files || []);
					if (!picked.length) { return; }
					var candidate = selectedFiles.concat(picked);
					var err = validatePendingFiles(candidate);
					if (err) {
						if (typeof onError === 'function') { onError(err); }
						syncInput();
						return;
					}
					selectedFiles = candidate;
					if (typeof onError === 'function') { onError(''); }
					syncInput();
					redraw();
				});
			}
			return {
				getFiles: function () { return selectedFiles.slice(); },
				clear: function () {
					selectedFiles = [];
					if (fileInput) { fileInput.value = ''; }
					redraw();
				}
			};
		}

		function buildTicketRow(tk) {
			var safeId = String(parseInt(tk && tk.id, 10) || '');
			var statusVar = tk.status === 'closed' ? 'neutral' : (tk.status === 'answered' ? 'success' : 'primary');
			var row = createEl('div', 'neora-account-list-item');
			row.setAttribute('data-neora-ticket-row', safeId);
			var left = createEl('div');
			left.appendChild(createEl('p', 'neora-account-list-item__title', '#' + safeId + ' — ' + String(tk.subject || '')));
			var meta = createEl('p', 'neora-account-list-item__meta');
			var metaParts = [String(tk.category_label || ''), String(tk.priority_label || '')];
			if (ticketFilterState.scope === 'all' && tk.author) {
				metaParts.unshift(String(tk.author));
			}
			if (Number(tk.attachment_count || 0) > 0) {
				metaParts.push(String(tk.attachment_count) + ' ' + (i18n.attachmentsLabel || 'Files'));
			}
			meta.appendChild(document.createTextNode(metaParts.filter(Boolean).join(' · ') + ' · '));
			meta.appendChild(createEl('span', 'neora-ui-ltr', String(tk.last_reply_at || tk.date || '')));
			left.appendChild(meta);
			row.appendChild(left);
			var right = createEl('div', 'neora-account-order__end');
			var badge = createEl('span', 'neora-ui-badge neora-ui-badge--' + statusVar, String(tk.status_label || tk.status || ''));
			badge.setAttribute('data-neora-ticket-status-badge', safeId);
			right.appendChild(badge);
			var openBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm', i18n.viewThread || 'View Thread');
			openBtn.setAttribute('type', 'button');
			openBtn.setAttribute('data-neora-ticket-open', safeId);
			right.appendChild(openBtn);
			row.appendChild(right);
			return row;
		}

		function syncTicketRowInList(tk) {
			if (!tk || !tk.id) { return; }
			var safeId = String(parseInt(tk.id, 10) || '');
			var existingRow = scope.querySelector('[data-neora-ticket-row="' + safeId + '"]');
			if (existingRow && existingRow.parentNode) {
				existingRow.parentNode.replaceChild(buildTicketRow(tk), existingRow);
			}
		}

		function updateTicketCounts(counts) {
			if (!counts || !ticketsPanel) { return; }
			Object.keys(counts).forEach(function (k) {
				Array.prototype.forEach.call(ticketsPanel.querySelectorAll('[data-neora-ticket-count="' + k + '"]'), function (el) {
					el.textContent = String(counts[k] != null ? counts[k] : 0);
				});
			});
		}

		function refreshTicketList(append, triggerEl) {
			if (!cfg.ticketsBaseUrl || !ticketsPanel || !ticketList) { return; }
			var targetPage = append ? (ticketFilterState.page + 1) : 1;
			var params = new URLSearchParams();
			params.set('page', String(targetPage));
			params.set('per_page', '15');
			params.set('scope', ticketFilterState.scope || 'mine');
			if (ticketFilterState.status && ticketFilterState.status !== 'all') {
				params.set('status', ticketFilterState.status);
			}
			if (ticketFilterState.category) {
				params.set('category', ticketFilterState.category);
			}
			if (ticketFilterState.search) {
				params.set('search', ticketFilterState.search);
			}
			if (triggerEl) { setLoading(triggerEl, true); }
			requestJson(cfg.ticketsBaseUrl + '?' + params.toString(), 'GET', undefined, cfg.restNonce || '')
				.then(function (res) {
					if (triggerEl) { setLoading(triggerEl, false); }
					if (!res.ok || !res.data.tickets) {
						toast((res.data && res.data.message) || i18n.networkError || 'Error', 'danger');
						return;
					}
					var d = res.data.tickets;
					var items = Array.isArray(d.items) ? d.items : [];
					if (!append) {
						clearEl(ticketList);
					}
					items.forEach(function (item) {
						ticketList.appendChild(buildTicketRow(item));
					});
					updateTicketCounts(d.counts);
					ticketFilterState.page = parseInt(d.page || targetPage, 10) || targetPage;
					ticketsPanel.setAttribute('data-neora-tickets-page', String(ticketFilterState.page));
					ticketsPanel.setAttribute('data-neora-tickets-scope', ticketFilterState.scope);
					ticketsPanel.setAttribute('data-neora-tickets-status', ticketFilterState.status);
					if (ticketList.children.length > 0) {
						ticketList.removeAttribute('hidden');
						if (ticketsEmpty) { ticketsEmpty.setAttribute('hidden', 'hidden'); }
					} else {
						ticketList.setAttribute('hidden', 'hidden');
						if (ticketsEmpty) {
							var emptyTitle = ticketsEmpty.querySelector('.neora-ui-empty-state__title');
							if (emptyTitle && (ticketFilterState.status !== 'all' || ticketFilterState.category || ticketFilterState.search)) {
								emptyTitle.textContent = i18n.noMatchingTickets || 'No support tickets match the selected filters.';
							}
							ticketsEmpty.removeAttribute('hidden');
						}
					}
					if (ticketsMoreWrap) {
						if (Number(d.page || targetPage) >= Number(d.pages || 0)) {
							ticketsMoreWrap.setAttribute('hidden', 'hidden');
						} else {
							ticketsMoreWrap.removeAttribute('hidden');
						}
					}
				}).catch(function () {
					if (triggerEl) { setLoading(triggerEl, false); }
					toast(i18n.networkError || 'Network error.', 'danger');
				});
		}

		var ticketForm = scope.querySelector('[data-neora-ticket-form]');
		if (ticketForm && ticketForm.getAttribute('data-neora-bound') !== '1') {
			ticketForm.setAttribute('data-neora-bound', '1');
			var tAlert = ticketForm.querySelector('[data-neora-ticket-alert]');
			var tBtn = ticketForm.querySelector('[type="submit"]');
			var tFileInput = ticketForm.querySelector('[data-neora-ticket-files-input]');
			var tFileChips = ticketForm.querySelector('[data-neora-ticket-files]');
			var createPicker = bindAttachmentPicker(tFileInput, tFileChips, function (msg) {
				setAlert(tAlert, msg, msg ? 'danger' : '');
			});
			ticketForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.ticketsBaseUrl) { return; }
				var pendingFiles = createPicker.getFiles();
				var fileErr = validatePendingFiles(pendingFiles);
				if (fileErr) {
					setAlert(tAlert, fileErr, 'danger');
					return;
				}
				setAlert(tAlert, '');
				setLoading(tBtn, true);
				var fd = new FormData();
				fd.append('subject', (ticketForm.querySelector('[name="subject"]') || {}).value || '');
				fd.append('category', (ticketForm.querySelector('[name="category"]') || {}).value || 'general');
				fd.append('priority', (ticketForm.querySelector('[name="priority"]') || {}).value || 'normal');
				fd.append('message', (ticketForm.querySelector('[name="message"]') || {}).value || '');
				pendingFiles.forEach(function (f) {
					fd.append('attachments[]', f, f.name);
				});
				postFormData(cfg.ticketsBaseUrl, fd, cfg.restNonce || '').then(function (res) {
					setLoading(tBtn, false);
					if (!res.ok) {
						setAlert(tAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					ticketForm.reset();
					createPicker.clear();
					setAlert(tAlert, res.data.message || 'Submitted.', 'success');
					toast(res.data.message, 'success');
					refreshTicketList(false);
				}).catch(function () {
					setLoading(tBtn, false);
					setAlert(tAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}

		if (ticketScopeTabs && ticketScopeTabs.getAttribute('data-neora-bound') !== '1') {
			ticketScopeTabs.setAttribute('data-neora-bound', '1');
			ticketScopeTabs.addEventListener('click', function (e) {
				var btn = e.target.closest('[data-neora-ticket-scope]');
				if (!btn) { return; }
				var nextScope = btn.getAttribute('data-neora-ticket-scope') || 'mine';
				Array.prototype.forEach.call(ticketScopeTabs.querySelectorAll('[data-neora-ticket-scope]'), function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				ticketFilterState.scope = nextScope;
				refreshTicketList(false, btn);
			});
		}

		if (ticketStatusFilters && ticketStatusFilters.getAttribute('data-neora-bound') !== '1') {
			ticketStatusFilters.setAttribute('data-neora-bound', '1');
			ticketStatusFilters.addEventListener('click', function (e) {
				var btn = e.target.closest('[data-neora-ticket-filter-status]');
				if (!btn) { return; }
				var nextStatus = btn.getAttribute('data-neora-ticket-filter-status') || 'all';
				Array.prototype.forEach.call(ticketStatusFilters.querySelectorAll('[data-neora-ticket-filter-status]'), function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				ticketFilterState.status = nextStatus;
				refreshTicketList(false, btn);
			});
		}

		if (ticketCatFilter && ticketCatFilter.getAttribute('data-neora-bound') !== '1') {
			ticketCatFilter.setAttribute('data-neora-bound', '1');
			ticketCatFilter.addEventListener('change', function () {
				ticketFilterState.category = ticketCatFilter.value || '';
				refreshTicketList(false);
			});
		}

		if (ticketSearchInput && ticketSearchInput.getAttribute('data-neora-bound') !== '1') {
			ticketSearchInput.setAttribute('data-neora-bound', '1');
			var searchTimer = null;
			ticketSearchInput.addEventListener('input', function () {
				if (searchTimer) { window.clearTimeout(searchTimer); }
				searchTimer = window.setTimeout(function () {
					ticketFilterState.search = (ticketSearchInput.value || '').trim();
					refreshTicketList(false);
				}, 260);
			});
		}

		if (ticketsMoreBtn && ticketsMoreBtn.getAttribute('data-neora-bound') !== '1') {
			ticketsMoreBtn.setAttribute('data-neora-bound', '1');
			ticketsMoreBtn.addEventListener('click', function () {
				refreshTicketList(true, ticketsMoreBtn);
			});
		}

		var tModal = scope.querySelector('#neora-ticket-detail-modal') || document.getElementById('neora-ticket-detail-modal');
		var tBody = tModal ? tModal.querySelector('[data-neora-ticket-detail-body]') : scope.querySelector('[data-neora-ticket-detail-body]');
		if (tModal && window.NeoraUI && typeof window.NeoraUI.promoteModal === 'function') {
			window.NeoraUI.promoteModal(tModal);
		}

		function buildAttachmentsBlock(attachments) {
			if (!Array.isArray(attachments) || !attachments.length) {
				return null;
			}
			var wrap = createEl('div', 'neora-ticket-attachments');
			attachments.forEach(function (att) {
				var link = createEl('a', 'neora-ticket-att-chip');
				link.setAttribute('href', withRestNonce(att.download_url || ''));
				link.setAttribute('target', '_blank');
				link.setAttribute('rel', 'noopener noreferrer');
				if (att.is_image && att.preview_url) {
					var img = createEl('img', 'neora-ticket-att-thumb');
					img.setAttribute('src', withRestNonce(att.preview_url));
					img.setAttribute('alt', String(att.filename || ''));
					link.appendChild(img);
				}
				var label = String(att.filename || '') + (att.size_label ? ' (' + String(att.size_label) + ')' : '');
				link.appendChild(createEl('span', null, label));
				wrap.appendChild(link);
			});
			return wrap;
		}

		function buildTicketMsg(author, dateText, bodyText, isStaff, attachments, roleText) {
			var box = createEl('div', 'neora-ticket-msg' + (isStaff ? ' neora-ticket-msg--staff' : ''));
			var meta = createEl('div', 'neora-auth-meta-row');
			var who = createEl('div', 'neora-ticket-reply-actions');
			who.appendChild(createEl('strong', null, author || ''));
			if (roleText) {
				who.appendChild(createEl('span', 'neora-ticket-msg__role', roleText));
			}
			meta.appendChild(who);
			meta.appendChild(createEl('span', 'neora-auth-timer neora-ui-ltr', dateText || ''));
			box.appendChild(meta);
			box.appendChild(createEl('p', 'neora-ticket-msg__body', bodyText || ''));
			var attBlock = buildAttachmentsBlock(attachments);
			if (attBlock) {
				box.appendChild(attBlock);
			}
			return box;
		}

		function buildSelectField(labelText, name, mapObj, selectedValue) {
			var field = createEl('div', 'neora-ui-field');
			var lbl = createEl('label', 'neora-ui-label', labelText);
			var sel = createEl('select', 'neora-ui-select');
			sel.setAttribute('name', name);
			Object.keys(mapObj || {}).forEach(function (k) {
				var opt = createEl('option', null, String(mapObj[k]));
				opt.value = k;
				if (k === selectedValue) {
					opt.selected = true;
				}
				sel.appendChild(opt);
			});
			field.appendChild(lbl);
			field.appendChild(sel);
			return { field: field, select: sel };
		}

		function renderTicketModalContent(tk) {
			if (!tModal || !tBody || !tk) { return; }
			var statusVariant = tk.status === 'closed' ? 'neutral' : (tk.status === 'answered' ? 'success' : 'primary');
			var safeId = String(parseInt(tk.id, 10) || '');
			syncTicketRowInList(tk);
			Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-ticket-status-badge]'), function (badge) {
				if (badge.getAttribute('data-neora-ticket-status-badge') === safeId && tk.status_label) {
					badge.textContent = tk.status_label;
					badge.className = 'neora-ui-badge neora-ui-badge--' + statusVariant;
				}
			});
			var tkMeta = [tk.category_label, tk.priority_label].filter(Boolean).join(' · ');
			setModalHeader(tModal, '#' + safeId + ' — ' + String(tk.subject || ''), tkMeta, tk.status_label || tk.status || '', statusVariant);
			clearEl(tBody);

			var stack = createEl('div', 'neora-account-section-stack');

			var ctxCard = createEl('div', 'neora-ticket-context-card');
			var ctxGrid = createEl('div', 'neora-ticket-context-grid');
			[
				[i18n.customerLabel || 'Customer', String(tk.author || '') + (tk.author_email ? ' (' + String(tk.author_email) + ')' : '')],
				[i18n.departmentLabel || 'Department', tk.category_label || tk.category || ''],
				[i18n.priorityLabel || 'Priority', tk.priority_label || tk.priority || ''],
				[i18n.statusLabel || 'Status', tk.status_label || tk.status || '']
			].forEach(function (pair) {
				var item = createEl('div', 'neora-ticket-context-item');
				item.appendChild(createEl('span', 'neora-ticket-context-item__label', pair[0]));
				item.appendChild(createEl('span', 'neora-ticket-context-item__value', pair[1]));
				ctxGrid.appendChild(item);
			});
			ctxCard.appendChild(ctxGrid);

			if (cfg.isTicketStaff) {
				var staffForm = createEl('form', 'neora-ticket-staff-controls');
				var catCtl = buildSelectField(i18n.departmentLabel || 'Department', 'category', cfg.ticketCategories, tk.category);
				var priCtl = buildSelectField(i18n.priorityLabel || 'Priority', 'priority', cfg.ticketPriorities, tk.priority);
				var stCtl = buildSelectField(i18n.statusLabel || 'Status', 'status', cfg.ticketStatuses, tk.status);
				var saveMetaBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm', i18n.updateTicket || 'Update Ticket');
				saveMetaBtn.setAttribute('type', 'submit');
				staffForm.appendChild(catCtl.field);
				staffForm.appendChild(priCtl.field);
				staffForm.appendChild(stCtl.field);
				staffForm.appendChild(saveMetaBtn);
				staffForm.addEventListener('submit', function (ev) {
					ev.preventDefault();
					setLoading(saveMetaBtn, true);
					requestJson(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/status', 'POST', {
						category: catCtl.select.value,
						priority: priCtl.select.value,
						status: stCtl.select.value
					}, cfg.restNonce || '').then(function (sRes) {
						setLoading(saveMetaBtn, false);
						if (!sRes.ok) {
							toast((sRes.data && sRes.data.message) || i18n.networkError || 'Error', 'danger');
							return;
						}
						toast(sRes.data.message || i18n.ticketUpdated || 'Ticket updated.', 'success');
						if (sRes.data.ticket) {
							renderTicketModalContent(sRes.data.ticket);
							refreshTicketList(false);
						} else {
							loadTicketModal(tk.id);
						}
					}).catch(function () {
						setLoading(saveMetaBtn, false);
						toast(i18n.networkError || 'Network error.', 'danger');
					});
				});
				ctxCard.appendChild(staffForm);
			} else {
				var actionRow = createEl('div', 'neora-ticket-staff-controls');
				var nextStatus = tk.status === 'closed' ? 'open' : 'closed';
				var statusBtnLabel = tk.status === 'closed' ? (i18n.reopenTicket || 'Reopen Ticket') : (i18n.closeTicket || 'Close Ticket');
				var stBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm', statusBtnLabel);
				stBtn.setAttribute('type', 'button');
				stBtn.setAttribute('data-neora-ticket-status-btn', nextStatus);
				stBtn.addEventListener('click', function () {
					setLoading(stBtn, true);
					requestJson(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/status', 'POST', { status: nextStatus }, cfg.restNonce || '')
						.then(function (sRes) {
							setLoading(stBtn, false);
							if (!sRes.ok) {
								toast((sRes.data && sRes.data.message) || i18n.networkError || 'Error', 'danger');
								return;
							}
							toast(sRes.data.message, 'success');
							if (sRes.data.ticket) {
								renderTicketModalContent(sRes.data.ticket);
								refreshTicketList(false);
							} else {
								loadTicketModal(tk.id);
							}
						}).catch(function () {
							setLoading(stBtn, false);
							toast(i18n.networkError || 'Network error.', 'danger');
						});
				});
				actionRow.appendChild(stBtn);
				ctxCard.appendChild(actionRow);
			}
			stack.appendChild(ctxCard);

			var thread = createEl('div', 'neora-ticket-thread');
			thread.appendChild(buildTicketMsg(tk.author, tk.date, tk.message, false, tk.attachments, i18n.originalMessage || 'Original Message'));
			(tk.replies || []).forEach(function (r) {
				thread.appendChild(buildTicketMsg(r.author, r.date, r.message, !!r.is_staff, r.attachments, ''));
			});
			stack.appendChild(thread);

			if (tk.status === 'closed') {
				var closedAlert = createEl('div', 'neora-ui-alert neora-ui-alert--info');
				closedAlert.setAttribute('role', 'status');
				closedAlert.appendChild(createEl('p', 'neora-ui-alert__message', i18n.ticketClosedNotice || 'This ticket is closed. Reopen it above to send a new reply.'));
				stack.appendChild(closedAlert);
			} else {
				var replyForm = createEl('form', 'neora-auth-form');
				replyForm.setAttribute('data-neora-ticket-reply-form', safeId);
				replyForm.setAttribute('enctype', 'multipart/form-data');
				var ta = createEl('textarea', 'neora-ui-textarea');
				ta.setAttribute('name', 'message');
				ta.setAttribute('required', 'required');
				ta.setAttribute('placeholder', i18n.replyPlaceholder || 'Write your reply...');
				replyForm.appendChild(ta);

				var replyFileField = createEl('div', 'neora-ui-field');
				var replyFileLabel = createEl('label', 'neora-ui-label', i18n.attachFiles || 'Attach files (optional)');
				var replyFileInput = createEl('input', 'neora-ui-input neora-account-file-input');
				replyFileInput.setAttribute('type', 'file');
				replyFileInput.setAttribute('name', 'attachments[]');
				replyFileInput.setAttribute('multiple', 'multiple');
				replyFileInput.setAttribute('accept', '.jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.zip');
				var replyChips = createEl('div', 'neora-ticket-file-chips');
				replyChips.setAttribute('hidden', 'hidden');
				var replyAlert = createEl('div', 'neora-ui-alert');
				replyAlert.setAttribute('hidden', 'hidden');
				replyAlert.appendChild(createEl('p', 'neora-ui-alert__message'));
				var replyPicker = bindAttachmentPicker(replyFileInput, replyChips, function (msg) {
					setAlert(replyAlert, msg, msg ? 'danger' : '');
				});
				replyFileField.appendChild(replyFileLabel);
				replyFileField.appendChild(replyFileInput);
				replyFileField.appendChild(createEl('p', 'neora-account-subpanel__desc', i18n.attachHint || ''));
				replyFileField.appendChild(replyChips);
				replyForm.appendChild(replyFileField);
				replyForm.appendChild(replyAlert);

				var submitReply = function (targetStatus, activeBtn) {
					var files = replyPicker.getFiles();
					var fErr = validatePendingFiles(files);
					if (fErr) {
						setAlert(replyAlert, fErr, 'danger');
						return;
					}
					setAlert(replyAlert, '');
					setLoading(activeBtn, true);
					var fd = new FormData();
					fd.append('message', ta.value || '');
					if (targetStatus) {
						fd.append('status', targetStatus);
					}
					files.forEach(function (f) {
						fd.append('attachments[]', f, f.name);
					});
					postFormData(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/reply', fd, cfg.restNonce || '')
						.then(function (rRes) {
							setLoading(activeBtn, false);
							if (!rRes.ok) {
								setAlert(replyAlert, rRes.data.message || i18n.networkError || 'Error', 'danger');
								return;
							}
							toast(rRes.data.message, 'success');
							replyPicker.clear();
							if (rRes.data.ticket) {
								renderTicketModalContent(rRes.data.ticket);
								refreshTicketList(false);
							} else {
								loadTicketModal(tk.id);
							}
						}).catch(function () {
							setLoading(activeBtn, false);
							setAlert(replyAlert, i18n.networkError || 'Network error.', 'danger');
						});
				};

				var replyActions = createEl('div', 'neora-ticket-reply-actions');
				var rBtn = createEl('button', 'neora-ui-btn neora-ui-btn--primary', i18n.sendReply || 'Send Reply');
				rBtn.setAttribute('type', 'submit');
				replyActions.appendChild(rBtn);
				if (cfg.isTicketStaff) {
					var rcBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass', i18n.replyAndClose || 'Reply & Close');
					rcBtn.setAttribute('type', 'button');
					rcBtn.addEventListener('click', function () {
						submitReply('closed', rcBtn);
					});
					replyActions.appendChild(rcBtn);
				}
				replyForm.appendChild(replyActions);
				replyForm.addEventListener('submit', function (ev) {
					ev.preventDefault();
					submitReply('', rBtn);
				});
				stack.appendChild(replyForm);
			}

			var histDetails = createEl('details', 'neora-ticket-history');
			var histEntries = Array.isArray(tk.history) ? tk.history : [];
			histDetails.appendChild(createEl('summary', 'neora-ticket-history__summary', (i18n.historyLog || 'Ticket History & Audit Log') + ' (' + String(histEntries.length) + ')'));
			if (!histEntries.length) {
				histDetails.appendChild(createEl('p', 'neora-account-subpanel__desc', i18n.noHistoryEvents || 'No historical events recorded yet.'));
			} else {
				var histList = createEl('ul', 'neora-ticket-history__list');
				histEntries.forEach(function (entry) {
					var li = createEl('li', 'neora-ticket-history__item');
					li.appendChild(createEl('span', null, String(entry.summary || '')));
					li.appendChild(createEl('span', 'neora-ticket-history__meta neora-ui-ltr', [entry.actor_name, entry.at].filter(Boolean).join(' · ')));
					histList.appendChild(li);
				});
				histDetails.appendChild(histList);
			}
			stack.appendChild(histDetails);

			tBody.appendChild(stack);
			window.requestAnimationFrame(function () {
				thread.scrollTop = thread.scrollHeight;
			});
		}

		function loadTicketModal(ticketId, triggerBtn) {
			if (!ticketId || !cfg.ticketsBaseUrl || !tModal || !tBody) { return; }
			if (triggerBtn) { setLoading(triggerBtn, true); }
			requestJson(cfg.ticketsBaseUrl + '/' + encodeURIComponent(ticketId), 'GET', undefined, cfg.restNonce || '')
				.then(function (res) {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					if (!res.ok || !res.data.ticket) {
						toast((res.data && res.data.message) || i18n.networkError || 'Error', 'danger');
						return;
					}
					renderTicketModalContent(res.data.ticket);
					if (window.NeoraUI && typeof window.NeoraUI.openModal === 'function') {
						window.NeoraUI.openModal(tModal);
					}
				}).catch(function () {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					toast(i18n.networkError || 'Network error.', 'danger');
				});
		}

		if (ticketsPanel && ticketsPanel.getAttribute('data-neora-tickets-bound') !== '1') {
			ticketsPanel.setAttribute('data-neora-tickets-bound', '1');
			ticketsPanel.addEventListener('click', function (e) {
				var openBtn = e.target.closest('[data-neora-ticket-open]');
				if (openBtn) {
					loadTicketModal(openBtn.getAttribute('data-neora-ticket-open'), openBtn);
				}
			});
		}
		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-ticket-open]'), function (btn) {
			if (ticketsPanel && ticketsPanel.contains(btn)) { return; }
			if (btn.getAttribute('data-neora-bound') === '1') { return; }
			btn.setAttribute('data-neora-bound', '1');
			btn.addEventListener('click', function () {
				loadTicketModal(btn.getAttribute('data-neora-ticket-open'), btn);
			});
		});
		var settingsForm = scope.querySelector('[data-neora-settings-form]');
		if (settingsForm && settingsForm.getAttribute('data-neora-bound') !== '1') {
			settingsForm.setAttribute('data-neora-bound', '1');
			var sAlert = settingsForm.querySelector('[data-neora-settings-alert]');
			var sBtn = settingsForm.querySelector('[type="submit"]');
			settingsForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.settingsUrl) { return; }
				setAlert(sAlert, '');
				setLoading(sBtn, true);
				requestJson(cfg.settingsUrl, 'POST', {
					locale: (settingsForm.querySelector('[name="locale"]') || {}).value || '',
					theme: (settingsForm.querySelector('[name="theme"]') || {}).value || 'auto',
					current_url: window.location ? String(window.location.href || '') : ''
				}, cfg.restNonce || '').then(function (res) {
					setLoading(sBtn, false);
					if (!res.ok) {
						setAlert(sAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					setAlert(sAlert, res.data.message || 'Settings saved.', 'success');
					toast(res.data.message, 'success');
					var themeVal = res.data.settings && res.data.settings.theme;
					var rootPanel = document.querySelector('[data-neora-account]');
					var appliedTheme = '';
					if (rootPanel) {
						if (themeVal === 'light' || themeVal === 'dark') {
							appliedTheme = themeVal;
						} else if (themeVal === 'auto') {
							appliedTheme = rootPanel.getAttribute('data-neora-default-theme') || 'light';
						}
						if (appliedTheme) {
							rootPanel.setAttribute('data-neora-theme', appliedTheme);
							Array.prototype.forEach.call(document.querySelectorAll('[data-neora-promoted-modal="1"]'), function (pm) {
								pm.setAttribute('data-neora-theme', appliedTheme);
							});
						}
					}
					var redirectUrl = res.data && res.data.redirect_url;
					if (redirectUrl && isSafeActionUrl(redirectUrl)) {
						window.setTimeout(function () {
							window.location.assign(redirectUrl);
						}, 250);
					}
				}).catch(function () {
					setLoading(sBtn, false);
					setAlert(sAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}

		var delForm = scope.querySelector('[data-neora-delete-form]');
		if (delForm && delForm.getAttribute('data-neora-bound') !== '1') {
			delForm.setAttribute('data-neora-bound', '1');
			var dAlert = delForm.querySelector('[data-neora-delete-alert]');
			var dBtn = delForm.querySelector('[type="submit"]');
			var dSendOtp = delForm.querySelector('[data-neora-delete-send-otp]');
			var dOtpInput = delForm.querySelector('input[name="otp_code"]');
			if (dSendOtp) {
				dSendOtp.addEventListener('click', function () {
					if (!cfg.deleteSendOtpUrl) { return; }
					setAlert(dAlert, '');
					setLoading(dSendOtp, true);
					requestJson(cfg.deleteSendOtpUrl, 'POST', {}, cfg.restNonce || '').then(function (res) {
						setLoading(dSendOtp, false);
						if (!res.ok) {
							setAlert(dAlert, res.data.message || i18n.networkError || 'Error', 'danger');
							return;
						}
						setAlert(dAlert, res.data.message || i18n.otpSent || 'Code sent.', 'info');
						if (dOtpInput) { dOtpInput.focus(); }
					}).catch(function () {
						setLoading(dSendOtp, false);
						setAlert(dAlert, i18n.networkError || 'Network error.', 'danger');
					});
				});
			}
			delForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.deleteRequestUrl) { return; }
				var delCurrPw = delForm.querySelector('input[name="current_password"]');
				var payload = {
					confirmation: (delForm.querySelector('[name="confirmation"]') || {}).value || '',
					reason: (delForm.querySelector('[name="reason"]') || {}).value || ''
				};
				if (delCurrPw && delCurrPw.value) {
					payload.current_password = delCurrPw.value;
				}
				if (dOtpInput && dOtpInput.value) {
					payload.otp_code = normalizeDigits(dOtpInput.value).replace(/\D/g, '');
				}
				setAlert(dAlert, '');
				setLoading(dBtn, true);
				requestJson(cfg.deleteRequestUrl, 'POST', payload, cfg.restNonce || '').then(function (res) {
					setLoading(dBtn, false);
					if (!res.ok) {
						setAlert(dAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					delForm.reset();
					toast(res.data.message, 'warning');
					var delBody = scope.querySelector('[data-neora-delete-body]');
					if (delBody) {
						clearEl(delBody);
						var pendingBanner = createEl('div', 'neora-ui-alert neora-ui-alert--warning');
						pendingBanner.setAttribute('role', 'status');
						var reqAt = (res.data.request && res.data.request.requested_at) ? String(res.data.request.requested_at) : '';
						var bannerMsg = reqAt && i18n.deletionPending
							? i18n.deletionPending.replace('%s', reqAt)
							: (res.data.message || 'Deletion request submitted.');
						var wrap = createEl('div');
						wrap.appendChild(createEl('p', 'neora-ui-alert__message', bannerMsg));
						pendingBanner.appendChild(wrap);
						delBody.appendChild(pendingBanner);
					} else {
						setAlert(dAlert, res.data.message || 'Deletion request submitted.', 'success');
					}
				}).catch(function () {
					setLoading(dBtn, false);
					setAlert(dAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}
	}

	function initAccountShell(scope) {
		var root = scope || document;
		if (window.NeoraUI && typeof window.NeoraUI.initFileInputs === 'function') {
			window.NeoraUI.initFileInputs(root);
		}
		Array.prototype.forEach.call(root.querySelectorAll('.neora-account-drawer [data-neora-nav-item]'), function (navLink) {
			if (navLink.getAttribute('data-neora-drawer-nav-bound') === '1') { return; }
			navLink.setAttribute('data-neora-drawer-nav-bound', '1');
			navLink.addEventListener('click', function () {
				if (window.NeoraUI && typeof window.NeoraUI.closeDrawer === 'function') {
					window.NeoraUI.closeDrawer();
				}
			});
		});
		Array.prototype.forEach.call(root.querySelectorAll('[data-neora-ticket-compose-jump]'), function (jumpBtn) {
			if (jumpBtn.getAttribute('data-neora-jump-bound') === '1') { return; }
			jumpBtn.setAttribute('data-neora-jump-bound', '1');
			jumpBtn.addEventListener('click', function () {
				var compose = document.getElementById('neora-support-compose');
				var subject = compose ? compose.querySelector('[name="subject"]') : null;
				if (subject && typeof subject.focus === 'function') {
					window.setTimeout(function () { subject.focus(); }, 180);
				}
			});
		});
	}

	function boot(scope) {
		var root = scope || document;
		initAccountShell(root);
		Array.prototype.forEach.call(root.querySelectorAll('[data-neora-auth]'), initAuthForm);
		initProfileSection(root);
		initSecuritySection(root);
		initCommerceSections(root);
		initNotificationsAndSupport(root);
	}

	window.NeoraAuthAccount = window.NeoraAuthAccount || {
		boot: boot,
		initAuthForm: initAuthForm
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { boot(document); });
	} else {
		boot(document);
	}
})(window, document);
