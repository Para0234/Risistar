// Building queue countdown, progress bar and tab title.
// window.startBuildlistTimer() (alias window.startQueueTimer) can be called
// again after the page content was replaced: it stops the previous run first.
(function (window, document, $) {
	'use strict';

	if (window.startBuildlistTimer) {
		return;
	}

	var RELOAD_URL = 'game.php?page=buildings&passive_reload=queue';
	var state = {
		interval: null,
		reloadTimeout: null,
		progressTimeout: null,
		progress: null,
		resttime: 0,
		time: 0,
		buildname: ''
	};

	function toNumber(value) {
		var number = parseFloat(value);
		return isFinite(number) ? number : 0;
	}

	function stop() {
		if (state.interval !== null) {
			window.clearInterval(state.interval);
			state.interval = null;
		}
		if (state.reloadTimeout !== null) {
			window.clearTimeout(state.reloadTimeout);
			state.reloadTimeout = null;
		}
		if (state.progressTimeout !== null) {
			window.clearTimeout(state.progressTimeout);
			state.progressTimeout = null;
		}
		if (state.progress) {
			state.progress.stop(true, false);
			state.progress.find('.ui-progressbar-value').stop(true, false);
			state.progress = null;
		}
	}

	function tick() {
		var rest = state.resttime - (serverTime.getTime() - startTime) / 1000;
		if (rest <= 0) {
			window.clearInterval(state.interval);
			state.interval = null;
			$('#time').text(Ready);
			$('#command').remove();
			document.title = Ready + ' - ' + Gamename;
			state.reloadTimeout = window.setTimeout(function () {
				state.reloadTimeout = null;
				window.location.href = RELOAD_URL;
			}, 1000);
			return;
		}
		document.title = GetRestTimeFormat(rest) + ' - ' + state.buildname + ' - ' + Gamename;
		$('#time').text(GetRestTimeFormat(rest));
	}

	function start() {
		stop();

		var progress = $('#progressbar');
		if (!progress.length) {
			// Empty queue: nothing to count down, give the tab its normal title back.
			document.title = Gamename;
			return false;
		}

		state.time = toNumber($('#time').data('time'));
		state.resttime = toNumber(progress.data('time'));
		state.buildname = $('.buildlist > table > tbody > tr > td:first').text().replace(/[0-9]+\.:/, '').trim();
		state.progress = progress;
		state.interval = window.setInterval(tick, 1000);

		state.progressTimeout = window.setTimeout(function () {
			state.progressTimeout = null;
			if (state.time <= 0 || state.progress !== progress) {
				return;
			}
			progress.progressbar({
				value: Math.max(100 - (state.resttime / state.time) * 100, 0.01)
			});
			progress.find('.ui-progressbar-value').addClass('ui-corner-right').animate({width: "100%"}, state.resttime * 1000, "linear");
		}, 5);

		tick();
		return true;
	}

	window.startBuildlistTimer = start;
	window.startQueueTimer = start;

	$(start);
}(window, document, jQuery));
