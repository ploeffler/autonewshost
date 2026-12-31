/* Autonewshost repair: the preview loads per AJAX and fills only the area right of the table.
   The apply button stays a normal form with nonce (admin-post.php). While an answer is on its
   way every preview control is locked, so a second click cannot start a second run. */
(function () {
	'use strict';
	var cfg = window.anhNdRepair;
	var box = document.getElementById('fc-repair');
	if (!cfg || !box) { return; }
	var results = box.querySelector('.fc-repair-results');
	var busy = false;
	
	/* Short outcome under the buttons of a task; after a reload the server prints the same line. */
	function summary(cell) {
		return cell ? cell.querySelector('.fc-repair-summary') : null;
	}
	
	function setSummary(cell, text) {
		if (!cell) { return; }
		var line = summary(cell);
		if (!text) {
			if (line) { cell.removeChild(line); }
			return;
		}
		if (!line) {
			line = document.createElement('p');
			line.className = 'fc-repair-summary';
			cell.appendChild(line);
		}
		line.textContent = text;
	}
	
	/* Spinner and line while the answer is on its way. The spinner is decoration, the text carries the message. */
	function startSummary(cell) {
		if (!cell) { return; }
		var line = summary(cell);
		if (!line) {
			line = document.createElement('p');
			line.className = 'fc-repair-summary';
			cell.appendChild(line);
		}
		line.textContent = '';
		var spinner = document.createElement('span');
		spinner.className = 'spinner is-active';
		spinner.setAttribute('aria-hidden', 'true');
		line.appendChild(spinner);
		line.appendChild(document.createTextNode(cfg.i18n.running));
	}
	
	/* Preview links carry no disabled attribute, so they get aria-disabled and the guard in run(). */
	function lock(on) {
		busy = on;
		Array.prototype.forEach.call(box.querySelectorAll('[data-fc-repair-preview]'), function (control) {
			if ('A' === control.tagName) {
				if (on) {
					control.setAttribute('aria-disabled', 'true');
				} else {
					control.removeAttribute('aria-disabled');
				}
				return;
			}
			if ('disabled' in control) { control.disabled = on; }
		});
	}
	
	function failed(cell, message) {
		if (results) {
			var line = document.createElement('p');
			line.setAttribute('role', 'status');
			line.textContent = message || cfg.i18n.failed;
			results.textContent = '';
			results.appendChild(line);
		}
		setSummary(cell, cfg.i18n.summaryFailed);
	}
	
	function ask(params) {
		var query = new URLSearchParams(params);
		query.set('action', cfg.action);
		query.set('nonce', cfg.nonce);
		return fetch(cfg.ajax + '?' + query.toString(), { credentials: 'same-origin', cache: 'no-store' })
			.then(function (response) { return response.json(); })
			.then(function (answer) {
				if (answer && answer.success && answer.data) { return answer.data; }
				/* The endpoint sends a reason ("The link has expired. Reload the page."). */
				throw new Error(answer && answer.data && answer.data.message ? answer.data.message : '');
			});
	}
	
	/* Only the previewed task offers apply, as after a page load. */
	function setApply(cell, html) {
		Array.prototype.forEach.call(box.querySelectorAll('.fc-repair-actions [data-fc-repair-apply]'), function (old) {
			old.parentNode.removeChild(old);
		});
		if (cell && html) { cell.insertAdjacentHTML('beforeend', html); }
	}
	
	function show(cell, data) {
		/* The markup is escaped on the server (post titles come from sources). */
		if (results) { results.innerHTML = data.result || ''; }
		setApply(cell, data.apply || '');
		setSummary(cell, data.summary || '');
	}
	
	function run(task, fields, cell) {
		if (busy) { return; }
		lock(true);
		/* The result of the last preview and its apply button belong to another task now. */
		if (results) { results.textContent = ''; }
		setApply(null, '');
		startSummary(cell);
		ask(Object.assign({ task: task }, fields || {}))
			.then(function (data) { show(cell, data); })
			.catch(function (error) { failed(cell, error && error.message); })
			.then(function () { lock(false); });
	}
	
	/* Fields of the task form without the ones the button itself carries. */
	function fields(form) {
		var values = {};
		new FormData(form).forEach(function (value, name) {
			if ('action' === name || '_wpnonce' === name || 'task' === name || 'apply' === name) { return; }
			values[name] = value;
		});
		return values;
	}
	
	box.addEventListener('click', function (event) {
		var link = event.target.closest ? event.target.closest('a[data-fc-repair-preview]') : null;
		if (!link) { return; }
		/* Also while busy: a keyboard enter on the focused link must not load the task as a page. */
		event.preventDefault();
		if (busy) { return; }
		var task = new URL(link.href, window.location.href).searchParams.get('task') || '';
		run(task, {}, link.closest('td.fc-repair-actions'));
	});
	
	/* The task forms sit outside the table (their fields point to them by the form attribute). */
	function onSubmit(event) {
		var form = event.target;
		var submitter = event.submitter;
		/* Apply stays a normal form; without a known submitter nothing is intercepted. */
		if (!submitter || !submitter.hasAttribute('data-fc-repair-preview')) { return; }
		event.preventDefault();
		if (busy) { return; }
		var task = (new FormData(form).get('task') || '') + '';
		var button = box.querySelector('button[form="' + form.id + '"][data-fc-repair-preview]');
		run(task, fields(form), button ? button.closest('td.fc-repair-actions') : null);
	}
	
	Array.prototype.forEach.call(document.querySelectorAll('form[id^="fc-repair-form-"]'), function (form) {
		form.addEventListener('submit', onSubmit);
	});
})();
