/* Section "Station style": colour pickers, the logo and the reference pictures from the media library. */
(function ($) {
	'use strict';

	$('.anh-style-color').wpColorPicker();

	if (!window.wp || !wp.media) {
		return;
	}

	/* One cell: a hidden field, a preview and two buttons, as in the form of the section. */
	function cell(node, pick, clear) {
		var input = node.querySelector('input');
		var preview = node.querySelector('.anh-style-logo-preview');
		var choose = node.querySelector(pick);
		var remove = node.querySelector(clear);
		var frame;

		choose.addEventListener('click', function () {
			if (!frame) {
				frame = wp.media({
					title: choose.dataset.title,
					button: { text: choose.dataset.use },
					library: { type: ['image/png', 'image/jpeg', 'image/webp'] },
					multiple: false
				});
				frame.on('select', function () {
					var file = frame.state().get('selection').first().toJSON();
					var image = document.createElement('img');
					image.src = file.sizes && file.sizes.medium ? file.sizes.medium.url : file.url;
					image.alt = file.alt || '';
					input.value = file.id;
					preview.replaceChildren(image);
					remove.hidden = false;
				});
			}
			frame.open();
		});
		remove.addEventListener('click', function () {
			input.value = 0;
			preview.replaceChildren();
			remove.hidden = true;
			choose.focus();
		});
	}

	var logo = document.querySelector('.anh-style-logo');
	if (logo) {
		cell(logo, '.anh-style-logo-pick', '.anh-style-logo-clear');
	}
	document.querySelectorAll('.anh-style-image').forEach(function (node) {
		cell(node, '.anh-style-image-pick', '.anh-style-image-clear');
	});
}(jQuery));
