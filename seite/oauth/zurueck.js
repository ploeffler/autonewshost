// Rücksprung der Anmeldung: leitet die Antwort des Anbieters an die Website weiter, die im Prüfwert "state" steht.
// Kein offener Weiterleiter: nur an die Rücksprungadresse des Plugins, nur nach einem Klick auf die angezeigte Adresse.
(() => {
	'use strict';

	// Liegt der Name nur im eigenen Netz?
	const imEigenenNetz = (host) => {
		if (host.startsWith('[')) {
			return /^\[(::1\]|f[cd][0-9a-f]{2}:|fe[89ab][0-9a-f]:)/.test(host);
		}
		if (/^\d+\.\d+\.\d+\.\d+$/.test(host)) {
			return /^(10\.|127\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[01])\.|100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.)/.test(host);
		}
		return !host.replace(/\.$/, '').includes('.') || /\.(local|localhost|lan|home|home\.arpa|internal|test|fritz\.box|localdomain)\.?$/.test(host);
	};

	// Das Ziel zu den Angaben in der Adresszeile, oder null, wenn nicht weitergeleitet werden darf.
	const ziel = (suche) => {
		const antwort = new URLSearchParams(suche);
		const state = antwort.get('state') || '';
		const teile = /^[A-Za-z0-9_-]+\.([A-Za-z0-9_-]+)$/.exec(state);
		if (state.length > 2048 || !teile || (!antwort.get('code') && !antwort.get('error'))) {
			return null;
		}
		let url;
		try {
			const bytes = atob(teile[1].replace(/-/g, '+').replace(/_/g, '/'));
			url = new URL(new TextDecoder('utf-8', { fatal: true }).decode(Uint8Array.from(bytes, (z) => z.charCodeAt(0))));
		} catch {
			return null;
		}
		const action = url.searchParams.getAll('action');
		if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password || url.hash
			|| !url.pathname.endsWith('/wp-admin/admin-post.php') || action.length !== 1 || action[0] !== 'anh_nd_oauth_return') {
			return null;
		}
		for (const name of ['code', 'state', 'iss', 'error']) {
			url.searchParams.delete(name);
			if (antwort.has(name)) {
				url.searchParams.set(name, antwort.get(name));
			}
		}
		return { url: url.href, host: url.host, adresse: url.origin + url.pathname, eigenesNetz: imEigenenNetz(url.hostname) };
	};

	if (typeof module !== 'undefined') {
		module.exports = { ziel };
		return;
	}

	const gefunden = window.top === window.self ? ziel(window.location.search) : null;
	if (!gefunden) {
		return;
	}
	const $ = (id) => document.getElementById(id);
	$('host').textContent = gefunden.host;
	$('adresse').textContent = gefunden.adresse;
	$('nichts').hidden = true;
	$('weiter').hidden = false;
	// Eine öffentliche Adresse kann jedem gehören: dort erst nach der Bestätigung.
	if (!gefunden.eigenesNetz) {
		$('bestaetigen').hidden = false;
		$('los').disabled = true;
		$('meine').addEventListener('change', (e) => { $('los').disabled = !e.target.checked; });
	}
	$('los').addEventListener('click', () => window.location.assign(gefunden.url));
})();
