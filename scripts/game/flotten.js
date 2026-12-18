var acstime = 0;

// Speed choices of a speed slider (10 = 100 %), from FleetFunctions::speedChoices(). The slider value is the index.
function fleetSpeeds(input)
{
	return JSON.parse(input.dataset.speeds);
}

// Index of the choice closest to $speed, the fastest one when $speed is not a number.
function fleetSpeedIndex(input, speed)
{
	var speeds = fleetSpeeds(input), best = speeds.length - 1;
	speed = parseFloat(speed);
	if (isFinite(speed)) {
		speeds.forEach(function (choice, i) {
			if (Math.abs(choice - speed) < Math.abs(speeds[best] - speed)) best = i;
		});
	}
	return best;
}

function updateFleetSpeed(input)
{
	if (!input) {
		return;
	}
	var speed = setFleetSpeedSlider(input, document.getElementById('speed-label'));
	document.getElementsByName('speed')[0].value = String(speed);
	updateVars();
}

// Also used by the shortcut editor of the fleet page. Returns the chosen speed.
function setFleetSpeedSlider(input, speedLabel)
{
	var speeds = fleetSpeeds(input);
	var index = Math.round(parseFloat(input.value));
	if (!isFinite(index)) {
		index = speeds.length - 1;
	}
	index = Math.min(speeds.length - 1, Math.max(0, index));
	var speed = speeds[index];
	input.value = String(index);
	if (input.parentElement) {
		input.parentElement.style.setProperty('--speed', String(index / (speeds.length - 1)));
	}
	var label = Math.round(speed * 10) + ' %';
	input.setAttribute('aria-valuetext', label);
	if (speedLabel) {
		speedLabel.textContent = label;
	}
	return speed;
}

// Flight to the typed target, as FleetFunctions::flightQuote() gives it. The last request wins.
var quoteRequest = 0, dataFlyDistance, dataFlyTime, dataFlyConsumption, dataFlyCargoSpace;
function showQuote(quote)
{
	if (!quote) return;
	dataFlyDistance = quote.distance;
	dataFlyTime = quote.duration;
	dataFlyConsumption = quote.consumption;
	dataFlyCargoSpace = data.fleetroom - quote.consumption;
	refreshFormData();
	FleetTime();
}

function updateVars()
{
	var group = document.getElementsByName('fleet_group')[0];
	var target = ['galaxy', 'system', 'planet', 'type'].map(function (key) {
		return Number(document.getElementById(key).value);
	}).join(':');
	acstime = 0;
	document.querySelectorAll('.is-acs[data-group]').forEach(function (button) {
		var selected = group.value === button.dataset.group;
		if (selected && target !== button.dataset.target) {
			group.value = '0';
			selected = false;
		}
		button.setAttribute('aria-pressed', String(selected));
		if (selected) acstime = startTime / 1000 + Number(button.dataset.remaining);
	});
	if (dataFlyTime === undefined) {
		showQuote(data.quote);
	}
	var request = ++quoteRequest;
	var field = function (name) { return document.getElementsByName(name)[0].value; };
	$.getJSON('game.php?page=fleetStep1&mode=quote&' + $.param({
		token: field('token'), speed: field('speed'), galaxy: field('galaxy'), system: field('system'), planet: field('planet')
	}), function (quote) {
		if (request === quoteRequest) showQuote(quote);
	});
}

