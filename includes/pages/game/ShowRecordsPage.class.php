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


require_once __DIR__ . '/ShowTechtreePage.class.php';

class ShowRecordsPage extends AbstractGamePage
{
    public static $requireModule = MODULE_RECORDS;

    /** Dépôt de Faction and Boîte aux Lettres: their level is no achievement. */
    private const UNRANKED_BUILDINGS = [34, 135];

	function __construct() 
	{
		parent::__construct();
	}
	
	function show()
	{
		global $USER, $LNG, $reslist, $requeriments, $resource;

		// Never fetch holder identities for a non-admin, even for a shared record.
		$adminView = (int) $USER['authlevel'] >= AUTH_ADM;
		$nameColumn = $adminView ? ', JSON_ARRAYAGG(u.username) AS names' : '';
		$sql = "SELECT r.elementID, MAX(r.level) AS level, COUNT(DISTINCT r.userID) AS holders,
				MAX(r.userID = :viewer) AS mine{$nameColumn}
			FROM %%RECORDS%% r
			INNER JOIN %%USERS%% u ON r.userID = u.id
			WHERE u.universe = :universe AND u.authlevel < :admin
				AND u.is_corsair = 0 AND u.class_corsair = 0 AND u.bana = 0
			GROUP BY r.elementID";

		$records = Database::get()->select($sql, [
			':universe' => Universe::current(),
			':admin' => AUTH_ADM,
			':viewer' => $USER['id'],
		]);

		if ($adminView) {
			foreach ($records as $i => $record) {
				$names = json_decode($record['names'], true, 512, JSON_THROW_ON_ERROR);
				natcasesort($names);
				$records[$i]['names'] = $names;
			}
		}

		// Same elements and order as the Technology page, for every player alike.
		$hidden			= ShowTechtreePage::loadHiddenShipClasses();
		$listed			= function (array $elementIDs) use ($requeriments, $resource, $hidden) {
			return self::listedElements($elementIDs, (array) $requeriments, (array) $resource, $hidden['containers'], $hidden['carried']);
		};
		$categories = [
			'buildings' => [$LNG['lm_buildings'], $LNG['rec_level'], array_diff($reslist['build'], self::UNRANKED_BUILDINGS)],
			'research' => [$LNG['lm_research'], $LNG['rec_level'], $reslist['tech']],
			'shipyard' => [$LNG['tech'][200], $LNG['rec_count'], ShowTechtreePage::orderFleet($reslist['fleet'])],
			'defense' => [$LNG['lm_defenses'], $LNG['rec_count'], $reslist['defense']],
		];
		$records = array_column($records, null, 'elementID');
		$sections = [];
		$mine = [];
		foreach ($categories as $key => [$title, $unit, $elements]) {
			$ids = $listed($elements);
			foreach ($ids as $id) {
				if (($key === 'shipyard' || $key === 'defense') && isset($records[$id])) {
					$records[$id]['compact'] = self::compactCount((string) $records[$id]['level']);
				}
				if (!empty($records[$id]['mine'])) {
					$mine[] = $id;
				}
			}
			if ($ids) {
				$sections[$key] = [
					'title' => $title,
					'unit' => $unit,
					'columns' => array_chunk($ids, (int) ceil(count($ids) / 2)),
				];
			}
		}

		if ($mine) {
			$sections['records'] = [
				'title' => ($LNG['rec_mine'] ?? 'My records').' ('.count($mine).')',
				'unit' => $LNG['lm_records'],
				'columns' => array_chunk($mine, (int) ceil(count($mine) / 2)),
			];
		}

		require_once 'includes/classes/Cronjob.class.php';
		$this->assign([
			'sections' => $sections,
			'records' => $records,
			'update' => _date('d/m/Y H:i', Cronjob::getLastExecutionTime('statistic'), $USER['timezone']),
		]);
		$this->display('page.records.default.tpl');
	}

	/**
	 * Keep three significant digits, without rounding up to a milestone not yet reached.
	 * Work on decimal digits so even an unsigned BIGINT keeps its exact tooltip.
	 */
	public static function compactCount(string $digits): ?array
	{
		$length = strlen($digits);
		if ($length < 6) {
			return null;
		}

		$group = intdiv($length - 1, 3);
		$whole = $length - 3 * $group;
		$fraction = rtrim(substr($digits, $whole, 3 - $whole), '0');
		return [
			'value' => substr($digits, 0, $whole).($fraction === '' ? '' : ','.$fraction),
			'unit' => ['', 'K', 'M', 'B', 'T', 'Qa', 'Qi'][$group],
			'exact' => preg_replace('/(?<=\d)(?=(?:\d{3})+$)/', '.', $digits),
		];
	}

	/**
	 * The elements the Technology page shows to a player who owns nothing: switched off on the
	 * activation page (gate 651, directly or through a class or technology that needs it),
	 * shipment containers and, while Airborne Combat is off, carried drones are left out.
	 * Elements kept "Visible Techtree" while switched off are left out too: they cannot be built.
	 * The Corsair Corvette is left out while the Corsairs module is off.
	 *
	 * @param array<int, int> $elementIDs
	 * @param array<int, array<int, int>> $requirements
	 * @param array<int, string> $resource
	 * @param array<int, int> $containerShips
	 * @param array<int, int> $carriedShips
	 * @return list<int>
	 */
	public static function listedElements(array $elementIDs, array $requirements, array $resource, array $containerShips = array(), array $carriedShips = array()): array
	{
		$listed = ShowTechtreePage::filterElements($elementIDs, $requirements, array(), $resource, $containerShips, $carriedShips, array());
		if (class_exists('Corsairs')) {
			$listed = array_diff($listed, Corsairs::hiddenElements());
		}
		return array_values(array_map('intval', $listed));
	}
}
