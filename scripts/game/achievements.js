(function () {
	'use strict';

	function initAchievements() {
		var root = document.querySelector('[data-ach-root]');
		if (!root) {
			return;
		}

		var medals = Array.prototype.slice.call(root.querySelectorAll('[data-ach-pick]'));
		var rows = Array.prototype.slice.call(root.querySelectorAll('[data-ach-cat]'));
		var filters = Array.prototype.slice.call(root.querySelectorAll('[data-ach-mode]'));
		if (!medals.length || !rows.length) {
			return;
		}

		var activeKey = root.getAttribute('data-initial-cat') || medals[0].getAttribute('data-ach-pick');
		var mode = 'spotlight';

		if (window.location.hash && window.location.hash.indexOf('#cat-') === 0) {
			var hashKey = window.location.hash.slice(5);
			if (root.querySelector('[data-ach-cat="' + hashKey + '"]')) {
				activeKey = hashKey;
			}
		}

		function applyState() {
			root.classList.toggle('is-spotlight', mode === 'spotlight');
			root.classList.toggle('is-list', mode !== 'spotlight');

			filters.forEach(function (btn) {
				var on = btn.getAttribute('data-ach-mode') === mode;
				btn.classList.toggle('is-on', on);
				btn.setAttribute('aria-pressed', on ? 'true' : 'false');
			});

			medals.forEach(function (medal) {
				var key = medal.getAttribute('data-ach-pick');
				medal.classList.toggle('is-selected', mode === 'spotlight' && key === activeKey);
			});

			rows.forEach(function (row) {
				var key = row.getAttribute('data-ach-cat');
				var ready = row.getAttribute('data-ach-ready') === '1';
				var details = row.querySelector('details');
				var visible = true;
				if (mode === 'spotlight') {
					visible = (key === activeKey);
				} else if (mode === 'ready') {
					visible = ready;
				}
				row.hidden = !visible;
				if (details && visible && (mode === 'spotlight' || mode === 'ready')) {
					details.open = true;
				}
			});
		}

		medals.forEach(function (medal) {
			medal.addEventListener('click', function (ev) {
				ev.preventDefault();
				activeKey = medal.getAttribute('data-ach-pick');
				if (mode !== 'spotlight') {
					mode = 'spotlight';
				}
				applyState();
				if (window.history && window.history.replaceState) {
					window.history.replaceState(null, '', '#cat-' + activeKey);
				}
			});
		});

		filters.forEach(function (btn) {
			btn.addEventListener('click', function () {
				// "À réclamer" shows every series with a reward to claim; a second click comes back to the picked series
				var picked = btn.getAttribute('data-ach-mode') || 'spotlight';
				mode = mode === picked ? 'spotlight' : picked;
				applyState();
			});
		});

		applyState();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAchievements);
	} else {
		initAchievements();
	}
})();
