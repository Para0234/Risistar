<?php

/**
 * The combat columns of %%VARS%% (nodebris, carriercapacity, shipclass) read once per request.
 * Combats and the battle simulator used to run one SELECT * FROM %%VARS%% per ship type,
 * fleet and pass. The vars cache ($pricelist) does not carry these columns.
 */
class VarsLookup
{
	/** @var array<int, array<string, mixed>>|null */
	private static $rows = NULL;

	/**
	 * The element's row (elementID, nodebris, carriercapacity, shipclass) as the database
	 * returns it, or false for an unknown element, like Database::selectSingle().
	 *
	 * @return array<string, mixed>|false
	 */
	public static function get($elementId)
	{
		if (self::$rows === NULL) {
			self::load();
		}

		$elementId = (int) $elementId;

		return isset(self::$rows[$elementId]) ? self::$rows[$elementId] : false;
	}

	/** Forget the rows (tests, or after %%VARS%% changed in the same request). */
	public static function reset()
	{
		self::$rows = NULL;
	}

	private static function load()
	{
		$rows = Database::get()->select('SELECT elementID, nodebris, carriercapacity, shipclass FROM %%VARS%%;');

		self::$rows = array();
		foreach ($rows as $row) {
			self::$rows[(int) $row['elementID']] = $row;
		}
	}
}
