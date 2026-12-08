(function () {
	'use strict';

	var data = window.neoraMetaboxMediaData || {};
	var frame = null;

	document.querySelectorAll('[data-neora-cover-field]').forEach(function (field) {
		var selectBtn = field.querySelector('[data-neora-cover-select]');
		var removeBtn = field.querySelector('[data-neora-cover-remove]');
		var input = field.querySelector('[data-neora-cover-input]');
		var preview = field.querySelector('[data-neora-cover-preview]');

		if (!selectBtn || !input || !preview) {
			return;
		}

		selectBtn.addEventListener('click', function (e) {
			e.preventDefault();
			if (!window.wp || !window.wp.media) {
				return;
			}

			frame = window.wp.media({
				title: data.selectCoverTitle || 'Select Cover Image',
				button: { text: data.useThisCover || 'Use this image' },
				library: { type: 'image' },
				multiple: false
			});

			frame.on('select', function () {
				var selection = frame.state().get('selection').first();
				if (!selection) {
					return;
				}
				var attachment = selection.toJSON();
				var url = (attachment.sizes && attachment.sizes.medium && attachment.sizes.medium.url)
					? attachment.sizes.medium.url
					: (attachment.url || '');

				input.value = attachment.id ? String(attachment.id) : '';
				preview.replaceChildren();
				if (url) {
					var img = document.createElement('img');
					img.src = url;
					img.alt = attachment.alt || '';
					preview.appendChild(img);
					preview.classList.add('has-logo');
					if (removeBtn) {
						removeBtn.removeAttribute('hidden');
					}
				}
			});

			frame.open();
		});

		if (removeBtn) {
			removeBtn.addEventListener('click', function (e) {
				e.preventDefault();
				input.value = '';
				preview.replaceChildren();
				preview.classList.remove('has-logo');
				removeBtn.setAttribute('hidden', 'hidden');
			});
		}
	});
})();