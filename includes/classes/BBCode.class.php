<?php

/**
 *  2Moons
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

/**
 * Safe BBCode renderer.
 *
 * The input may be raw text or text already escaped by HTTP::_quote(). It is
 * decoded once and escaped again before any tag is read, so no HTML from the
 * author ever reaches the output. Tags are paired with a stack: a tag without
 * its exact closing tag stays plain text, so the output is always well nested.
 * Links accept http(s) only; images accept HTTPS files from the hosts in
 * ALLOWED_IMAGE_HOSTS only (no request to the game, no unknown tracker).
 */
class BBCode
{
	public const ALLOWED_IMAGE_HOSTS = array(
		'image.noelshack.com',
		'i.imgur.com',
		'cloud-v2.onche.org',
		'i.ibb.co',
		'zupimages.net',
		'www.zupimages.net',
		'files.catbox.moe',
		'i.postimg.cc',
		'i.redd.it',
	);

	public const IMAGE_EXTENSIONS = array('png', 'jpg', 'jpeg', 'webp', 'gif');

	public const COLOR_NAMES = array(
		'white', 'silver', 'gray', 'grey', 'black', 'red', 'maroon', 'orange', 'gold', 'yellow',
		'olive', 'lime', 'green', 'teal', 'aqua', 'cyan', 'navy', 'blue', 'purple', 'fuchsia',
		'magenta', 'pink', 'violet', 'brown', 'skyblue', 'lightgreen', 'coral', 'orchid',
	);

	public const SIZE_MIN = 10;
	public const SIZE_MAX = 28;

	private const MAX_URL_LENGTH = 2048;
	private const MAX_DEPTH = 24;

	/** Tags that wrap other content. */
	private const CONTAINERS = array(
		'b', 'i', 'u', 'del', 's', 'q',
		'h1', 'h2', 'h3',
		'center', 'quote', 'blockquote',
		'ul', 'ol', 'li',
		'size', 'color', 'url',
	);

	/** Tags whose content is read as plain text up to their closing tag. */
	private const ATOMS = array('img', 'email', 'code');

	/** Block tags: a line break next to them is dropped. */
	private const BLOCKS = array('h1', 'h2', 'h3', 'center', 'quote', 'blockquote', 'ul', 'ol', 'li');

