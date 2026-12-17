/*
 * Planet selector, new list (Options: planet list = new, the default).
 * On screens wider than 640px a list with thumbnails replaces the native popup; moons sit under
 * their planet. Phones keep the native select. The select stays the source of truth: choosing an
 * entry sets it and fires its change handler (base.js), so the page switch works as before.
 */
(function ($) {
	'use strict';

	$(function () {
		var select = document.getElementById('planetSelector');
		if (!select || select.getAttribute('data-planet-list') !== '1') {
			return;
		}

		var wrapper = select.parentNode;
		var thumbBase = select.getAttribute('data-thumb') || '';
		var thumbQuery = select.getAttribute('data-thumb-query') || '';
		var moonLabel = select.getAttribute('data-moon-label') || '';
		var options = Array.prototype.slice.call(select.options);
		var items = [];
		var active = -1;
		var typed = '';
		var typedTimer = null;

		var button = document.createElement('button');
		button.type = 'button';
		button.id = 'planetSelectButton';
		button.className = 'ps-button';
		button.setAttribute('aria-haspopup', 'listbox');
		button.setAttribute('aria-expanded', 'false');
		button.setAttribute('aria-controls', 'planetSelectList');

		var list = document.createElement('ul');
		list.id = 'planetSelectList';
		list.className = 'ps-pop';
		list.setAttribute('role', 'listbox');
		list.setAttribute('aria-labelledby', 'planetSelectButton');
		list.tabIndex = -1;
		list.hidden = true;

		function optionText(opt) {
			return opt.textContent.replace(/[\u00a0\u21b3]/g, ' ').replace(/\s+/g, ' ').trim();
		}

		options.forEach(function (opt) {
			var li = document.createElement('li');
			var isMoon = opt.getAttribute('data-type') === '3';
			var nested = opt.getAttribute('data-nested') === '1';
			li.id = 'planetSelectList-' + opt.value;
			li.className = 'ps-item' + (isMoon ? ' ps-moon' : '') + (nested ? ' ps-nested' : '') + (opt.selected ? ' is-current' : '');
			li.setAttribute('role', 'option');
			li.setAttribute('aria-selected', opt.selected ? 'true' : 'false');
			li.setAttribute('aria-label', optionText(opt));
			li.setAttribute('data-value', opt.value);

			var img = document.createElement('img');
			img.alt = '';
			img.loading = 'lazy';
			img.className = 'planet-sphere sphere-v' + (parseInt(opt.value, 10) % 4);
			img.src = thumbBase + opt.getAttribute('data-image') + '.png' + thumbQuery;
			li.appendChild(img);

			var name = document.createElement('span');
			name.className = 'ps-name';
			name.textContent = opt.getAttribute('data-name');
			li.appendChild(name);

			// A moon at the top level (no planet of the player below it) gets a small moon tag.
			if (isMoon && !nested && moonLabel && opt.getAttribute('data-name') !== moonLabel) {
				var tag = document.createElement('span');
				tag.className = 'ps-tag';
				tag.textContent = moonLabel;
				li.appendChild(tag);
			}

			var coords = document.createElement('span');
			coords.className = 'ps-coords';
			coords.textContent = opt.getAttribute('data-coords');
			li.appendChild(coords);

			list.appendChild(li);
			items.push(li);
		});

		button.textContent = optionText(select.options[select.selectedIndex] || options[0]);
		wrapper.appendChild(button);
		document.body.appendChild(list);
		wrapper.className += ' ps-enhanced';

		function setActive(index) {
			if (!items.length) {
				return;
			}
			index = Math.max(0, Math.min(items.length - 1, index));
			if (active >= 0 && items[active]) {
				items[active].classList.remove('is-active');
			}
			active = index;
			items[active].classList.add('is-active');
			list.setAttribute('aria-activedescendant', items[active].id);
			var top = items[active].offsetTop, bottom = top + items[active].offsetHeight;
			if (top < list.scrollTop) {
				list.scrollTop = top;
			} else if (bottom > list.scrollTop + list.clientHeight) {
				list.scrollTop = bottom - list.clientHeight;
			}
		}

		function place() {
			var r = button.getBoundingClientRect();
			var width = Math.max(r.width, 280);
			list.style.minWidth = width + 'px';
			list.style.left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8)) + 'px';
			list.style.top = (r.bottom + 4) + 'px';
			list.style.maxHeight = Math.max(160, Math.min(420, window.innerHeight - r.bottom - 16)) + 'px';
		}

		function onOutside(e) {
			if (e.target !== button && !button.contains(e.target) && !list.contains(e.target)) {
				close(false);
			}
		}

		function onViewportChange() {
			close(false);
		}

		function open() {
			if (!list.hidden) {
				return;
			}
			place();
			list.hidden = false;
			button.setAttribute('aria-expanded', 'true');
			setActive(select.selectedIndex);
			list.focus();
			document.addEventListener('mousedown', onOutside, true);
			document.addEventListener('touchstart', onOutside, true);
			window.addEventListener('resize', onViewportChange);
			window.addEventListener('scroll', onViewportChange);
		}

		function close(focusButton) {
			if (list.hidden) {
				return;
			}
			list.hidden = true;
			button.setAttribute('aria-expanded', 'false');
			document.removeEventListener('mousedown', onOutside, true);
			document.removeEventListener('touchstart', onOutside, true);
			window.removeEventListener('resize', onViewportChange);
			window.removeEventListener('scroll', onViewportChange);
			if (focusButton) {
				button.focus();
			}
		}

		function choose(index) {
			var value = items[index].getAttribute('data-value');
			close(true);
			if (value !== select.value) {
				$(select).val(value).trigger('change');
			}
		}

		function typeAhead(ch) {
			clearTimeout(typedTimer);
			typed += ch.toLowerCase();
			typedTimer = setTimeout(function () { typed = ''; }, 700);
			// A new first letter moves on to the next match; more letters refine the current one.
			var start = typed.length === 1 ? active + 1 : active;
			for (var n = 0; n < items.length; n++) {
				var i = (start + n + items.length) % items.length;
				if (items[i].querySelector('.ps-name').textContent.toLowerCase().indexOf(typed) === 0) {
					setActive(i);
					return;
				}
			}
		}

		button.addEventListener('click', function () {
			if (list.hidden) {
				open();
			} else {
				close(true);
			}
		});

		button.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
				e.preventDefault();
				open();
			}
		});

		list.addEventListener('keydown', function (e) {
			switch (e.key) {
				case 'ArrowDown': e.preventDefault(); setActive(active + 1); break;
				case 'ArrowUp': e.preventDefault(); setActive(active - 1); break;
				case 'Home': e.preventDefault(); setActive(0); break;
				case 'End': e.preventDefault(); setActive(items.length - 1); break;
				case 'PageDown': e.preventDefault(); setActive(active + 8); break;
				case 'PageUp': e.preventDefault(); setActive(active - 8); break;
				case 'Enter':
				case ' ': e.preventDefault(); choose(active); break;
				case 'Escape': e.preventDefault(); close(true); break;
				case 'Tab': close(false); break;
				default:
					if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
						typeAhead(e.key);
					}
			}
		});

		list.addEventListener('mousemove', function (e) {
			var li = e.target.closest ? e.target.closest('.ps-item') : null;
			if (li) {
				setActive(items.indexOf(li));
			}
		});

		list.addEventListener('click', function (e) {
			var li = e.target.closest ? e.target.closest('.ps-item') : null;
			if (li) {
				choose(items.indexOf(li));
			}
		});
	});
})(jQuery);
