Message	= {
	MessID : 0,

	// Tab counters and menu badge as the server counts them once the page shown is marked read.
	updateCounts: function(counts) {
		if (!counts || !counts.unread) {
			return;
		}
		$.each(counts.unread, function(id, unread) {
			$('#unread_'+id).text(unread);
			$('#total_'+id).text(counts.total[id]);
			$('#messcat_'+id).toggleClass('has-unread', unread > 0);
		});
		if (counts.menu > 0) {
			$('#newmesnum').text(counts.menu);
		} else {
			$('#newmes').remove();
		}
	},

	getMessages: function (MessID, page, kind) {
		if (typeof page === "undefined") {
			page = 1;
		}
		Message.MessID	= MessID;

		$('.messages-cat').removeClass('is-active').removeAttr('aria-current');
		$('#messcat_'+MessID).addClass('is-active').attr('aria-current', 'true');
		$('#loading').show();

		$.get('game.php?page=messages&mode=view&messcat='+MessID+'&site='+page+'&kind='+(kind || 0)+'&ajax=1', function(data) {
			$('#loading').hide();
			$('#content .messages-form').remove();
			$('#content table:eq(0)').after(data);
			Message.updateCounts($('#messagestable').data('counts'));
		}).fail(function() {
			$('#loading').hide();
		});
	},

	stripHTML: function (string) {
		return string.replace(/<(.|\n)*?>/g, '');
	},

	CreateAnswer: function (Answer) {
		var Answer	= Message.stripHTML(Answer);
		if(Answer.substr(0, 3) == "Re:") {
			return 'Re[2]:'+Answer.substr(3);
		} else if(Answer.substr(0, 3) == "Re[") {
			var re = Answer.replace(/Re\[(\d+)\]:.*/, '$1');
			return 'Re['+(parseInt(re)+1)+']:'+Answer.substr(5+parseInt(re.length))
		} else {
			return 'Re:'+Answer
		}
	},

	getMessagesIDs: function(Infos) {
		var IDs = [];
		$.each(Infos, function(index, mess) {
			if(mess.value == 'on')
				IDs.push(mess.name.replace(/delmes\[(\d+)\]/, '$1'));
		});
		return IDs;
	}
}
