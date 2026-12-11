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
	const header = root.querySelector('[data-neora-header]');
	const nav = root.querySelector('[data-neora-nav]');
	const toggle = root.querySelector('[data-neora-nav-toggle]');
	const backdrop = root.querySelector('[data-ns-nav-backdrop]');
	const closeBtn = root.querySelector('[data-neora-nav-close]');

	if (header && view) {
		const updateScrolled = () => {
			const scrolled = (view.scrollY || view.pageYOffset || 0) > 12;
			if (scrolled) {
				header.setAttribute('data-ns-scrolled', '1');
			} else {
				header.removeAttribute('data-ns-scrolled');
			}
		};
		updateScrolled();
		view.addEventListener?.('scroll', updateScrolled, { passive: true });
		cleanups.push(() => view.removeEventListener?.('scroll', updateScrolled));
	}

	const syncMobileNavState = () => {
		if (!nav) return;
		const isOpen = nav.getAttribute('data-neora-nav-open') === '1';
		if (isOpen) {
			root.documentElement.setAttribute('data-ns-mobile-nav-open', '1');
			backdrop?.removeAttribute?.('hidden');
		} else {
			root.documentElement.removeAttribute?.('data-ns-mobile-nav-open');
			backdrop?.setAttribute?.('hidden', 'hidden');
		}
	};

	const closeMobileNav = (restoreFocus = false) => {
		if (!nav || nav.getAttribute('data-neora-nav-open') !== '1') return;
		nav.removeAttribute?.('data-neora-nav-open');
		toggle?.setAttribute?.('aria-expanded', 'false');
		syncMobileNavState();
		if (restoreFocus) {
			toggle?.focus?.();
		}
	};

	if (nav) {
		syncMobileNavState();
		if (typeof MutationObserver === 'function') {
			const observer = new MutationObserver(syncMobileNavState);
			observer.observe(nav, { attributes: true, attributeFilter: ['data-neora-nav-open'] });
			cleanups.push(() => observer.disconnect());
		}

		const onNavClick = (event) => {
			const link = event?.target?.closest?.('a[href]');
			if (!link) return;
			const href = link.getAttribute('href') || '';
			if (href.startsWith('#')) {
				closeMobileNav(false);
			}
		};
		nav.addEventListener?.('click', onNavClick);
		cleanups.push(() => nav.removeEventListener?.('click', onNavClick));
	}

	if (closeBtn) {
		const onCloseClick = () => closeMobileNav(true);
		closeBtn.addEventListener?.('click', onCloseClick);
		cleanups.push(() => closeBtn.removeEventListener?.('click', onCloseClick));
	}

	if (backdrop) {
		const onBackdropClick = () => closeMobileNav(true);
		backdrop.addEventListener?.('click', onBackdropClick);
		cleanups.push(() => backdrop.removeEventListener?.('click', onBackdropClick));
	}

	if (view && typeof view.matchMedia === 'function') {
		const mql = view.matchMedia('(min-width: 961px)');
		const onDesktopSwitch = (e) => {
			if (e?.matches) {
				closeMobileNav(false);
			}
		};
		mql?.addEventListener?.('change', onDesktopSwitch);
		cleanups.push(() => mql?.removeEventListener?.('change', onDesktopSwitch));
	}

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
	initPortfolioFilters(root);
	initContactFormValidation(root);
	return true;
}

if (typeof document !== 'undefined') bootNeoraChild(document);
