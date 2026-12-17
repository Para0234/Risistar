/* Spy reports, card view: one card per spied body, a detail panel, sorting and search.
 * The page holds the first cards; the next ones load as the player scrolls (mode=cards), and the search
 * and the sort ask the server again, so they cover every body.
 * A pinned (older) report lives only in the page: leaving or reloading shows the newest report again.
 * The card ("N rapports" menu) and the detail panel (its history) each pick their report on their own:
 * the panel opens on the card's report and forgets its own pick when it closes. */
// The page script block sits in the head: wait for the cards.
document.addEventListener('DOMContentLoaded', function () {
	'use strict';

	var cfg = window.spyCardsConfig || {};
	var root = document.getElementById('spyCards');
	if (!root) {
		return;
	}
	var grid = document.getElementById('spyCardsGrid');
	var drawer = document.getElementById('spyDrawer');
	var scrim = document.getElementById('spyDrawerScrim');
	var search = document.getElementById('spyCardsSearch');
	var sortBtn = document.getElementById('spyCardsSortBtn');
	var sortMenu = document.getElementById('spySortMenu');
	var sortForm = document.getElementById('spyCardsSortForm');
	var purgeBtn = document.getElementById('spyCardsPurgeBtn');
	var purgeMenu = document.getElementById('spyCardsPurgeMenu');
	var moreBox = document.getElementById('spyCardsMore');
	var moreBtn = document.getElementById('spyCardsMoreBtn');
	var recentMenu = document.getElementById('spyRecentMenu');
	var recentCard = null;
	var recentBtn = null;
	var COLS_KEY = 'risistar.spyMaxCols';
	var maxCols = document.getElementById('spyMaxCols');
	var openCard = null;
	var busy = false;
	// New reports seen on this visit: cards loaded later keep their green border.
	var newIds = {};
	(cfg.newIds || []).forEach(function (id) {
		newIds[String(id)] = true;
	});
	var list = {
		sort: sortForm ? sortForm.sort.value : 'time',
		order: sortForm ? sortForm.order.value : 'desc',
		q: '',
		offset: grid.querySelectorAll('.spy-card').length,
		more: !!moreBox && !moreBox.hidden,
		complete: !(!!moreBox && !moreBox.hidden),
		bodies: cfg.bodies || 0,
		reports: cfg.reports || 0,
		loading: false,
		seq: 0
	};

	function url(mode, params) {
		var query = new URLSearchParams(params || {});
		query.set('page', 'spyReports');
		query.set('mode', mode);
		query.set('ajax', '1');
		if (cfg.user) {
			query.set('user', String(cfg.user));
		}
		return 'game.php?' + query.toString();
	}

	function request(mode, params, post) {
		var opts = {credentials: 'same-origin'};
		if (post) {
			opts.method = 'POST';
			opts.headers = {'Content-Type': 'application/x-www-form-urlencoded'};
			opts.body = new URLSearchParams({token: cfg.token || ''}).toString();
		}
		return fetch(url(mode, params), opts).then(function (response) {
			if (!response.ok) {
				throw new Error('HTTP ' + response.status);
			}
			return response.text();
		});
	}

	function parseBody(html) {
		var box = document.createElement('div');
		box.innerHTML = html;
		var card = box.querySelector('template.spy-body-card');
		var detail = box.querySelector('template.spy-body-drawer');
		return {
			card: card ? card.content.firstElementChild : null,
			drawer: detail ? detail.content : null
		};
	}

	function cards() {
		return Array.prototype.slice.call(grid.querySelectorAll('.spy-card'));
	}

	/* ---- body refresh: the card and the detail panel each show their own report ---- */
	function fetchBody(reportId) {
		return request('body', {id: reportId}).then(parseBody);
	}

	function replaceCard(card, parts) {
		if (!parts.card) {
			removeCard(card, 0);
			return null;
		}
		parts.card.hidden = card.hidden;
		if (newIds[parts.card.dataset.latest]) {
			parts.card.classList.add('is-new');
		}
		if (openCard === card) {
			parts.card.classList.add('is-open');
			openCard = parts.card;
		}
		card.replaceWith(parts.card);
		return parts.card;
	}

	function showDrawer(parts) {
		drawer.innerHTML = '';
		if (parts.drawer) {
			drawer.appendChild(parts.drawer);
		}
		drawer.dataset.view = parts.card ? parts.card.dataset.id : '';
	}

	// mode: 'card' switches the card only, 'drawer' the open panel only, 'open' opens the panel on a report.
	function load(card, reportId, mode) {
		if (busy) {
			return;
		}
		busy = true;
		var box = mode === 'drawer' ? drawer : card;
		box.classList.add('is-loading');
		fetchBody(reportId).then(function (parts) {
			if (!parts.card) {
				removeCard(card, 0);
				return;
			}
			if (mode === 'card') {
				replaceCard(card, parts);
				return;
			}
			if (mode === 'open') {
				setOpen(card);
			}
			if (openCard === card) {
				showDrawer(parts);
			}
		}).catch(function () {
			location.reload();
		}).then(function () {
			busy = false;
			box.classList.remove('is-loading');
		});
	}
	function setOpen(card) {
		if (openCard && openCard !== card) {
			openCard.classList.remove('is-open');
		}
		openCard = card;
		if (!card) {
			drawer.hidden = true;
			scrim.hidden = true;
			drawer.innerHTML = '';
			drawer.dataset.view = '';
			return;
		}
		card.classList.add('is-open');
		drawer.hidden = false;
		scrim.hidden = false;
	}

	function closeDrawer() {
		var card = openCard;
		setOpen(null);
		if (card && document.body.contains(card)) {
			card.classList.remove('is-open');
			card.focus({preventScroll: true});
		}
	}

	function removeCard(card, reportsGone) {
		if (recentCard === card) {
			closeMenus();
		}
		if (openCard === card) {
			setOpen(null);
		}
		if (card.parentNode) {
			card.parentNode.removeChild(card);
			list.offset = Math.max(0, list.offset - 1);
			list.bodies = Math.max(0, list.bodies - 1);
			list.reports = Math.max(0, list.reports - reportsGone);
		}
		if (list.complete) {
			applyLocalFilter();
		} else {
			updateList();
		}
		fillScreen();
	}

	/* ---- deletes ---- */
	function askDelete(title, confirmLabel, run) {
		if (cfg.deleteConfirm === false || !window.RisistarDialog) {
			run();
			return;
		}
		RisistarDialog.confirm(title, {
			confirmLabel: confirmLabel,
			cancelLabel: cfg.cancel,
			checkboxLabel: cfg.dontAsk,
			danger: true
		}).then(function (result) {
			if (!result.confirmed) {
				return;
			}
			if (result.checked) {
				cfg.deleteConfirm = false;
				request('skipDeleteConfirm', {}, true).catch(function () {});
			}
			run();
		});
	}

	function deleteBody(card) {
		var count = parseInt(card.dataset.count, 10) || 1;
		var title = count > 1 ? cfg.deleteBody.replace('%d', count) : cfg.deleteOne;
		askDelete(title, count > 1 ? cfg.deleteManyYes : cfg.deleteOneYes, function () {
			request('deleteBody', {id: card.dataset.id}, true).then(function () {
				removeCard(card, count);
			}).catch(function () {
				location.reload();
			});
		});
	}

	// after(card): called with the rebuilt card (the "N rapports" menu opens again on it).
	function deleteReport(card, reportId, after) {
		askDelete(cfg.deleteOne, cfg.deleteOneYes, function () {
			// The panel keeps its report (or the newest when it was the deleted one); the card is rebuilt
			// too, since its count and menu changed.
			request('deleteReport', {id: reportId, view: drawer.dataset.view || card.dataset.id}, true).then(function (html) {
				list.reports = Math.max(0, list.reports - 1);
				var parts = parseBody(html);
				if (!parts.card) {
					removeCard(card, 0);
					return null;
				}
				if (openCard === card) {
					showDrawer(parts);
				}
				var cardId = card.dataset.id === String(reportId) ? parts.card.dataset.latest : card.dataset.id;
				return fetchBody(cardId).then(function (own) {
					var rebuilt = replaceCard(card, own);
					if (list.complete) {
						applyLocalFilter();
					} else {
						updateList();
					}
					if (after && rebuilt) {
						after(rebuilt);
					}
				});
			}).catch(function () {
				location.reload();
			});
		});
	}

	function purge(button) {
		closeMenus();
		var run = function () {
			var form = document.createElement('form');
			form.method = 'post';
			form.action = url(button.dataset.purge).replace('&ajax=1', '');
			var token = document.createElement('input');
			token.type = 'hidden';
			token.name = 'token';
			token.value = cfg.token || '';
			form.appendChild(token);
			document.body.appendChild(form);
			form.submit();
		};
		if (!window.RisistarDialog) {
			run();
			return;
		}
		RisistarDialog.confirm(button.dataset.confirm, {
			confirmLabel: button.dataset.confirmLabel,
			cancelLabel: cfg.cancel,
			danger: true
		}).then(function (result) {
			if (result.confirmed) {
				run();
			}
		});
	}

	/* ---- loading, search, count, sort ---- */
	function updateList() {
		var empty = list.bodies === 0;
		document.getElementById('spyCardsEmpty').hidden = !(empty && !list.q);
		document.getElementById('spyCardsNoMatch').hidden = !(empty && list.q);
		if (moreBox) {
			moreBox.hidden = !list.more;
		}
		var count = document.getElementById('spyCardsCount');
		if (count) {
			count.textContent = empty && !list.q ? '' : cfg.countFormat.replace('%d', list.bodies).replace('%d', list.reports);
		}
	}

	function cmpNum(a, b) {
		return a < b ? -1 : (a > b ? 1 : 0);
	}

	function applyLocalFilter() {
		var needle = list.q.trim().toLowerCase().replace(/[\[\]]/g, '');
		var visibleBodies = 0;
		var visibleReports = 0;
		cards().forEach(function (card) {
			var match = needle === '' || (card.dataset.search || '').indexOf(needle) !== -1;
			card.hidden = !match;
			if (!match) {
				if (openCard === card) {
					setOpen(null);
				}
				if (recentCard === card) {
					closeRecent();
				}
			} else {
				visibleBodies++;
				visibleReports += parseInt(card.dataset.count, 10) || 1;
			}
		});
		list.bodies = visibleBodies;
		list.reports = visibleReports;
		updateList();
	}

	function applyLocalSort() {
		var sort = list.sort;
		var dir = list.order === 'asc' ? 1 : -1;
		var sorted = cards().sort(function (a, b) {
			var cmp = 0;
			if (sort === 'coords') {
				cmp = cmpNum(Number(a.dataset.dist) || 0, Number(b.dataset.dist) || 0)
					|| cmpNum(Number(a.dataset.type) || 0, Number(b.dataset.type) || 0);
			} else {
				if (sort === 'resources') {
					cmp = cmpNum(Number(a.dataset.res) || 0, Number(b.dataset.res) || 0);
				} else if (sort === 'fleet' || sort === 'defense') {
					var left = a.dataset[sort];
					var right = b.dataset[sort];
					if ((left === undefined) !== (right === undefined)) {
						return left === undefined ? 1 : -1;
					}
					cmp = cmpNum(Number(left) || 0, Number(right) || 0);
				}
				cmp = cmp || cmpNum(Number(a.dataset.time) || 0, Number(b.dataset.time) || 0)
					|| cmpNum(Number(a.dataset.latest) || 0, Number(b.dataset.latest) || 0);
			}
			return cmp * dir;
		});
		var anchor = document.getElementById('spyCardsEmpty');
		sorted.forEach(function (card) {
			grid.insertBefore(card, anchor);
		});
	}

	// Loads the next cards, or (reset) the first cards again for a new search or sort.
	function loadCards(reset) {
		if (!reset && (list.loading || !list.more)) {
			return;
		}
		var seq = ++list.seq;
		list.loading = true;
		if (moreBox) {
			moreBox.classList.add('is-loading');
		}
		request('cards', {sort: list.sort, order: list.order, q: list.q, offset: reset ? 0 : list.offset}).then(function (html) {
			if (seq !== list.seq) {
				return;
			}
			var box = document.createElement('div');
			box.innerHTML = html;
			var chunk = box.querySelector('template.spy-cards-chunk');
			if (!chunk) {
				throw new Error('no cards');
			}
			if (reset) {
				setOpen(null);
				cards().forEach(function (card) {
					card.parentNode.removeChild(card);
				});
				list.offset = 0;
			}
			var anchor = document.getElementById('spyCardsEmpty');
			Array.prototype.slice.call(chunk.content.querySelectorAll('.spy-card')).forEach(function (card) {
				if (newIds[card.dataset.latest]) {
					card.classList.add('is-new');
				}
				grid.insertBefore(card, anchor);
				list.offset++;
			});
			list.more = chunk.dataset.more === '1';
			list.complete = !list.more && list.q === '';
			list.bodies = parseInt(chunk.dataset.bodies, 10) || 0;
			list.reports = parseInt(chunk.dataset.reports, 10) || 0;
			updateList();
		}).catch(function () {
			location.reload();
		}).then(function () {
			if (seq !== list.seq) {
				return;
			}
			list.loading = false;
			if (moreBox) {
				moreBox.classList.remove('is-loading');
			}
			fillScreen();
		});
	}

	// Loads more while the "show more" row is on screen or close to it (wide screens, short lists).
	function fillScreen() {
		if (!moreBox || !list.more || list.loading) {
			return;
		}
		if (moreBox.getBoundingClientRect().top < window.innerHeight + 800) {
			loadCards(false);
		}
	}

	function setSort(sort, order) {
		list.sort = sort;
		list.order = order;
		if (sortBtn) {
			sortBtn.classList.toggle('is-on', sort !== 'time' || order !== (sort === 'coords' ? 'asc' : 'desc'));
		}
		var query = new URLSearchParams(location.search);
		query.delete('sort');
		query.delete('order');
		if (sort !== 'time') {
			query.set('sort', sort);
		}
		if (order !== (sort === 'coords' ? 'asc' : 'desc')) {
			query.set('order', order);
		}
		try { history.replaceState(null, '', 'game.php?' + query.toString()); } catch (e) {}
		if (list.complete) {
			applyLocalSort();
			return;
		}
		loadCards(true);
	}

	/* ---- menus ---- */
	function place(menu, toggle, alignRight) {
		var pad = 8;
		var rect = toggle.getBoundingClientRect();
		menu.style.top = Math.round(Math.max(pad, Math.min(rect.bottom + 4, window.innerHeight - menu.offsetHeight - pad))) + 'px';
		var left = alignRight ? rect.right - menu.offsetWidth : rect.left;
		menu.style.left = Math.round(Math.max(pad, Math.min(left, window.innerWidth - menu.offsetWidth - pad))) + 'px';
	}

	function closeMenus() {
		if (sortMenu) {
			sortMenu.hidden = true;
		}
		if (sortBtn) {
			sortBtn.setAttribute('aria-expanded', 'false');
		}
		if (purgeMenu) {
			purgeMenu.hidden = true;
		}
		if (purgeBtn) {
			purgeBtn.setAttribute('aria-expanded', 'false');
		}
		closeRecent();
	}

	/* ---- a card's report menu ("N rapports"): one shared list, filled from the card ---- */
	function closeRecent() {
		if (recentMenu) {
			recentMenu.hidden = true;
			recentMenu.innerHTML = '';
		}
		if (recentBtn) {
			recentBtn.setAttribute('aria-expanded', 'false');
		}
		recentCard = null;
		recentBtn = null;
	}

	function toggleRecent(card, button) {
		var same = recentCard === card;
		closeMenus();
		var source = card.querySelector('template.spy-recent');
		if (same || !recentMenu || !source) {
			return;
		}
		recentMenu.appendChild(source.content.cloneNode(true));
		recentMenu.hidden = false;
		recentCard = card;
		recentBtn = button;
		button.setAttribute('aria-expanded', 'true');
		place(recentMenu, button, true);
	}

	function toggleMenu(menu, toggle, alignRight) {
		var open = menu.hidden;
		closeMenus();
		if (!open) {
			return;
		}
		menu.hidden = false;
		toggle.setAttribute('aria-expanded', 'true');
		place(menu, toggle, alignRight);
	}

	/* ---- events ---- */
	document.addEventListener('click', function (event) {
		var target = event.target;
		if (!target.closest('#spySortMenu, #spyCardsSortBtn, .spy-purge, #spyRecentMenu, [data-histbtn]')) {
			closeMenus();
		}
		var histBtn = target.closest('[data-histbtn]');
		if (histBtn) {
			toggleRecent(histBtn.closest('.spy-card'), histBtn);
			return;
		}
		if (recentMenu && recentMenu.contains(target)) {
			var picked = recentCard;
			var recentDel = target.closest('[data-recentdel]');
			if (picked && recentDel) {
				closeMenus();
				deleteReport(picked, recentDel.dataset.recentdel, function (rebuilt) {
					var button = rebuilt.querySelector('[data-histbtn]');
					if (button && !rebuilt.hidden) {
						toggleRecent(rebuilt, button);
					}
				});
				return;
			}
			var pick = target.closest('[data-pick]');
			var all = target.closest('[data-pickall]');
			if (!picked || (!pick && !all)) {
				return;
			}
			closeMenus();
			if (all) {
				load(picked, picked.dataset.id, 'open');
			} else if (pick.dataset.pick !== picked.dataset.id) {
				load(picked, pick.dataset.pick, 'card');
			}
			return;
		}
		if (target === scrim) {
			closeDrawer();
			return;
		}
		if (target.closest('#spyCardsSortBtn')) {
			toggleMenu(sortMenu, sortBtn, false);
			return;
		}
		if (target.closest('[data-sortclose]')) {
			closeMenus();
			return;
		}
		if (target.closest('#spyCardsPurgeBtn')) {
			toggleMenu(purgeMenu, purgeBtn, true);
			return;
		}
		var purgeOption = target.closest('[data-purge]');
		if (purgeOption) {
			purge(purgeOption);
			return;
		}
		if (target.closest('#spyCardsReset')) {
			search.value = '';
			list.q = '';
			if (list.complete) {
				applyLocalFilter();
			} else {
				loadCards(true);
			}
			return;
		}
		if (target.closest('#spyCardsMoreBtn')) {
			loadCards(false);
			return;
		}
		if (target.closest('[data-stop]')) {
			return;
		}

		var inDrawer = drawer.contains(target);
		var card = inDrawer ? openCard : target.closest('.spy-card');
		if (!card) {
			return;
		}
		if (target.closest('[data-close]')) {
			closeDrawer();
			return;
		}
		if (target.closest('[data-delbody]')) {
			deleteBody(card);
			return;
		}
		var del = target.closest('[data-delrep]');
		if (del) {
			deleteReport(card, del.dataset.delrep);
			return;
		}
		if (target.closest('[data-unpin]')) {
			load(card, card.dataset.latest, inDrawer ? 'drawer' : 'card');
			return;
		}
		var row = inDrawer && target.closest('tr[data-view]');
		if (row) {
			if (row.dataset.view !== drawer.dataset.view) {
				load(card, row.dataset.view, 'drawer');
			}
			return;
		}
		if (inDrawer || target.closest('a, button, input, select')) {
			return;
		}
		load(card, card.dataset.id, 'open');
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			closeMenus();
			if (openCard) {
				closeDrawer();
			}
			return;
		}
		if (event.key === 'Enter' && event.target.classList && event.target.classList.contains('spy-card')) {
			load(event.target, event.target.dataset.id, 'open');
		}
	});

	if (search) {
		var searchTimer = 0;
		search.addEventListener('input', function () {
			var q = search.value.trim();
			if (list.complete) {
				clearTimeout(searchTimer);
				if (q !== list.q) {
					list.q = q;
					applyLocalFilter();
				}
				return;
			}
			clearTimeout(searchTimer);
			searchTimer = setTimeout(function () {
				var current = search.value.trim();
				if (current !== list.q) {
					list.q = current;
					loadCards(true);
				}
			}, 250);
		});
	}

	// The template restores the preference before the grid is painted.
	if (maxCols) {
		maxCols.value = root.dataset.maxCols;
		maxCols.addEventListener('change', function () {
			root.dataset.maxCols = maxCols.value;
			try {
				localStorage.setItem(COLS_KEY, maxCols.value);
			} catch (e) {}
			fillScreen();
		});
	}

	if (sortForm) {
		sortForm.sort.addEventListener('change', function () {
			sortForm.order.value = sortForm.sort.value === 'coords' ? 'asc' : 'desc';
			setSort(sortForm.sort.value, sortForm.order.value);
		});
		sortForm.order.addEventListener('change', function () {
			setSort(sortForm.sort.value, sortForm.order.value);
		});
		sortForm.addEventListener('submit', function (event) {
			event.preventDefault();
			closeMenus();
			setSort(sortForm.sort.value, sortForm.order.value);
		});
	}
	window.addEventListener('resize', function () {
		closeMenus();
		fillScreen();
	});
	window.addEventListener('scroll', function () {
		if (recentCard) {
			closeRecent();
		}
		fillScreen();
	}, {passive: true});
	updateList();
	fillScreen();
});
