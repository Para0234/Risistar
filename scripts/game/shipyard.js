var v  			= new Date();
var ShipyardStart	= new Date();

function ShipyardInit() {
	Shipyard		= data.Queue;
	Amount			= new DecimalNumber(Shipyard[0][1],0);
	hanger_id		= data.b_hangar_id_plus;
	// Whole queue time left, counted down here like the current unit (no server call).
	QueueLeft		= -hanger_id;
	for (var i = 0; i < Shipyard.length; i++) {
		QueueLeft += Shipyard[i][1] * Shipyard[i][2];
	}
	$('#timeleft').text(data.pretty_time_b_hangar);
	ShipyardList();
	BuildlistShipyard();
	ShipyardInterval	= window.setInterval(BuildlistShipyard, 1000);
}

function BuildlistShipyard() {
	var n = new Date();
	// Seconds spent on the current unit. A tab that wakes up finishes at once every unit whose
	// time has passed and keeps the time left over for the next one.
	var elapsed = hanger_id + (n.getTime() - v.getTime()) / 1000;
	var finished = false;
	while (elapsed >= Shipyard[0][2]) {
		var unit = Shipyard[0][2];
		var left = Amount.toFloat();
		var done = unit > 0 ? Math.min(Math.floor(elapsed / unit), left) : left;
		elapsed = unit > 0 ? elapsed - done * unit : 0;
		finished = true;
		if (done >= left) {
			Amount.reset('0');
		} else {
			Amount.sub(String(done));
		}
		$('#val_'+Shipyard[0][3]).each(function(){
			var $val = $(this);
			var $qty = $val.find('.build-card-sub-qty');
			var raw = $qty.length ? $qty.text() : String($val.text());
			var count = parseInt(raw.replace(/\./g, '').replace(/.*?(\d+)\s*$/, '$1'), 10);
			if (isNaN(count)) {
				count = 0;
			}
			var readable = NumberGetHumanReadable(count + done);
			if ($qty.length) {
				$qty.text(readable);
				return;
			}
			$val.html('<span class="build-card-sub-full">' + $.trim(bd_available) + '</span><span class="build-card-sub-short">' + bd_available_short + '</span> <span class="build-card-sub-qty">' + readable + '</span>');
		});
		if (Amount.toString() == '0') {
			Shipyard.shift();
			if (Shipyard.length == 0) {
				$("#bx").html(Ready);
				document.getElementById('auftr').options[0] = new Option(Ready);
				var reloadUrl = new URL(document.location.href);
				reloadUrl.searchParams.set('passive_reload', 'queue');
				ShipyardSaveScroll();
				document.location.href = reloadUrl.href;
				window.clearInterval(ShipyardInterval);
				return;
			}
			Amount = Amount.reset(Shipyard[0][1]);
			ShipyardList();
		} else {
			document.getElementById('auftr').options[0].innerHTML	= Amount.toString() + " " + Shipyard[0][0] + " " + bd_operating;
		}
	}
	if (finished) {
		hanger_id = elapsed;
		v = n;
	}
	var s = Math.max(0, Math.round(Shipyard[0][2] - elapsed));
	$("#bx").html(Shipyard[0][0]+" "+GetRestTimeFormat(s));
	$('#timeleft').text(ShipyardPrettyTime(QueueLeft - Math.round((n.getTime() - ShipyardStart.getTime()) / 1000)));
}

// Same format as pretty_time() on the server: "1d 02h 03m 04s".
function ShipyardPrettyTime(seconds) {
	seconds = Math.max(seconds, 0);
	var day = Math.floor(seconds / 86400);
	var text = day > 0 ? day + time_units[0] + ' ' : '';
	return text + dezInt(Math.floor(seconds / 3600) % 24, 2) + time_units[1] + ' '
		+ dezInt(Math.floor(seconds / 60) % 60, 2) + time_units[2] + ' '
		+ dezInt(seconds % 60, 2) + time_units[3];
}

function ShipyardList() {
	document.getElementById('auftr').size = Math.min(Math.max(Shipyard.length, 2), 8);
	while (document.getElementById('auftr').length > 0)
		document.getElementById('auftr').options[document.getElementById('auftr').length - 1] = null;

	for (iv = 0; iv <= Shipyard.length - 1; iv++ ) {
		if(iv == 0)
			document.getElementById('auftr').options[iv] = new Option(Amount.toString()+ " " + Shipyard[iv][0] + " " + bd_operating, iv);
		else
			document.getElementById('auftr').options[iv] = new Option(Shipyard[iv][1]+ " " + Shipyard[iv][0] + " " + bd_operating, iv);
	}
}

// Keep the scroll position when the page reloads after an order, a cancel or a finished queue.
function ShipyardScrollKey() {
	return 'rs-scroll:shipyard:' + ($('.build-grid').attr('data-shipyard-mode') || 'fleet');
}

function ShipyardSaveScroll() {
	try {
		sessionStorage.setItem(ShipyardScrollKey(), JSON.stringify({ y: window.pageYOffset || 0, t: Date.now() }));
	} catch (e) {}
}

$(function() {
	try {
		var saved = JSON.parse(sessionStorage.getItem(ShipyardScrollKey()) || 'null');
		sessionStorage.removeItem(ShipyardScrollKey());
		if (saved && saved.y > 0 && Date.now() - saved.t < 10000) {
			window.scrollTo(0, saved.y);
		}
	} catch (e) {}
	$(document).on('submit', 'form[action^="game.php?page=shipyard"]', ShipyardSaveScroll);
});
