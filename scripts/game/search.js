$(function () {
	var request;
	function search() {
		if (request) {
			request.abort();
		}
		$('#loading').show();
		request = $.get('game.php', {
			page: 'search',
			mode: 'result',
			type: $('#type').val(),
			search: $('#searchtext').val(),
			ajax: 1
		}).done(function (data) {
			$('#search-results').html(data);
		}).always(function () {
			$('#loading').hide();
		});
	}

	$('#search-form').on('submit', function (event) {
		event.preventDefault();
		search();
	});
	$('#searchtext').on('input', search);
	$('#type').on('change', search);
});
