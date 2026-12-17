<?php

/**
 * Entries of the planet selector in the top bar (new list, setting planet_list_style = 1).
 *
 * Planets keep the order chosen in the settings (getPlanets() already sorts them).
 * A moon is listed right under the planet the player owns at the same coordinates.
 * A moon with no planet of the player below it (created on its own, e.g. by an admin
 * or over another player's planet) is listed at the top level, where the chosen sort
 * puts it.
 */
class PlanetSelectList
{
	const PLANET = 1;
	const MOON = 3;

	/**
	 * @param array  $planets   rows from getPlanets(): id, name, galaxy, system, planet, planet_type, image
	 * @param string $moonLabel localised word for "moon"
	 * @return array[] id, type, name, coords, image, nested (bool), label (text of the native option)
	 */
	public static function build(array $planets, $moonLabel)
	{
		$ownedPlanet = array();
		$moonAt = array();
		foreach ($planets as $row) {
			$key = self::coordsKey($row);
			if ((int) $row['planet_type'] === self::MOON) {
				if (!isset($moonAt[$key])) {
					$moonAt[$key] = $row;
				}
			} else {
				$ownedPlanet[$key] = true;
			}
		}

		$entries = array();
		$done = array();
		foreach ($planets as $row) {
			$key = self::coordsKey($row);
			if ((int) $row['planet_type'] === self::MOON) {
				if (isset($ownedPlanet[$key]) && $moonAt[$key]['id'] == $row['id']) {
					continue; // listed under its planet
				}
				if (!isset($done[$row['id']])) {
					$entries[] = self::entry($row, false, $moonLabel);
					$done[$row['id']] = true;
				}
				continue;
			}
			$entries[] = self::entry($row, false, $moonLabel);
			$done[$row['id']] = true;
			if (isset($moonAt[$key]) && !isset($done[$moonAt[$key]['id']])) {
				$entries[] = self::entry($moonAt[$key], true, $moonLabel);
				$done[$moonAt[$key]['id']] = true;
			}
		}

		return $entries;
	}

	private static function coordsKey(array $row)
	{
		return $row['galaxy'].':'.$row['system'].':'.$row['planet'];
	}

	private static function entry(array $row, $nested, $moonLabel)
	{
		$isMoon = (int) $row['planet_type'] === self::MOON;
		$coords = '['.self::coordsKey($row).']';
		if ($nested) {
			// Two no-break spaces and an arrow: native lists drop plain leading spaces.
			$label = "\u{00A0}\u{00A0}\u{21B3} ".$row['name'].' '.$coords;
		} elseif ($isMoon) {
			$label = $row['name'].($row['name'] === $moonLabel ? '' : ' ('.$moonLabel.')').' '.$coords;
		} else {
			$label = $row['name'].' '.$coords;
		}

		return array(
			'id'     => (int) $row['id'],
			'type'   => $isMoon ? self::MOON : self::PLANET,
			'name'   => $row['name'],
			'coords' => $coords,
			'image'  => isset($row['image']) ? $row['image'] : '',
			'nested' => $nested,
			'label'  => $label,
		);
	}
}
