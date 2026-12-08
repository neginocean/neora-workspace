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

	function requestJson(url, method, payload, nonce) {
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
		return window.fetch(url, opts).then(function (response) {
			return response.json().catch(function () {
				return {};
			}).then(function (data) {
				return { ok: response.ok, status: response.status, data: data || {} };
			});
		});
	}

	function postFormData(url, formData, nonce) {
		var headers = {};
		if (nonce) {
			headers['X-WP-Nonce'] = nonce;
		}
		var cfg = getConfig();
		if (cfg.lang) {
			headers['X-Neora-Lang'] = cfg.lang;
		}
		return window.fetch(url, {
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
			var initialEmail = (profileForm.getAttribute('data-neora-initial-email') || (pEmailInput ? pEmailInput.value : '') || '').trim().toLowerCase();

			function toggleEmailStepUp() {
				if (!pStepUpBox || !pEmailInput) { return; }
				var cur = pEmailInput.value.trim().toLowerCase();
				if (cur !== '' && cur !== initialEmail) {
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
				var payload = {
					first_name: (profileForm.querySelector('[name="first_name"]') || {}).value || '',
					last_name: (profileForm.querySelector('[name="last_name"]') || {}).value || '',
					display_name: (profileForm.querySelector('[name="display_name"]') || {}).value || '',
					user_email: pEmailInput ? pEmailInput.value : ''
				};
				if (pCurrPw && pCurrPw.value) {
					payload.current_password = pCurrPw.value;
				}
				if (pOtpInput && pOtpInput.value) {
					payload.otp_code = normalizeDigits(pOtpInput.value).replace(/\D/g, '');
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
					if (pCurrPw) { pCurrPw.value = ''; }
					if (pOtpInput) { pOtpInput.value = ''; }
					if (res.data.email_pending && res.data.pending_email && pendingBox) {
						var lbl = pendingBox.querySelector('[data-neora-pending-email-label]');
						if (lbl) { lbl.textContent = String(res.data.pending_email); }
						pendingBox.removeAttribute('hidden');
						if (pEmailInput) { pEmailInput.value = initialEmail; }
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
						if (profileForm && res.data.user_email) {
							var emInput = profileForm.querySelector('input[name="user_email"]');
							if (emInput) { emInput.value = res.data.user_email; }
							profileForm.setAttribute('data-neora-initial-email', String(res.data.user_email).toLowerCase());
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
						return;
					}
					if (file.size > 2097152) {
						setAlert(aAlert, i18n.imageTooLarge || 'Profile image must be 2 MB or smaller.', 'danger');
						aFileInput.value = '';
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
						if (aFileInput) { aFileInput.value = ''; }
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
				var otpCode = pwOtpInput ? normalizeDigits(pwOtpInput.value).replace(/\D/g, '') : '';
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
						window.location.reload();
					}).catch(function () {
						setLoading(btn, false);
						toast(i18n.networkError || 'Network error.', 'danger');
					});
			});
		});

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
		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-order-view]'), function (btn) {
			if (btn.getAttribute('data-neora-bound') === '1') { return; }
			btn.setAttribute('data-neora-bound', '1');
			btn.addEventListener('click', function () {
				var orderId = btn.getAttribute('data-neora-order-view');
				if (!orderId || !cfg.ordersBaseUrl || !modal || !modalBody) { return; }
				setLoading(btn, true);
				requestJson(cfg.ordersBaseUrl + '/' + encodeURIComponent(orderId), 'GET', undefined, cfg.restNonce || '')
					.then(function (res) {
						setLoading(btn, false);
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
						setModalHeader(modal, headerTitle, orderMeta, o.status_label || o.status || '', 'primary');

						clearEl(modalBody);
						var box = createEl('div', 'neora-invoice-box');

						if (o.refunds && o.refunds.length) {
							var refundAlert = createEl('div', 'neora-ui-alert neora-ui-alert--warning');
							var refundWrap = createEl('div');
							refundWrap.appendChild(createEl('p', 'neora-ui-alert__message', o.refund_summary || ''));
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
							if (it.image_url && isSafeActionUrl(it.image_url)) {
								var img = createEl('img', 'neora-invoice-product-image');
								img.setAttribute('src', it.image_url.trim());
								img.setAttribute('alt', '');
								itemCell.appendChild(img);
							}
							if (it.product_url && isSafeActionUrl(it.product_url)) {
								var link = createEl('a', null, it.name || '');
								link.setAttribute('href', it.product_url.trim());
								itemCell.appendChild(link);
							} else {
								itemCell.appendChild(createEl('span', null, it.name || ''));
							}
							tr.appendChild(itemCell);
							tr.appendChild(createEl('td', 'neora-ui-nums', String(it.qty != null ? it.qty : 1)));
							tr.appendChild(createEl('td', 'neora-ui-nums', String(it.total_formatted || '')));
							tbody.appendChild(tr);
						});
						table.appendChild(tbody);
						tableWrap.appendChild(table);
						box.appendChild(tableWrap);

						var footer = createEl('div', 'neora-account-meta-row neora-auth-meta-row');
						footer.appendChild(createEl('strong', 'neora-ui-nums', (i18n.total || 'Total') + ': ' + String(o.total_formatted || '')));
						var printBtn = createEl('button', 'neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm neora-no-print', i18n.printInvoice || 'Print Invoice');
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
						footer.appendChild(printBtn);
						box.appendChild(footer);

						modalBody.appendChild(box);
						if (window.NeoraUI && typeof window.NeoraUI.openModal === 'function') {
							window.NeoraUI.openModal(modal);
						}
					}).catch(function () {
						setLoading(btn, false);
						toast(i18n.networkError || 'Network error.', 'danger');
					});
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

		var ticketForm = scope.querySelector('[data-neora-ticket-form]');
		if (ticketForm && ticketForm.getAttribute('data-neora-bound') !== '1') {
			ticketForm.setAttribute('data-neora-bound', '1');
			var tAlert = ticketForm.querySelector('[data-neora-ticket-alert]');
			var tBtn = ticketForm.querySelector('[type="submit"]');
			ticketForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.ticketsBaseUrl) { return; }
				setAlert(tAlert, '');
				setLoading(tBtn, true);
				requestJson(cfg.ticketsBaseUrl, 'POST', {
					subject: (ticketForm.querySelector('[name="subject"]') || {}).value || '',
					category: (ticketForm.querySelector('[name="category"]') || {}).value || 'general',
					priority: (ticketForm.querySelector('[name="priority"]') || {}).value || 'normal',
					message: (ticketForm.querySelector('[name="message"]') || {}).value || ''
				}, cfg.restNonce || '').then(function (res) {
					setLoading(tBtn, false);
					if (!res.ok) {
						setAlert(tAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					toast(res.data.message, 'success');
					window.location.reload();
				}).catch(function () {
					setLoading(tBtn, false);
					setAlert(tAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}

		var tModal = scope.querySelector('#neora-ticket-detail-modal') || document.getElementById('neora-ticket-detail-modal');
		var tBody = tModal ? tModal.querySelector('[data-neora-ticket-detail-body]') : scope.querySelector('[data-neora-ticket-detail-body]');
		if (tModal && window.NeoraUI && typeof window.NeoraUI.promoteModal === 'function') {
			window.NeoraUI.promoteModal(tModal);
		}
		function buildTicketMsg(author, dateText, bodyText, isStaff) {
			var box = createEl('div', 'neora-ticket-msg' + (isStaff ? ' neora-ticket-msg--staff' : ''));
			var meta = createEl('div', 'neora-auth-meta-row');
			meta.appendChild(createEl('strong', null, author || ''));
			meta.appendChild(createEl('span', 'neora-auth-timer neora-ui-ltr', dateText || ''));
			box.appendChild(meta);
			box.appendChild(createEl('p', 'neora-ticket-msg__body', bodyText || ''));
			return box;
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
					var tk = res.data.ticket;
					var statusVariant = tk.status === 'closed' ? 'neutral' : (tk.status === 'answered' ? 'success' : 'primary');
					var safeId = String(parseInt(tk.id, 10) || '');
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

					var actionRow = createEl('div', 'neora-auth-meta-row');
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
								loadTicketModal(tk.id);
							}).catch(function () {
								setLoading(stBtn, false);
								toast(i18n.networkError || 'Network error.', 'danger');
							});
					});
					actionRow.appendChild(stBtn);
					stack.appendChild(actionRow);

					var thread = createEl('div', 'neora-ticket-thread');
					thread.appendChild(buildTicketMsg(tk.author, tk.date, tk.message, false));
					(tk.replies || []).forEach(function (r) {
						thread.appendChild(buildTicketMsg(r.author, r.date, r.message, !!r.is_staff));
					});
					stack.appendChild(thread);

					var replyForm = createEl('form', 'neora-auth-form');
					replyForm.setAttribute('data-neora-ticket-reply-form', safeId);
					var ta = createEl('textarea', 'neora-ui-textarea');
					ta.setAttribute('name', 'message');
					ta.setAttribute('required', 'required');
					ta.setAttribute('placeholder', i18n.replyPlaceholder || 'Write your reply...');
					var rBtn = createEl('button', 'neora-ui-btn neora-ui-btn--primary', i18n.sendReply || 'Send Reply');
					rBtn.setAttribute('type', 'submit');
					replyForm.appendChild(ta);
					replyForm.appendChild(rBtn);
					replyForm.addEventListener('submit', function (ev) {
						ev.preventDefault();
						setLoading(rBtn, true);
						requestJson(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/reply', 'POST', { message: ta.value || '' }, cfg.restNonce || '')
							.then(function (rRes) {
								setLoading(rBtn, false);
								if (!rRes.ok) {
									toast(rRes.data.message || i18n.networkError || 'Error', 'danger');
									return;
								}
								toast(rRes.data.message, 'success');
								loadTicketModal(tk.id);
							}).catch(function () {
								setLoading(rBtn, false);
								toast(i18n.networkError || 'Network error.', 'danger');
							});
					});
					stack.appendChild(replyForm);

					tBody.appendChild(stack);
					if (window.NeoraUI && typeof window.NeoraUI.openModal === 'function') {
						window.NeoraUI.openModal(tModal);
					}
				}).catch(function () {
					if (triggerBtn) { setLoading(triggerBtn, false); }
					toast(i18n.networkError || 'Network error.', 'danger');
				});
		}

		Array.prototype.forEach.call(scope.querySelectorAll('[data-neora-ticket-open]'), function (btn) {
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
					theme: (settingsForm.querySelector('[name="theme"]') || {}).value || 'auto'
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
			delForm.addEventListener('submit', function (e) {
				e.preventDefault();
				if (!cfg.deleteRequestUrl) { return; }
				setAlert(dAlert, '');
				setLoading(dBtn, true);
				requestJson(cfg.deleteRequestUrl, 'POST', {
					confirmation: (delForm.querySelector('[name="confirmation"]') || {}).value || '',
					reason: (delForm.querySelector('[name="reason"]') || {}).value || ''
				}, cfg.restNonce || '').then(function (res) {
					setLoading(dBtn, false);
					if (!res.ok) {
						setAlert(dAlert, res.data.message || i18n.networkError || 'Error', 'danger');
						return;
					}
					delForm.reset();
					setAlert(dAlert, res.data.message || 'Deletion request submitted.', 'success');
					toast(res.data.message, 'warning');
				}).catch(function () {
					setLoading(dBtn, false);
					setAlert(dAlert, i18n.networkError || 'Network error.', 'danger');
				});
			});
		}
	}

	function boot(scope) {
		var root = scope || document;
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
