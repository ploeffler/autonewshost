// Setzt die Kontaktadresse erst nach einem Klick zusammen, damit Sammelprogramme sie nicht im Quelltext finden.
document.querySelectorAll('[data-kontakt]').forEach((knopf) => {
	knopf.hidden = false;
	knopf.addEventListener('click', () => {
		const adresse = knopf.dataset.kontakt.split(',').map((zahl, i) => String.fromCharCode(Number(zahl) ^ (37 + i))).join('');
		const link = document.createElement('a');
		link.href = 'mailto:' + encodeURIComponent(adresse).replace('%40', '@');
		link.textContent = adresse;
		knopf.replaceWith(link);
		link.focus();
	});
});
