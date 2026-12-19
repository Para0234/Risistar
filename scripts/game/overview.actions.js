$(function() {
	var $tabs = $('.dialog-chrome-tab');
	$tabs.on('click', function() {
		$tabs.removeClass('is-active').attr('aria-selected', 'false');
		$(this).addClass('is-active').attr('aria-selected', 'true');
		$('.ov-action').prop('hidden', true);
		$('#' + $(this).data('panel')).prop('hidden', false);
	});
});

// Lit pips of each face, in the order of the template's circles.
var DICE_FACES = [[3], [0, 6], [0, 3, 6], [0, 1, 5, 6], [0, 1, 3, 5, 6], [0, 1, 2, 4, 5, 6]];
var diceFace = 4, diceTimer;

function showDiceFace()
{
	// Never the same face twice in a row.
	diceFace = (diceFace + 1 + Math.floor(Math.random() * 5)) % 6;
	$('.ov-dice circle').each(function(i) {
		this.setAttribute('visibility', DICE_FACES[diceFace].indexOf(i) < 0 ? 'hidden' : 'visible');
	});
}

function rollDice()
{
	clearInterval(diceTimer);
	showDiceFace();
	var svg = $('.ov-dice svg')[0];
	if (!svg.animate || matchMedia('(prefers-reduced-motion: reduce)').matches) {
		return;
	}
	var changes = 0;
	diceTimer = setInterval(function() {
		showDiceFace();
		if (++changes === 4) {
			clearInterval(diceTimer);
		}
	}, 80);
	svg.getAnimations().forEach(function(roll) { roll.cancel(); });
	svg.animate([
		{transform: 'rotate(0) scale(1)'},
		{transform: 'rotate(220deg) scale(1.25)', offset: 0.5},
		{transform: 'rotate(360deg) scale(1)'}
	], {duration: 450, easing: 'ease-out'});
}

function randomName()
{
	rollDice();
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