/**
 * Neora Studio — lightweight progressive enhancement source.
 */
export const NEORA_CHILD_VERSION = '0.2.0';

function getChildI18nLabels(customLabels = null) {
	const cfgLabels =
		globalThis.NeoraChildConfig && typeof globalThis.NeoraChildConfig.i18n === 'object'
			? globalThis.NeoraChildConfig.i18n
			: {};

	return {
		itemsShown: '%d items shown',
		singleItemShown: '%d item shown',
		contactValidationError: 'Please complete your name, a valid email address, and your message.',
		...cfgLabels,
		...(customLabels && typeof customLabels === 'object' ? customLabels : {}),
	};
}

export function initPortfolioFilters(root = document, options = {}) {
	if (!root || typeof root.querySelectorAll !== 'function') return [];
	const labels = getChildI18nLabels(options?.labels);
	const groups = Array.from(root.querySelectorAll('[data-ns-filter-group]'));
	const cleanups = [];

	for (const group of groups) {
		const name = group.getAttribute('data-ns-filter-group') || '';
		const buttons = Array.from(group.querySelectorAll('[data-ns-filter]'));
		const items = Array.from(root.querySelectorAll('[data-ns-filter-item]'));
		const status = name ? root.querySelector(`[data-ns-filter-status="${name}"]`) : null;

		const applyFilter = (key) => {
			let visibleCount = 0;
			for (const btn of buttons) {
				const isMatch = btn.getAttribute('data-ns-filter') === key;
				btn.classList?.toggle('is-active', isMatch);
				btn.setAttribute?.('aria-pressed', isMatch ? 'true' : 'false');
			}
			for (const item of items) {
				const itemCat = item.getAttribute('data-category') || '';
				const show = key === 'all' || itemCat === key;
				if (show) {
					item.removeAttribute?.('hidden');
					visibleCount++;
				} else {
					item.setAttribute?.('hidden', '');
				}
			}
			if (status) {
				const template = visibleCount === 1 && labels.singleItemShown ? labels.singleItemShown : labels.itemsShown;
				status.textContent = String(template || '%d items shown').replace('%d', String(visibleCount));
			}
		};

		const onClick = (event) => {
			const btn = event?.target?.closest?.('[data-ns-filter]');
			if (!btn) return;
			const key = btn.getAttribute('data-ns-filter') || 'all';
			applyFilter(key);
		};

		group.addEventListener?.('click', onClick);
		cleanups.push(() => group.removeEventListener?.('click', onClick));
	}

	return cleanups;
}

export function initContactFormValidation(root = document, options = {}) {
	if (!root || typeof root.querySelectorAll !== 'function') return [];
	const labels = getChildI18nLabels(options?.labels);
	const forms = Array.from(root.querySelectorAll('[data-ns-contact-form]'));
	const cleanups = [];

	for (const form of forms) {
		const statusEl = form.parentElement?.querySelector?.('[data-ns-contact-status]') || null;

		const onSubmit = (event) => {
			const nameVal = (form.querySelector?.('[name="ns_name"]')?.value || '').trim();
			const emailVal = (form.querySelector?.('[name="ns_email"]')?.value || '').trim();
			const msgVal = (form.querySelector?.('[name="ns_message"]')?.value || '').trim();
			const validEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal);

			if (!nameVal || !validEmail || !msgVal) {
				event.preventDefault?.();
				if (statusEl) {
					statusEl.textContent = String(labels.contactValidationError || 'Please complete your name, a valid email address, and your message.');
					statusEl.classList?.add('is-error');
					statusEl.classList?.remove('is-success');
					statusEl.removeAttribute?.('hidden');
				}
			}
		};

		form.addEventListener?.('submit', onSubmit);
		cleanups.push(() => form.removeEventListener?.('submit', onSubmit));
	}

	return cleanups;
}

