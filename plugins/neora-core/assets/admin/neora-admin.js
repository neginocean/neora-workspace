(function () {
	'use strict';

	const initTestSms = function () {
		const testBtn = document.getElementById('neora-send-test-sms');
		const phoneInput = document.getElementById('neora-test-sms-phone');
		const countrySelect = document.getElementById('neora-test-sms-country');
		const feedbackEl = document.getElementById('neora-test-sms-feedback');

		if (!testBtn || !phoneInput || !feedbackEl || typeof window.neoraAdminData === 'undefined') {
			return;
		}

		const showFeedback = function (message, isSuccess) {
			feedbackEl.textContent = message;
			feedbackEl.classList.remove('is-success', 'is-error', 'is-visible');
			feedbackEl.classList.add(isSuccess ? 'is-success' : 'is-error', 'is-visible');
		};

		testBtn.addEventListener('click', async function () {
			const mobile = phoneInput.value.trim();
			if (!mobile) {
				showFeedback(window.neoraAdminData.i18n.enterMobile, false);
				phoneInput.focus();
				return;
			}

			testBtn.disabled = true;
			const originalLabel = testBtn.textContent;
			testBtn.textContent = window.neoraAdminData.i18n.sending;

			try {
				const body = new URLSearchParams();
				body.set('action', 'neora_test_sms');
				body.set('nonce', window.neoraAdminData.testSmsNonce);
				body.set('mobile', mobile);
				if (countrySelect && countrySelect.value) {
					body.set('country', countrySelect.value);
				}

				const response = await fetch(window.neoraAdminData.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					},
					body: body.toString(),
				});

				const payload = await response.json();

				if (payload && payload.success) {
					showFeedback(payload.data.message, true);
				} else {
					const errMsg =
						(payload && payload.data && payload.data.message) ||
						window.neoraAdminData.i18n.genericError;
					showFeedback(errMsg, false);
				}
			} catch (err) {
				showFeedback(window.neoraAdminData.i18n.genericError, false);
			} finally {
				testBtn.disabled = false;
				testBtn.textContent = originalLabel;
			}
		});
	};

	const initBrandingControls = function () {
		const colorPicker = document.getElementById('neora_general_brand_color_picker');
		const colorHex = document.getElementById('neora_general_brand_color');
		const resetColorBtn = document.getElementById('neora-reset-brand-color');

		if (colorPicker && colorHex) {
			colorPicker.addEventListener('input', function () {
				colorHex.value = colorPicker.value.toLowerCase();
			});

			colorHex.addEventListener('input', function () {
				const value = colorHex.value.trim();
				if (/^#[0-9a-fA-F]{6}$/.test(value)) {
					colorPicker.value = value.toLowerCase();
				}
			});

			if (resetColorBtn) {
				resetColorBtn.addEventListener('click', function () {
					const fallback =
						(window.neoraAdminData && window.neoraAdminData.defaultColor) || '#4f46e5';
					colorPicker.value = fallback;
					colorHex.value = fallback;
				});
			}
		}

		const logoInput = document.getElementById('neora_general_logo_url');
		const logoPreview = document.getElementById('neora-logo-preview');
		const selectLogoBtn = document.getElementById('neora-select-logo-btn');
		const removeLogoBtn = document.getElementById('neora-remove-logo-btn');

		if (!logoInput || !logoPreview) {
			return;
		}

		const updateLogoPreview = function (url) {
			const trimmed = (url || '').trim();
			while (logoPreview.firstChild) {
				logoPreview.removeChild(logoPreview.firstChild);
			}

			if (/^https?:\/\/.+/i.test(trimmed)) {
				const img = document.createElement('img');
				img.src = trimmed;
				img.alt = '';
				logoPreview.appendChild(img);
				logoPreview.classList.add('has-logo');
			} else {
				logoPreview.classList.remove('has-logo');
			}

			if (removeLogoBtn) {
				removeLogoBtn.hidden = '' === trimmed;
			}
		};

		logoInput.addEventListener('input', function () {
			updateLogoPreview(logoInput.value);
		});

		if (removeLogoBtn) {
			removeLogoBtn.addEventListener('click', function () {
				logoInput.value = '';
				updateLogoPreview('');
			});
		}

		if (selectLogoBtn && typeof window.wp !== 'undefined' && window.wp.media) {
			let mediaFrame = null;
			selectLogoBtn.addEventListener('click', function () {
				if (mediaFrame) {
					mediaFrame.open();
					return;
				}

				const i18n = (window.neoraAdminData && window.neoraAdminData.i18n) || {};
				mediaFrame = window.wp.media({
					title: i18n.selectLogoTitle || 'Select Brand Logo',
					button: { text: i18n.useThisLogo || 'Use this logo' },
					library: { type: 'image' },
					multiple: false,
				});

				mediaFrame.on('select', function () {
					const selection = mediaFrame.state().get('selection').first();
					const attachment = selection ? selection.toJSON() : null;
					if (attachment && attachment.url) {
						logoInput.value = attachment.url;
						updateLogoPreview(attachment.url);
					}
				});

				mediaFrame.open();
			});
		}
	};

	const initSmsQueueControls = function () {
		const card = document.getElementById('neora-sms-queue-card');
		if (!card || typeof window.neoraAdminData === 'undefined') {
			return;
		}

		const feedbackEl = document.getElementById('neora-sms-queue-feedback');
		const nonce = card.getAttribute('data-nonce') || '';
		const buttons = card.querySelectorAll('[data-queue-action]');

		const showFeedback = function (message, isSuccess) {
			if (!feedbackEl) {
				return;
			}
			feedbackEl.textContent = message;
			feedbackEl.classList.remove('is-success', 'is-error', 'is-visible');
			feedbackEl.classList.add(isSuccess ? 'is-success' : 'is-error', 'is-visible');
		};

		const updateStats = function (stats) {
			if (!stats) {
				return;
			}
			['pending', 'completed', 'failed'].forEach(function (key) {
				const el = document.getElementById('neora-queue-' + key);
				if (el && typeof stats[key] !== 'undefined') {
					el.textContent = String(stats[key]);
				}
			});
		};

		buttons.forEach(function (btn) {
			btn.addEventListener('click', async function () {
				const queueAction = btn.getAttribute('data-queue-action') || '';
				if (!queueAction) {
					return;
				}

				btn.disabled = true;
				try {
					const body = new URLSearchParams();
					body.set('action', 'neora_sms_queue_action');
					body.set('nonce', nonce);
					body.set('queue_action', queueAction);

					const response = await fetch(window.neoraAdminData.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
						},
						body: body.toString(),
					});

					const payload = await response.json();
					if (payload && payload.success) {
						updateStats(payload.data && payload.data.stats);
						showFeedback((payload.data && payload.data.message) || '', true);
					} else {
						const errMsg =
							(payload && payload.data && payload.data.message) ||
							window.neoraAdminData.i18n.genericError;
						showFeedback(errMsg, false);
					}
				} catch (err) {
					showFeedback(window.neoraAdminData.i18n.genericError, false);
				} finally {
					btn.disabled = false;
				}
			});
		});
	};

	const initSupportDesk = function () {
		const desk = document.getElementById('neora-admin-support-desk');
		if (!desk || typeof window.neoraAdminData === 'undefined' || !window.neoraAdminData.ticketsBaseUrl) {
			return;
		}

		const cfg = window.neoraAdminData;
		const i18n = cfg.i18n || {};
		const queueEl = desk.querySelector('[data-desk-queue]');
		const detailEl = desk.querySelector('[data-desk-detail]');
		const moreWrap = desk.querySelector('[data-desk-more-wrap]');
		const moreBtn = desk.querySelector('[data-desk-load-more]');
		const catFilter = desk.querySelector('[data-desk-filter-category]');
		const priFilter = desk.querySelector('[data-desk-filter-priority]');
		const searchInput = desk.querySelector('[data-desk-search]');
		const statusTabs = desk.querySelectorAll('[data-desk-status]');

		const state = {
			status: 'all',
			category: '',
			priority: '',
			search: '',
			page: 1,
			selectedId: parseInt(desk.getAttribute('data-initial-ticket') || '0', 10) || 0,
		};

		const createEl = function (tag, className, text) {
			const node = document.createElement(tag);
			if (className) {
				node.className = className;
			}
			if (text !== undefined && text !== null) {
				node.textContent = String(text);
			}
			return node;
		};

		const clearEl = function (node) {
			while (node && node.firstChild) {
				node.removeChild(node.firstChild);
			}
		};

		const statusBadgeClass = function (st) {
			if (st === 'closed') { return 'neora-badge neora-badge--neutral'; }
			if (st === 'answered') { return 'neora-badge neora-badge--success'; }
			return 'neora-badge neora-badge--primary';
		};

		const priorityBadgeClass = function (pri) {
			if (pri === 'high') { return 'neora-badge neora-badge--danger'; }
			if (pri === 'low') { return 'neora-badge neora-badge--neutral'; }
			return 'neora-badge neora-badge--warning';
		};

		const restRequest = async function (url, method, payload, isFormData) {
			const headers = {};
			if (cfg.restNonce) {
				headers['X-WP-Nonce'] = cfg.restNonce;
			}
			const opts = {
				method: method || 'GET',
				credentials: 'same-origin',
				headers: headers,
			};
			if (method !== 'GET' && payload !== undefined) {
				if (isFormData) {
					opts.body = payload;
				} else {
					headers['Content-Type'] = 'application/json';
					opts.body = JSON.stringify(payload);
				}
			}
			const res = await fetch(url, opts);
			const data = await res.json().catch(function () { return {}; });
			return { ok: res.ok, data: data || {} };
		};

		const validateFiles = function (fileList) {
			const maxCount = cfg.maxAttachments || 3;
			const maxBytes = cfg.maxAttachmentBytes || 5242880;
			const allowedExt = ['jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif', 'pdf', 'txt', 'csv', 'zip'];
			if (fileList.length > maxCount) {
				return i18n.tooManyFiles || 'Too many files.';
			}
			for (let i = 0; i < fileList.length; i++) {
				const f = fileList[i];
				if (f.size > maxBytes) {
					return i18n.fileTooLarge || 'File too large.';
				}
				const ext = (f.name.split('.').pop() || '').toLowerCase();
				if (allowedExt.indexOf(ext) === -1) {
					return i18n.invalidFileType || 'Invalid file type.';
				}
			}
			return '';
		};

		const withRestNonce = function (url) {
			if (!url || !cfg.restNonce) {
				return url || '#';
			}
			return url + (url.indexOf('?') === -1 ? '?' : '&') + '_wpnonce=' + encodeURIComponent(cfg.restNonce);
		};

		const renderAttachments = function (attachments) {
			if (!Array.isArray(attachments) || !attachments.length) {
				return null;
			}
			const wrap = createEl('div', 'neora-admin-attachments');
			attachments.forEach(function (att) {
				const link = createEl('a', 'neora-attachment-chip');
				link.href = withRestNonce(att.download_url || '');
				link.target = '_blank';
				link.rel = 'noopener noreferrer';
				if (att.is_image && att.preview_url) {
					const img = createEl('img', 'neora-attachment-thumb');
					img.src = withRestNonce(att.preview_url);
					img.alt = att.filename || '';
					link.appendChild(img);
				}
				link.appendChild(createEl('span', null, String(att.filename || '') + (att.size_label ? ' (' + att.size_label + ')' : '')));
				wrap.appendChild(link);
			});
			return wrap;
		};

		const buildQueueItem = function (tk) {
			const btn = createEl('button', 'neora-ticket-queue-item' + (Number(tk.id) === state.selectedId ? ' is-selected' : ''));
			btn.type = 'button';
			btn.setAttribute('data-desk-ticket-id', String(tk.id));

			const top = createEl('div', 'neora-ticket-queue-item__top');
			top.appendChild(createEl('p', 'neora-ticket-queue-item__title', '#' + String(tk.id) + ' — ' + String(tk.subject || '')));
			top.appendChild(createEl('span', statusBadgeClass(tk.status), tk.status_label || tk.status || ''));
			btn.appendChild(top);

			const meta = createEl('div', 'neora-ticket-queue-item__meta');
			meta.appendChild(createEl('span', null, tk.author || ''));
			meta.appendChild(createEl('span', null, '· ' + String(tk.category_label || '')));
			meta.appendChild(createEl('span', priorityBadgeClass(tk.priority), tk.priority_label || tk.priority || ''));
			if (tk.attachment_count) {
				meta.appendChild(createEl('span', null, '📎 ' + String(tk.attachment_count)));
			}
			meta.appendChild(createEl('span', null, tk.last_reply_at || tk.date || ''));
			btn.appendChild(meta);

			btn.addEventListener('click', function () {
				state.selectedId = Number(tk.id) || 0;
				Array.prototype.forEach.call(queueEl.querySelectorAll('.neora-ticket-queue-item'), function (el) {
					el.classList.toggle('is-selected', Number(el.getAttribute('data-desk-ticket-id')) === state.selectedId);
				});
				loadTicketDetail(state.selectedId);
			});
			return btn;
		};

		const renderTicketDetail = function (tk) {
			clearEl(detailEl);

			const head = createEl('div', 'neora-ticket-inspector-head');
			const headLeft = createEl('div');
			headLeft.appendChild(createEl('h2', 'neora-ticket-inspector-title', '#' + String(tk.id) + ' — ' + String(tk.subject || '')));
			const subParts = [
				(i18n.customerLabel || 'Customer') + ': ' + String(tk.author || '') + (tk.author_email ? ' (' + tk.author_email + ')' : ''),
				tk.date || '',
			].filter(Boolean);
			headLeft.appendChild(createEl('p', 'neora-ticket-inspector-sub', subParts.join(' · ')));
			head.appendChild(headLeft);

			const badges = createEl('div', 'neora-header__meta');
			badges.appendChild(createEl('span', priorityBadgeClass(tk.priority), tk.priority_label || tk.priority || ''));
			badges.appendChild(createEl('span', statusBadgeClass(tk.status), tk.status_label || tk.status || ''));
			head.appendChild(badges);
			detailEl.appendChild(head);

			const metaBar = createEl('div', 'neora-ticket-meta-bar');
			const makeSelectField = function (labelText, mapObj, currentVal) {
				const field = createEl('div', 'neora-ticket-meta-field');
				field.appendChild(createEl('label', null, labelText));
				const sel = createEl('select');
				Object.keys(mapObj || {}).forEach(function (k) {
					const opt = createEl('option', null, mapObj[k]);
					opt.value = k;
					if (k === currentVal) { opt.selected = true; }
					sel.appendChild(opt);
				});
				field.appendChild(sel);
				return { field: field, select: sel };
			};

			const catField = makeSelectField(i18n.departmentLabel || 'Department', cfg.ticketCategories, tk.category);
			const priField = makeSelectField(i18n.priorityLabel || 'Priority', cfg.ticketPriorities, tk.priority);
			const stField = makeSelectField(i18n.statusLabel || 'Status', cfg.ticketStatuses, tk.status);
			metaBar.appendChild(catField.field);
			metaBar.appendChild(priField.field);
			metaBar.appendChild(stField.field);

			const metaActions = createEl('div', 'neora-ticket-meta-actions');
			const saveMetaBtn = createEl('button', 'neora-btn neora-btn--secondary', i18n.saveMeta || 'Save Ticket Meta');
			saveMetaBtn.type = 'button';
			metaActions.appendChild(saveMetaBtn);
			metaBar.appendChild(metaActions);
			detailEl.appendChild(metaBar);

			const feedbackEl = createEl('div', 'neora-test-feedback');
			detailEl.appendChild(feedbackEl);

			const showMsg = function (msg, ok) {
				feedbackEl.textContent = msg;
				feedbackEl.classList.remove('is-success', 'is-error', 'is-visible');
				feedbackEl.classList.add(ok ? 'is-success' : 'is-error', 'is-visible');
			};

			saveMetaBtn.addEventListener('click', async function () {
				saveMetaBtn.disabled = true;
				try {
					const res = await restRequest(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/status', 'POST', {
						category: catField.select.value,
						priority: priField.select.value,
						status: stField.select.value,
					});
					if (res.ok && res.data.ticket) {
						renderTicketDetail(res.data.ticket);
						loadQueue(false);
					} else {
						showMsg((res.data && res.data.message) || i18n.genericError || 'Error', false);
					}
				} finally {
					saveMetaBtn.disabled = false;
				}
			});

			const thread = createEl('div', 'neora-admin-thread-preview');
			const opening = createEl('div', 'neora-admin-thread-msg is-opening');
			const openHead = createEl('div', 'neora-admin-thread-msg__head');
			openHead.appendChild(createEl('strong', null, String(tk.author || '') + ' (' + (i18n.originalMessage || 'Original Message') + ')'));
			openHead.appendChild(createEl('span', null, tk.date || ''));
			opening.appendChild(openHead);
			opening.appendChild(createEl('p', null, tk.message || ''));
			const openAtts = renderAttachments(tk.attachments);
			if (openAtts) { opening.appendChild(openAtts); }
			thread.appendChild(opening);

			(tk.replies || []).forEach(function (rep) {
				const box = createEl('div', 'neora-admin-thread-msg' + (rep.is_staff ? ' is-staff' : ''));
				const rHead = createEl('div', 'neora-admin-thread-msg__head');
				rHead.appendChild(createEl('strong', null, String(rep.author || '') + (rep.is_staff ? ' [' + (i18n.staffBadge || 'Staff') + ']' : '')));
				rHead.appendChild(createEl('span', null, rep.date || ''));
				box.appendChild(rHead);
				if (rep.message) {
					box.appendChild(createEl('p', null, rep.message));
				}
				const repAtts = renderAttachments(rep.attachments);
				if (repAtts) { box.appendChild(repAtts); }
				thread.appendChild(box);
			});

			detailEl.appendChild(thread);
			thread.scrollTop = thread.scrollHeight;

			if (tk.status === 'closed') {
				const closedRow = createEl('div', 'neora-admin-reply-actions');
				closedRow.appendChild(createEl('span', 'neora-ticket-inspector-sub', i18n.ticketClosed || 'This ticket is closed.'));
				const reopenBtn = createEl('button', 'neora-btn neora-btn--secondary', i18n.reopenTicket || 'Reopen Ticket');
				reopenBtn.type = 'button';
				reopenBtn.addEventListener('click', async function () {
					reopenBtn.disabled = true;
					const res = await restRequest(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/status', 'POST', { status: 'open' });
					if (res.ok && res.data.ticket) {
						renderTicketDetail(res.data.ticket);
						loadQueue(false);
					}
				});
				closedRow.appendChild(reopenBtn);
				detailEl.appendChild(closedRow);
			} else {
				const form = createEl('form', 'neora-admin-reply-form');
				const ta = createEl('textarea');
				ta.name = 'message';
				ta.placeholder = i18n.replyPlaceholder || 'Write your response...';
				form.appendChild(ta);

				const fileInput = createEl('input');
				fileInput.type = 'file';
				fileInput.multiple = true;
				fileInput.accept = '.jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.zip';

				const actions = createEl('div', 'neora-admin-reply-actions');
				actions.appendChild(fileInput);

				const btnGroup = createEl('div', 'neora-admin-reply-buttons');
				const sendBtn = createEl('button', 'neora-btn neora-btn--primary', i18n.sendReply || 'Send Reply');
				sendBtn.type = 'submit';
				const sendCloseBtn = createEl('button', 'neora-btn neora-btn--secondary', i18n.replyAndClose || 'Send Reply & Close');
				sendCloseBtn.type = 'button';
				btnGroup.appendChild(sendCloseBtn);
				btnGroup.appendChild(sendBtn);
				actions.appendChild(btnGroup);
				form.appendChild(actions);

				const submitReply = async function (nextStatus) {
					const files = fileInput.files ? Array.prototype.slice.call(fileInput.files) : [];
					const fileErr = validateFiles(files);
					if (fileErr) {
						showMsg(fileErr, false);
						return;
					}
					const fd = new FormData();
					fd.append('message', ta.value || '');
					if (nextStatus) {
						fd.append('status', nextStatus);
					}
					files.forEach(function (f) { fd.append('attachments[]', f); });

					sendBtn.disabled = true;
					sendCloseBtn.disabled = true;
					try {
						const res = await restRequest(cfg.ticketsBaseUrl + '/' + encodeURIComponent(tk.id) + '/reply', 'POST', fd, true);
						if (res.ok && res.data.ticket) {
							renderTicketDetail(res.data.ticket);
							loadQueue(false);
						} else {
							showMsg((res.data && res.data.message) || i18n.genericError || 'Error', false);
						}
					} finally {
						sendBtn.disabled = false;
						sendCloseBtn.disabled = false;
					}
				};

				form.addEventListener('submit', function (e) {
					e.preventDefault();
					submitReply('answered');
				});
				sendCloseBtn.addEventListener('click', function () {
					submitReply('closed');
				});

				detailEl.appendChild(form);
			}

			const histDetails = createEl('details', 'neora-history-panel');
			histDetails.open = true;
			histDetails.appendChild(createEl('summary', null, (i18n.historyLog || 'Historical Audit Log') + ' (' + String((tk.history || []).length) + ')'));
			if (!Array.isArray(tk.history) || !tk.history.length) {
				histDetails.appendChild(createEl('p', 'neora-ticket-inspector-sub', i18n.noHistory || 'No historical events.'));
			} else {
				const ul = createEl('ul', 'neora-history-list');
				tk.history.forEach(function (evt) {
					const li = createEl('li');
					li.appendChild(createEl('span', 'neora-history-list__time', evt.at || ''));
					li.appendChild(createEl('strong', null, evt.actor_name || ''));
					li.appendChild(createEl('span', null, evt.summary || ''));
					ul.appendChild(li);
				});
				histDetails.appendChild(ul);
			}
			detailEl.appendChild(histDetails);
		};

		const loadTicketDetail = async function (ticketId) {
			if (!ticketId) { return; }
			clearEl(detailEl);
			detailEl.appendChild(createEl('div', 'neora-ticket-desk-empty', i18n.loadingTickets || 'Loading...'));
			const res = await restRequest(cfg.ticketsBaseUrl + '/' + encodeURIComponent(ticketId), 'GET');
			if (res.ok && res.data.ticket) {
				renderTicketDetail(res.data.ticket);
			} else {
				clearEl(detailEl);
				detailEl.appendChild(createEl('div', 'neora-ticket-desk-empty', (res.data && res.data.message) || i18n.genericError || 'Error'));
			}
		};

		const loadQueue = async function (append) {
			if (!append) {
				state.page = 1;
			}
			const qs = new URLSearchParams({
				scope: 'all',
				status: state.status,
				category: state.category,
				priority: state.priority,
				search: state.search,
				page: String(state.page),
				per_page: '20',
			});
			const res = await restRequest(cfg.ticketsBaseUrl + '?' + qs.toString(), 'GET');
			if (!res.ok || !res.data.tickets) {
				return;
			}
			const d = res.data.tickets;
			if (d.counts) {
				['all', 'open', 'answered', 'closed'].forEach(function (k) {
					const badge = desk.querySelector('[data-desk-count="' + k + '"]');
					if (badge && typeof d.counts[k] !== 'undefined') {
						badge.textContent = String(d.counts[k]);
					}
				});
			}
			if (!append) {
				clearEl(queueEl);
			}
			const items = Array.isArray(d.items) ? d.items : [];
			if (!append && !items.length) {
				queueEl.appendChild(createEl('div', 'neora-ticket-desk-empty', i18n.noTicketsFound || 'No tickets found.'));
			} else {
				items.forEach(function (tk) {
					queueEl.appendChild(buildQueueItem(tk));
				});
			}
			if (moreWrap) {
				moreWrap.hidden = Number(d.page || 1) >= Number(d.pages || 0);
			}
			if (state.selectedId && !append) {
				loadTicketDetail(state.selectedId);
			} else if (!state.selectedId && items.length) {
				state.selectedId = Number(items[0].id) || 0;
				const firstItem = queueEl.querySelector('[data-desk-ticket-id="' + String(state.selectedId) + '"]');
				if (firstItem) { firstItem.classList.add('is-selected'); }
				loadTicketDetail(state.selectedId);
			}
		};

		statusTabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				state.status = tab.getAttribute('data-desk-status') || 'all';
				statusTabs.forEach(function (t) { t.classList.toggle('is-active', t === tab); });
				loadQueue(false);
			});
		});

		if (catFilter) {
			catFilter.addEventListener('change', function () {
				state.category = catFilter.value || '';
				loadQueue(false);
			});
		}
		if (priFilter) {
			priFilter.addEventListener('change', function () {
				state.priority = priFilter.value || '';
				loadQueue(false);
			});
		}
		if (searchInput) {
			let timer = null;
			searchInput.addEventListener('input', function () {
				window.clearTimeout(timer);
				timer = window.setTimeout(function () {
					state.search = searchInput.value.trim();
					loadQueue(false);
				}, 250);
			});
		}
		if (moreBtn) {
			moreBtn.addEventListener('click', function () {
				state.page += 1;
				loadQueue(true);
			});
		}

		loadQueue(false);
	};

	document.addEventListener('DOMContentLoaded', function () {
		initTestSms();
		initSmsQueueControls();
		initBrandingControls();
		initSupportDesk();
	});
})();