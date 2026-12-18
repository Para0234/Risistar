// Same price as ShowTraderPage::getPrice(): the bought amount is rounded and the fee comes out of what the player gets.
function traderPrice(amount, rate) {
	var price	= Math.max(0, Math.round(amount)) * rate;
	return traderFee > 0 ? Math.ceil(price * 100 / (100 - traderFee)) : price;
}

// The amount the server will get: the form keeps only the digits before it is sent.
function traderAmount(value) {
	var digits	= String(value).replace(/\D/g, '');
	return digits === '' ? 0 : parseInt(digits, 10);
}

function traderUpdate() {
	var needResource	= 0;
	var plainResource	= 0;

	$('.trade_input').each(function() {
		var amount	= traderAmount($(this).val());
		var rate	= charge[$(this).data('resource')];
		needResource	+= traderPrice(amount, rate);
		plainResource	+= amount * rate;
		$('#'+this.id+'Shortly').html(shortly_number(amount));
	});

	if (!isFinite(needResource)) {
		needResource	= 0;
		plainResource	= 0;
	}

	$('#ress').text(NumberGetHumanReadable(needResource));
	$('#traderMargin').text(NumberGetHumanReadable(Math.max(0, needResource - plainResource)));

	var stock	= parseFloat($('#traderForm').data('stock'));
	var over	= !isNaN(stock) && needResource > stock;
	$('#traderForm').toggleClass('is-over', over);
	$('#traderOver').prop('hidden', !over);
}

// Most of one resource the planet's stock still pays for, after what the other inputs already cost.
function traderMax(input) {
	var stock	= parseFloat($('#traderForm').data('stock'));
	var rate	= charge[$(input).data('resource')];
	if (isNaN(stock) || !rate) {
		return 0;
	}
	var left	= stock;
	$('.trade_input').not(input).each(function() {
		left	-= traderPrice(traderAmount($(this).val()), charge[$(this).data('resource')]);
	});
	if (left <= 0) {
		return 0;
	}
	var amount	= Math.min(Number.MAX_SAFE_INTEGER, Math.floor(left * (100 - traderFee) / 100 / rate));
	while (amount > 0 && traderPrice(amount, rate) > left) {
		amount--;
	}
	while (amount < Number.MAX_SAFE_INTEGER && traderPrice(amount + 1, rate) <= left) {
		amount++;
	}
	return amount;
}

$(function() {
	$('.trade_input').on('input keyup change', traderUpdate).on('focus', function() {
		if (traderAmount($(this).val()) === 0) {
			$(this).select();
		}
	});
	$('.trader-max').on('click', function() {
		var input	= document.getElementById($(this).data('for'));
		$(input).val(traderMax(input));
		traderUpdate();
	});
	traderUpdate();

	$('#traderForm').submit(function() {
		$('.trade_input').val(function(i, old) {
			return old.replace(/\D/g, '');
		});
	});
});