export function initHeaderEnhancements(root = document) {
	if (!root || !root.documentElement || typeof root.querySelector !== 'function') return [];

	const cleanups = [];
	const view = root.defaultView || (typeof window !== 'undefined' ? window : null);
	const MutationObserverCtor = view?.MutationObserver || globalThis.MutationObserver;
	const header = root.querySelector('[data-neora-header]');
	const nav = root.querySelector('[data-neora-nav]');
	const toggle = root.querySelector('[data-neora-nav-toggle]');
	const backdrop = root.querySelector('[data-ns-nav-backdrop]');
	const closeBtn = root.querySelector('[data-neora-nav-close]');
	const body = root.body;

	if (header && view) {
		const updateScrolled = () => {
			const scrolled = (view.scrollY || view.pageYOffset || 0) > 12;
			if (scrolled) header.setAttribute('data-ns-scrolled', '1');
			else header.removeAttribute('data-ns-scrolled');
		};
		updateScrolled();
		view.addEventListener?.('scroll', updateScrolled, { passive: true });
		cleanups.push(() => view.removeEventListener?.('scroll', updateScrolled));
	}

	if (!nav) return cleanups;

	let lockedScrollY = 0;
	let pageIsLocked = false;
	let lastFocusedElement = null;
	const savedBodyStyles = {};
	const savedHtmlOverflow = root.documentElement.style.overflow;
	const bodyStyleProperties = ['position', 'top', 'left', 'right', 'width', 'overflow'];

	const lockPageScroll = () => {
		if (!body || pageIsLocked) return;
		lockedScrollY = view?.scrollY || view?.pageYOffset || 0;
		lastFocusedElement = root.activeElement;
		bodyStyleProperties.forEach((property) => {
			savedBodyStyles[property] = body.style.getPropertyValue(property);
		});
		root.documentElement.style.overflow = 'hidden';
		body.style.position = 'fixed';
		body.style.top = `-${lockedScrollY}px`;
		body.style.left = '0';
		body.style.right = '0';
		body.style.width = '100%';
		body.style.overflow = 'hidden';
		pageIsLocked = true;
	};

	const unlockPageScroll = () => {
		if (!body || !pageIsLocked) return;
		bodyStyleProperties.forEach((property) => {
			const value = savedBodyStyles[property] || '';
			if (value) body.style.setProperty(property, value);
			else body.style.removeProperty(property);
		});
		root.documentElement.style.overflow = savedHtmlOverflow;
		pageIsLocked = false;
		view?.scrollTo?.(0, lockedScrollY);
	};

	const getFocusableItems = () => Array.from(nav.querySelectorAll(
		'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
	)).filter((item) => item.getAttribute('aria-hidden') !== 'true' && item.getClientRects().length > 0);

	const syncMobileNavState = (focusOnOpen = false) => {
		const isOpen = nav.getAttribute('data-neora-nav-open') === '1';
		toggle?.setAttribute?.('aria-expanded', isOpen ? 'true' : 'false');
		if (isOpen) {
			nav.removeAttribute('aria-hidden');
			root.documentElement.setAttribute('data-ns-mobile-nav-open', '1');
			backdrop?.removeAttribute?.('hidden');
			lockPageScroll();
			if (focusOnOpen) (closeBtn || getFocusableItems()[0])?.focus?.();
		} else {
			nav.setAttribute('aria-hidden', 'true');
			root.documentElement.removeAttribute('data-ns-mobile-nav-open');
			backdrop?.setAttribute?.('hidden', 'hidden');
			unlockPageScroll();
		}
	};

	const closeMobileNav = (restoreFocus = false) => {
		if (nav.getAttribute('data-neora-nav-open') !== '1') return;
		nav.removeAttribute('data-neora-nav-open');
		syncMobileNavState(false);
		if (restoreFocus) (toggle || lastFocusedElement)?.focus?.();
	};

	// The parent theme owns the hamburger's open-state toggle. This observer
	// synchronizes the child drawer, scroll lock, accessibility and backdrop.
	syncMobileNavState(false);
	if (MutationObserverCtor) {
		const observer = new MutationObserverCtor(() => {
			const isOpen = nav.getAttribute('data-neora-nav-open') === '1';
			syncMobileNavState(isOpen);
		});
		observer.observe(nav, { attributes: true, attributeFilter: ['data-neora-nav-open'] });
		cleanups.push(() => observer.disconnect());
	}

	const onNavClick = (event) => {
		const link = event?.target?.closest?.('a[href]');
		if (link && !link.hasAttribute('target')) closeMobileNav(false);
	};
	nav.addEventListener?.('click', onNavClick);
	cleanups.push(() => nav.removeEventListener?.('click', onNavClick));

	const onCloseClick = () => closeMobileNav(true);
	closeBtn?.addEventListener?.('click', onCloseClick);
	cleanups.push(() => closeBtn?.removeEventListener?.('click', onCloseClick));

	const onBackdropClick = () => closeMobileNav(true);
	backdrop?.addEventListener?.('click', onBackdropClick);
	cleanups.push(() => backdrop?.removeEventListener?.('click', onBackdropClick));

	const onKeyDown = (event) => {
		if (nav.getAttribute('data-neora-nav-open') !== '1') return;
		if (event.key === 'Escape') {
			event.preventDefault();
			closeMobileNav(true);
			return;
		}
		if (event.key !== 'Tab') return;
		const items = getFocusableItems();
		if (!items.length) {
			event.preventDefault();
			closeBtn?.focus?.();
			return;
		}
		const first = items[0];
		const last = items[items.length - 1];
		if (event.shiftKey && (root.activeElement === first || root.activeElement === nav)) {
			event.preventDefault();
			last.focus();
		} else if (!event.shiftKey && root.activeElement === last) {
			event.preventDefault();
			first.focus();
		}
	};
	root.addEventListener?.('keydown', onKeyDown);
	cleanups.push(() => root.removeEventListener?.('keydown', onKeyDown));

	if (view && typeof view.matchMedia === 'function') {
		const mql = view.matchMedia('(min-width: 961px)');
		const onDesktopSwitch = (event) => {
			if (event?.matches) closeMobileNav(false);
		};
		mql?.addEventListener?.('change', onDesktopSwitch);
		cleanups.push(() => mql?.removeEventListener?.('change', onDesktopSwitch));
	}

	cleanups.push(() => unlockPageScroll());
	return cleanups;
}

