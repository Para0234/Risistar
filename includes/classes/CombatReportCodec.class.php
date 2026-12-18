<?php

/**
 * Storage format of a battle report (%%RW%%.raport).
 *
 * New reports are stored as 'GZ1:' followed by base64(gzcompress(serialize($report), 6)): plain ASCII, so the
 * value fits the utf8 text column and dumps like any other string, and it is 3 to 5 times smaller than the bare
 * serialize() string. Reports written before keep the bare serialize() string; decode() reads both formats.
 */
class CombatReportCodec
{
	public const PREFIX = 'GZ1:';
	public const LEVEL = 6;

	/**
	 * @param array<mixed> $reportData
	 */
	public static function encode(array $reportData): string
	{
		$serialized = serialize($reportData);
		if (!function_exists('gzcompress')) {
			return $serialized;
		}

		$compressed = gzcompress($serialized, self::LEVEL);
		if ($compressed === false) {
			return $serialized;
		}

		return self::PREFIX . base64_encode($compressed);
	}

	/**
	 * @return array<mixed>|false The report, or false when the stored value cannot be read.
	 */
	public static function decode(string $raw): array|false
	{
		if (strncmp($raw, self::PREFIX, strlen(self::PREFIX)) === 0) {
			if (!function_exists('gzuncompress')) {
				return false;
			}
			$compressed = base64_decode(substr($raw, strlen(self::PREFIX)), true);
			if ($compressed === false || $compressed === '') {
				return false;
			}
			$serialized = @gzuncompress($compressed);
			if ($serialized === false) {
				return false;
			}
		} else {
			$serialized = $raw;
		}

		if ($serialized === '') {
			return false;
		}

		$reportData = @unserialize($serialized);

		return is_array($reportData) ? $reportData : false;
	}
}
