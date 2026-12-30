/*
 * First-run setup while Met StarterKit (the AI Tools service) isn't active.
 * The install panel's button and the card's "Enable AI Tools" switch both call
 * the plugin's AJAX action (install if needed, activate, turn AI Tools on),
 * then reload the page so the tabs load with all their scripts.
 * The same file ships in ElementsKit (assets/ai-tools/setup.js); keep both in sync.
 */
(function () {
	'use strict';

	var config = window.MetstAiToolsSetup;
	var root = document.getElementById('metst-ai-tools-app');
	if (!config || !root) return;

	var toggle = root.querySelector('[data-setting="enabled"]');
	var button = root.querySelector('[data-role="install-button"]');
	var error = root.querySelector('[data-role="install-error"]');
	// Small notice under the "Enable AI Tools" switch, with the same message.
	var toggleError = root.querySelector('[data-role="toggle-error"]');
	var running = false;

	function setBusy(busy) {
		if (toggle) {
			toggle.disabled = busy;
			var switcher = toggle.closest('.metst-ai-tools__switch');
			if (switcher) switcher.classList.toggle('is-loading', busy);
		}
		if (button) {
			var label = button.querySelector('span');
			if (busy) {
				button.dataset.idleLabel = label.textContent;
				label.textContent = button.getAttribute('data-busy-label');
			} else if (button.dataset.idleLabel) {
				label.textContent = button.dataset.idleLabel;
			}
			button.disabled = busy;
			button.classList.toggle('is-busy', busy);
			button.setAttribute('aria-busy', busy ? 'true' : 'false');
		}
	}

	function showError(message) {
		[error, toggleError].forEach(function (el) {
			if (!el) return;
			el.textContent = message || '';
			el.hidden = !message;
		});
	}

	function run() {
		if (running) return;
		running = true;
		showError('');
		setBusy(true);
		var body = new URLSearchParams({ action: config.installAction, nonce: config.nonce, product: config.product });
		fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (response) { return response.json(); })
			.then(function (response) {
				if (!response.success) throw new Error(response.data && response.data.message);
				// Keep the spinner; the reload shows the tabs.
				window.location.reload();
			})
			.catch(function (err) {
				running = false;
				setBusy(false);
				if (toggle) toggle.checked = false;
				showError((err && err.message) || config.failed);
				window.console.error(err);
			});
	}

	if (button) button.addEventListener('click', run);
	if (toggle) {
		toggle.addEventListener('change', function () {
			if (toggle.checked) run();
		});
	}
}());
