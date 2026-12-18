$(document).ready(function()
{
	window.setInterval(function() {
		$('.timer').each(function() {
			var s		= $(this).data('time') - (serverTime.getTime() - startTime) / 1000;
			// A tab that wakes up can skip seconds: reload once, when the timer passes zero.
			var was		= $(this).data('left');
			$(this).data('left', s);
			if(s <= 0 && (was === undefined ? $(this).data('time') : was) > 0) {
				window.location.href = "game.php?page=overview&passive_reload=queue";
			} else {
				$(this).text(GetRestTimeFormat(s));
			}
		});
	}, 1000);
});

function moveMoon()
{
	// Typed coordinates win over the list.
	var data = {'mode': 'moveMoon', 'target': $('#moon-target').val()};
	if ($('#moon-galaxy').val()) {
		data.galaxy = $('#moon-galaxy').val();
		data.system = $('#moon-system').val();
		data.planet = $('#moon-planet').val();
	}
	$.post('game.php?page=overview', data, function(response) {
		RisistarDialog.alert(response.message).then(function() {
			if(response.ok) {
				location.reload();
			}
		});
	}, 'json');
}
