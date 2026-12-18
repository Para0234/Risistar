// Buildings and Research: send the queue forms (build, research, dismantle,
// cancel, remove) in the background and update the page without a reload.
//
// The request is the normal form POST (no ajax flag): the server answers with
// its usual redirect and the fetch follows it to the full page, exactly like
// a browser without JavaScript, the bot or curl. Whenever the answer is not
// the expected page of the same planet (session expired, planet switched in
// another tab, error page), or the request fails, the browser simply loads
// the page normally with a GET. The form is never sent twice.
(function (window, document, $) {
	'use strict';

	if (window.RisistarQueueForm) {
		return;
	}

	var PAGES = { buildings: true, research: true };
	var inFlight = false;
	var disabledButtons = null;

	function currentPage() {
		var id = document.body ? document.body.id : '';
		return PAGES.hasOwnProperty(id) ? id : null;
	}

	function supported() {
		return !!(window.fetch && window.DOMParser && window.FormData && window.URL);
	}

	function cardId(card) {
		var art = card.querySelector('.build-card-art');
		var match = art ? /Dialog\.info\((\d+)\)/.exec(art.getAttribute('onclick') || '') : null;
		return match ? match[1] : null;
	}

	function findCard(id) {
		var cards = document.querySelectorAll('#content .build-card');
		for (var i = 0; i < cards.length; i++) {
			if (cardId(cards[i]) === id) {
				return cards[i];
			}
		}
		return null;
	}

	function formElementId(form) {
		var input = form.querySelector('input[name="building"], input[name="tech"]');
		return input ? input.value : null;
	}

	// Remembers where the clicked item sits on screen, so the page can be
	// scrolled back to the same spot once the queue above it grew or shrank.
	function captureAnchor(form) {
		var finders = [];
		var card = $(form).closest('.build-card')[0];
		var id = card ? cardId(card) : null;
		if (!id && $(form).closest('#tooltip').length) {
			id = formElementId(form); // dismantle popup of a card
		}
		if (id) {
			finders.push(function () { return findCard(id); });
		}
		if ($(form).closest('#buildlist').length) {
			finders.push(function () { return document.getElementById('buildlist'); });
		}
		finders.push(function () { return document.querySelector('#content .build-grid'); });

		var anchors = [];
		finders.forEach(function (find) {
			var element = find();
			if (element) {
				anchors.push({ find: find, top: element.getBoundingClientRect().top });
			}
		});
		return anchors;
	}

	function restoreAnchor(anchors) {
		for (var i = 0; i < anchors.length; i++) {
			var element = anchors[i].find();
			if (element) {
				var delta = element.getBoundingClientRect().top - anchors[i].top;
				if (Math.abs(delta) >= 1) {
					window.scrollBy(0, delta);
				}
				return;
			}
		}
	}

	function selectedPlanet(doc) {
		// The planet the page was rendered for (the option the server marked).
		var select = doc.getElementById('planetSelector');
		if (!select) {
			return null;
		}
		var option = select.querySelector('option[selected]');
		return option ? option.value : select.value;
	}

	function isPageUrl(url, page) {
		var parsed;
		try {
			parsed = new URL(url, window.location.href);
		} catch (e) {
			return false;
		}
		return parsed.origin === window.location.origin
			&& /(^|\/)game\.php$/.test(parsed.pathname)
			&& (parsed.searchParams.get('page') || '').toLowerCase() === page;
	}

	function isExpectedDocument(doc, url, page, planet) {
		return isPageUrl(url, page)
			&& doc.body && doc.body.id === document.body.id
			&& !doc.querySelector('meta[http-equiv="refresh"]')
			&& !!doc.querySelector('#content .build-grid')
			&& !!document.getElementById('content')
			&& selectedPlanet(doc) === planet;
	}

	// The header script of the new page holds the server clock:
	// var serverTime = new Date(Y, M, D, h, m, s);
	function syncServerTime(doc) {
		var scripts = doc.querySelectorAll('script');
		var pattern = /serverTime\s*=\s*new Date\(\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*\)/;
		for (var i = 0; i < scripts.length; i++) {
			var match = pattern.exec(scripts[i].textContent || '');
			if (match) {
				var fresh = new Date(+match[1], +match[2], +match[3], +match[4], +match[5], +match[6]);
				if (!isNaN(fresh.getTime())) {
					window.serverTime.setTime(fresh.getTime());
				}
				break;
			}
		}
		// The countdowns and the resource tickers count from the values the
		// new page was rendered with, so they all restart from now.
		window.startTime = window.serverTime.getTime();
	}

	function hideTooltip() {
		var tip = $('#tooltip');
		if (tip.hasClass('tooltip_sticky_div') || tip.is(':visible')) {
			tip.removeClass('tooltip_sticky_div').hide().empty();
		}
	}

	function applyDocument(doc, anchors) {
		hideTooltip();
		syncServerTime(doc);

		document.getElementById('content').innerHTML = doc.getElementById('content').innerHTML;

		var resources = document.getElementById('resourceTable');
		var freshResources = doc.getElementById('resourceTable');
		if (resources && freshResources) {
			resources.innerHTML = freshResources.innerHTML;
		}

		if (typeof window.syncResourceTickersFromDom === 'function') {
			window.syncResourceTickersFromDom();
		}
		if (window.RisistarLayout && typeof window.RisistarLayout.refreshBuildCards === 'function') {
			window.RisistarLayout.refreshBuildCards();
		}
		if (typeof window.startQueueTimer === 'function') {
			window.startQueueTimer();
		}

		restoreAnchor(anchors);
	}

	function lockButtons() {
		disabledButtons = $('button.build_submit, input.build_submit').not(':disabled');
		disabledButtons.prop('disabled', true);
	}

	function unlockButtons() {
		if (disabledButtons) {
			disabledButtons.prop('disabled', false);
			disabledButtons = null;
		}
		inFlight = false;
	}

	function navigate(url) {
		// Always a plain GET of the page: the POST is never sent again.
		window.location.href = url;
	}

	function onSubmit(event) {
		var form = this;
		var page = currentPage();
		if (!page || !supported() || (form.getAttribute('method') || '').toLowerCase() !== 'post') {
			return; // normal form submission
		}

		event.preventDefault();
		if (inFlight) {
			return;
		}
		inFlight = true;

		var action = new URL(form.getAttribute('action') || window.location.href, window.location.href).href;
		var formData = new FormData(form);
		var submitter = event.originalEvent && event.originalEvent.submitter;
		if (submitter && submitter.name) {
			formData.append(submitter.name, submitter.value);
		}
		var planet = selectedPlanet(document);
		var anchors = captureAnchor(form);
		var fallbackUrl = 'game.php?page=' + page;

		lockButtons();

		window.fetch(action, {
			method: 'POST',
			body: formData,
			credentials: 'same-origin',
			cache: 'no-store'
		}).then(function (response) {
			return response.text().then(function (html) {
				return { response: response, html: html };
			});
		}).then(function (result) {
			var finalUrl = result.response.url || fallbackUrl;
			if (!result.response.ok) {
				navigate(finalUrl);
				return;
			}
			var doc = new DOMParser().parseFromString(result.html, 'text/html');
			if (!isExpectedDocument(doc, finalUrl, page, planet)) {
				navigate(finalUrl);
				return;
			}
			applyDocument(doc, anchors);
			unlockButtons();
		}).catch(function () {
			navigate(fallbackUrl);
		});
	}

	$(document).on('submit', 'form.build_form', onSubmit);

	// Coming back with the history buttons after a fallback page load.
	window.addEventListener('pageshow', function (event) {
		if (event.persisted) {
			unlockButtons();
		}
	});

	window.RisistarQueueForm = { submit: onSubmit };
}(window, document, jQuery));