function refreshFormData() {
	var seconds = dataFlyTime;
	var hours = Math.floor(seconds / 3600);
	seconds -= hours * 3600;
	var minutes = Math.floor(seconds / 60);
	seconds -= minutes * 60;
	$("#duration").text(hours + (":" + dezInt(minutes, 2) + ":" + dezInt(seconds,2) + " h"));
	$("#distance").text(NumberGetHumanReadable(dataFlyDistance));
	$("#maxspeed").text(NumberGetHumanReadable(data.maxspeed));
	if (dataFlyCargoSpace >= 0) {
		$("#consumption").html("<font color=\"lime\">" + NumberGetHumanReadable(dataFlyConsumption) + "</font>");
		$("#storage").html("<font color=\"lime\">" + NumberGetHumanReadable(dataFlyCargoSpace) + "</font>");
	} else {
		$("#consumption").html("<font color=\"red\">" + NumberGetHumanReadable(dataFlyConsumption) + "</font>");
		$("#storage").html("<font color=\"red\">" + NumberGetHumanReadable(dataFlyCargoSpace) + "</font>");
	}
}

function setACSTarget(galaxy, solarsystem, planet, type, tacs) {
	setTarget(galaxy, solarsystem, planet, type);
	document.getElementsByName("fleet_group")[0].value = tacs;
	updateVars();
}

function setTarget(galaxy, solarsystem, planet, type) {
	document.getElementsByName("galaxy")[0].value = galaxy;
	document.getElementsByName("system")[0].value = solarsystem;
	document.getElementsByName("planet")[0].value = planet;
	document.getElementsByName("type")[0].value = type;
	if (window.CoordQuick) {
		window.CoordQuick.dismiss();
	}
}

function FleetTime(){
	if (dataFlyTime === undefined) return;
	var starttime = Math.max(dataFlyTime, acstime - serverTime.getTime() / 1000);
	var endtime	= starttime + dataFlyTime;
	$("#arrival").html(getFormatedDate(serverTime.getTime()+1000*starttime, tdformat));
	$("#return").html(getFormatedDate(serverTime.getTime()+1000*endtime, tdformat));
}

// A resource field of fleet step 2, read as fleet step 3 reads it: rounded, never below zero.
function fleetResourceAmount(name) {
	var n = Math.round(parseFloat(document.getElementsByName(name)[0].value));
	return isFinite(n) && n > 0 ? n : 0;
}

function maxResource(id) {
	var thisresource = getRessource(id);
	if (isNaN(thisresource)) {
		thisresource = 0;
	}
	if (id == 'deuterium') {
		thisresource -= data.consumption;
	}
	var others = ['metal', 'crystal', 'deuterium'].reduce(function (sum, name) {
		return name === id ? sum : sum + fleetResourceAmount(name);
	}, 0);
	document.getElementsByName(id)[0].value = Math.max(0, Math.floor(Math.min(data.storage - others, thisresource)));
	calculateTransportCapacity();
}


function maxResources() {
	maxResource('metal');
	maxResource('crystal');
	maxResource('deuterium');
}

function calculateTransportCapacity() {
	transportCapacity = data.storage - fleetResourceAmount('metal') - fleetResourceAmount('crystal') - fleetResourceAmount('deuterium');
	if (transportCapacity < 0) {
		document.getElementById("remainingresources").innerHTML = "<font color=red>" + NumberGetHumanReadable(transportCapacity) + "</font>";
	} else {
		document.getElementById("remainingresources").innerHTML = "<font color=lime>" + NumberGetHumanReadable(transportCapacity) + "</font>";
	}
	return transportCapacity;
}

function syncShipField(input) {
	if (!input) {
		return;
	}
	input.dispatchEvent(new Event('input', { bubbles: true }));
}

function maxShip(id) {
	if (document.getElementsByName(id)[0]) {
		var amount = document.getElementById(id + "_value").innerHTML;
		var input = document.getElementsByName(id)[0];
		input.value = amount.replace(/\./g, "");
		syncShipField(input);
	}
}

function maxShips() {
	var id;
	$('input[name^="ship"]').each(function() {
		maxShip($(this).attr('name'));
	})
}


function noShip(id) {
	if (document.getElementsByName(id)[0]) {
		var input = document.getElementsByName(id)[0];
		input.value = 0;
		syncShipField(input);
	}
}


function noShips() {
	var id;
	$('input[name^="ship"]').each(function() {
		noShip($(this).attr('name'));
	});
}

