/**
 * Neora UI Component — Conditional Accessible Tabs Controller.
 */

export function initTabs(root = document) {
	if (!root || typeof root.querySelectorAll !== 'function') {
		return null;
	}

	const tabGroups = Array.from(root.querySelectorAll('[data-neora-tabs]'));
	const cleanups = [];

	for (const group of tabGroups) {
		const triggers = Array.from(group.querySelectorAll('[data-neora-tab-trigger]'));
		const panels = Array.from(group.querySelectorAll('[data-neora-tab-panel]'));
		if (!triggers.length || !panels.length) {
			continue;
		}

		const activate = (idx, focusTab = false) => {
			for (let i = 0; i < triggers.length; i += 1) {
				const selected = i === idx;
				triggers[i].setAttribute('aria-selected', selected ? 'true' : 'false');
				triggers[i].setAttribute('tabindex', selected ? '0' : '-1');
				if (selected && focusTab && typeof triggers[i].focus === 'function') {
					triggers[i].focus();
				}
			}
			for (let i = 0; i < panels.length; i += 1) {
				const selected = i === idx;
				if (selected && typeof panels[i].removeAttribute === 'function') {
					panels[i].removeAttribute('hidden');
				} else {
					panels[i].setAttribute('hidden', '');
				}
			}
		};

		const onClick = (event) => {
			const target = event && event.target;
			const trigger = target && typeof target.closest === 'function'
				? target.closest('[data-neora-tab-trigger]')
				: null;
			if (!trigger) {
				return;
			}
			const idx = Number(trigger.getAttribute('data-neora-tab-trigger'));
			if (!Number.isNaN(idx)) {
				activate(idx);
			}
		};

		const onKeyDown = (event) => {
			const target = event && event.target;
			const idx = triggers.indexOf(target);
			if (idx === -1 || !event) {
				return;
			}
			if (event.key === 'ArrowRight') {
				activate((idx + 1) % triggers.length, true);
			} else if (event.key === 'ArrowLeft') {
				activate((idx - 1 + triggers.length) % triggers.length, true);
			}
		};

		if (typeof group.addEventListener === 'function') {
			group.addEventListener('click', onClick);
			group.addEventListener('keydown', onKeyDown);
			cleanups.push(() => {
				if (typeof group.removeEventListener === 'function') {
					group.removeEventListener('click', onClick);
					group.removeEventListener('keydown', onKeyDown);
				}
			});
		}
	}

	return {
		destroy: () => {
			for (const fn of cleanups) {
				fn();
			}
		},
	};
}

if (typeof document !== 'undefined') {
	initTabs(document);
}
