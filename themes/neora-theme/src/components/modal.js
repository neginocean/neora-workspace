/**
 * Neora UI Component — Conditional Accessible Modal Controller.
 */

export function initModals(root = document) {
	if (!root || typeof root.querySelectorAll !== 'function') {
		return null;
	}

	let activeModal = null;
	let lastTrigger = null;

	const getModal = (id) => {
		if (!id) {
			return null;
		}
		if (typeof root.getElementById === 'function') {
			return root.getElementById(id);
		}
		return root.querySelector(`[id="${id}"]`);
	};

	const closeModal = (modalEl) => {
		if (!modalEl) {
			return;
		}
		modalEl.setAttribute('aria-hidden', 'true');
		modalEl.setAttribute('hidden', '');
		if (activeModal === modalEl) {
			activeModal = null;
		}
		if (lastTrigger && typeof lastTrigger.focus === 'function') {
			lastTrigger.focus();
			lastTrigger = null;
		}
	};

	const openModal = (id, trigger = null) => {
		const modalEl = getModal(id);
		if (!modalEl) {
			return false;
		}
		if (activeModal && activeModal !== modalEl) {
			closeModal(activeModal);
		}
		lastTrigger = trigger;
		activeModal = modalEl;
		if (typeof modalEl.removeAttribute === 'function') {
			modalEl.removeAttribute('hidden');
		}
		modalEl.setAttribute('aria-hidden', 'false');
		const closeBtn = typeof modalEl.querySelector === 'function'
			? modalEl.querySelector('[data-neora-modal-close]')
			: null;
		if (closeBtn && typeof closeBtn.focus === 'function') {
			closeBtn.focus();
		}
		return true;
	};

	const handleClick = (event) => {
		const target = event && event.target;
		if (!target || typeof target.closest !== 'function') {
			return;
		}
		const opener = target.closest('[data-neora-modal-open]');
		if (opener) {
			const id = opener.getAttribute('data-neora-modal-open');
			openModal(id, opener);
			return;
		}
		const closer = target.closest('[data-neora-modal-close]');
		if (closer) {
			const id = closer.getAttribute('data-neora-modal-close');
			closeModal(getModal(id) || activeModal);
		}
	};

	const handleKeyDown = (event) => {
		if (event && event.key === 'Escape' && activeModal) {
			closeModal(activeModal);
		}
	};

	if (typeof root.addEventListener === 'function') {
		root.addEventListener('click', handleClick);
		root.addEventListener('keydown', handleKeyDown);
	}

	return {
		openModal,
		closeModal,
		getActiveModal: () => activeModal,
		destroy: () => {
			if (typeof root.removeEventListener === 'function') {
				root.removeEventListener('click', handleClick);
				root.removeEventListener('keydown', handleKeyDown);
			}
		},
	};
}

if (typeof document !== 'undefined') {
	initModals(document);
}
