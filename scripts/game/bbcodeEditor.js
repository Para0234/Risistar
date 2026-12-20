/*
 * S20 BBCode editor for the alliance texts.
 *
 * Progressive: without JavaScript the plain <textarea name="text"> still
 * submits. The toolbar wraps the selection in BBCode tags; the preview
 * renders the same whitelist as includes/classes/BBCode.class.php, built
 * with DOM nodes only (textContent / setAttribute, never innerHTML).
 */
(function (window, document) {
	'use strict';

	var DEFAULT_HOSTS = ['image.noelshack.com', 'i.imgur.com', 'cloud-v2.onche.org', 'i.ibb.co', 'zupimages.net', 'www.zupimages.net',
		'files.catbox.moe', 'i.postimg.cc', 'i.redd.it'];
	var COLOR_NAMES = ['white', 'silver', 'gray', 'grey', 'black', 'red', 'maroon', 'orange', 'gold', 'yellow',
		'olive', 'lime', 'green', 'teal', 'aqua', 'cyan', 'navy', 'blue', 'purple', 'fuchsia',
		'magenta', 'pink', 'violet', 'brown', 'skyblue', 'lightgreen', 'coral', 'orchid'];
	var CONTAINERS = ['b', 'i', 'u', 'del', 's', 'q', 'h1', 'h2', 'h3', 'center', 'quote', 'blockquote',
		'ul', 'ol', 'li', 'size', 'color'];
	var ATOMS = ['img', 'code'];
	var BLOCKS = ['h1', 'h2', 'h3', 'center', 'quote', 'blockquote', 'ul', 'ol', 'li'];
	var HEADINGS = ['h1', 'h2', 'h3'];
	var SIZE_MIN = 10;
	var SIZE_MAX = 28;
	var MAX_DEPTH = 24;
	var MAX_URL_LENGTH = 2048;
	var TAG_PATTERN = /(\[\/?[a-z][a-z0-9]{0,9}(?:=[^\[\]\n]{1,2048})?\])/i;

	function has(list, value) {
		return list.indexOf(value) !== -1;
	}

	/* ---------- URL rules (same as BBCode::sanitize*Url) ---------- */

	function cleanUrl(raw) {
		var url = String(raw || '').trim();
		if (url === '' || url.length > MAX_URL_LENGTH) {
			return '';
		}
		if (/[\x00-\x20\x7F"'<>\\`]/.test(url)) {
			return '';
		}
		return url;
	}

	function isHostName(host) {
		return host.length <= 253
			&& /^(?=.*[a-z])[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?)+$/i.test(host);
	}

	function sanitizeLinkUrl(raw) {
		var url = cleanUrl(raw);
		var parsed;
		if (url === '' || !/^https?:\/\//i.test(url)) {
			return '';
		}
		try {
			parsed = new URL(url);
		} catch (e) {
			return '';
		}
		if ((parsed.protocol !== 'http:' && parsed.protocol !== 'https:') || parsed.username || parsed.password) {
			return '';
		}
		var authority = url.replace(/^https?:\/\//i, '').split(/[\/?#]/)[0];
		if (authority.indexOf('@') !== -1 || !isHostName(authority.replace(/:\d+$/, ''))) {
			return '';
		}
		return url;
	}

	function sanitizeImageUrl(raw, hosts) {
		var url = cleanUrl(raw);
		var match;
		if (url === '' || !/^https:\/\//i.test(url)) {
			return '';
		}
		match = /^https:\/\/([^\/?#]+)(\/[^?#]*)/i.exec(url);
		if (!match) {
			return '';
		}
		var host = match[1].toLowerCase();
		var path = match[2];
		if (host.indexOf('@') !== -1 || host.indexOf(':') !== -1 || !has(hosts, host)) {
			return '';
		}
		var decoded;
		try {
			decoded = decodeURIComponent(path);
		} catch (e) {
			return '';
		}
		if (decoded.indexOf('..') !== -1 || decoded.indexOf('\\') !== -1) {
			return '';
		}
		if (!/\.(png|jpe?g|webp|gif|mp4)$/i.test(path)) {
			return '';
		}
		return url;
	}

	/* ---------- Preview renderer ---------- */

	function tokenize(text, hosts, labels) {
		var parts = text.split(TAG_PATTERN);
		var tokens = [];
		var i, j;

		for (i = 0; i < parts.length; i++) {
			var part = parts[i];
			if (i % 2 === 0) {
				if (part !== '') {
					tokens.push({ type: 'text', raw: part });
				}
				continue;
			}

			var m = /^\[(\/?)([a-z][a-z0-9]*)(?:=([\s\S]*))?\]$/i.exec(part);
			var closing = m[1] === '/';
			var name = m[2].toLowerCase();
			var arg = m[3] === undefined ? null : m[3];

			if (closing) {
				tokens.push(arg === null && has(CONTAINERS, name)
					? { type: 'close', name: name, raw: part }
					: { type: 'text', raw: part });
				continue;
			}

			if (has(ATOMS, name)) {
				var end = -1;
				var inner = '';
				for (j = i + 1; j < parts.length; j++) {
					if (j % 2 === 1 && parts[j].toLowerCase() === '[/' + name + ']') {
						end = j;
						break;
					}
					inner += parts[j];
				}
				var node = end === -1 ? null : atomNode(name, arg, inner, hosts, labels);
				if (!node) {
					tokens.push({ type: 'text', raw: part });
					continue;
				}
				tokens.push({ type: 'node', node: node, block: false });
				i = end;
				continue;
			}

			var open = has(CONTAINERS, name) ? openSpec(name, arg) : null;
			tokens.push(open ? { type: 'open', name: name, raw: part, spec: open } : { type: 'text', raw: part });
		}

		return tokens;
	}

	function canOpen(tokens, stack, name) {
		for (var k = stack.length - 1; k >= 0; k--) {
			var parent = tokens[stack[k]].name;
			if (name === 'url' && parent === 'url') {
				return false;
			}
			if (has(HEADINGS, name) && has(HEADINGS, parent)) {
				return false;
			}
			if (name === 'li') {
				if (parent === 'ul' || parent === 'ol') {
					break;
				}
				if (parent === 'li') {
					return false;
				}
			}
		}
		return true;
	}

	function pair(tokens) {
		var stack = [];
		var index, k;

		for (index = 0; index < tokens.length; index++) {
			var token = tokens[index];
			if (token.type === 'open') {
				if (!canOpen(tokens, stack, token.name) || stack.length >= MAX_DEPTH) {
					tokens[index] = { type: 'text', raw: token.raw };
					continue;
				}
				stack.push(index);
				continue;
			}
			if (token.type !== 'close') {
				continue;
			}
			var found = -1;
			for (k = stack.length - 1; k >= 0; k--) {
				if (tokens[stack[k]].name === token.name) {
					found = k;
					break;
				}
			}
			if (found === -1) {
				tokens[index] = { type: 'text', raw: token.raw };
				continue;
			}
			while (stack.length - 1 > found) {
				var orphan = stack.pop();
				tokens[orphan] = { type: 'text', raw: tokens[orphan].raw };
			}
			stack.pop();
			token.matched = true;
		}

		stack.forEach(function (orphan) {
			tokens[orphan] = { type: 'text', raw: tokens[orphan].raw };
		});

		return tokens;
	}

	function openSpec(name, arg) {
		var simple = {
			b: ['strong'], i: ['em'], u: ['u'], del: ['del'], s: ['s'], q: ['q'],
			h1: ['h1', 'bb-h'], h2: ['h2', 'bb-h'], h3: ['h3', 'bb-h'],
			center: ['div', 'bb-center'], quote: ['blockquote', 'bb-quote'], blockquote: ['blockquote', 'bb-quote'],
			ul: ['ul', 'bb-list'], ol: ['ol', 'bb-list'], li: ['li']
		};
		if (simple[name]) {
			return arg === null ? { tag: simple[name][0], className: simple[name][1] || '' } : null;
		}
		if (arg === null) {
			return null;
		}
		var value = arg.trim();
		var m;
		if (name === 'size') {
			m = /^(\d{1,4})(?:px)?$/i.exec(value);
			if (!m) {
				return null;
			}
			return { tag: 'span', fontSize: Math.max(SIZE_MIN, Math.min(SIZE_MAX, parseInt(m[1], 10))) + 'px' };
		}
		if (name === 'color') {
			var color = value.toLowerCase();
			if (!/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/.test(color) && !has(COLOR_NAMES, color)) {
				return null;
			}
			return { tag: 'span', color: color };
		}
		if (name === 'url') {
			var url = sanitizeLinkUrl(value);
			return url ? { tag: 'a', href: url } : null;
		}
		return null;
	}

	function plainLabel(text) {
		return text.replace(/\s+/g, ' ').trim().slice(0, 200);
	}

	function linkElement(href) {
		var a = document.createElement('a');
		a.setAttribute('href', href);
		a.setAttribute('target', '_blank');
		a.setAttribute('rel', 'noopener noreferrer');
		return a;
	}

	function atomNode(name, arg, inner, hosts, labels) {
		var url, node;
		if (name === 'url') {
			url = sanitizeLinkUrl(inner);
			if (!url) {
				return null;
			}
			node = linkElement(url);
			node.textContent = url;
			return node;
		}
		if (name === 'img') {
			url = sanitizeImageUrl(arg === null ? inner : arg, hosts);
			if (!url) {
				node = document.createElement('span');
				node.className = 'bb-img-refused';
				node.textContent = labels.refused;
				return node;
			}
			if (/\.mp4$/i.test(new URL(url).pathname)) {
				node = document.createElement('video');
				node.controls = true;
				node.playsInline = true;
				node.preload = 'none';
				node.className = 'ally-bb-img';
				node.src = url;
				return node;
			}
			node = document.createElement('img');
			node.setAttribute('src', url);
			node.setAttribute('alt', arg === null ? 'Image' : plainLabel(inner));
			node.setAttribute('loading', 'lazy');
			node.setAttribute('referrerpolicy', 'no-referrer');
			node.className = 'ally-bb-img';
			return node;
		}
		if (name === 'email') {
			var address = (arg === null ? inner : arg).trim();
			if (!/^[^\s@"'<>]+@[^\s@"'<>]+\.[^\s@"'<>]+$/.test(address)) {
				return null;
			}
			node = document.createElement('a');
			node.setAttribute('href', 'mailto:' + address);
			node.textContent = arg === null ? address : plainLabel(inner);
			return node;
		}
		if (name === 'code' && arg === null) {
			node = document.createElement('code');
			node.className = 'bb-code';
			appendText(node, inner.replace(/^\n|\n$/g, ''));
			return node;
		}
		return null;
	}

	function appendText(parent, text) {
		var lines = text.split('\n');
		lines.forEach(function (line, index) {
			if (index > 0) {
				parent.appendChild(document.createElement('br'));
			}
			if (line !== '') {
				parent.appendChild(document.createTextNode(line));
			}
		});
	}

	function isBlockToken(token) {
		return (token.type === 'open' || token.type === 'close') && has(BLOCKS, token.name);
	}

	function renderInto(target, text, hosts, labels) {
		var normalized = String(text).replace(/\r\n?/g, '\n').replace(/<br\s*\/?>\n?/gi, '\n').replace(/\0/g, '');
		var tokens = pair(tokenize(normalized, hosts, labels));
		var stack = [target];
		var names = [];

		tokens.forEach(function (token, i) {
			var parent = stack[stack.length - 1];
			if (token.type === 'text') {
				var chunk = token.raw;
				var context = names[names.length - 1];
				if ((context === 'ul' || context === 'ol') && chunk.trim() === '') {
					return;
				}
				if (i > 0 && isBlockToken(tokens[i - 1])) {
					chunk = chunk.replace(/^\n/, '');
				}
				if (i + 1 < tokens.length && isBlockToken(tokens[i + 1])) {
					chunk = chunk.replace(/\n$/, '');
				}
				appendText(parent, chunk);
				return;
			}
			if (token.type === 'node') {
				parent.appendChild(token.node);
				return;
			}
			if (token.type === 'open') {
				var spec = token.spec;
				var element = spec.tag === 'a' ? linkElement(spec.href) : document.createElement(spec.tag);
				if (spec.className) {
					element.className = spec.className;
				}
				if (spec.tag === 'div' && spec.className === 'bb-center') {
					element.style.textAlign = 'center';
				}
				if (spec.fontSize) {
					element.style.fontSize = spec.fontSize;
				}
				if (spec.color) {
					element.style.color = spec.color;
				}
				parent.appendChild(element);
				stack.push(element);
				names.push(token.name);
				return;
			}
			if (token.type === 'close' && token.matched) {
				stack.pop();
				names.pop();
			}
		});
	}

	/* ---------- Editor ---------- */

	function insertAround(textarea, before, after, placeholder) {
		var start = textarea.selectionStart || 0;
		var end = textarea.selectionEnd || 0;
		var value = textarea.value;
		var selected = value.slice(start, end) || placeholder || '';
		textarea.value = value.slice(0, start) + before + selected + after + value.slice(end);
		textarea.focus();
		textarea.setSelectionRange(start + before.length, start + before.length + selected.length);
		textarea.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function replaceRange(textarea, start, end, text) {
		var value = textarea.value;
		textarea.value = value.slice(0, start) + text + value.slice(end);
		textarea.focus();
		textarea.setSelectionRange(start + text.length, start + text.length);
		textarea.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function insertList(textarea) {
		var start = textarea.selectionStart || 0;
		var end = textarea.selectionEnd || 0;
		var selected = textarea.value.slice(start, end);
		var lines = selected ? selected.split('\n').filter(function (line) { return line.trim() !== ''; }) : [''];
		var body = lines.map(function (line) { return '[li]' + line + '[/li]'; }).join('\n');
		var text = '[ul]\n' + body + '\n[/ul]';
		textarea.value = textarea.value.slice(0, start) + text + textarea.value.slice(end);
		textarea.focus();
		var caret = start + (selected ? text.length : '[ul]\n[li]'.length);
		textarea.setSelectionRange(caret, caret);
		textarea.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function setupEditor(root) {
		var textarea = root.querySelector('textarea');
		var toolbar = root.querySelector('.ally-bb-toolbar');
		var preview = root.querySelector('.ally-bb-preview');
		if (!textarea || !toolbar || root.getAttribute('data-bb-ready') === '1') {
			return;
		}
		root.setAttribute('data-bb-ready', '1');

		var hostList = (root.getAttribute('data-image-hosts') || '').split(/[\s,]+/).filter(Boolean);
		var hosts = hostList.length ? hostList.map(function (h) { return h.toLowerCase(); }) : DEFAULT_HOSTS;
		var labels = {
			refused: root.getAttribute('data-label-refused') || 'Image refusée',
			badImage: root.getAttribute('data-label-bad-image') || 'Image refusée.',
			badLink: root.getAttribute('data-label-bad-link') || 'Lien invalide.'
		};
		var previewButton = toolbar.querySelector('[data-bb-preview]');
		var pops = Array.prototype.slice.call(root.querySelectorAll('[data-bb-pop]'));
		var toggles = Array.prototype.slice.call(toolbar.querySelectorAll('[data-bb-toggle]'));
		var savedStart = 0;
		var savedEnd = 0;

		toolbar.hidden = false;
		root.classList.add('is-enhanced');

		function closePops(except) {
			pops.forEach(function (pop) {
				if (pop !== except) {
					pop.hidden = true;
				}
			});
			toggles.forEach(function (button) {
				var open = except && button.getAttribute('data-bb-toggle') === except.getAttribute('data-bb-pop');
				button.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}

		function restoreSelection() {
			textarea.focus();
			textarea.setSelectionRange(savedStart, savedEnd);
		}

		function showError(pop, message) {
			var error = pop.querySelector('.ally-bb-error');
			if (error) {
				error.textContent = message || '';
				error.hidden = !message;
			}
		}

		function setPreview(on) {
			if (!preview || !previewButton) {
				return;
			}
			if (on) {
				while (preview.firstChild) {
					preview.removeChild(preview.firstChild);
				}
				renderInto(preview, textarea.value, hosts, labels);
				if (!preview.firstChild) {
					var empty = document.createElement('p');
					empty.className = 'ally-bb-empty';
					empty.textContent = previewButton.getAttribute('data-empty') || '';
					preview.appendChild(empty);
				}
				closePops(null);
			}
			preview.hidden = !on;
			textarea.hidden = !on ? false : true;
			root.classList.toggle('is-previewing', on);
			previewButton.setAttribute('aria-pressed', on ? 'true' : 'false');
			previewButton.textContent = on ? previewButton.getAttribute('data-label-edit') : previewButton.getAttribute('data-label-preview');
			Array.prototype.forEach.call(toolbar.querySelectorAll('button:not([data-bb-preview])'), function (button) {
				button.disabled = on;
			});
		}

		toolbar.addEventListener('mousedown', function () {
			savedStart = textarea.selectionStart || 0;
			savedEnd = textarea.selectionEnd || 0;
		});

		toolbar.addEventListener('click', function (event) {
			var button = event.target.closest('button');
			if (!button || !toolbar.contains(button)) {
				return;
			}
			event.preventDefault();

			if (button.hasAttribute('data-bb-preview')) {
				setPreview(button.getAttribute('aria-pressed') !== 'true');
				return;
			}

			var toggle = button.getAttribute('data-bb-toggle');
			if (toggle) {
				var pop = root.querySelector('[data-bb-pop="' + toggle + '"]');
				if (!pop) {
					return;
				}
				savedStart = textarea.selectionStart || 0;
				savedEnd = textarea.selectionEnd || 0;
				var willOpen = pop.hidden;
				closePops(willOpen ? pop : null);
				pop.hidden = !willOpen;
				if (willOpen) {
					showError(pop, '');
					var label = pop.querySelector('[data-bb-field="label"]');
					if (label) {
						label.value = textarea.value.slice(savedStart, savedEnd);
					}
					var first = pop.querySelector('input, button');
					if (first) {
						first.focus();
					}
				}
				return;
			}

			var tag = button.getAttribute('data-bb');
			closePops(null);
			if (tag === 'list') {
				insertList(textarea);
			} else if (tag) {
				insertAround(textarea, '[' + tag + ']', '[/' + tag + ']', '');
			}
		});

		pops.forEach(function (pop) {
			var kind = pop.getAttribute('data-bb-pop');

			pop.addEventListener('click', function (event) {
				var button = event.target.closest('button');
				if (!button) {
					return;
				}
				event.preventDefault();

				if (button.hasAttribute('data-bb-cancel')) {
					closePops(null);
					restoreSelection();
					return;
				}

				var color = button.getAttribute('data-bb-color');
				if (color) {
					closePops(null);
					restoreSelection();
					insertAround(textarea, '[color=' + color + ']', '[/color]', '');
					return;
				}

				if (!button.hasAttribute('data-bb-insert')) {
					return;
				}

				var href = pop.querySelector('[data-bb-field="href"]');
				var label = pop.querySelector('[data-bb-field="label"]');
				var raw = href ? href.value : '';

				if (kind === 'url') {
					var link = sanitizeLinkUrl(raw);
					if (!link) {
						showError(pop, labels.badLink);
						return;
					}
					closePops(null);
					var text = label ? label.value.trim() : '';
					replaceRange(textarea, savedStart, savedEnd, text ? '[url=' + link + ']' + text + '[/url]' : '[url]' + link + '[/url]');
					href.value = '';
					if (label) {
						label.value = '';
					}
					return;
				}

				if (kind === 'img') {
					var image = sanitizeImageUrl(raw, hosts);
					if (!image) {
						showError(pop, labels.badImage);
						return;
					}
					closePops(null);
					replaceRange(textarea, savedEnd, savedEnd, '[img]' + image + '[/img]');
					href.value = '';
				}
			});

			pop.addEventListener('keydown', function (event) {
				if (event.key === 'Escape') {
					event.preventDefault();
					closePops(null);
					restoreSelection();
				} else if (event.key === 'Enter' && event.target.tagName === 'INPUT') {
					event.preventDefault();
					var insert = pop.querySelector('[data-bb-insert]');
					if (insert) {
						insert.click();
					}
				}
			});
		});

		if (textarea.form) {
			textarea.form.addEventListener('submit', function () {
				setPreview(false);
			});
		}
	}

	function init(scope) {
		Array.prototype.forEach.call((scope || document).querySelectorAll('.ally-bb-editor'), setupEditor);
	}

	window.RisistarBBCode = {
		init: init,
		render: renderInto,
		sanitizeImageUrl: sanitizeImageUrl,
		sanitizeLinkUrl: sanitizeLinkUrl
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { init(document); });
	} else {
		init(document);
	}
})(window, document);
