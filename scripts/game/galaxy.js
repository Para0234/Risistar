function doit(missionID, planetID) {
	$.getJSON("game.php?page=fleetAjax&ajax=1&mission="+missionID+"&planetID="+planetID, function(data)
	{
		NotifyBox($('<span>').text(data.mess).html());
		$('#slots').text(data.slots);
		if(typeof data.ships !== "undefined")
		{
			$.each(data.ships, function(elementID, value) {
				$('#elementID'+elementID).text(number_format(value));
			});
		}
		
		var statustable	= $('#fleetstatusrow');
		var messages	= statustable.find("~tr");
		var css			= data.code == 600 ? "success" : "error";
		var latest		= messages.first().children('td');
		// The same result again (spying twice without probes...): count it on the latest line.
		if(latest.length && latest.data('mess') === data.mess && latest.hasClass(css)) {
			var count = (latest.data('count') || 1) + 1;
			latest.data('count', count).find('.galaxy-status-count').remove();
			latest.append($('<span class="galaxy-status-count" />').text('×' + count));
			return;
		}
		if(messages.length == MaxFleetSetting) {
			messages.filter(':last').remove();
		}
		var element		= $('<td />').attr('colspan', 8).attr('class', css).data('mess', data.mess).text(data.mess).wrap('<tr />').parent();
		statustable.after(element);
	});
}

