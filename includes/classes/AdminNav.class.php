<?php

/**
 * The admin sidebar: a few entries, each holding the related pages as tabs. A grade sees only the tabs it may open,
 * and an entry links to its first one.
 */
final class AdminNav
{
	/**
	 * @return array{groups: array, tabs: array, actions: array, title: string}
	 */
	public static function build(string $page, int $authLevel, int $userId, string $sid, int $tickets): array
	{
		$groups	= self::groups($page, $authLevel, $userId, $sid, $tickets);
		$out	= ['groups' => [], 'tabs' => [], 'actions' => [], 'title' => ''];
		foreach ($groups as $heading => $entries) {
			$kept = [];
			foreach ($entries as $entry) {
				$tabs = array_values(array_filter($entry['tabs'], static fn($t) => $t['allowed']));
				if (!$tabs) {
					continue;
				}
				$active = !empty($entry['also']) || in_array(true, array_column($tabs, 'active'), true);
				$actions = array_values(array_filter($entry['actions'] ?? [], static fn($a) => $a['allowed']));
				$kept[] = [
					'label'		=> $entry['label'],
					'href'		=> $tabs[0]['href'],
					'active'	=> $active,
					'danger'	=> !empty($entry['danger']),
					'badge'		=> (int) ($entry['badge'] ?? 0),
					'keywords'	=> implode(' ', array_column($tabs, 'label')),
				];
				if ($active) {
					$out['tabs'] = count($tabs) > 1 ? $tabs : [];
					$out['actions'] = $actions;
					$out['title'] = $entry['label'];
				}
			}
			if ($kept) {
				$out['groups'][] = ['heading' => $heading, 'entries' => $kept];
			}
		}
		return $out;
	}

	/**
	 * Every tab and action of the sidebar, with whether the Staff and the Administrateur grades may open it.
	 * @return array<int, array{heading: string, rows: array}>
	 */
	public static function grid(string $sid): array
	{
		$staff	= self::groups('', AUTH_MOD, 0, $sid, 0);
		$out	= [];
		foreach (self::groups('', AUTH_ADM, ROOT_USER, $sid, 0) as $heading => $entries) {
			$rows = [];
			foreach ($entries as $e => $entry) {
				$items		= array_merge($entry['tabs'], $entry['actions'] ?? []);
				$staffItems	= array_merge($staff[$heading][$e]['tabs'], $staff[$heading][$e]['actions'] ?? []);
				foreach ($items as $i => $item) {
					$rows[] = [
						'label'		=> count($items) > 1 ? $entry['label'].' › '.$item['label'] : $item['label'],
						'page'		=> $item['page'],
						'founder'	=> !empty($item['founder']),
						'staff'		=> $staffItems[$i]['allowed'],
						'admin'		=> $item['allowed'],
					];
				}
			}
			$out[] = ['heading' => $heading, 'rows' => $rows];
		}
		return $out;
	}