export function initSearchModal(root = document) {
	if (!root || typeof root.querySelector !== 'function' || typeof root.querySelectorAll !== 'function') {
		return [];
	}

	const modal = root.querySelector('[data-ns-search-modal]');
	const triggers = Array.from(root.querySelectorAll('[data-ns-search-open]'));
	if (!modal || !triggers.length) {
		return [];
	}

	const cleanups = [];
	const input = modal.querySelector('[data-ns-search-input], input[type="search"]');
	const closers = Array.from(modal.querySelectorAll('[data-ns-search-close]'));
	const dialog = modal.querySelector('.ns-search-modal__dialog');
	let lastTrigger = null;

	const isOpen = () => modal.getAttribute('data-ns-search-open-state') === '1';

	const setExpanded = (expanded) => {
		triggers.forEach((btn) => {
			btn.setAttribute?.('aria-expanded', expanded ? 'true' : 'false');
		});
	};

	const closeModal = (restoreFocus = true) => {
		if (!isOpen() && modal.getAttribute('aria-hidden') === 'true') return;
		modal.removeAttribute('data-ns-search-open-state');
		modal.setAttribute('aria-hidden', 'true');
		modal.setAttribute('hidden', 'hidden');
		setExpanded(false);
		if (restoreFocus) {
			lastTrigger?.focus?.();
			lastTrigger = null;
		}
	};

	const openModal = (trigger = null) => {
		lastTrigger = trigger || lastTrigger || triggers[0];
		const nav = root.querySelector('[data-neora-nav]');
		if (nav && nav.getAttribute('data-neora-nav-open') === '1') {
			nav.removeAttribute('data-neora-nav-open');
			root.querySelector('[data-neora-nav-toggle]')?.setAttribute?.('aria-expanded', 'false');
			root.documentElement?.removeAttribute?.('data-ns-mobile-nav-open');
			root.querySelector('[data-ns-nav-backdrop]')?.setAttribute?.('hidden', 'hidden');
		}
		modal.removeAttribute('hidden');
		modal.setAttribute('aria-hidden', 'false');
		modal.setAttribute('data-ns-search-open-state', '1');
		setExpanded(true);
		input?.focus?.();
	};

	triggers.forEach((btn) => {
		const onTriggerClick = (event) => {
			event?.preventDefault?.();
			openModal(btn);
		};
		btn.addEventListener?.('click', onTriggerClick);
		cleanups.push(() => btn.removeEventListener?.('click', onTriggerClick));
	});

	closers.forEach((el) => {
		const onCloseClick = (event) => {
			event?.preventDefault?.();
			closeModal(true);
		};
		el.addEventListener?.('click', onCloseClick);
		cleanups.push(() => el.removeEventListener?.('click', onCloseClick));
	});

	const getFocusableItems = () => {
		if (!dialog || typeof dialog.querySelectorAll !== 'function') return [];
		return Array.from(dialog.querySelectorAll(
			'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])'
		));
	};

	const onKeyDown = (event) => {
		if (!event) return;
		if ((event.metaKey || event.ctrlKey) && String(event.key).toLowerCase() === 'k') {
			const tag = String(event.target?.tagName || '').toLowerCase();
			if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
				event.preventDefault?.();
				if (isOpen()) closeModal(true);
				else openModal(triggers[0]);
				return;
			}
		}

		if (!isOpen()) return;

		if (event.key === 'Escape') {
			event.preventDefault?.();
			closeModal(true);
			return;
		}

		if (event.key === 'Tab') {
			const items = getFocusableItems();
			if (!items.length) return;
			const first = items[0];
			const last = items[items.length - 1];
			if (event.shiftKey && root.activeElement === first) {
				event.preventDefault?.();
				last.focus?.();
			} else if (!event.shiftKey && root.activeElement === last) {
				event.preventDefault?.();
				first.focus?.();
			}
		}
	};

	root.addEventListener?.('keydown', onKeyDown);
	cleanups.push(() => root.removeEventListener?.('keydown', onKeyDown));

	return cleanups;
}

export function bootNeoraChild(root = document) {
	if (!root || !root.documentElement) return false;
	root.documentElement.setAttribute('data-neora-child-ready', '1');

	const targets = root.querySelectorAll?.(
		'.ns-project, .ns-service, .ns-feature-item, .ns-process-step, .ns-value-card, .ns-service-item, .ns-article-card'
	) || [];
	if ('IntersectionObserver' in globalThis && !globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
		const observer = new IntersectionObserver((entries) => {
			entries.forEach((entry) => {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-visible');
					observer.unobserve(entry.target);
				}
			});
		}, { threshold: 0.12 });
		targets.forEach((item) => {
			item.classList.add('will-reveal');
			observer.observe(item);
		});
	}

	initHeaderEnhancements(root);
	initSearchModal(root);
	initPortfolioFilters(root);
	initContactFormValidation(root);
	return true;
}

if (typeof document !== 'undefined') bootNeoraChild(document);
