<?php

/** Name lists for the admin forms that ask for a player, planet or alliance id. */
class AdminPickers
{
	public static function players(int $universe): array
	{
		return Database::get()->select('SELECT id, username FROM %%USERS%%
			WHERE universe = :universe ORDER BY username', [':universe' => $universe]);
	}

	public static function alliances(int $universe): array
	{
		return Database::get()->select('SELECT id, ally_name, ally_tag FROM %%ALLIANCE%%
			WHERE ally_universe = :universe ORDER BY ally_name', [':universe' => $universe]);
	}

	/** Lower-case name => id, for the editor's name fields; safe inside a script tag. */
	public static function namesJson(array $players, array $alliances): string
	{
		$map = ['players' => [], 'allies' => []];
		foreach ($players as $row) {
			$map['players'][mb_strtolower($row['username'])] = (int) $row['id'];
		}
		foreach ($alliances as $row) {
			$map['allies'][mb_strtolower($row['ally_name'])] = (int) $row['id'];
		}
		return json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/** Planets then their moon, in galaxy order. */
	public static function planetsOf(int $owner, int $universe): array
	{
		$rows = Database::get()->select('SELECT id, name, galaxy, `system`, planet, planet_type FROM %%PLANETS%%
			WHERE id_owner = :owner AND universe = :universe AND destruyed = 0
			ORDER BY galaxy, `system`, planet, planet_type', [':owner' => $owner, ':universe' => $universe]);
		$places = [];
		foreach ($rows as $row) {
			$places[] = ['id' => (int) $row['id'], 'label' => $row['name'].' ['.$row['galaxy'].':'.$row['system'].':'.$row['planet'].']'
				.((int) $row['planet_type'] === 3 ? ' (Lune)' : '')];
		}
		return $places;
	}

	/** An id typed as digits, or a username of this universe; 0 when nobody matches. */
	public static function playerId(string $typed, int $universe): int
	{
		$typed = trim($typed);
		if ($typed === '') {
			return 0;
		}
		if (ctype_digit($typed)) {
			return (int) $typed;
		}
		return (int) Database::get()->selectSingle('SELECT id FROM %%USERS%%
			WHERE universe = :universe AND username = :name', [':universe' => $universe, ':name' => $typed], 'id');
	}
}
