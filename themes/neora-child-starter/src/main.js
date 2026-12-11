/**
 * Neora Studio — lightweight progressive enhancement source.
 */
export const NEORA_CHILD_VERSION = '0.2.0';

export function initPortfolioFilters(root = document) {
	if (!root || typeof root.querySelectorAll !== 'function') return [];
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
				status.textContent = `${visibleCount} items shown`;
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

export function initContactFormValidation(root = document) {
	if (!root || typeof root.querySelectorAll !== 'function') return [];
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
					statusEl.textContent = 'Please complete your name, a valid email address, and your message.';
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

	initPortfolioFilters(root);
	initContactFormValidation(root);
	return true;
}

if (typeof document !== 'undefined') bootNeoraChild(document);