	public static function parse($sText, $allowLinks = true)
	{
		$text = html_entity_decode((string) $sText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = str_replace(array("\r\n", "\r", "\0"), array("\n", "\n", ''), $text);
		// Line breaks stored by makebr() come back as line breaks, never as markup.
		$text = preg_replace('~<br\s*/?>\n?~i', "\n", $text);
		$text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		if ($text === '') {
			return '';
		}

		return self::render(self::pair(self::tokenize($text, (bool) $allowLinks)));
	}

	/**
	 * Returns a clean http(s) link, or '' when the address is not allowed.
	 */
	public static function sanitizeLinkUrl($raw)
	{
		$url = self::decodeUrl($raw);
		if ($url === '' || !preg_match('~^https?://~i', $url)) {
			return '';
		}

		$parts = parse_url($url);
		if (!is_array($parts) || empty($parts['host']) || !isset($parts['scheme'])) {
			return '';
		}

		if (!in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
			return '';
		}

		// user:pass@ hides the real host from the reader.
		if (isset($parts['user']) || isset($parts['pass'])) {
			return '';
		}

		if (!self::isHostName($parts['host'])) {
			return '';
		}

		return $url;
	}

	/**
	 * Returns a clean HTTPS image address on an allowed host, or '' when it is refused.
	 */
	public static function sanitizeImageUrl($raw)
	{
		return self::sanitizeMediaUrl($raw, false);
	}

	private static function sanitizeMediaUrl($raw, $video)
	{
		$url = self::decodeUrl($raw);
		if ($url === '' || !preg_match('~^https://~i', $url)) {
			return '';
		}

		$parts = parse_url($url);
		if (!is_array($parts) || empty($parts['host']) || empty($parts['path'])) {
			return '';
		}

		if (strtolower($parts['scheme'] ?? '') !== 'https'
			|| isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
			return '';
		}

		$host = strtolower($parts['host']);
		if (!in_array($host, self::ALLOWED_IMAGE_HOSTS, true)) {
			return '';
		}

		$path = $parts['path'];
		$decodedPath = rawurldecode($path);
		if (strpos($decodedPath, '..') !== false || strpos($decodedPath, '\\') !== false) {
			return '';
		}

		$extensions = implode('|', self::IMAGE_EXTENSIONS) . ($video ? '|mp4' : '');
		if (!preg_match('~\.(' . $extensions . ')$~i', $path)) {
			return '';
		}

		return $url;
	}

	private static function decodeUrl($raw)
	{
		$url = trim(html_entity_decode((string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		if ($url === '' || strlen($url) > self::MAX_URL_LENGTH) {
			return '';
		}

		// Spaces, control characters, quotes, angle brackets and backslashes never belong in an address.
		if (preg_match('~[\x00-\x20\x7F"\'<>\\\\`]~', $url)) {
			return '';
		}

		if (!preg_match('//u', $url)) {
			return '';
		}

		return $url;
	}

	private static function isHostName($host)
	{
		if (strlen($host) > 253) {
			return false;
		}

		return (bool) preg_match('~^(?=.*[a-z])[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?)+$~i', $host);
	}

	private static function escape($value)
	{
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Splits the escaped text into text pieces and tags. Atom tags (img, email,
	 * code) are resolved here: their content is never parsed.
	 */
	private static function tokenize($text, $allowLinks = true)
	{
		$parts = preg_split('~(\[/?[a-z][a-z0-9]{0,9}(?:=[^\[\]\n]{1,2048})?\])~i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
		$tokens = array();
		$count = count($parts);

		// Where each atom's closing tags are, and the text length before each part, found once: looking for the
		// closing tag of every opening tag again would take the square of the text length on tags left open.
		$closes = array();
		$lengthBefore = array(0);
		for ($j = 0; $j < $count; $j++) {
			$lengthBefore[] = $lengthBefore[$j] + strlen($parts[$j]);
			if ($j % 2 === 1 && preg_match('~^\[/(' . implode('|', self::ATOMS) . '|url)\]$~i', $parts[$j], $cm)) {
				$closes[strtolower($cm[1])][] = $j;
			}
		}
		$nextClose = array();

		for ($i = 0; $i < $count; $i++) {
			$part = $parts[$i];
			if ($i % 2 === 0) {
				if ($part !== '') {
					$tokens[] = array('type' => 'text', 'raw' => $part);
				}
				continue;
			}

			preg_match('~^\[(/?)([a-z][a-z0-9]*)(?:=(.*))?\]$~is', $part, $m);
			$closing = $m[1] === '/';
			$name = strtolower($m[2]);
			$arg = isset($m[3]) ? $m[3] : null;

			if (!$allowLinks && ($name === 'url' || $name === 'email')) {
				$tokens[] = array('type' => 'text', 'raw' => $part);
				continue;
			}

			if ($closing) {
				$tokens[] = ($arg === null && in_array($name, self::CONTAINERS, true))
					? array('type' => 'close', 'name' => $name, 'raw' => $part)
					: array('type' => 'text', 'raw' => $part);
				continue;
			}

			$atom = in_array($name, self::ATOMS, true) || ($name === 'url' && $arg === null);
			if ($atom) {
				// The first closing tag of the same name after this one; $i only grows, so each list is walked once.
				$list = isset($closes[$name]) ? $closes[$name] : array();
				$at = isset($nextClose[$name]) ? $nextClose[$name] : 0;
				while ($at < count($list) && $list[$at] <= $i) {
					$at++;
				}
				$nextClose[$name] = $at;
				$end = $at < count($list) ? $list[$at] : null;

				// A code tag with an argument and an address or link longer than a URL are refused whatever is inside.
				if ($end !== null && (($name === 'code' && $arg !== null)
					|| (($name === 'url' || $name === 'email') && $arg === null && $lengthBefore[$end] - $lengthBefore[$i + 1] > 2 * self::MAX_URL_LENGTH))) {
					$end = null;
				}

				$inner = $end === null ? '' : implode('', array_slice($parts, $i + 1, $end - $i - 1));
				$html = $end === null ? null : self::renderAtom($name, $arg, $inner, !$allowLinks);
				if ($html === null) {
					$tokens[] = array('type' => 'text', 'raw' => $part);
					continue;
				}

				$tokens[] = array('type' => 'html', 'html' => $html, 'block' => in_array($name, self::BLOCKS, true));
				$i = $end;
				continue;
			}

			$open = in_array($name, self::CONTAINERS, true) ? self::openTag($name, $arg) : null;
			$tokens[] = $open === null
				? array('type' => 'text', 'raw' => $part)
				: array('type' => 'open', 'name' => $name, 'raw' => $part, 'html' => $open[0], 'end' => $open[1]);
		}

		return $tokens;
	}

	/**
	 * Pairs each closing tag with its exact opening tag. Opening tags left
	 * open between a pair, unmatched closing tags and tags still open at the
	 * end become plain text, so the HTML is always well nested.
	 */
	private static function pair(array $tokens)
	{
		$stack = array();

		foreach ($tokens as $index => $token) {
			if ($token['type'] === 'open') {
				if (!self::canOpen($tokens, $stack, $token['name']) || count($stack) >= self::MAX_DEPTH) {
					$tokens[$index] = array('type' => 'text', 'raw' => $token['raw']);
					continue;
				}
				$stack[] = $index;
				continue;
			}

			if ($token['type'] !== 'close') {
				continue;
			}

			$found = null;
			for ($k = count($stack) - 1; $k >= 0; $k--) {
				if ($tokens[$stack[$k]]['name'] === $token['name']) {
					$found = $k;
					break;
				}
			}

			if ($found === null) {
				$tokens[$index] = array('type' => 'text', 'raw' => $token['raw']);
				continue;
			}

			while (count($stack) - 1 > $found) {
				$orphan = array_pop($stack);
				$tokens[$orphan] = array('type' => 'text', 'raw' => $tokens[$orphan]['raw']);
			}

			$openIndex = array_pop($stack);
			$tokens[$index]['html'] = $tokens[$openIndex]['end'];
		}

		foreach ($stack as $orphan) {
			$tokens[$orphan] = array('type' => 'text', 'raw' => $tokens[$orphan]['raw']);
		}

		return $tokens;
	}

	/**
	 * Refuses the nestings an HTML parser would rewrite: a link in a link, a
	 * heading in a heading and a list item directly in a list item.
	 */
	private static function canOpen(array $tokens, array $stack, $name)
	{
		$headings = array('h1', 'h2', 'h3');

		for ($k = count($stack) - 1; $k >= 0; $k--) {
			$parent = $tokens[$stack[$k]]['name'];

			if ($name === 'url' && $parent === 'url') {
				return false;
			}

			if (in_array($name, $headings, true) && in_array($parent, $headings, true)) {
				return false;
			}

			if ($name === 'li') {
				if ($parent === 'ul' || $parent === 'ol') {
					break;
				}
				if ($parent === 'li') {
					return false;
				}
			}
		}

		return true;
	}

	private static function render(array $tokens)
	{
		$html = '';
		$context = array();
		$count = count($tokens);

		for ($i = 0; $i < $count; $i++) {
			$token = $tokens[$i];

			if ($token['type'] === 'text') {
				$text = $token['raw'];
				$parent = end($context);

				if (($parent === 'ul' || $parent === 'ol') && trim($text) === '') {
					continue;
				}

				if ($i > 0 && self::isBlockToken($tokens[$i - 1])) {
					$text = preg_replace('~^\n~', '', $text);
				}

				if ($i + 1 < $count && self::isBlockToken($tokens[$i + 1])) {
					$text = preg_replace('~\n$~', '', $text);
				}

				$html .= str_replace("\n", '<br />', $text);
				continue;
			}

			if ($token['type'] === 'open') {
				$context[] = $token['name'];
			} elseif ($token['type'] === 'close') {
				array_pop($context);
			}

			$html .= $token['html'];
		}

		return $html;
	}

	private static function isBlockToken(array $token)
	{
		if ($token['type'] === 'html') {
			return !empty($token['block']);
		}

		return ($token['type'] === 'open' || $token['type'] === 'close')
			&& in_array($token['name'], self::BLOCKS, true);
	}

	/**
	 * Returns array(opening HTML, closing HTML) or null when the tag or its
	 * argument is not allowed.
	 */
	private static function openTag($name, $arg)
	{
		$simple = array(
			'b'          => array('<strong>', '</strong>'),
			'i'          => array('<em>', '</em>'),
			'u'          => array('<u>', '</u>'),
			'del'        => array('<del>', '</del>'),
			's'          => array('<s>', '</s>'),
			'q'          => array('<q>', '</q>'),
			'h1'         => array('<h1 class="bb-h">', '</h1>'),
			'h2'         => array('<h2 class="bb-h">', '</h2>'),
			'h3'         => array('<h3 class="bb-h">', '</h3>'),
			'center'     => array('<div class="bb-center" style="text-align:center">', '</div>'),
			'quote'      => array('<blockquote class="bb-quote">', '</blockquote>'),
			'blockquote' => array('<blockquote class="bb-quote">', '</blockquote>'),
			'ul'         => array('<ul class="bb-list">', '</ul>'),
			'ol'         => array('<ol class="bb-list">', '</ol>'),
			'li'         => array('<li>', '</li>'),
		);

		if (isset($simple[$name])) {
			return $arg === null ? $simple[$name] : null;
		}

		if ($arg === null) {
			return null;
		}

		$value = trim(html_entity_decode($arg, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		switch ($name) {
			case 'size':
				if (!preg_match('~^(\d{1,4})(?:px)?$~i', $value, $m)) {
					return null;
				}
				$size = max(self::SIZE_MIN, min(self::SIZE_MAX, (int) $m[1]));
				return array('<span style="font-size:' . $size . 'px">', '</span>');

			case 'color':
				$color = strtolower($value);
				if (!preg_match('~^#(?:[0-9a-f]{3}|[0-9a-f]{6})$~', $color) && !in_array($color, self::COLOR_NAMES, true)) {
					return null;
				}
				return array('<span style="color:' . $color . '">', '</span>');

			case 'url':
				$url = self::sanitizeLinkUrl($value);
				if ($url === '') {
					return null;
				}
				return array('<a href="' . self::escape($url) . '" target="_blank" rel="noopener noreferrer">', '</a>');
		}

		return null;
	}

	/**
	 * Renders a tag read as plain text. $inner is escaped text. Returns null
	 * to show the tag as typed.
	 */
	private static function renderAtom($name, $arg, $inner, $allowVideo)
	{
		switch ($name) {
			case 'url':
				$url = self::sanitizeLinkUrl($inner);
				if ($url === '') {
					return null;
				}
				$label = self::escape($url);
				return '<a href="' . $label . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';

			case 'img':
				$source = $arg === null ? $inner : $arg;
				$alt = $arg === null ? 'Image' : self::plainLabel($inner, 200);
				$url = self::sanitizeMediaUrl($source, $allowVideo);
				if ($url === '') {
					return '<span class="bb-img-refused">' . self::escape(self::refusedLabel()) . '</span>';
				}
				if (preg_match('~\.mp4$~i', parse_url($url, PHP_URL_PATH))) {
					return '<video class="ally-bb-img" controls playsinline preload="none" src="' . self::escape($url) . '"></video>';
				}
				return '<img src="' . self::escape($url) . '" alt="' . self::escape($alt) . '" class="ally-bb-img" loading="lazy" referrerpolicy="no-referrer">';

			case 'email':
				$address = trim(html_entity_decode($arg === null ? $inner : $arg, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || preg_match('~[\s"\'<>]~', $address)) {
					return null;
				}
				$label = $arg === null ? $address : self::plainLabel($inner, 200);
				return '<a href="mailto:' . self::escape($address) . '">' . self::escape($label) . '</a>';

			case 'code':
				if ($arg !== null) {
					return null;
				}
				$code = preg_replace('~^\n|\n$~', '', $inner);
				return '<code class="bb-code">' . str_replace("\n", '<br />', $code) . '</code>';
		}

		return null;
	}

	/** Decoded single-line text, cut to $max characters (escape it before output). */
	private static function plainLabel($escaped, $max)
	{
		$label = html_entity_decode($escaped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$label = trim(preg_replace('~\s+~u', ' ', $label));

		return function_exists('mb_substr') ? mb_substr($label, 0, $max, 'UTF-8') : substr($label, 0, $max);
	}

	private static function refusedLabel()
	{
		if (isset($GLOBALS['LNG']) && isset($GLOBALS['LNG']['bb_image_refused'])) {
			return $GLOBALS['LNG']['bb_image_refused'];
		}

		return 'Image refusée';
	}
}
