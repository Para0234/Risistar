//topnav.js
//RealTimeRessisanzeige for 2Moons
// @version 1.0
// @copyright 2010 by ShadoX
//
// Every ticker lives in one registry (window.resourceTickers, keyed by the
// element id) and one shared interval updates them all, so the header can be
// refreshed after an AJAX page update without stacking extra intervals.

window.resourceTickers = window.resourceTickers || {};

// Share of the storage from which the stock turns orange.
var RESOURCE_WARN_SHARE = 0.95;

function resourceTickerNumber(value, fallback) {
	var number = parseFloat(value);
	return isFinite(number) ? number : fallback;
}

function resourceTickerRender(config) {
	var element	= $('#'+config.valueElem);

	if(!element.length || element.hasClass('res_current_max'))
	{
		return false;
	}

	var nrResource = Math.max(0, Math.floor(config.available + config.production / 3600 * (serverTime.getTime() - startTime) / 1000));

	if (nrResource < config.limit[1])
	{
		if (!element.hasClass('res_current_warn') && nrResource >= config.limit[1] * RESOURCE_WARN_SHARE)
		{
			element.addClass('res_current_warn');
		}
		if(viewShortlyNumber) {
			element.attr('data-tooltip-content', NumberGetHumanReadable(nrResource));
			element.html(shortly_number(nrResource));
		} else {
			element.html(NumberGetHumanReadable(nrResource));
		}
	} else {
		element.addClass('res_current_max');
	}
	return true;
}

function resourceTickerTickAll() {
	var tickers = window.resourceTickers;
	for (var key in tickers) {
		if (Object.prototype.hasOwnProperty.call(tickers, key)) {
			resourceTickerRender(tickers[key]);
		}
	}
}

function resourceTicker(config, init) {
	var limit = config.limit || [0, 0];
	var ticker = {
		available: resourceTickerNumber(config.available, 0),
		limit: [0, resourceTickerNumber(limit[1], 0)],
		production: resourceTickerNumber(config.production, 0),
		valueElem: config.valueElem
	};
	window.resourceTickers[ticker.valueElem] = ticker;

	if(!window.resourceTickerInterval)
	{
		window.resourceTickerInterval = window.setInterval(resourceTickerTickAll, 1000);
	}

	return resourceTickerRender(ticker);
}

// Reads the values the server just rendered in #resourceTable (after an AJAX
// swap) and restarts every ticker from them. Call it after startTime was reset.
window.syncResourceTickersFromDom = function () {
	var tickers = window.resourceTickers;
	for (var key in tickers) {
		if (!Object.prototype.hasOwnProperty.call(tickers, key)) {
			continue;
		}
		var ticker = tickers[key];
		var current = document.getElementById(key);
		if (!current) {
			continue;
		}
		ticker.available = resourceTickerNumber(current.getAttribute('data-real'), ticker.available);
		ticker.production = resourceTickerNumber(current.getAttribute('data-production'), ticker.production);

		var max = document.getElementById(key.replace(/^current_/, 'max_'));
		if (max) {
			ticker.limit = [0, resourceTickerNumber(max.getAttribute('data-real'), ticker.limit[1])];
		}

		var element = $(current);
		if (ticker.available < ticker.limit[1]) {
			element.removeClass('res_current_max');
		}
		if (ticker.available < ticker.limit[1] * RESOURCE_WARN_SHARE) {
			element.removeClass('res_current_warn');
		}
		resourceTickerRender(ticker);
	}
};

function getRessource(name) {
	return parseInt($('#current_'+name).data('real'));
}