function CheckTarget()
{
	$.getJSON('game.php?page=fleetStep1&mode=checkTarget&galaxy='+document.getElementsByName("galaxy")[0].value+'&system='+document.getElementsByName("system")[0].value+'&planet='+document.getElementsByName("planet")[0].value+'&planet_type='+document.getElementsByName("type")[0].value+'&lang='+Lang, function(data) {
if(data == "OK") {
			document.getElementById('form').submit();
		} else {
			fleetError(document.getElementById('form'), data);
		}
	}).fail(function () {
		fleetError(document.getElementById('form'), 'Destination non vérifiée. Réessayez.');
	});
	return false;
}

function EditShortcuts(autoadd) {
	$(".shortcut-link").hide();
	$(".shortcut-edit:not(.shortcut-new)").show();
	if($('.shortcut-isset').length === 0)
		AddShortcuts();
}

function AddShortcuts() {
	var HTML	= $('.shortcut-new td:first').clone().children();
	HTML.find('input, select').attr('name', function(i, old) {
		return old.replace("shortcut[]", "shortcut["+($('.shortcut-link').length)+"-new]");
	});
	
	var nextFreeColum	= $('.shortcut-row:last td:not(.shortcut-isset):first');
	
	if(nextFreeColum.length == 0) {
		if($('.shortcut-row:last').length)
		{
			var newRow			= $('<tr />').addClass('shortcut-row').insertAfter('.shortcut-row:last');
			for (var i = 1; i <= shortCutRows; i++) {
				newRow.append('<td class="shortcut-colum" style="width:'+(100 / shortCutRows)+'%">&nbsp</td>');
			}
			
			var nextFreeColum	= $('.shortcut-row:last td:first');
		} else {
			var newRow			= $('<tr />').addClass('shortcut-row').insertAfter('.shortcut-none');
			for (var i = 1; i <= shortCutRows; i++) {
				newRow.append('<td class="shortcut-colum" style="width:'+(100 / shortCutRows)+'%">&nbsp;</td>');
			}
			
			var nextFreeColum	= $('.shortcut-row:last td:first');
			$('.shortcut-none').remove();
		}
	}
	
	nextFreeColum.html(HTML).addClass("shortcut-isset");
}

function SaveShortcuts(reedit) {		
	$.getJSON('game.php?page=fleetStep1&mode=saveShortcuts&ajax=1&'+$('.shortcut-row').find("input, select").serialize(), function(res) {
		$(".shortcut-link").show();
		$(".shortcut-edit").hide();		
		
		var deadElements	= $(".shortcut-isset").filter(function() {
			return $('input[name*=name]', this).val() == "" ||
			$('input[name*=galaxy]', this).val() == "" || $('input[name*=galaxy]', this).val() == 0 ||
			$('input[name*=system]', this).val() == "" || $('input[name*=system]', this).val() == 0 ||
			$('input[name*=planet]', this).val() == "" || $('input[name*=planet]', this).val() == 0;
		});
		
		if(deadElements.length % 2 === 1) {
			deadElements.remove();
			$(".shortcut-colum:last").after('<td class="shortcut-colum" style="width:'+(100 / shortCutRows)+'%">&nbsp;</td>');
		}
		
		$(".shortcut-isset").unwrap();
		
		var activeElements	= Math.ceil($(".shortcut-isset").length / shortCutRows);
		
		if(activeElements === 0) {
			$('<tr style="height:20px;" class="shortcut-none"><td colspan="'+shortCutRows+'">'+fl_no_shortcuts+'</td></tr>').insertAfter('.shortcut tr:first');
		} else {
			for (var i = 1; i <= activeElements; i++) {
				$('<tr />').addClass('shortcut-row').insertAfter('.shortcut tr:first');
			}
			
			$(".shortcut-colum").each(function(i, val) {
				$(this).appendTo('tr.shortcut-row:eq('+Math.floor(i / 3)+')');
			});
			
			$('.shortcut-colum').filter(function() {
				return $(this).parent().is(':not(tr)')
			}).remove();
			
			$('.shortcut-row').filter(function() {
				return !$(this).children('.shortcut-isset').length;
			}).remove();
			
			$(".shortcut-isset > .shortcut-link").html(function() {
				if($(this).nextAll().find('input[name*=name]').val() === "") {
					$(this).parent().html("&nbsp;");
					return false;
				}
				var Data	= $(this).nextAll();
				return '<a href="javascript:setTarget('+Data.find('input[name*=galaxy]').val()+','+Data.find('input[name*=system]').val()+','+Data.find('input[name*=planet]').val()+','+Data.find('select[name*=type]').val()+');updateVars();">'+Data.find('input[name*=name]').val()+'('+Data.nextAll().find('select[name*=type] option:selected').text()[0]+') ['+Data.find('input[name*=galaxy]').val()+':'+Data.find('input[name*=system]').val()+':'+Data.find('input[name*=planet]').val()+']</a>';
			});
		}
		
		$('.shortcut-row:has(td:not(.shortcut-isset) + td)').remove();
			
		if(typeof reedit === "undefinded" || reedit !== true) {
			NotifyBox(res);
		} else {
			if($(".shortcut-isset").length) {
				EditShortcuts();
			}
		}
	});
}

