$(function() {
	var $tabs = $('.dialog-chrome-tab');
	$tabs.on('click', function() {
		$tabs.removeClass('is-active').attr('aria-selected', 'false');
		$(this).addClass('is-active').attr('aria-selected', 'true');
		$('.ov-action').prop('hidden', true);
		$('#' + $(this).data('panel')).prop('hidden', false);
	});
});

function randomName()
{
	$.getJSON('game.php?page=overview&mode=randomName', function(response) {
		$('#name').val(response.name);
	});
}

function checkrename()
{
	if($.trim($('#name').val()) == '') {
		return false;
	} else {
		$.getJSON('game.php?page=overview&mode=rename', {name: $('#name').val()}, function(response){
			(parent.RisistarDialog || RisistarDialog).alert(response.message).then(function() {
				if(!response.error) {
					parent.location.reload();
				}
			});
		});
	}
}

function checkcancel()
{
	var password = $('#password').val();
	if(password == '') {
		return false;
	} else {
		$.post('game.php?page=overview', {'mode' : 'delete', 'password': password}, function(response) {
			(parent.RisistarDialog || RisistarDialog).alert(response.message).then(function() {
				if(response.ok){
					parent.location.reload();
				}
			});
		}, "json");
	}
}