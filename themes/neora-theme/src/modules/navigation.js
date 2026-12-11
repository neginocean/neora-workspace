/**
 * Neora Theme — Accessible Navigation Controller.
 */

export function initNavigation(root = document) {
	if (!root || typeof root.querySelector !== 'function') {
		return null;
	}

	const toggle = root.querySelector('[data-neora-nav-toggle]');
	const controlledId = toggle && typeof toggle.getAttribute === 'function'
		? toggle.getAttribute('aria-controls')
		: '';
	const nav = (controlledId && typeof root.getElementById === 'function' && root.getElementById(controlledId))
		|| root.querySelector('[data-neora-nav]');

	if (!toggle || !nav) {
		return null;
	}

	const setOpen = (nextOpen, options = {}) => {
		const openState = Boolean(nextOpen);
		toggle.setAttribute('aria-expanded', openState ? 'true' : 'false');

		if (openState) {
			nav.setAttribute('data-neora-nav-open', '1');
		} else if (typeof nav.removeAttribute === 'function') {
			nav.removeAttribute('data-neora-nav-open');
		} else {
			nav.setAttribute('data-neora-nav-open', '0');
		}

		if (!openState && options.restoreFocus && typeof toggle.focus === 'function') {
			toggle.focus();
		}
	};

	const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';

	const handleToggleClick = () => {
		setOpen(!isOpen());
	};

	const handleKeyDown = (event) => {
		if (event && event.key === 'Escape' && isOpen()) {
			setOpen(false, { restoreFocus: true });
		}
	};

	const handleOutsideClick = (event) => {
		if (!isOpen() || !event || !event.target) {
			return;
		}
		const insideNav = typeof nav.contains === 'function' && nav.contains(event.target);
		const insideToggle = typeof toggle.contains === 'function' && toggle.contains(event.target);
		if (!insideNav && !insideToggle) {
			setOpen(false);
		}
	};

	if (typeof toggle.addEventListener === 'function') {
		toggle.addEventListener('click', handleToggleClick);
	}
	if (typeof root.addEventListener === 'function') {
		root.addEventListener('keydown', handleKeyDown);
		root.addEventListener('click', handleOutsideClick);
	}

	return {
		isOpen,
		open: () => setOpen(true),
		close: (options = {}) => setOpen(false, options),
		toggle: handleToggleClick,
		destroy: () => {
			if (typeof toggle.removeEventListener === 'function') {
				toggle.removeEventListener('click', handleToggleClick);
			}
			if (typeof root.removeEventListener === 'function') {
				root.removeEventListener('keydown', handleKeyDown);
				root.removeEventListener('click', handleOutsideClick);
			}
		},
	};
}
