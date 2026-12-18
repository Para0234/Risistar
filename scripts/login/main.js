$(function() {
	$('.flags').on('click', function(e) {
		e.preventDefault();
		var langKey = $(this).attr('class').replace(/flags(.*)/, "$1").trim();
		Login.setLanguage(langKey);
		return false;
	});
	
	$('.fancybox').fancybox({
		'type' : 'iframe',
		'padding' : 1,
	});
	
	if(LoginConfig.isMultiUniverse)
	{
		$('.changeAction')
		.each(function() {
			updateUrls($(this));
		})
		.on('change', function() {
			updateUrls($(this));
		});
		
		// $('.changeUni').on('change', function() {
		// 	document.location.href = LoginConfig.basePath+'uni'+$(this).val()+'/index.php'+document.location.search;
		// });
	}
	else
	{
		$('.fb_login').attr('href', function(i, old) {
			return LoginConfig.basePath+$(this).data('href');
		});
	}
});

var updateUrls = function(that, universe) {
	var universe = that.val();
	if (LoginConfig.unisWildcast) {
		var basePathWithSubdomain = LoginConfig.basePath.replace('://', '://uni' + universe + '.');
		that.parents('form').attr('action', function(i, old) {
			return basePathWithSubdomain+$(this).data('action');
		});
		$('.fb_login').attr('href', function(i, old) {
			return basePathWithSubdomain+$(this).data('href');
		});
	} else {
		that.parents('form').attr('action', function(i, old) {
			return LoginConfig.basePath+'uni'+universe+'/'+$(this).data('action');
		});
		$('.fb_login').attr('href', function(i, old) {
			return LoginConfig.basePath+'uni'+universe+'/'+$(this).data('href');
		});
	}
}

var Login = {
	setLanguage : function (LNG, Query) {
		$.cookie('lang', LNG);
		if(typeof Query === "undefined")
			document.location.href = document.location.href
		else
			document.location.href = document.location.href+Query;
	}
};

// Mobile menu and language dropdown. Bootstrap's own JavaScript needs jQuery 1.9 or later and stopped
// at load with the game's jQuery 1.8.3, so the menu button did nothing; these two toggles replace it.
document.addEventListener('click', function(e) {
	var collapseBtn = e.target.closest('[data-toggle="collapse"]');
	if (collapseBtn) {
		var menu = document.querySelector(collapseBtn.getAttribute('data-target'));
		if (menu) {
			var open = menu.classList.toggle('in');
			collapseBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
		return;
	}
	var dropdownBtn = e.target.closest('[data-toggle="dropdown"]');
	var openDropdowns = document.querySelectorAll('.dropdown.open');
	for (var i = 0; i < openDropdowns.length; i++) {
		if (!dropdownBtn || openDropdowns[i] !== dropdownBtn.parentNode) {
			openDropdowns[i].classList.remove('open');
		}
	}
	if (dropdownBtn) {
		var open = dropdownBtn.parentNode.classList.toggle('open');
		dropdownBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
	}
});
