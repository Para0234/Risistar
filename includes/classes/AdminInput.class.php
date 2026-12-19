<?php

final class AdminInputError extends InvalidArgumentException {}

final class AdminInput
{
	// Validate the submitted string before PHP can turn a malformed number into zero.
	public static function number(string $key, int|float $max, int|float $min = 0, int $decimals = 0): int|float
	{
		$raw = $_POST[$key] ?? null;
		$value = is_scalar($raw) ? trim((string) $raw) : '';
		$pattern = $decimals ? '/^[0-9]+(?:\.[0-9]{1,'.$decimals.'})?$/D' : '/^[0-9]+$/D';
		if (!preg_match($pattern, $value) || $value < $min || $value > $max) {
			throw new AdminInputError($GLOBALS['LNG']['admin_invalid_number']);
		}
		return $decimals ? (float) $value : (int) $value;
	}

	/** A datetime-local field in $timezone as a timestamp, 0 when left empty. */
	public static function dateTime(string $key, string $timezone): int
	{
		$raw = $_POST[$key] ?? '';
		if ($raw === '') {
			return 0;
		}
		$date = is_string($raw) ? DateTime::createFromFormat('!Y-m-d\TH:i', $raw, new DateTimeZone($timezone)) : false;
		if (!$date || $date->format('Y-m-d\TH:i') !== $raw) {
			throw new AdminInputError($GLOBALS['LNG']['admin_invalid_date']);
		}
		return $date->getTimestamp();
	}

	public static function name(string $key, int $limit, bool $optional = false): string
	{
		$raw = $_POST[$key] ?? '';
		$name = is_string($raw) ? trim($raw) : '';
		if ((!$optional && $name === '') || !is_string($raw) || mb_strlen($name) > $limit
			|| preg_match('/[<>&"\x00-\x1f]/u', $name) !== 0) {
			throw new AdminInputError(sprintf($GLOBALS['LNG']['admin_invalid_name'], $limit));
		}
		return $name;
	}
}
