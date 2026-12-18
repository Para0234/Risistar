// Buddy list: a small player search that opens the buddy request dialog.
// Results come from the search page (page=search&mode=result&view=buddy).
$(function() {
	var $toggle = $('.rs-buddy-search-toggle');
	var $box = $('#buddySearch');
	var $input = $('#buddySearchInput');
	var $results = $('#buddySearchResults');
	var timer = null;
	var request = null;
	var lastTerm = null;

	if (!$toggle.length || !$box.length) {
		return;
	}

	function run(force) {
		var term = $.trim($input.val());
		if (term === lastTerm && !force) {
			return;
		}
		lastTerm = term;
		if (request) {
			request.abort();
			request = null;
		}
		if (term.length < 2) {
			$results.empty();
			return;
		}
		request = $.get('game.php', {
			page: 'search',
			mode: 'result',
			type: 'playername',
			view: 'buddy',
			search: term,
			ajax: 1
		}, function(html) {
			$results.html(html);
		}).always(function() {
			request = null;
		});
	}

	$toggle.on('click', function(e) {
		e.preventDefault();
		var open = !$box.hasClass('is-open');
		$box.toggleClass('is-open', open);
		$toggle.attr('aria-expanded', open ? 'true' : 'false');
		if (open) {
			$input.trigger('focus');
		}
	});

	$input.on('input', function() {
		window.clearTimeout(timer);
		timer = window.setTimeout(function() { run(false); }, 250);
	}).on('keydown', function(e) {
		if (e.keyCode === 13) {
			e.preventDefault();
			window.clearTimeout(timer);
			run(true);
		} else if (e.keyCode === 27) {
			$toggle.trigger('click');
		}
	});

	// A request sent from the dialog changes the player's state: refresh.
	$results.on('click', '.rs-buddy-search-add', function() {
		$(document).off('fancybox-cleanup.rsBuddySearch').one('fancybox-cleanup.rsBuddySearch', function() {
			run(true);
		});
	});
});