$(function() {
	$('.shortcut-delete').live('click', function() {
		$(this).prev().val('');
		$(this).parent().find('input');
		SaveShortcuts(true);
	});
});

function fleetError(container, message) {
	var notice = container.querySelector('.fleet-error');
	if (!notice) {
		NotifyBox(message);
		return;
	}
	notice.textContent = message;
	notice.scrollIntoView({block: 'nearest'});
}

$(function () {
	$('.fleet-error').each(function () {
		var notice = this;
		var container = this.closest('form, .fleet-presets');
		if (!container) return;
		function clear() { notice.textContent = ''; }
		container.addEventListener('input', clear);
		container.addEventListener('change', clear);
		container.addEventListener('click', clear, true);
	});

	var triggers = document.querySelectorAll('[data-fleet-tip]');
	if (!triggers.length) return;
	var tip = document.createElement('div');
	tip.className = 'fleet-tip';
	tip.id = 'fleet-tip';
	tip.setAttribute('role', 'tooltip');
	tip.hidden = true;
	document.body.appendChild(tip);
	var active, timer;
	function hide() {
		if (active) active.removeAttribute('aria-describedby');
		active = null;
		tip.hidden = true;
	}
	function show() {
		clearTimeout(timer);
		hide();
		active = this;
		active.setAttribute('aria-describedby', tip.id);
		tip.textContent = active.getAttribute('data-fleet-tip');
		tip.hidden = false;
		tip.scrollTop = 0;
		var rect = active.getBoundingClientRect();
		var x = rect.left + (rect.width - tip.offsetWidth) / 2;
		var y = rect.top - tip.offsetHeight - 5;
		if (y < 8) y = rect.bottom + 5;
		tip.style.left = Math.max(8, Math.min(x, document.documentElement.clientWidth - tip.offsetWidth - 8)) + 'px';
		tip.style.top = Math.max(8, Math.min(y, window.innerHeight - tip.offsetHeight - 8)) + 'px';
	}
	$(triggers).on('mouseenter focus click', show).on('mouseleave blur', function () {
		timer = setTimeout(hide, 150);
	});
	tip.addEventListener('mouseenter', function () { clearTimeout(timer); });
	tip.addEventListener('mouseleave', hide);
	document.addEventListener('pointerdown', function (e) {
		if (active && !active.contains(e.target) && !tip.contains(e.target)) hide();
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
	window.addEventListener('resize', hide);
	window.addEventListener('scroll', hide);
});
