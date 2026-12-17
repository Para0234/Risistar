<?php

/**
 * Computes a short, URL-safe cache-busting revision token for static CSS/JS assets.
 *
 * The token is the universe VERSION suffix followed by a crc32 digest of every
 * stylesheet and script (sorted "relative_path|mtime|size" lines), so it changes
 * whenever a file is added, removed, edited or rolled back, even when an FTP
 * deploy keeps the original mtimes. Static files can then use a 7-day browser
 * cache without ever serving stale CSS or JS after a deploy.
 *
 * The digest is cached for 60 seconds in cache/asset_rev.txt so a page view does
 * not stat every asset. If cache/ is not writable the digest is simply computed
 * on each request.
 */
class AssetRevision
{
	const CACHE_FILE = 'cache/asset_rev.txt';
	const CACHE_TTL = 60;

	/** @var array<string, string> */
	private static $memo = array();

	/** @var string[] */
	private static $globs = array(
		'styles/resource/css/admin/*.css',
		'styles/resource/css/base/*.css',
		'styles/resource/css/ingame/*.css',
		'styles/resource/css/login/*.css',
		'styles/theme/gow/formate.css',
		'styles/theme/gow/planeten/*.jpg',
		'styles/theme/gow/planeten/small/*.png',
		'styles/theme/gow/gebaeude/*',
		'scripts/admin/*.js',
		'scripts/base/*.js',
		'scripts/game/*.js',
		'scripts/game/combat/*.js',
		'scripts/login/*.js',
		'scripts/l18n/*/*.js',
	);

	/**
	 * @param string      $version Universe VERSION string (e.g. "1.8.git")
	 * @param string|null $root    Root path ending with "/" (defaults to ROOT_PATH)
	 * @return string
	 */
	public static function current($version, $root = null)
	{
		$base = $root !== null ? rtrim($root, '/') . '/' : (defined('ROOT_PATH') ? ROOT_PATH : '');
		$suffix = preg_replace('/[^A-Za-z0-9._-]/', '', substr((string) $version, -4));

		if (!isset(self::$memo[$base])) {
			self::$memo[$base] = self::cachedDigest($base);
		}
		$digest = self::$memo[$base];

		if ($digest === '') {
			return $suffix !== '' ? $suffix : '1';
		}

		return ($suffix !== '' ? $suffix . '.' : '') . $digest;
	}

	/**
	 * Digest of the asset files under $base: crc32 (8 hex chars) of the sorted
	 * "relative_path|mtime|size" lines, or '' when no asset exists.
	 *
	 * @param string $base Root path ending with "/" (or '')
	 * @return string
	 */
	public static function digest($base)
	{
		$lines = array();
		foreach (self::$globs as $pattern) {
			$files = glob($base . $pattern);
			if (!is_array($files)) {
				continue;
			}
			foreach ($files as $file) {
				$stat = @stat($file);
				if ($stat === false || !is_file($file)) {
					continue;
				}
				$lines[] = substr($file, strlen($base)) . '|' . $stat['mtime'] . '|' . $stat['size'];
			}
		}

		if (empty($lines)) {
			return '';
		}

		sort($lines, SORT_STRING);
		return hash('crc32b', implode("\n", $lines));
	}

	/**
	 * @param string $base
	 * @return string
	 */
	private static function cachedDigest($base)
	{
		$cacheFile = $base . self::CACHE_FILE;
		$mtime = @filemtime($cacheFile);
		if ($mtime !== false && $mtime > time() - self::CACHE_TTL) {
			$cached = trim((string) @file_get_contents($cacheFile));
			if (preg_match('/^[0-9a-f]{8}$/', $cached)) {
				return $cached;
			}
		}

		$digest = self::digest($base);
		if ($digest !== '') {
			self::writeCache($cacheFile, $digest);
		}

		return $digest;
	}

	/**
	 * Atomic write (temp file + rename). Fails silently when cache/ is missing or
	 * read-only: the digest is then just recomputed on the next request.
	 *
	 * @param string $cacheFile
	 * @param string $digest
	 * @return void
	 */
	private static function writeCache($cacheFile, $digest)
	{
		$dir = dirname($cacheFile);
		if (!is_dir($dir) || !is_writable($dir)) {
			return;
		}

		$tmp = $cacheFile . '.' . getmypid() . '.' . mt_rand() . '.tmp';
		if (@file_put_contents($tmp, $digest) === false) {
			@unlink($tmp);
			return;
		}
		if (!@rename($tmp, $cacheFile)) {
			@unlink($tmp);
		}
	}

	public static function reset()
	{
		self::$memo = array();
	}
}
