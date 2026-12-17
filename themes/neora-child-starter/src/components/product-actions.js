/**
 * Neora Studio — Single Product Gallery, Rail Paging, Lightbox, Quantity Stepper,
 * Tier Sync & Store API Actions.
 *
 * Strictly uses safe DOM APIs (createElement + textContent), preserves native
 * WooCommerce variation/add-on forms, and syncs simple quick-add with mini-cart.
 */

const DEFAULT_PRODUCT_I18N = {
	adding: 'Adding to Bag…',
	added: 'Added to Bag',
	addError: 'Submitting standard bag request…',
	qtyDecrease: 'Decrease quantity',
	qtyIncrease: 'Increase quantity',
	tierSelected: 'Selected tier:',
	imageSelected: 'Preview image updated.',
	prevThumb: 'Previous gallery thumbnails',
	nextThumb: 'Next gallery thumbnails',
	openLightbox: 'Expand product preview',
	closeLightbox: 'Close product preview',
	prevImage: 'Previous image',
	nextImage: 'Next image',
	tabSelected: 'Section selected:',
	prevReview: 'Previous review',
	nextReview: 'Next review',
	prevRelated: 'Previous related products',
	nextRelated: 'Next related products',
	selectOptions: 'Select Options',
};

const VISIBLE_RAIL_COUNT = 4;

function getProductConfig(overrideConfig = null) {
	const commerce =
		(typeof globalThis !== 'undefined' &&
			globalThis.NeoraThemeConfig &&
			typeof globalThis.NeoraThemeConfig.commerce === 'object' &&
			globalThis.NeoraThemeConfig.commerce) ||
		{};

	const merged = {
		...commerce,
		...(overrideConfig && typeof overrideConfig === 'object' ? overrideConfig : {}),
	};

	const storeCartUrl = String(merged.storeCartUrl || '/wp-json/wc/store/v1/cart').replace(/\/$/, '');
	merged.storeCartUrl = storeCartUrl;
	merged.storeAddItemUrl = String(merged.storeAddItemUrl || `${storeCartUrl}/add-item`);
	merged.productI18n = {
		...DEFAULT_PRODUCT_I18N,
		...(commerce.productI18n && typeof commerce.productI18n === 'object' ? commerce.productI18n : {}),
		...(overrideConfig?.productI18n && typeof overrideConfig.productI18n === 'object'
			? overrideConfig.productI18n
			: {}),
	};

	return merged;
}

export function hasThirdPartyFormInputs(formEl) {
	if (!formEl || typeof formEl.querySelectorAll !== 'function') {
		return false;
	}
	const controls = Array.from(formEl.querySelectorAll('input, select, textarea'));
	const allowedNames = new Set(['add-to-cart', 'quantity', 'product_id', 'variation_id']);
	for (const ctrl of controls) {
		const type = String(ctrl.type || '').toLowerCase();
		if (type === 'submit' || type === 'button') {
			continue;
		}
		const name = String(ctrl.name || '');
		if (!name) {
			continue;
		}
		if (!allowedNames.has(name) && !name.startsWith('attribute_')) {
			return true;
		}
	}
	return false;
}