	// The sidebar of grade $authLevel: a tab opens when the grade may open its page ($page null: any staff member),
	// a founder tab for the first account only.
	private static function groups(string $page, int $authLevel, int $userId, string $sid, int $tickets): array
	{
		$search	= HTTP::_GP('search', '');
		$fleetList	= HTTP::_GP('view', '') === 'list' || HTTP::_GP('id', 0);
		$right	= static fn(string $page) => StaffRoles::canAccessPage($authLevel, $page);
		$tab	= static fn(string $label, string $href, ?string $page, bool $active, bool $founder = false) => [
			'label' => $label, 'href' => $href, 'page' => $page, 'founder' => $founder, 'active' => $active,
			'allowed' => ($page === null || $right($page)) && (!$founder || $userId === ROOT_USER),
		];
		$on		= static fn(string ...$pages) => in_array($page, $pages, true);

		return [
			'Tableau de bord' => [
				['label' => 'Accueil', 'tabs' => [
					$tab('Accueil', 'admin.php?page=overview', null, $on('overview')),
				]],
				['label' => 'Activité', 'tabs' => [
					$tab('Production et ressources', 'admin.php?page=activity', 'ShowActivityPage', $on('activity')),
					$tab('Rythme des joueurs', 'admin.php?page=telemetry', 'ShowTelemetryPage', $on('telemetry')),
				]],
				['label' => 'Flottes', 'tabs' => [
					$tab('Carte', 'admin.php?page=fleets', 'ShowFlyingFleetPage', $on('fleets') && !$fleetList),
					$tab('En vol', 'admin.php?page=fleets&view=list', 'ShowFlyingFleetPage', $on('fleets') && $fleetList),
				]],
				['label' => 'Serveur', 'also' => $on('clearcache', 'statsupdate'), 'tabs' => [
					$tab('Santé', 'admin.php?page=infos', 'ShowInformationPage', $on('infos')),
					$tab('Tâches planifiées', 'admin.php?page=cronjob', 'ShowCronjobPage', $on('cronjob')),
					$tab('Journal admin', 'admin.php?page=log', 'ShowLogPage', $on('log')),
					$tab('Sauvegarde', 'admin.php?page=dump', 'ShowDumpPage', $on('dump')),
				], 'actions' => [
					['label' => 'Vider le cache', 'href' => 'admin.php?page=clearcache',
						'page' => 'ShowClearCachePage', 'allowed' => $right('ShowClearCachePage'), 'confirm' => ''],
					['label' => 'Recalculer les points', 'href' => 'admin.php?page=statsupdate',
						'page' => 'ShowStatUpdatePage', 'allowed' => $right('ShowStatUpdatePage'), 'confirm' => $GLOBALS['LNG']['mu_mpu_confirmation'] ?? ''],
				]],
			],
			'Joueurs' => [
				['label' => 'Joueurs', 'tabs' => [
					$tab('En ligne', 'admin.php?page=search&search=online&minimize=on', 'ShowSearchPage', $on('search') && $search === 'online'),
					$tab('Inscrits', 'admin.php?page=search&search=users&minimize=on', 'ShowSearchPage', $on('search') && $search === 'users'),
					$tab('En attente', 'admin.php?page=active', 'ShowActivePage', $on('active')),
					$tab('Recherche', 'admin.php?page=search', 'ShowSearchPage', $on('search') && !in_array($search, ['online', 'users'], true)),
				]],
				['label' => 'Compte', 'tabs' => [
					$tab('Fiche', 'admin.php?page=accountdata', 'ShowAccountDataPage', $on('accountdata')),
					$tab('Modifier', 'admin.php?page=accounteditor', 'ShowAccountEditorPage', $on('accounteditor')),
					$tab('Créer', 'admin.php?page=create', 'ShowCreatorPage', $on('create')),
				]],
				['label' => 'Modération', 'tabs' => [
					$tab('Bannissements', 'admin.php?page=bans', 'ShowBanPage', $on('bans')),
					$tab('Multi-IP', 'admin.php?page=multiips', 'ShowMultiIPPage', $on('multiips')),
					$tab('Messages', 'admin.php?page=messagelist', 'ShowMessageListPage', $on('messagelist')),
				]],
				['label' => 'Cadeaux', 'tabs' => [
					$tab('Cadeaux', 'admin.php?page=giveaway', 'ShowGiveawayPage', $on('giveaway')),
				]],
			],
			'Pirates' => [
				['label' => 'Repaires', 'tabs' => [
					$tab('Repaires', 'admin.php?page=lairs', 'ShowLairsPage', $on('lairs')),
				]],
				['label' => 'Corsaire', 'tabs' => [
					$tab('Corsaire', 'admin.php?page=corsair', 'ShowCorsairPage', $on('corsair')),
				]],
				['label' => 'Expéditions', 'tabs' => [
					$tab('Réglages', 'admin.php?page=expeditions', 'ShowExpeditionsPage', $on('expeditions')),
					$tab('Bilan', 'admin.php?page=expeditionStats', 'ShowExpeditionStatsPage', $on('expeditionStats')),
				]],
			],
			'Communication' => [
				['label' => 'Annonces', 'tabs' => [
					$tab('Actualités', 'admin.php?page=news', 'ShowNewsPage', $on('news')),
					$tab('Message global', 'admin.php?page=globalmessage', 'ShowSendMessagesPage', $on('globalmessage')),
				]],
				['label' => 'Support', 'badge' => $tickets, 'tabs' => [
					$tab('Support', 'admin.php?page=support', 'ShowSupportPage', $on('support')),
				]],
				['label' => 'Chat', 'tabs' => [
					$tab('Chat', 'admin.php?page=chat', 'ShowChatConfigPage', $on('chat')),
				]],
			],
			'Réglages' => [
				['label' => 'Serveur et univers', 'tabs' => [
					$tab('Serveur', 'admin.php?page=config', 'ShowConfigBasicPage', $on('config')),
					$tab('Univers actif', 'admin.php?page=configuni', 'ShowConfigUniPage', $on('configuni')),
					$tab('Modules', 'admin.php?page=module', 'ShowModulePage', $on('module')),
					$tab('Statistiques', 'admin.php?page=statsconf', 'ShowStatsPage', $on('statsconf')),
					$tab('Univers', 'admin.php?page=universe&sid='.$sid, 'ShowUniversePage', $on('universe')),
				]],
				['label' => 'Jeu', 'tabs' => [
					$tab('Vaisseaux et classes', 'admin.php?page=activation', 'ShowActivationPage', $on('activation')),
					$tab('Moteur de combat', 'admin.php?page=combatEngine', 'ShowCombatEnginePage', $on('combatEngine')),
					$tab('Boîte aux Lettres', 'admin.php?page=postmail', 'ShowPostMailPage', $on('postmail')),
				]],
				['label' => 'Rôles', 'tabs' => [
					$tab('Rôles', 'admin.php?page=rights&mode=users&sid='.$sid, 'ShowRightsPage', $on('rights')),
				]],
				['label' => 'Reset univers', 'danger' => true, 'tabs' => [
					$tab('Reset univers', 'admin.php?page=reset&sid='.$sid, 'ShowResetPage', $on('reset'), true),
				]],
			],
		];
	}
}
