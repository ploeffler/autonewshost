/* Section "Station style": colour pickers and the logo from the media library. */
(function ($) {
	'use strict';

	$('.anh-style-color').wpColorPicker();

	var cell = document.querySelector('.anh-style-logo');
	if (!cell || !window.wp || !wp.media) {
		return;
	}
	var input = cell.querySelector('input');
	var preview = cell.querySelector('.anh-style-logo-preview');
	var pick = cell.querySelector('.anh-style-logo-pick');
	var clear = cell.querySelector('.anh-style-logo-clear');
	var frame;

	pick.addEventListener('click', function () {
		if (!frame) {
			frame = wp.media({
				title: pick.dataset.title,
				button: { text: pick.dataset.use },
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
				clear.hidden = false;
			});
		}
		frame.open();
	});
	clear.addEventListener('click', function () {
		input.value = 0;
		preview.replaceChildren();
		clear.hidden = true;
		pick.focus();
	});
}(jQuery));