(function (window, document, $) {
	'use strict';

	var activeController = null;
	var pendingGalaxy = null;
	var pendingSystem = null;
	var loadingTimer = null;
	var inFlight = false;
	var queuedTarget = false;

	function ajaxSupported() {
		return !!(window.fetch && window.DOMParser && window.FormData && window.URL);
	}

	function hideTooltip() {
		var tip = $('#tooltip');
		if (tip.hasClass('tooltip_sticky_div') || tip.is(':visible')) {
			tip.removeClass('tooltip_sticky_div').hide().empty();
		}
	}

	function selectedPlanet(doc) {
		var select = doc.getElementById('planetSelector');
		if (!select) {
			return null;
		}
		var option = select.querySelector('option[selected]');
		return option ? option.value : select.value;
	}

	function syncServerTime(doc) {
		var scripts = doc.querySelectorAll('script');
		var pattern = /serverTime\s*=\s*new Date\(\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(-?\d+)\s*\)/;
		for (var i = 0; i < scripts.length; i++) {
			var match = pattern.exec(scripts[i].textContent || '');
			if (match) {
				var fresh = new Date(+match[1], +match[2], +match[3], +match[4], +match[5], +match[6]);
				if (!isNaN(fresh.getTime()) && window.serverTime) {
					window.serverTime.setTime(fresh.getTime());
				}
				break;
			}
		}
		if (window.serverTime) {
			window.startTime = window.serverTime.getTime();
		}
	}

	function isExpectedGalaxyDoc(doc, url, currentPlanet) {
		var parsed;
		try {
			parsed = new URL(url, window.location.href);
		} catch (e) {
			return false;
		}
		return parsed.origin === window.location.origin
			&& /(^|\/)game\.php$/.test(parsed.pathname)
			&& (parsed.searchParams.get('page') || '').toLowerCase() === 'galaxy'
			&& doc.body && doc.body.id === 'galaxy'
			&& !doc.querySelector('meta[http-equiv="refresh"]')
			&& !!doc.querySelector('.galaxy-page .table-scroll .galaxy-table')
			&& selectedPlanet(doc) === currentPlanet;
	}

	function setLoadingVisual(on) {
		if (loadingTimer) {
			window.clearTimeout(loadingTimer);
			loadingTimer = null;
		}
		var table = document.querySelector('.galaxy-page .galaxy-table');
		if (!table) {
			return;
		}
		if (!on) {
			table.style.opacity = '';
			return;
		}
		loadingTimer = window.setTimeout(function () {
			var currentTable = document.querySelector('.galaxy-page .galaxy-table');
			if (currentTable) {
				currentTable.style.opacity = '0.72';
			}
		}, 120);
	}

	function applyGalaxyDoc(doc) {
		hideTooltip();
		syncServerTime(doc);

		var freshScroll = doc.querySelector('.galaxy-page .table-scroll');
		var currentScroll = document.querySelector('.galaxy-page .table-scroll');
		if (freshScroll && currentScroll) {
			currentScroll.innerHTML = freshScroll.innerHTML;
		}

		var freshForm = doc.getElementById('galaxy_form');
		var currentForm = document.getElementById('galaxy_form');
		if (freshForm && currentForm) {
			var gFresh = freshForm.querySelector('input[name="galaxy"]');
			var sFresh = freshForm.querySelector('input[name="system"]');
			var gCur = currentForm.querySelector('input[name="galaxy"]');
			var sCur = currentForm.querySelector('input[name="system"]');
			if (gFresh && gCur) {
				gCur.value = gFresh.value;
			}
			if (sFresh && sCur) {
				sCur.value = sFresh.value;
			}
			// Keep the address bar on the system shown so F5 reloads it.
			if (gCur && sCur && window.history && window.history.replaceState) {
				window.history.replaceState(null, '', 'game.php?page=galaxy&galaxy=' + encodeURIComponent(gCur.value) + '&system=' + encodeURIComponent(sCur.value));
			}
		}

		// Remove missile launch form if the new view no longer includes it
		var missileForm = document.querySelector('.galaxy-page form[action*="fleetMissile"]');
		if (missileForm && !doc.querySelector('.galaxy-page form[action*="fleetMissile"]')) {
			missileForm.parentNode.removeChild(missileForm);
		}

		var resources = document.getElementById('resourceTable');
		var freshResources = doc.getElementById('resourceTable');
		if (resources && freshResources) {
			resources.innerHTML = freshResources.innerHTML;
		}
		if (typeof window.syncResourceTickersFromDom === 'function') {
			window.syncResourceTickersFromDom();
		}
		if (window.CoordQuick && typeof window.CoordQuick.revealFocus === 'function') {
			window.CoordQuick.revealFocus();
		}
	}

	function fetchGalaxy(direction) {
		var form = document.getElementById('galaxy_form');
		if (!form || !ajaxSupported()) {
			if (direction) {
				$('#auto').attr('name', direction);
			} else {
				$('#auto').removeAttr('name');
			}
			if (form) {
				form.submit();
			}
			return;
		}

		var gInput = form.querySelector('input[name="galaxy"]');
		var sInput = form.querySelector('input[name="system"]');
		var curG = pendingGalaxy !== null ? pendingGalaxy : parseInt(gInput ? gInput.value : '1', 10) || 1;
		var curS = pendingSystem !== null ? pendingSystem : parseInt(sInput ? sInput.value : '1', 10) || 1;

		// Compute target optimistically so rapid consecutive clicks (e.g. -> -> ->)
		// step smoothly without waiting for the previous response.
		var targetG = curG;
		var targetS = curS;
		if (direction === 'galaxyLeft') {
			targetG = Math.max(1, curG - 1);
		} else if (direction === 'galaxyRight') {
			targetG = curG + 1;
		} else if (direction === 'systemLeft') {
			targetS = Math.max(1, curS - 1);
		} else if (direction === 'systemRight') {
			targetS = curS + 1;
		}

		pendingGalaxy = targetG;
		pendingSystem = targetS;
		if (gInput) {
			gInput.value = String(targetG);
		}
		if (sInput) {
			sInput.value = String(targetS);
		}
		$('#auto').removeAttr('name');

		// One request at a time, sent with no added wait. Clicks made while a system is
		// loading only move the target; the latest target is requested as soon as the
		// current answer arrives, so systems skipped over cost no request and no deuterium.
		if (inFlight) {
			queuedTarget = true;
			return;
		}
		sendGalaxy(form, targetG, targetS);
	}

	function sendGalaxy(form, targetG, targetS) {
		inFlight = true;

		var controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
		activeController = controller;

		var formData = new FormData();
		formData.append('galaxy', String(targetG));
		formData.append('system', String(targetS));
		var action = new URL(form.getAttribute('action') || window.location.href, window.location.href).href;
		var planet = selectedPlanet(document);

		setLoadingVisual(true);

		window.fetch(action, {
			method: 'POST',
			body: formData,
			credentials: 'same-origin',
			signal: controller ? controller.signal : undefined
		}).then(function (response) {
			return response.text().then(function (html) {
				return { response: response, html: html };
			});
		}).then(function (result) {
			if (controller && activeController !== controller) {
				return;
			}
			activeController = null;
			inFlight = false;
			if (queuedTarget && result.response.ok) {
				queuedTarget = false;
				if (pendingGalaxy !== null && (pendingGalaxy !== targetG || pendingSystem !== targetS)) {
					// A newer target was clicked meanwhile: skip this answer, load the latest.
					sendGalaxy(form, pendingGalaxy, pendingSystem);
					return;
				}
			}
			queuedTarget = false;
			pendingGalaxy = null;
			pendingSystem = null;
			setLoadingVisual(false);

			if (!result.response.ok) {
				window.location.href = result.response.url || action;
				return;
			}

			var doc = new window.DOMParser().parseFromString(result.html, 'text/html');
			if (!isExpectedGalaxyDoc(doc, result.response.url || action, planet)) {
				// Error message (e.g. out of deuterium), planet switch, or expired session:
				// load it as a normal page so no timer of this page keeps running.
				if (result.response.redirected) {
					window.location.href = result.response.url;
				} else if (doc.querySelector('.galaxy-page .table-scroll .galaxy-table')) {
					// A galaxy view was rendered (and paid for) but for another planet,
					// switched in another tab: open the planet's own system, which is
					// free, instead of the same coordinates, which would charge again.
					window.location.href = 'game.php?page=galaxy';
				} else {
					// Nothing was charged (e.g. out of deuterium): retry the same
					// coordinates so the game shows its message.
					window.location.href = 'game.php?page=galaxy&galaxy=' + encodeURIComponent(targetG) + '&system=' + encodeURIComponent(targetS);
				}
				return;
			}

			applyGalaxyDoc(doc);
		}).catch(function (err) {
			if (err && err.name === 'AbortError') {
				return;
			}
			if (controller && activeController !== controller) {
				return;
			}
			activeController = null;
			inFlight = false;
			queuedTarget = false;
			pendingGalaxy = null;
			pendingSystem = null;
			setLoadingVisual(false);
			window.location.href = 'game.php?page=galaxy&galaxy=' + encodeURIComponent(targetG) + '&system=' + encodeURIComponent(targetS);
		});
	}

	window.galaxy_submit = function (value) {
		if (!value) {
			// Direct coordinates (typed or pasted via coordQuick): use the form
			// values, not the target of a navigation still in flight.
			pendingGalaxy = null;
			pendingSystem = null;
		}
		fetchGalaxy(value || '');
	};

	$(document).on('submit', '#galaxy_form', function (event) {
		if (!ajaxSupported()) {
			return;
		}
		event.preventDefault();
		pendingGalaxy = null;
		pendingSystem = null;
		fetchGalaxy('');
	});
})(window, document, jQuery);
