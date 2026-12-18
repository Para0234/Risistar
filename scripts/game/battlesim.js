function add(){
	$("#form").attr('action', 'game.php?page=battleSimulator&action=moreslots');
	$("#form").attr('method', 'POST');
	$("#form").submit();
	return true;
}

$(function() {
	$("#tabs").tabs();

	$('#form').on('click', '.reset', function(e) {
		e.preventDefault();

		var index = $(this).parent().index();

		$(this).closest('tr').nextAll('tr').each(function() {
			$(this).children('td').eq(index).find('input').val(0);
		});
		return false;
	});

	$('#form').on('click', '.reset-all', function(e) {
		e.preventDefault();
		$(this).closest('form').find('.battlesim-qty').val(0);
		return false;
	});
});