export function initProductActions(options = {}) {
	const doc = options.document || (typeof document !== 'undefined' ? document : null);
	const win = options.window || (typeof window !== 'undefined' ? window : globalThis);
	const fetchImpl = options.fetch || (typeof fetch === 'function' ? fetch.bind(globalThis) : null);

	if (!doc || typeof doc.querySelector !== 'function') {
		return null;
	}

	const purchaseBox = doc.querySelector('[data-neora-product-purchase="1"]');
	const galleryBox = doc.querySelector('[data-neora-product-gallery="1"]');
	const tierGrid = doc.querySelector('[data-neora-tier-grid="1"]');
	const tabsRoot = doc.querySelector('[data-neora-tabs="1"]');
	const reviewsRoot = doc.querySelector('[data-neora-reviews="1"]');
	const relatedRoot = doc.querySelector('[data-neora-related-carousel="1"]');
	const stickyBar = doc.querySelector('[data-neora-sticky-bar="1"]');
	if (!purchaseBox && !galleryBox && !tierGrid && !tabsRoot && !reviewsRoot && !relatedRoot && !stickyBar) {
		return null;
	}

	const config = getProductConfig(options.config);
	const statusEl = doc.querySelector('[data-neora-product-status="1"]');
	const mainImage = galleryBox?.querySelector('[data-neora-main-image="1"]') || null;
	const thumbs = galleryBox ? Array.from(galleryBox.querySelectorAll('[data-neora-gallery-thumb="1"]')) : [];
	const railPrevBtn = galleryBox?.querySelector('[data-neora-rail-prev="1"]') || null;
	const railNextBtn = galleryBox?.querySelector('[data-neora-rail-next="1"]') || null;
	const lightboxEl = galleryBox?.querySelector('[data-neora-lightbox="1"]') || null;
	const lightboxOpenBtn = galleryBox?.querySelector('[data-neora-lightbox-open="1"]') || null;
	const lightboxImg = lightboxEl?.querySelector('[data-neora-lightbox-img="1"]') || null;
	const lightboxCounter = lightboxEl?.querySelector('[data-neora-lightbox-counter="1"]') || null;
	const lightboxCloseEls = lightboxEl ? Array.from(lightboxEl.querySelectorAll('[data-neora-lightbox-close="1"]')) : [];
	const lightboxPrevBtn = lightboxEl?.querySelector('[data-neora-lightbox-prev="1"]') || null;
	const lightboxNextBtn = lightboxEl?.querySelector('[data-neora-lightbox-next="1"]') || null;

	const cartForm = purchaseBox?.querySelector('form.cart') || null;
	const productId = Number(purchaseBox?.getAttribute('data-product-id') || '0');
	const productType = String(purchaseBox?.getAttribute('data-product-type') || 'simple');
	let currentNonce = String(config.nonce || '');
	let activeIndex = Math.max(
		0,
		thumbs.findIndex((item) => item.getAttribute('aria-pressed') === 'true')
	);
	let railOffset = 0;
	let lastFocusedEl = null;
	const cleanups = [];

	const announce = (msg) => {
		if (statusEl) {
			statusEl.textContent = String(msg || '');
		}
	};

	const captureNonce = (response) => {
		const nextNonce = response?.headers?.get?.('Nonce') || response?.headers?.get?.('nonce');
		if (nextNonce) {
			currentNonce = String(nextNonce);
		}
	};

	const syncRailWindow = (targetOffset = railOffset) => {
		if (!thumbs.length) {
			return;
		}
		const maxOffset = Math.max(0, thumbs.length - VISIBLE_RAIL_COUNT);
		railOffset = Math.min(maxOffset, Math.max(0, targetOffset));
		for (let i = 0; i < thumbs.length; i += 1) {
			const thumb = thumbs[i];
			const inWindow = thumbs.length <= VISIBLE_RAIL_COUNT || (i >= railOffset && i < railOffset + VISIBLE_RAIL_COUNT);
			if (inWindow) {
				thumb.removeAttribute?.('hidden');
			} else {
				thumb.setAttribute?.('hidden', 'hidden');
			}
		}
		if (railPrevBtn) {
			railPrevBtn.disabled = railOffset <= 0;
		}
		if (railNextBtn) {
			railNextBtn.disabled = railOffset >= maxOffset;
		}
	};

	const syncLightboxMedia = () => {
		if (!lightboxEl) {
			return;
		}
		const activeThumb = thumbs[activeIndex] || null;
		const fullSrc =
			activeThumb?.getAttribute('data-full-src') ||
			activeThumb?.getAttribute('data-large-src') ||
			mainImage?.src ||
			'';
		const altText =
			activeThumb?.getAttribute('data-large-alt') ||
			mainImage?.alt ||
			'';
		if (lightboxImg && fullSrc) {
			lightboxImg.src = fullSrc;
			lightboxImg.alt = altText;
		}
		if (lightboxCounter && thumbs.length > 0) {
			lightboxCounter.textContent = `${activeIndex + 1} / ${thumbs.length}`;
		}
	};

	const selectGalleryIndex = (nextIdx, announceUpdate = true) => {
		if (!thumbs.length) {
			return;
		}
		const wrapped = ((nextIdx % thumbs.length) + thumbs.length) % thumbs.length;
		activeIndex = wrapped;
		const thumb = thumbs[wrapped];
		const nextSrc = thumb.getAttribute('data-large-src') || '';
		const nextAlt = thumb.getAttribute('data-large-alt') || '';
		if (mainImage && nextSrc) {
			mainImage.src = nextSrc;
			if (typeof mainImage.removeAttribute === 'function') {
				mainImage.removeAttribute('srcset');
			}
			if (nextAlt) {
				mainImage.alt = nextAlt;
			}
		}
		for (let i = 0; i < thumbs.length; i += 1) {
			const item = thumbs[i];
			const active = i === wrapped;
			item.classList?.toggle?.('is-active', active);
			item.setAttribute('aria-pressed', active ? 'true' : 'false');
		}
		if (wrapped < railOffset) {
			syncRailWindow(wrapped);
		} else if (wrapped >= railOffset + VISIBLE_RAIL_COUNT) {
			syncRailWindow(wrapped - VISIBLE_RAIL_COUNT + 1);
		}
		syncLightboxMedia();
		if (announceUpdate) {
			announce(config.productI18n.imageSelected);
		}
	};

	// 1. Gallery thumbnail switcher & vertical rail paging
	syncRailWindow(0);
	for (let i = 0; i < thumbs.length; i += 1) {
		const thumb = thumbs[i];
		const onThumbClick = () => selectGalleryIndex(i, true);
		thumb.addEventListener('click', onThumbClick);
		cleanups.push(() => thumb.removeEventListener('click', onThumbClick));
	}
	if (railPrevBtn) {
		const onRailPrev = () => syncRailWindow(railOffset - 1);
		railPrevBtn.addEventListener('click', onRailPrev);
		cleanups.push(() => railPrevBtn.removeEventListener('click', onRailPrev));
	}
	if (railNextBtn) {
		const onRailNext = () => syncRailWindow(railOffset + 1);
		railNextBtn.addEventListener('click', onRailNext);
		cleanups.push(() => railNextBtn.removeEventListener('click', onRailNext));
	}

	// 1b. Accessible gallery lightbox
	const isLightboxOpen = () => Boolean(lightboxEl && lightboxEl.getAttribute('hidden') === null);
	const openLightbox = () => {
		if (!lightboxEl) {
			return;
		}
		lastFocusedEl = doc.activeElement || lightboxOpenBtn || null;
		syncLightboxMedia();
		lightboxEl.removeAttribute('hidden');
		const closeBtn = lightboxCloseEls.find((el) => el.tagName === 'BUTTON') || lightboxCloseEls[0];
		closeBtn?.focus?.();
	};
	const closeLightbox = () => {
		if (!lightboxEl || !isLightboxOpen()) {
			return;
		}
		lightboxEl.setAttribute('hidden', 'hidden');
		lastFocusedEl?.focus?.();
		lastFocusedEl = null;
	};
	if (lightboxOpenBtn && lightboxEl) {
		lightboxOpenBtn.addEventListener('click', openLightbox);
		cleanups.push(() => lightboxOpenBtn.removeEventListener('click', openLightbox));
	}
	for (const closeEl of lightboxCloseEls) {
		closeEl.addEventListener('click', closeLightbox);
		cleanups.push(() => closeEl.removeEventListener('click', closeLightbox));
	}
	if (lightboxPrevBtn) {
		const onLbPrev = () => selectGalleryIndex(activeIndex - 1, true);
		lightboxPrevBtn.addEventListener('click', onLbPrev);
		cleanups.push(() => lightboxPrevBtn.removeEventListener('click', onLbPrev));
	}
	if (lightboxNextBtn) {
		const onLbNext = () => selectGalleryIndex(activeIndex + 1, true);
		lightboxNextBtn.addEventListener('click', onLbNext);
		cleanups.push(() => lightboxNextBtn.removeEventListener('click', onLbNext));
	}
	if (lightboxEl && typeof doc.addEventListener === 'function') {
		const onDocKeyDown = (event) => {
			if (!isLightboxOpen()) {
				return;
			}
			if (event?.key === 'Escape') {
				event.preventDefault?.();
				closeLightbox();
			} else if (event?.key === 'ArrowLeft') {
				event.preventDefault?.();
				selectGalleryIndex(activeIndex - 1, true);
			} else if (event?.key === 'ArrowRight') {
				event.preventDefault?.();
				selectGalleryIndex(activeIndex + 1, true);
			}
		};
		doc.addEventListener('keydown', onDocKeyDown);
		cleanups.push(() => doc.removeEventListener('keydown', onDocKeyDown));
	}

	// 2. Quantity stepper enhancement inside .quantity
	const qtyContainers = purchaseBox ? Array.from(purchaseBox.querySelectorAll('.quantity')) : [];
	for (const qtyBox of qtyContainers) {
		const input = qtyBox.querySelector('input.qty');
		if (!input || String(input.type || '').toLowerCase() === 'hidden') {
			continue;
		}
		if (qtyBox.getAttribute('data-neora-stepper-ready') === '1') {
			continue;
		}
		qtyBox.setAttribute('data-neora-stepper-ready', '1');

		const decBtn = doc.createElement('button');
		decBtn.type = 'button';
		decBtn.className = 'ns-qty-stepper-btn ns-qty-stepper-btn--dec';
		decBtn.textContent = '−';
		decBtn.setAttribute('aria-label', config.productI18n.qtyDecrease);

		const incBtn = doc.createElement('button');
		incBtn.type = 'button';
		incBtn.className = 'ns-qty-stepper-btn ns-qty-stepper-btn--inc';
		incBtn.textContent = '+';
		incBtn.setAttribute('aria-label', config.productI18n.qtyIncrease);

		const adjustQty = (direction) => {
			const step = Math.max(1, Number(input.getAttribute('step') || input.step || 1) || 1);
			const min = Number(input.getAttribute('min') || input.min || 1) || 1;
			const rawMax = input.getAttribute('max') || input.max;
			const max = rawMax !== '' && rawMax !== null && Number.isFinite(Number(rawMax)) ? Number(rawMax) : Infinity;
			const current = Number(input.value || min) || min;
			const next = Math.min(max, Math.max(min, current + direction * step));
			input.value = String(next);
			if (typeof win.Event === 'function' && typeof input.dispatchEvent === 'function') {
				input.dispatchEvent(new win.Event('change', { bubbles: true }));
			}
		};

		const onDec = () => adjustQty(-1);
		const onInc = () => adjustQty(1);
		decBtn.addEventListener('click', onDec);
		incBtn.addEventListener('click', onInc);
		cleanups.push(() => {
			decBtn.removeEventListener('click', onDec);
			incBtn.removeEventListener('click', onInc);
		});

		if (typeof qtyBox.prepend === 'function') {
			qtyBox.prepend(decBtn);
		} else {
			qtyBox.insertBefore(decBtn, input);
		}
		qtyBox.appendChild(incBtn);
	}

	// 3. Pricing Tier selection sync with WooCommerce variation selects
	const tierButtons = tierGrid ? Array.from(tierGrid.querySelectorAll('[data-neora-select-variation="1"]')) : [];
	for (const btn of tierButtons) {
		const onTierClick = () => {
			let attrs;
			try {
				attrs = JSON.parse(btn.getAttribute('data-attributes') || '{}') || {};
			} catch {
				attrs = {};
			}
			if (cartForm && typeof cartForm.querySelector === 'function') {
				for (const [attrName, attrVal] of Object.entries(attrs)) {
					const select = cartForm.querySelector(`select[name="${attrName}"]`);
					if (select) {
						select.value = String(attrVal || '');
						if (typeof win.Event === 'function' && typeof select.dispatchEvent === 'function') {
							select.dispatchEvent(new win.Event('change', { bubbles: true }));
						}
					}
				}
				if (win?.jQuery && typeof win.jQuery === 'function') {
					win.jQuery(cartForm).trigger('check_variations');
				}
			}

			for (const item of tierButtons) {
				const selected = item === btn;
				item.setAttribute('aria-pressed', selected ? 'true' : 'false');
				const card = item.closest?.('.ns-tier-card');
				card?.classList?.toggle?.('is-selected', selected);
			}
			const tierLabel = btn.getAttribute('data-tier-label') || '';
			announce(`${config.productI18n.tierSelected} ${tierLabel}`.trim());
			purchaseBox?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
		};
		btn.addEventListener('click', onTierClick);
		cleanups.push(() => btn.removeEventListener('click', onTierClick));
	}

	// 4. Progressive Store API submit on clean simple-product forms
	const addViaStoreApi = async (id, qty, allowRetry = true) => {
		if (!fetchImpl) {
			throw new Error('Fetch API unavailable');
		}
		const headers = {
			Accept: 'application/json',
			'Content-Type': 'application/json',
		};
		if (currentNonce) {
			headers.Nonce = currentNonce;
		}
		const response = await fetchImpl(config.storeAddItemUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers,
			body: JSON.stringify({
				id: Number(id),
				quantity: Math.max(1, Number(qty) || 1),
			}),
		});
		captureNonce(response);
		if (response.status === 403 && allowRetry) {
			const refreshRes = await fetchImpl(config.storeCartUrl, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
			});
			captureNonce(refreshRes);
			return addViaStoreApi(id, qty, false);
		}
		if (!response.ok) {
			throw new Error(`Store API add-item failed (${response.status})`);
		}
		return response.json();
	};

	const submitSimplePurchase = async () => {
		if (!cartForm || productId <= 0) {
			return false;
		}
		const qtyInput = cartForm.querySelector('input.qty');
		const qty = qtyInput ? Math.max(1, Number(qtyInput.value || 1) || 1) : 1;
		const submitBtn = cartForm.querySelector('.single_add_to_cart_button');
		const originalText = submitBtn ? submitBtn.textContent : '';

		if (submitBtn) {
			submitBtn.disabled = true;
			submitBtn.textContent = config.productI18n.adding;
		}
		announce(config.productI18n.adding);

		try {
			const cart = await addViaStoreApi(productId, qty);
			if (submitBtn) {
				submitBtn.textContent = config.productI18n.added;
			}
			announce(config.productI18n.added);

			if (typeof doc.dispatchEvent === 'function' && typeof win.CustomEvent === 'function') {
				doc.dispatchEvent(
					new win.CustomEvent('added_to_cart', {
						bubbles: true,
						detail: { productId, cart },
					})
				);
			}

			if (submitBtn && typeof win.setTimeout === 'function') {
				win.setTimeout(() => {
					submitBtn.textContent = originalText;
					submitBtn.disabled = false;
				}, 1600);
			} else if (submitBtn) {
				submitBtn.disabled = false;
			}
			return true;
		} catch {
			announce(config.productI18n.addError);
			if (submitBtn) {
				submitBtn.textContent = originalText;
				submitBtn.disabled = false;
			}
			return false;
		}
	};

	if (cartForm && productType === 'simple' && !hasThirdPartyFormInputs(cartForm)) {
		const onSubmit = async (event) => {
			if (cartForm.getAttribute('data-neora-native-submit') === '1') {
				return;
			}
			event.preventDefault();
			const ok = await submitSimplePurchase();
			if (!ok && typeof cartForm.submit === 'function') {
				cartForm.setAttribute('data-neora-native-submit', '1');
				cartForm.submit();
			}
		};
		cartForm.addEventListener('submit', onSubmit);
		cleanups.push(() => cartForm.removeEventListener('submit', onSubmit));
	}


	// 5. Custom WAI-ARIA Product Information Tabs
	const tabButtons = tabsRoot ? Array.from(tabsRoot.querySelectorAll('[data-neora-tab-trigger]')) : [];
	const tabPanels = tabsRoot ? Array.from(tabsRoot.querySelectorAll('[data-neora-tab-panel]')) : [];
	const activateTab = (targetId, moveFocus = false) => {
		if (!tabButtons.length || !tabPanels.length) {
			return;
		}
		let activeLabel = '';
		for (const btn of tabButtons) {
			const id = btn.getAttribute('data-neora-tab-trigger') || '';
			const isActive = id === targetId;
			btn.classList?.toggle?.('is-active', isActive);
			btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
			btn.setAttribute('tabindex', isActive ? '0' : '-1');
			if (isActive) {
				activeLabel = String(btn.textContent || '').trim();
				if (moveFocus) {
					btn.focus?.();
				}
			}
		}
		for (const panel of tabPanels) {
			const id = panel.getAttribute('data-neora-tab-panel') || '';
			const isActive = id === targetId;
			panel.classList?.toggle?.('is-active', isActive);
			if (isActive) {
				panel.removeAttribute('hidden');
			} else {
				panel.setAttribute('hidden', 'hidden');
			}
		}
		if (activeLabel) {
			announce(`${config.productI18n.tabSelected} ${activeLabel}`.trim());
		}
	};

	for (let i = 0; i < tabButtons.length; i += 1) {
		const btn = tabButtons[i];
		const tabId = btn.getAttribute('data-neora-tab-trigger') || '';
		const onTabClick = () => activateTab(tabId, false);
		const onTabKeyDown = (event) => {
			if (!event || !tabButtons.length) {
				return;
			}
			const isRtl = String(doc.documentElement?.getAttribute?.('dir') || '').toLowerCase() === 'rtl';
			let nextIdx = null;
			if (event.key === 'ArrowRight') {
				nextIdx = isRtl
					? (i - 1 + tabButtons.length) % tabButtons.length
					: (i + 1) % tabButtons.length;
			} else if (event.key === 'ArrowLeft') {
				nextIdx = isRtl
					? (i + 1) % tabButtons.length
					: (i - 1 + tabButtons.length) % tabButtons.length;
			} else if (event.key === 'Home') {
				nextIdx = 0;
			} else if (event.key === 'End') {
				nextIdx = tabButtons.length - 1;
			}
			if (nextIdx !== null) {
				event.preventDefault?.();
				const nextId = tabButtons[nextIdx].getAttribute('data-neora-tab-trigger') || '';
				activateTab(nextId, true);
			}
		};
		btn.addEventListener('click', onTabClick);
		btn.addEventListener('keydown', onTabKeyDown);
		cleanups.push(() => {
			btn.removeEventListener('click', onTabClick);
			btn.removeEventListener('keydown', onTabKeyDown);
		});
	}


	// 6. Customer Reviews Quote Carousel & Native Form Toggle
	const reviewSlides = reviewsRoot ? Array.from(reviewsRoot.querySelectorAll('[data-neora-review-slide]')) : [];
	const reviewDots = reviewsRoot ? Array.from(reviewsRoot.querySelectorAll('[data-neora-review-dot]')) : [];
	const reviewPrevBtn = reviewsRoot?.querySelector('[data-neora-review-prev="1"]') || null;
	const reviewNextBtn = reviewsRoot?.querySelector('[data-neora-review-next="1"]') || null;
	const reviewToggleBtn = reviewsRoot?.querySelector('[data-neora-review-toggle="1"]') || null;
	const reviewPanel = reviewsRoot?.querySelector('[data-neora-review-panel="1"]') || null;
	let reviewIndex = 0;

	const selectReviewIndex = (nextIdx) => {
		if (!reviewSlides.length) {
			return;
		}
		reviewIndex = ((nextIdx % reviewSlides.length) + reviewSlides.length) % reviewSlides.length;
		for (let i = 0; i < reviewSlides.length; i += 1) {
			const active = i === reviewIndex;
			const slide = reviewSlides[i];
			slide.classList?.toggle?.('is-active', active);
			if (active) {
				slide.removeAttribute('hidden');
			} else {
				slide.setAttribute('hidden', 'hidden');
			}
		}
		for (let i = 0; i < reviewDots.length; i += 1) {
			const active = i === reviewIndex;
			reviewDots[i].classList?.toggle?.('is-active', active);
			reviewDots[i].setAttribute('aria-pressed', active ? 'true' : 'false');
		}
	};

	if (reviewPrevBtn) {
		const onRevPrev = () => selectReviewIndex(reviewIndex - 1);
		reviewPrevBtn.addEventListener('click', onRevPrev);
		cleanups.push(() => reviewPrevBtn.removeEventListener('click', onRevPrev));
	}
	if (reviewNextBtn) {
		const onRevNext = () => selectReviewIndex(reviewIndex + 1);
		reviewNextBtn.addEventListener('click', onRevNext);
		cleanups.push(() => reviewNextBtn.removeEventListener('click', onRevNext));
	}
	for (let i = 0; i < reviewDots.length; i += 1) {
		const dot = reviewDots[i];
		const onDotClick = () => selectReviewIndex(i);
		dot.addEventListener('click', onDotClick);
		cleanups.push(() => dot.removeEventListener('click', onDotClick));
	}
	if (reviewToggleBtn && reviewPanel) {
		const onRevToggle = () => {
			const isHidden = reviewPanel.getAttribute('hidden') !== null;
			if (isHidden) {
				reviewPanel.removeAttribute('hidden');
				reviewToggleBtn.setAttribute('aria-expanded', 'true');
			} else {
				reviewPanel.setAttribute('hidden', 'hidden');
				reviewToggleBtn.setAttribute('aria-expanded', 'false');
			}
		};
		reviewToggleBtn.addEventListener('click', onRevToggle);
		cleanups.push(() => reviewToggleBtn.removeEventListener('click', onRevToggle));
	}

	// 7. Related Products 4-Column Carousel Paging
	const relatedItems = relatedRoot ? Array.from(relatedRoot.querySelectorAll('[data-neora-related-item]')) : [];
	const relatedPrevBtn = relatedRoot?.querySelector('[data-neora-related-prev="1"]') || null;
	const relatedNextBtn = relatedRoot?.querySelector('[data-neora-related-next="1"]') || null;
	const RELATED_PAGE_SIZE = 4;
	let relatedOffset = 0;

	const syncRelatedWindow = (nextOffset = relatedOffset) => {
		if (!relatedItems.length) {
			return;
		}
		const maxOffset = Math.max(0, relatedItems.length - RELATED_PAGE_SIZE);
		relatedOffset = Math.min(maxOffset, Math.max(0, nextOffset));
		for (let i = 0; i < relatedItems.length; i += 1) {
			const inWindow =
				relatedItems.length <= RELATED_PAGE_SIZE ||
				(i >= relatedOffset && i < relatedOffset + RELATED_PAGE_SIZE);
			if (inWindow) {
				relatedItems[i].removeAttribute('hidden');
			} else {
				relatedItems[i].setAttribute('hidden', 'hidden');
			}
		}
		if (relatedPrevBtn) {
			relatedPrevBtn.disabled = relatedOffset <= 0;
		}
		if (relatedNextBtn) {
			relatedNextBtn.disabled = relatedOffset >= maxOffset;
		}
	};

	syncRelatedWindow(0);
	if (relatedPrevBtn) {
		const onRelPrev = () => syncRelatedWindow(relatedOffset - RELATED_PAGE_SIZE);
		relatedPrevBtn.addEventListener('click', onRelPrev);
		cleanups.push(() => relatedPrevBtn.removeEventListener('click', onRelPrev));
	}
	if (relatedNextBtn) {
		const onRelNext = () => syncRelatedWindow(relatedOffset + RELATED_PAGE_SIZE);
		relatedNextBtn.addEventListener('click', onRelNext);
		cleanups.push(() => relatedNextBtn.removeEventListener('click', onRelNext));
	}

	// 8. Mobile Sticky Bar Synchronization
	const stickyCta = stickyBar?.querySelector('[data-neora-sticky-cta="1"]') || null;
	const stickyCtaLabel = stickyBar?.querySelector('[data-neora-sticky-cta-label="1"]') || null;
	const mainSubmitBtn = cartForm?.querySelector('.single_add_to_cart_button') || null;

	const syncStickyBarState = () => {
		if (!stickyCta || !mainSubmitBtn) {
			return;
		}
		const isDisabled = Boolean(mainSubmitBtn.disabled || mainSubmitBtn.classList?.contains?.('disabled'));
		if (productType === 'variable') {
			const varIdInput = cartForm?.querySelector('input[name="variation_id"]') || null;
			const hasVariation = Boolean(varIdInput && Number(varIdInput.value || 0) > 0);
			stickyCta.disabled = hasVariation ? isDisabled : false;
			if (stickyCtaLabel) {
				stickyCtaLabel.textContent = hasVariation
					? String(mainSubmitBtn.textContent || '').trim()
					: config.productI18n.selectOptions;
			}
		} else {
			stickyCta.disabled = isDisabled;
			if (stickyCtaLabel && mainSubmitBtn.textContent) {
				stickyCtaLabel.textContent = String(mainSubmitBtn.textContent).trim();
			}
		}
	};

	if (stickyCta) {
		const onStickyClick = async () => {
			if (productType === 'simple' && cartForm && !hasThirdPartyFormInputs(cartForm)) {
				const ok = await submitSimplePurchase();
				syncStickyBarState();
				if (!ok && typeof cartForm.submit === 'function') {
					cartForm.setAttribute('data-neora-native-submit', '1');
					cartForm.submit();
				}
				return;
			}
			if (productType === 'variable') {
				const varIdInput = cartForm?.querySelector('input[name="variation_id"]') || null;
				const hasVariation = Boolean(varIdInput && Number(varIdInput.value || 0) > 0);
				if (!hasVariation) {
					purchaseBox?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
					return;
				}
			}
			if (mainSubmitBtn && typeof mainSubmitBtn.click === 'function') {
				mainSubmitBtn.click();
			} else {
				purchaseBox?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
			}
		};
		stickyCta.addEventListener('click', onStickyClick);
		cleanups.push(() => stickyCta.removeEventListener('click', onStickyClick));

		if (cartForm && win?.jQuery && typeof win.jQuery === 'function') {
			const $form = win.jQuery(cartForm);
			const onVarSync = () => syncStickyBarState();
			$form.on?.('found_variation reset_data woocommerce_variation_has_changed', onVarSync);
			cleanups.push(() => $form.off?.('found_variation reset_data woocommerce_variation_has_changed', onVarSync));
		}
	}

	return {
		submitSimplePurchase,
		selectReviewIndex,
		syncRelatedWindow,
		syncStickyBarState,
		activateTab,
		selectGalleryIndex,
		openLightbox,
		closeLightbox,
		getNonce: () => currentNonce,
		destroy: () => {
			for (const fn of cleanups) {
				fn();
			}
		},
	};
}

if (typeof document !== 'undefined') {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => initProductActions());
	} else {
		initProductActions();
	}
}
