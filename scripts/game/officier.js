function GetOfficerTime(Element, Time)
{
	if(Time == 0)
		return;
	
	$('#time_'+Element).text(GetRestTimeFormat(Time));
	Time--;
	window.setTimeout("GetOfficerTime("+Element+", "+Time+")", 1000)
}

// Fold a section of the officer page away. Every section is open by default; the folded ones are kept in the browser.
(function () {
	var KEY = 'risistar.officierCollapsed';
	function read() {
		try {
			var ids = JSON.parse(window.localStorage.getItem(KEY) || '[]');
			return Array.isArray(ids) ? ids.map(String) : [];
		} catch (e) {
			return [];
		}
	}
	function write(ids) {
		try {
			window.localStorage.setItem(KEY, JSON.stringify(ids));
		} catch (e) {}
	}
	function apply(section, collapsed) {
		section.classList.toggle('is-collapsed', collapsed);
		var btn = section.querySelector('.officier-section-toggle');
		if (btn) {
			btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
		}
	}
	function init() {
		var collapsed = read();
		document.querySelectorAll('.officier-section[data-section]').forEach(function (section) {
			apply(section, collapsed.indexOf(section.getAttribute('data-section')) !== -1);
		});
	}
	document.addEventListener('click', function (event) {
		var head = event.target.closest('.officier-section-head');
		if (!head || event.target.closest('a')) {
			return;
		}
		var section = head.closest('.officier-section[data-section]');
		if (!section) {
			return;
		}
		var id = section.getAttribute('data-section');
		var next = !section.classList.contains('is-collapsed');
		apply(section, next);
		var ids = read().filter(function (x) { return x !== id; });
		if (next) {
			ids.push(id);
		}
		write(ids);
	});
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();

// Officer tree: two branches as tabs (WAI-ARIA tabs pattern), by click or keyboard. The last branch opened is kept.
(function () {
	var KEY = 'risistar.officierBranch';
	function tabsOf(list) {
		return Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
	}
	function select(tab, focus) {
		var list = tab.closest('[role="tablist"]');
		if (!list) {
			return;
		}
		tabsOf(list).forEach(function (other) {
			var active = other === tab;
			other.setAttribute('aria-selected', active ? 'true' : 'false');
			other.setAttribute('tabindex', active ? '0' : '-1');
			other.classList.toggle('is-active', active);
			var panel = document.getElementById(other.getAttribute('aria-controls'));
			if (panel) {
				panel.hidden = !active;
			}
		});
		if (focus) {
			tab.focus();
		}
		try {
			window.localStorage.setItem(KEY, tab.getAttribute('data-branch') || '');
		} catch (e) {}
	}
	document.addEventListener('click', function (event) {
		var tab = event.target.closest('.officer-tabs [role="tab"]');
		if (tab) {
			select(tab, false);
		}
	});
	document.addEventListener('keydown', function (event) {
		var tab = event.target.closest('.officer-tabs [role="tab"]');
		if (!tab) {
			return;
		}
		var tabs = tabsOf(tab.closest('[role="tablist"]'));
		var index = tabs.indexOf(tab);
		var next = null;
		if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
			next = tabs[(index + 1) % tabs.length];
		} else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
			next = tabs[(index - 1 + tabs.length) % tabs.length];
		} else if (event.key === 'Home') {
			next = tabs[0];
		} else if (event.key === 'End') {
			next = tabs[tabs.length - 1];
		}
		if (next) {
			event.preventDefault();
			select(next, true);
		}
	});
	function init() {
		var saved = '';
		try {
			saved = window.localStorage.getItem(KEY) || '';
		} catch (e) {}
		if (saved === '') {
			return;
		}
		var tab = document.querySelector('.officer-tabs [role="tab"][data-branch="' + saved.replace(/[^a-z]/g, '') + '"]');
		if (tab) {
			select(tab, false);
		}
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
