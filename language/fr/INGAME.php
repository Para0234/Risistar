<?php
// Traduction Française by BigTwoProduction (KickXAss4Ever & Apocalypto2202) - All rights reserved (C) 2016
// Web : http://www.big-two.tk
// Version 1.0 - Initial release
// Version 1.1 - Decode accent HTML to UTF-8 format & small spellchecking

$LNG['Messages']							= 'Messages';

$LNG['PM']									= '[PM]';
$LNG['write_message']						= 'Rédiger un message';

$LNG['ready']								= 'Prêt';

$LNG['loading']								= 'Chargement ...';

$LNG['invalid_action']						= 'Action invalidée !!';

$LNG['type_mission_1']  					= 'Attaquer';
$LNG['type_mission_2']  					= 'ACS - Attaque groupée';
$LNG['type_mission_3']  					= 'Transporter';
$LNG['type_mission_4']  					= 'Déployer';
$LNG['type_mission_5']  					= 'Stationner';
$LNG['type_mission_6']  					= 'Espionner';
$LNG['type_mission_7']  					= 'Coloniser';
$LNG['type_mission_8']  					= 'Recycler';
$LNG['type_mission_9']  					= 'Détruire';
$LNG['type_mission_10']  					= 'MIP - Attaque missile interplanétaire';
$LNG['type_mission_11']  					= 'Recherche de Matière Noire';
$LNG['type_mission_15'] 					= 'Expédition';

$LNG['type_planet_1']  						= 'Planète';
$LNG['type_planet_2']	  					= 'Champ de débris';
$LNG['type_planet_3']  						= 'Lune';

$LNG['user_level_0']                        = 'Joueur';
$LNG['user_level_1']                        = 'Staff';
$LNG['user_level_2']                        = 'Opérateur';
$LNG['user_level_3']                        = 'Administrateur';

$LNG['page_doesnt_exist']					= 'Cette page n\'existe pas';
$LNG['bad_forum_url']				    	= 'Le lien vers le Forum est incorrect!';
$LNG['admin_access_1']				    	= 'Vous disposez d\'un accès temporaire aux fonctions d\'administration. ';
$LNG['admin_access_link']				    = 'Désactiver cet accès';
$LNG['admin_access_2']				    	= ', si vous n\'en avez plus besoin dans l\'immédiat.';


//----------------------------------------------------------------------------//
//TOPNAV
$LNG['tn_vacation_mode']					= 'Vous êtes en mode vacances ';
$LNG['tn_delete_mode']						= 'Votre compte %s va être supprimé !';

//----------------------------------------------------------------------------//
//LEFT MENU
$LNG['lm_changelog']						= 'Changelog';
$LNG['lm_overview']							= 'Vue Générale';
$LNG['lm_galaxy']							= 'Galaxie';
$LNG['lm_empire']							= 'Empire';
$LNG['lm_expeditions'] = 'Expéditions';
$LNG['xp'] = [
	'active' => 'Expéditions en cours',
	'slots' => 'emplacements',
	'fleet' => 'Flotte',
	'sector' => 'Secteur',
	'progress' => 'Progression',
	'cargo' => 'Soutes',
	'last' => 'Dernier événement',
	'next' => 'Échéance',
	'journal' => 'Journal',
	'point' => 'Prochain point dans',
	'out' => 'Trajet aller',
	'hold' => 'Sur place · heure %d / %d',
	'back' => 'Retour · arrivée %s',
	'returning' => 'Retour',
	'empty' => 'Aucune expédition en cours.',
	'launch' => 'Envoyer une flotte',
	'summary' => 'Bilan',
	'fuel' => 'sans compter le carburant',
	'period7' => '7 jours',
	'period30' => '30 jours',
	'period0' => 'Saison',
	'metal' => 'Équivalent métal',
	'points' => 'Points',
	'trips' => 'Expéditions',
	'gain' => 'Gain net',
	'found' => 'Vaisseaux trouvés',
	'loss' => 'Pertes',
	'treasures' => 'Trésors embarqués / repérés',
	'rate' => 'Rentabilité',
	'daily' => 'Gain net par jour',
	'reports' => 'Rapports d’expédition',
	'mark' => 'Tout marquer comme lu',
	'delete_read' => 'Supprimer les rapports lus',
	'delete_read_short' => 'Effacer les lus',
	'mark_short' => 'Tout lu',
	'reports_short' => 'Rapports',
	'delete' => 'Supprimer ce rapport (l\'expédition reste dans le bilan)',
	'date' => 'Date',
	'outcome' => 'Issue',
	'ships' => 'Vaisseaux',
	'read' => 'Lire',
	'purged' => 'Expiré',
	'none' => 'Aucune expédition terminée.',
	'error' => 'Impossible de lire le rapport. Actualisez la page.',
	'goal' => 'Fin prévue',
	'goal_text' => 'La flotte a exploré le secteur jusqu’au bout.',
	'black_hole' => 'Trou noir',
	'black_hole_text' => 'La flotte a disparu dans un trou noir.',
	'incident' => 'Incident',
	'incident_text' => 'Un incident a interrompu l’exploration.',
	'home' => 'Repli',
	'home_text' => 'La flotte a fait demi-tour après un combat contre des pirates.',
	'destroyed' => 'Destruction',
	'destroyed_text' => 'Les pirates ont détruit la flotte.',
	'breakdown' => 'Panne',
	'breakdown_text' => 'Une panne a forcé la flotte à rentrer.',
	'recalled' => 'Rappel',
	'recalled_text' => 'La flotte a été rappelée avant la fin.',
];
$LNG['lm_spy_reports']						= 'Espionnage';
$LNG['lm_fleet']							= 'Flotte';
$LNG['lm_buildings']						= 'Bâtiments';
$LNG['lm_research']							= 'Recherche';
$LNG['lm_shipshard']						= 'Chantier Spatial';
$LNG['lm_defenses']							= 'Défense';
$LNG['lm_resources']						= 'Ressources';
$LNG['lm_officiers']						= 'Officiers';
$LNG['lm_trader']							= 'Marchand';
$LNG['lm_fleettrader']						= 'Ferrailleur Intergalactique';
$LNG['lm_darkmatter']						= 'Matière Noire';
$LNG['lm_help']								= 'Aide';
$LNG['lm_technology']						= 'Technologie';
$LNG['lm_messages']							= 'Messages';
$LNG['lm_alliance']							= 'Alliance';
$LNG['lm_buddylist']						= 'Liste d\'amis';
$LNG['lm_notes']							= 'Notes';
$LNG['lm_statistics']						= 'Classement';
$LNG['lm_search']							= 'Recherche';
$LNG['lm_options']							= 'Options';
$LNG['lm_banned']							= 'Goulag Orbital';
$LNG['lm_forums']							= 'Discord';
$LNG['lm_logout']							= 'Déconnexion';
$LNG['lm_administration']					= 'Administration';
$LNG['lm_queue']							= 'Queues';
$LNG['lm_topkb']							= 'Hall of Fame';
$LNG['lm_faq']								= 'Guide du débutant';
$LNG['lm_records']							= 'Records';
$LNG['lm_chat']								= 'Chat';
$LNG['lm_support']							= 'Ticket Support';
$LNG['lm_rules']							= 'Règlement';
$LNG['lm_battlesim']						= 'Simulateur de Combat';
$LNG['lm_playercard']                       = 'Profil du joueur';
$LNG['lm_info']                     		= 'Info';
$LNG['lm_disclamer']						= 'Crédits';
$LNG['nav_section_empire']				= 'Empire';
$LNG['nav_section_universe']				= 'Univers';
$LNG['nav_section_communication']		= 'Communication';
$LNG['nav_expand']							= 'Afficher le menu';
$LNG['nav_collapse']						= 'Réduire le menu';
$LNG['nav_favorite_add']					= 'Ajouter aux favoris';
$LNG['nav_favorite_remove']				= 'Retirer des favoris';
$LNG['nav_favorites']						= 'Favoris';
$LNG['nav_favorites_open']				= 'Afficher les favoris';
$LNG['nav_favorites_close']				= 'Masquer les favoris';
$LNG['nav_favorites_empty']				= 'Ajoutez des pages avec l’étoile du menu.';
$LNG['zero_show']							= 'Afficher les lignes à 0';
$LNG['zero_hide']							= 'Masquer les lignes à 0';
$LNG['empire_settings']						= 'Options d\'affichage';
$LNG['empire_page_prev']					= 'Colonnes précédentes';
$LNG['empire_page_next']					= 'Colonnes suivantes';
$LNG['compact_option']						= 'Nombres compactés';
$LNG['empire_hide_moons']					= 'Cacher les lunes';

//----------------------------------------------------------------------------//
//OVERVIEW

$LNG['ov_newname_specialchar']				= 'Le nom de la planète peut contenir des lettres, des chiffres, des espaces et les signes « _ », « - » et « . ».';
$LNG['ov_newname_done']						= 'Le nouveau nom a été entré!';
$LNG['ov_planet_abandoned']					= 'La planète a été détruite!';
// Moons of the Corsair class (CorsairMoons)
$LNG['cm_mobile']							= 'Lune mobile';
$LNG['cm_bastion']							= 'Bastion';
$LNG['cm_move']								= 'Déplacer la lune';
$LNG['cm_move_button']						= 'Déplacer';
$LNG['cm_no_target']						= 'Aucune escale libre';
$LNG['cm_moved']							= 'La lune est en route.';
$LNG['cm_away']								= 'Cette lune est en route.';
$LNG['cm_fleets']							= 'Un vol ou un stationnement empêche le départ de cette lune.';
$LNG['cm_recall']							= 'La lune mobile visée en [%d:%d:%d] a levé l’ancre. Toutes vos flottes en approche ont fait demi-tour.';
$LNG['cm_bad_target']						= 'Cette escale n\'est pas libre.';
$LNG['cm_not_allowed']						= 'Cette lune ne se déplace pas.';
$LNG['cm_event_own']						= 'Votre lune mobile arrive au-dessus de %s %s.';
$LNG['cm_event_coming']					= 'La lune mobile de %s arrive au-dessus de votre planète %s %s.';
$LNG['cm_event_over']						= 'La lune mobile de %s est au-dessus de votre planète %s %s%s.';
$LNG['cm_event_since']					= ' depuis le %s';
$LNG['cm_message']						= 'La lune mobile de %s arrive au-dessus de votre planète %s [%d:%d:%d] le %s.';
$LNG['ov_principal_planet_cant_abanone']	= 'Vous ne pouvez pas abandonner votre planète mère !';
$LNG['ov_abandon_planet_not_possible']		= 'Une Colonie ne peut être abandonnée si il y a des mouvements de flotte depuis ou vers elle !';
$LNG['ov_wrong_pass']						= 'Mot de passe incorrect. Essayez à nouveau !';
$LNG['ov_have_new_message']					= 'Vous avez un nouveau message';
$LNG['ov_have_new_messages']				= 'Vous avez %d nouveaux messages';
$LNG['ov_planetmenu']						= 'Nom Modifier/Abandonner';
$LNG['ov_free']								= 'Libre';
$LNG['ov_news']								= 'Actualités';
$LNG['ov_place']							= 'Rang';
$LNG['ov_of']								= 'de';
$LNG['ov_planet']							= 'Planète';
$LNG['ov_server_time']						= 'Date';
$LNG['ov_events']							= 'Evènements';
$LNG['ov_diameter']							= 'Diamètre';
$LNG['ov_distance_unit']					= 'km';
$LNG['ov_temperature']						= 'Température';
$LNG['ov_aprox']							= 'Environ';
$LNG['ov_temp_unit']						= '°C';
$LNG['ov_to']								= 'à';
$LNG['ov_position']							= 'Position';
$LNG['ov_points']							= 'Points';
$LNG['ov_security_request']					= 'Question de sécurité';
$LNG['ov_security_confirm']					= 'Confirmez l\'abandon de %s avec votre mot de passe.';
$LNG['ov_password']							= 'Mot de passe';
$LNG['ov_delete_planet']					= 'Abandonner';
$LNG['ov_planet_rename']					= 'Renommer';
$LNG['ov_random_name']						= 'Nom au hasard';
$LNG['ov_rename_label']						= 'Nouveau nom';
$LNG['ov_fields']							= 'Cases';
$LNG['ov_developed_fields']                = 'Cases occupées';
$LNG['ov_max_developed_fields']				= 'Cases max. disponibles';
$LNG['ov_fleet']							= 'flotte';
$LNG['ov_admins_online']					= 'Admins en ligne :';
$LNG['ov_no_admins_online']					= 'Actuellement, aucun connecté!';
$LNG['ov_userbanner']						= 'Bannière statistiques Utilisateur';
$LNG['ov_userrank_info']					= '%s (%s <a href="game.php?page=statistics&range=%d">%d</a> %s %s)';
$LNG['ov_teamspeak_not_online']				= 'Le serveur n\'est pas joignable actuellement. Merci de votre compréhension.';
$LNG['ov_teamspeak']						= 'Teamspeak';
$LNG['ov_teamspeak_connect']				= 'Connecté';
$LNG['ov_teamspeak_online']					= 'En ligne';
$LNG['ov_closed']							= 'Le serveur est suspendu pour le moment ! ';
$LNG['ov_reflink']							= 'Lien référence';
$LNG['ov_noreflink']						= 'À l\'heure actuelle, vous n\'avez recruté aucun joueur.';
$LNG['ov_chat_online']						= 'Joueur dans le Chat:';

//----------------------------------------------------------------------------//
//GALAXY

$LNG['gl_no_deuterium_to_view_galaxy']		= 'Vous n\'avez pas assez de deutérium !';
$LNG['gl_legend']							= 'Légende';
$LNG['gl_strong_player']					= 'Joueur fort';
$LNG['gl_week_player']						= 'Joueur faible';
$LNG['gl_vacation']							= 'Mode vacances';
$LNG['gl_banned']							= 'Bannis';
$LNG['gl_inactive_seven']					= 'Inactif depuis 7 jours';
$LNG['gl_inactive_twentyeight']				= 'Inactif depuis 28 jours';
$LNG['gl_short_enemy']						= '';
$LNG['gl_short_friend']						= '';
$LNG['gl_short_member']						= '';
$LNG['gl_short_strong']						= 'S';
$LNG['gl_short_newbie']						= 'N';
$LNG['gl_short_vacation']					= 'VM';
$LNG['gl_short_ban']						= 'B';
$LNG['gl_short_inactive']					= 'i';
$LNG['gl_short_long_inactive']				= 'I';
$LNG['gl_populed_planets']					= '%d Planète(s) occupée(s)';
$LNG['gl_out_space']						= 'Univers inconnu';
$LNG['gl_avaible_missiles']					= 'Missiles';
$LNG['gl_fleets']							= 'Slots de flottes';
$LNG['gl_avaible_grecyclers']				= 'Recycleurs ultimes';
$LNG['gl_avaible_recyclers']				= 'Recycleurs';
$LNG['gl_avaible_spyprobes']				= 'Sondes d\'espionnage';
$LNG['gl_missil_launch']					= 'Attaque de missiles';
$LNG['gl_missil_to_launch']					= 'Nombre de missiles (<b>%d</b> disp.):';
$LNG['gl_all_defenses']						= 'Tous';
$LNG['gl_objective']						= 'Objectif';
$LNG['gl_missil_launch_action']				= 'Envoyer';
$LNG['gl_galaxy']							= 'Galaxie';
$LNG['gl_solar_system']						= 'Système';
$LNG['gl_show']								= 'Afficher';
$LNG['coord_quick']							= 'Saisir';
$LNG['coord_quick_back']					= 'Retour';
$LNG['coord_quick_title']					= 'Effacer et saisir les coordonnées en une fois (ex. 1:234:5)';
$LNG['coord_quick_placeholder']				= '1:234:5';
$LNG['gl_pos']								= 'Pos';
$LNG['gl_planet']							= 'Planète';
$LNG['gl_name_activity']					= 'Nom (Activité)';
$LNG['gl_name']								= 'Nom';
$LNG['gl_moon']								= 'Lune';
$LNG['gl_moon_arrival']						= 'Arrivée';
$LNG['gl_moon_arrives_in']					= 'Arrive dans';
$LNG['gl_debris']							= 'CDR';
$LNG['gl_player_estate']					= 'Joueur (Statut)';
$LNG['gl_alliance']							= 'Alliance';
$LNG['gl_actions']							= 'Action';
$LNG['gl_spy']								= 'Espionner';
$LNG['gl_buddy_request']					= 'Demande d\'ami';
$LNG['gl_missile_attack']					= 'Attaque de missiles';
$LNG['gl_with']								= ' avec ';
$LNG['gl_member']							= '%d Membres';
$LNG['gl_member_add']						= 'Membre %d';
$LNG['gl_alliance_page']					= 'Page Alliance';
$LNG['gl_see_on_stats']						= 'Statistiques';
$LNG['gl_alliance_web_page']				= 'Accueil Alliance';
$LNG['gl_debris_field']						= 'Champs de débris';
$LNG['gl_collect']							= 'Recycler';
$LNG['gl_resources']						= 'Ressources';
$LNG['gl_features']							= 'Caractéristiques';
$LNG['gl_diameter']							= 'Diamètre';
$LNG['gl_temperature']						= 'Température';
$LNG['gl_phalanx']							= 'Phalange';
$LNG['gl_planet_destroyed']					= 'Planète détruite';
$LNG['gl_playercard']						= 'Présentation du joueur';
$LNG['gl_in_the_rank']						= 'Le joueur %s a le rang %d';
$LNG['gl_activity']                         = '(*)';
$LNG['gl_activity_inactive']                = '(%d min)';
$LNG['gl_ajax_status_ok']                   = 'Terminé';
$LNG['gl_ajax_status_fail']                	= 'Erreur';
$LNG['gl_free_desc'] 						= 'Une grande planète inhabitée. Voici un endroit idéal pour fonder une nouvelle colonie.';
$LNG['gl_free'] 							= 'Libre';
$LNG['gl_yes'] 								= 'Oui';
$LNG['gl_no'] 								= 'Non';
$LNG['gl_points'] 							= 'Points';
$LNG['gl_player']							= 'Joueur';
$LNG['gl_to']								= 'à';

//----------------------------------------------------------------------------//
//PHALANX
$LNG['px_no_deuterium']						= 'Vous n\'avez pas assez de deutérium !';
$LNG['px_scan_position']					= 'Scanner une position';
$LNG['px_fleet_movement']					= 'Mouvement de flotte actuel';
$LNG['px_remaining_time']					= 'Délai avant arrivée';
$LNG['px_fleet_arrival']					= 'Heure d\'arrivée';
$LNG['px_fleet_message']					= 'Informations';
$LNG['px_no_fleet']							= 'Pas de mouvement de flotte.';
$LNG['px_out_of_range']						= 'Hors de portée';

//----------------------------------------------------------------------------//
//EMPIRE
$LNG['lv_imperium_title']					= 'Vue d\'ensemble de l\'Empire';
$LNG['lv_planet']							= 'Planète';
$LNG['lv_name']								= 'Nom';
$LNG['lv_coords']							= 'Coordonnées';
$LNG['lv_fields']							= 'Cases';
$LNG['lv_resources']						= 'Ressources';
$LNG['lv_buildings']						= 'Bâtiments';
$LNG['lv_technology']						= 'Recherche';
$LNG['lv_ships']							= 'Vaisseaux';
$LNG['lv_defenses']							= 'Défense';
$LNG['lv_total']							= 'Total';
$LNG['spy_title']							= 'Rapports d\'espionnage';
$LNG['spy_empty']							= 'Aucun rapport d\'espionnage';
$LNG['spy_filter_galaxy']					= 'Galaxie';
$LNG['spy_filter_type']						= 'Type';
$LNG['spy_filter_from']						= 'Du';
$LNG['spy_filter_to']						= 'Au';
$LNG['spy_filter_player']					= 'Joueur';
$LNG['spy_search']							= 'Rechercher';
$LNG['spy_filter_sort']						= 'Tri';
$LNG['spy_filter_apply']					= 'Filtrer';
$LNG['spy_sort_apply']						= 'Trier';
$LNG['spy_filter_close']					= 'Fermer';
$LNG['spy_label_width']						= 'Largeur des libellés';
$LNG['spy_sort_time']						= 'Date';
$LNG['spy_sort_coords']						= 'Distance';
$LNG['spy_sort_resources']					= 'Ressources';
$LNG['spy_sort_resources_hint']				= 'Équivalent métal au cours marchand 4:2:1';
$LNG['spy_sort_desc']						= 'Décroissant';
$LNG['spy_sort_asc']						= 'Croissant';
$LNG['spy_type_all']						= 'Tous';
$LNG['spy_type_planet']						= 'Planète';
$LNG['spy_type_moon']						= 'Lune';
$LNG['spy_history']							= 'Historique';
$LNG['spy_snapshot']						= 'Snapshot';
$LNG['spy_hide']							= 'Masquer';
$LNG['spy_delete']							= 'Supprimer';
$LNG['spy_delete_confirm']					= 'Supprimer ce rapport d\'espionnage ?';
$LNG['spy_delete_yes']						= 'Oui, supprimer ce rapport';
$LNG['spy_delete_cancel']					= 'Annuler';
$LNG['spy_delete_dont_ask']					= 'Ne plus me demander';
$LNG['spy_delete_all']						= 'Tout supprimer';
$LNG['spy_delete_all_confirm']				= 'Supprimer tous les rapports d\'espionnage ?';
$LNG['spy_delete_all_yes']					= 'Oui, tout supprimer';
$LNG['spy_purge']							= 'Purge';
$LNG['spy_purge_old']						= 'Supprimer les rapports de plus de 24 h';
$LNG['spy_purge_old_line1']					= 'Supprimer les rapports';
$LNG['spy_purge_old_line2']					= 'de plus de 24 h';
$LNG['spy_purge_old_confirm']				= 'Supprimer les rapports d\'espionnage de plus de 24 h ?';
$LNG['spy_purge_old_yes']					= 'Oui, supprimer ces rapports';
$LNG['spy_destroyed_short']					= 'Sondes détruites';
$LNG['spy_counter']							= 'Contre-esp. : %d %%';
$LNG['spy_counter_hint']					= 'Risque que vos sondes soient détectées et détruites. Il augmente avec le nombre de sondes envoyées et le niveau d\'espionnage de la cible par rapport au vôtre. Le rapport est transmis même si les sondes sont détruites.';
$LNG['spy_age_min']							= '%d min';
$LNG['spy_age_hour']							= '%d h';
$LNG['spy_age_day_hour']						= '%d j %d h';
$LNG['spy_age_day']							= '%d j';
$LNG['spy_age_short_min']						= '%dm';
$LNG['spy_age_short_hour']					= '%dh';
$LNG['spy_age_short_day']						= '%dj';
$LNG['spy_age_short_more']					= '+%dj';
$LNG['spy_cards_resources']					= 'Ressources';
$LNG['spy_cards_fleet']						= 'Flotte';
$LNG['spy_cards_defense']					= 'Défense';
$LNG['spy_cards_buildings']					= 'Bâtiments';
$LNG['spy_cards_research']					= 'Recherche';
$LNG['spy_cards_no_fleet']					= 'Aucun vaisseau';
$LNG['spy_cards_no_defense']					= 'Aucune défense';
$LNG['spy_cards_nothing']					= 'Rien';
$LNG['spy_cards_unseen']						= 'Non vue';
$LNG['spy_cards_unseen_detail']				= 'Non vue par ce rapport.';
$LNG['spy_activity']							= 'Activité';
$LNG['spy_activity_under']					= '< %d min';
$LNG['spy_activity_over']					= '> %d min';
$LNG['spy_bonus_total']						= 'Total %s';
$LNG['spy_cards_pts']						= 'pts';
$LNG['spy_cards_counter']					= '%d %%';
$LNG['spy_cards_counter_title']				= 'Contre-espionnage : ';
$LNG['spy_cards_old']						= 'Ancien rapport';
$LNG['spy_cards_back']						= 'revenir';
$LNG['spy_cards_reports']					= '%d rapports';
$LNG['spy_cards_report_one']					= '1 rapport';
$LNG['spy_cards_all_reports']				= 'Les %d rapports…';
$LNG['spy_cards_count']						= '%d corps · %d rapports';
$LNG['spy_cards_new_one']					= '1 nouveau';
$LNG['spy_cards_new_count']				= '%d nouveaux';
$LNG['spy_cards_search']						= 'Joueur, planète ou 1:229';
$LNG['spy_cards_more']						= 'Afficher plus';
$LNG['spy_cards_delete_body']				= 'Supprimer les rapports de ce corps';
$LNG['spy_cards_delete_body_confirm']		= 'Supprimer les %d rapports d\'espionnage de ce corps ?';
$LNG['spy_cards_purge_older']				= 'Anciens rapports';
$LNG['spy_cards_purge_older_hint']			= 'garde le dernier de chaque corps';
$LNG['spy_cards_purge_old']					= 'Plus vieux que 24 h';
$LNG['spy_cards_purge_all']					= 'Tous les rapports';
$LNG['spy_cards_purge_older_confirm']		= 'Supprimer %d anciens rapports ? Chaque corps garde son dernier rapport.';
$LNG['spy_cards_purge_old_confirm']			= 'Supprimer %d rapports de plus de 24 h ?';
$LNG['spy_cards_purge_all_confirm']			= 'Supprimer les %d rapports ?';
$LNG['spy_cards_history']					= 'Historique';
$LNG['spy_cards_history_hint']				= 'cliquer pour épingler';
$LNG['spy_cards_latest']						= 'dernier';
$LNG['spy_cards_shown']						= 'affiché';
$LNG['spy_cards_col_age']					= 'Âge';
$LNG['spy_cards_col_counter']				= 'C.-esp.';
$LNG['spy_cards_col_element']				= 'Élément';
$LNG['spy_cards_col_unit']					= 'Unité';
$LNG['spy_cards_col_resource']				= 'Ressource';
$LNG['spy_cards_col_level']					= 'Niveau';
$LNG['spy_cards_col_number']					= 'Nombre';
$LNG['spy_cards_col_stock']					= 'Stock';
$LNG['spy_cards_latest_line']				= 'Dernier rapport, du %s';
$LNG['spy_cards_old_line']					= 'Ancien rapport du %s';
$LNG['spy_cards_detail']						= 'Détail du rapport';
$LNG['spy_cards_no_match']					= 'Aucun corps ne correspond à la recherche.';
$LNG['spy_cards_reset']						= 'Réinitialiser';

//----------------------------------------------------------------------------//
//FLEET - FLEET1 - FLEET2 - FLEET3 - FLEETACS - FLEETSHORTCUTS
$LNG['fl_returning']						= 'Flotte sur Planète';
$LNG['fl_onway']							= 'Flotte vers Planète';
$LNG['fl_r']								= '(R)';
$LNG['fl_a']								= '(A)';
$LNG['fl_send_back']						= 'Retour';
$LNG['fl_acs']								= 'ACS';
$LNG['fl_no_more_slots']					= 'Tous les slots de flotte sont utilisés';
$LNG['fl_speed_title']						= 'Vitesse : ';
$LNG['fl_continue']							= 'Continuer';
$LNG['fl_no_ships']							= 'Aucun vaisseau disponible';
$LNG['fl_remove_all_ships']					= 'Aucun vaisseau';
$LNG['fl_select_all_ships']					= 'Tous les vaisseaux';
$LNG['fl_fleets']							= 'Flottes';
$LNG['fl_expeditions']						= 'Expéditions';
$LNG['fl_number']							= 'ID';
$LNG['fl_mission']							= 'Mission';
$LNG['fl_ammount']							= 'Vaisseaux (total)';
$LNG['fl_beginning']						= 'Départ';
$LNG['fl_departure']						= 'Arrivée (but)';
$LNG['fl_destiny']							= 'Destination';
$LNG['fl_objective']						= 'Temps restant';
$LNG['fl_arrival']							= 'Arrivée (Retour)';
$LNG['fl_info_detail']						= 'Détails Flotte';
$LNG['fl_order']							= 'Ordre';
$LNG['fl_new_mission_title']				= 'Nouvel Ordre : Sélectionner la flotte';
$LNG['fl_ship_type']						= 'Type de vaisseau';
$LNG['fl_ship_available']					= 'Disponible';
$LNG['fl_moon_shortcut']					= '(L)';
$LNG['fl_no_shortcuts']						= 'Pas de raccourcis disponibles';
$LNG['fl_register_shorcut']					= 'Créer';
$LNG['fl_shortcuts']						= 'Raccourcis';
$LNG['fl_shortcut_saved']					= 'Sauvegardée !';
$LNG['fl_no_colony']						= 'Aucune colonie présente';
$LNG['fl_send_fleet']						= 'Envoyer une Flotte';
$LNG['fl_fleet_speed']						= 'Vitesse';
$LNG['fl_distance']							= 'Distance';
$LNG['fl_flying_time']						= 'Durée (allé simple)';
$LNG['fl_flying_arrival']					= 'Arrivée';
$LNG['fl_flying_return']					= 'Retour';
$LNG['fl_fuel_consumption']					= 'Consommation en carburant';
$LNG['fl_max_speed']						= 'Vitesse maximale';
$LNG['fl_cargo_capacity']					= 'Capacité de chargement';
$LNG['fl_my_planet'] = 'Ma planète';
$LNG['fl_my_moon'] = 'Ma lune';
$LNG['fl_my_moons'] = 'Mes lunes';
$LNG['fl_my_planets'] = 'Mes planètes';
$LNG['fl_invite'] = 'Inviter';
$LNG['fl_acs_unavailable'] = 'Cette attaque groupée est terminée ou indisponible. Aucune flotte envoyée.';
$LNG['fl_acs_title']						= 'Attaques groupées';
$LNG['fl_hold_time']						= 'Temps de stationnement';
$LNG['fl_resources']						= 'Ressources';
$LNG['fl_max']								= 'max';
$LNG['fl_hours']							= 'Heure(s)';
$LNG['fl_resources_left']					= 'Restant';
$LNG['fl_all_resources']					= 'Maximum de ressources chargées';
$LNG['fl_multi_alarm']						= 'Alerte Multiple!!';
$LNG['fl_empty_target']						= 'Aucune mission disponible pour cette destination.';
$LNG['fl_expedition_alert_message']			= 'Une expédition plus longue est plus rentable, mais aussi plus risquée !';
$LNG['fl_dm_alert_message']					= 'Attention , si dans le %s %s a été trouvé, la flotte est détruite !';
$LNG['fl_vacation_mode_active']				= 'Vous êtes en mode vacances';
$LNG['fl_expedition_fleets_limit']			= 'La limite de flottes pour les expéditions est atteinte !';
$LNG['fl_week_player']						= 'Le joueur est très faible !';
$LNG['fl_strong_player']					= 'Le joueur est très fort !';
$LNG['fl_in_vacation_player']				= 'Le joueur est en mode vacances';
$LNG['fl_no_slots']							= 'Plus de slot disponible !';
$LNG['fl_planet_populed']					= 'La planète est occupée !';
$LNG['fl_no_same_alliance']					= 'Le joueur de la planète cible doit faire partie de votre alliance ou de votre liste d\'amis !';
$LNG['fl_not_ally_deposit']					= 'Pas de dépôt d\'alliance sur la planète cible!';
$LNG['fl_deploy_only_your_planets']			= 'Vous pouvez seulement déployer vos flottes sur vos planètes !';
$LNG['fl_fleet_sended']						= 'Flotte envoyée';
$LNG['fl_from']								= 'Depuis';
$LNG['fl_arrival_time']						= 'Heure d\'arrivée';
$LNG['fl_return_time']						= 'Heure de retour';
$LNG['fl_fleet']							= 'Flotte';
$LNG['fl_player']							= 'Le joueur ';
$LNG['fl_add_to_attack']					= ' a été invité.';
$LNG['fl_already_invited']					= ' est déjà dans le groupe.';
$LNG['fl_dont_exist']						= ' n\'existe pas.';
$LNG['fl_acs_invitation_message']			= ' vous invite à une attaque groupée.';
$LNG['fl_acs_invitation_title']				= 'Invitation à une attaque groupée';
$LNG['fl_sac_of_fleet']						= 'Attaque groupée';
$LNG['fl_members_invited']					= 'Membres invités';
$LNG['fl_invite_members']					= 'Pseudo du joueur';
$LNG['fl_simulate']							= 'Simuler';
$LNG['fl_bonus']							= 'Bonus';
$LNG['fl_bonus_attack']						= 'Attaque';
$LNG['fl_bonus_defensive']					= 'Défense';
$LNG['fl_bonus_shield']						= 'Bouclier';
$LNG['fl_no_empty_derbis']					= 'Champ de débris inexistant ! ';
$LNG['fl_acs_newname_alphanum']				= 'Nom invalide. Utilisez de 1 à 50 caractères, sans symbole spécial.';
$LNG['fl_acs_change']						= 'Renommer';
$LNG['fl_acs_change_name']					= 'Entrez un nouveau nom';
$LNG['fl_error_not_avalible']				= 'La planète ne peut actuellement pas être identifiée !';
$LNG['fl_error_empty_derbis']				= 'Aucun champ de débris à ces coordonnées.';
$LNG['fl_error_no_moon']					= 'Aucune lune à ces coordonnées.';
$LNG['fl_error_same_planet']				= 'Choisissez une destination différente du point de départ.';
$LNG['fl_invalid_target']					= 'Aucune cible valide';
$LNG['fl_no_noresource']					= 'Chargez au moins une ressource pour effectuer un transport.';
$LNG['fl_no_target']						= 'Aucune planète cible disponible';
$LNG['fl_not_all_ship_avalible']			= 'Certains vaisseaux ne sont plus disponibles.';
$LNG['fl_no_expedition_slot']				= 'Tous les créneaux d’expédition sont occupés.';
$LNG['fl_invalid_mission']					= 'Mission non valide';
$LNG['fl_attack_pause']						= 'Les attaques entre joueurs sont en pause du %s au %s. Votre flotte arriverait pendant cette pause.';
$LNG['fl_attack_pause_subject']				= 'Pause des attaques';
$LNG['fl_attack_pause_recall']				= 'Les attaques entre joueurs sont en pause. Vos flottes qui devaient arriver pendant cette pause ont fait demi-tour.';
$LNG['fl_bash_protection']					= 'Bash régles (protection Joueur faibles)';
$LNG['gl_abandoned_planet']				= 'Planète abandonnée';
$LNG['fl_lair_leaving']					= 'Ce repaire lève l’ancre.';
$LNG['fl_lair_attacked']					= 'Vous avez atteint la limite de %d attaque(s) sur ce repaire par 24 h glissantes.';
$LNG['fl_lair_limit']						= 'Vous avez atteint la limite de %d attaques de repaire par 24 h glissantes.';
$LNG['fl_lair_left']						= 'Repaires : %s.';
$LNG['fl_lair_left_daily']					= '%d attaque(s) restante(s) sur %d par 24 h glissantes';
$LNG['fl_lair_left_each']					= '%d par repaire';
$LNG['fl_admin_attack']						= 'Vous pouvez attaquer les administrateurs';
$LNG['fl_target_exists']					= 'Planète cible';
$LNG['fl_target_not_exists']				= 'La planète cible n\'existe pas!';
$LNG['fl_expedition_needs_tech']			= 'Il faut la technologie %s pour partir en expédition.';
$LNG['fl_only_planets_colonizable']			= 'Seuls les planètes peuvent être colonisés.';
$LNG['fl_player_is_noob']					= 'Le joueur est dans la protection Noob!';
$LNG['fl_player_is_strong']					= 'Le joueur est trop fort!';
$LNG['fl_no_hold_depot']					= 'Aucun dépot d\'alliance ne se trouve a la destination';
$LNG['fl_not_enough_deuterium']				= 'Pas assez de deutérium disponible.';
$LNG['fl_not_enough_space']					= 'Vous n\'avez pas assez d\'espace de chargement disponible.';
$LNG['fl_hold_time_not_exists']				= 'Temps de rétention invalide.';

//----------------------------------------------------------------------------//
//BUILDINGS - RESEARCH - SHIPYARD - DEFENSES
$LNG['bd_dismantle']						= 'Détruire';
$LNG['bd_interrupt']						= 'Pause';
$LNG['bd_cancel']							= 'Annuler';
$LNG['bd_working']							= 'En cours';
$LNG['bd_build']							= 'Construire';
$LNG['bd_build_next_level']					= 'Élever au niveau ';
$LNG['bd_research']							= 'Recherche';
$LNG['bd_tech']                             = 'Recherche';
$LNG['bd_tech_next_level']                  = 'Recherche niveau ';
$LNG['bd_add_to_list']						= 'Ajouter à la queue de production';
$LNG['bd_no_more_fields']					= 'Plus de place';
$LNG['bd_destroy_failed']					= 'Le démontage a été refusé.';
$LNG['bd_remaining']						= 'Ressources manquantes :';
$LNG['bd_lab_required']						= 'Aucun laboratoire de recherche sur %s';
$LNG['bd_here']								= array(1 => 'cette planète', 3 => 'cette lune');
$LNG['bd_building_lab']						= 'Le laboratoire de recherche est élargi!';
$LNG['bd_max_lvl']							= '(Max. Niveau: %s)';
$LNG['bd_lvl']								= 'Niveau';
$LNG['bd_lvl_short']						= 'Nv';
$LNG['bd_research']							= 'Recherche pour';
$LNG['bd_shipyard_required']				= 'Aucun chantier spatial sur %s';
$LNG['bd_building_shipyard']				= 'L\'usine de Nanites ou le chantier spatial est actuellement en cours de développement !';
$LNG['bd_available']						= 'Stock : ';
$LNG['bd_available_short']					= 'Stock :';
$LNG['bd_build_ships']						= 'Construire';
$LNG['bd_protection_shield_only_one']		= 'Un seul possible';
$LNG['bd_build_defenses']					= 'Construire';
$LNG['bd_actual_production']				= 'Production actuelle:';
$LNG['bd_completed']						= 'Terminée';
$LNG['bd_operating']						= 'En cours';
$LNG['bd_shipyard_queue']				= 'File d\'attente';
$LNG['bd_continue']							= 'Continuer';
$LNG['bd_price_for_destroy']				= 'Coût pour Destruction:';
$LNG['bd_ready']							= 'Prêt';
$LNG['bd_finished']							= 'Fini';
$LNG['bd_maxlevel']							= 'Niveau maximum';
$LNG['bd_post_mail_round']					= 'Facteur : 23 h';
$LNG['bd_on']								= 'sur';
$LNG['bd_max_builds']						= 'Vous pouvez au maximum envoyer %d ordres!';
$LNG['bd_next_level']						= 'Niveau Suivant:';
$LNG['bd_need_engine']						= 'Nécessite <font color="#FF0000">%s</font> %s de plus';
$LNG['bd_more_engine']						= 'Produit <font color="#00FF00">%s</font> %s de plus';
$LNG['bd_jump_gate_action']					= 'Sauter vers';
$LNG['bd_cancel_warning']					= 'Lors de la démolition, seulement 60% des ressources sont récupérées !';
$LNG['bd_cancel_send']						= 'Supprimé - Selectionné';
$LNG['bd_destroy_time'] 					= 'Temps';
$LNG['bd_max_ships']                        = 'Max';
$LNG['bd_max_ships_long']                   = 'Maximum unités constructibles';
$LNG['sys_notenough_money'] 				= 'Vous n\'avez pas assez d\'argent %s <a href="./game.php?page=buildings&cp=%d&re=0">[%d:%d:%d]</a> pour construire %s. <br>Vos ressources sont : %s %s , %s %s and %s %s. <br>Le coût de construction est de : %s %s , %s %s and %s %s.';
$LNG['sys_nomore_level'] 					= 'Vous tentez de détruire un bâtiment dont vous ne diposez plus ( %s ).';
$LNG['sys_max_level'] 						= '%s a déjà atteint son niveau maximum.';
$LNG['sys_buildlist'] 						= 'Liste d\'ensemble';
$LNG['sys_techlist'] 						= 'Liste de recherche';
$LNG['sys_buildlist_fail'] 					= 'Ne pas construire éventuellement';

//----------------------------------------------------------------------------//
//RESOURCES
$LNG['rs_amount']							= 'Quantité';
$LNG['rs_lvl']								= 'niveau';
$LNG['rs_production_on_planet']				= 'Production de ressources sur la planète "%s"';
$LNG['rs_basic_income']						= 'Revenu de base';
$LNG['rs_storage_capacity']					= 'Capacité de stockage';
$LNG['rs_calculate']						= 'calculer';
$LNG['rs_factor']							= 'Facteur de production';
$LNG['rs_factor_help_label']				= 'Comment régler les pourcentages';
$LNG['rs_factor_help']						= 'Appuyez sur un pourcentage pour choisir la valeur voulue. Vous pouvez aussi rester appuyé et glisser vers le haut ou vers le bas pour ajuster l\'énergie.';
$LNG['rs_sum']								= 'Total:';
$LNG['rs_daily']							= 'Ressources par jour:';
$LNG['rs_weekly']							= 'Ressources par semaine:';
$LNG['rs_ress_bonus']						= 'Bonus(Officiers/Bonus-MN):';
$LNG['rs_position_bonus']					= 'Bonus de position:';

//----------------------------------------------------------------------------//
//OFFICIERS
$LNG['of_recruit']							= 'Recruter';
$LNG['of_max_lvl']							= 'Niveau Max.';
$LNG['of_offi']								= 'Officiers';
$LNG['of_lvl']								= 'Niveau';
$LNG['of_dm_trade']							= '%s - Magasin';
$LNG['of_dm_extras']						= 'Bonus temporaires';
$LNG['of_section_toggle']				= 'Replier ou déplier';
$LNG['of_dm_duration']						= 'Durée';
$LNG['of_module_on']						= 'Actif';
$LNG['of_module_off']						= 'Désactivé · visible par le staff uniquement';
$LNG['of_module_off_short']				= 'Désactivé';
$LNG['staff_module_off_hint']			= 'Désactivé pour les joueurs : visible par le staff uniquement';
$LNG['staff_page_module_off']			= 'Visible staff uniquement · cette page est désactivée : les joueurs ne peuvent pas l’ouvrir.';
$LNG['of_still']							= 'encore';
$LNG['of_active']							= 'actif';
$LNG['of_special_classes']					= 'Classe active';
$LNG['of_abilities_title']					= 'Capacités de classe';
$LNG['of_abilities_subtitle']				= 'Une capacité par groupe (verrouille les deux autres) · 5 niveaux (100 à 500 MN).';
$LNG['of_ability_group']					= 'Groupe';
$LNG['of_ability_group_rule']				= '1 choix parmi 3 — verrouille les 2 autres';
$LNG['of_ability_to_choose']				= 'À choisir';
$LNG['of_ability_chosen']					= 'Choisie';
$LNG['of_ability_choose']					= 'Choisir';
$LNG['of_ability_choose_confirm']			= 'Choisir « %s » ? Ce choix est définitif et verrouillera %s.';
$LNG['of_ability_choose_confirm_group']		= 'Oh ! Tu veux %s, la %s ? Réfléchis bien avant de choisir !';
$LNG['of_ability_choose_confirm_and']		= ' et ';
$LNG['of_ability_upgrade']					= 'Améliorer';
$LNG['of_ability_locked']					= 'Verrouillée';
$LNG['of_ability_locked_hint']				= 'Verrouillé par votre choix';
$LNG['lm_classes']							= 'Classes';
$LNG['of_rule_choice_key']					= '1 parmi 3';
$LNG['of_rule_choice']						= 'une seule capacité par groupe : votre choix verrouille les deux autres';
$LNG['of_rule_cost_key']					= 'Coût linéaire';
$LNG['of_rule_major_key']					= 'Paliers majeurs';
$LNG['of_rule_major']						= 'niveaux 3 et 5 : +1 planète (Architecte), +1 expédition (Explorateur) ; un vaisseau MN par niveau (Savant Fou)';
$LNG['of_ladder_label']						= 'Coût de chaque niveau';
$LNG['of_progress']							= 'Progression';
$LNG['of_milestone_planet']					= '+1 planète';
$LNG['of_milestone_expedition']				= '+1 slot expédition';
$LNG['of_milestone_expedition_short']		= '+1 slot expédition';
$LNG['of_per_level']						= 'Par niveau';
$LNG['of_milestones_label']					= 'Paliers';
$LNG['of_ability_extra']					= array(
	659 => array('-10 % Consommation de deutérium'),
	663 => array('-15 % Frais et coût MN au Marchand'),
	665 => array('+15 Cases par planète'),
	666 => array('+2 cases / niv. de Base lunaire', 'Tout constructible sur les lunes', '+1 vaisseau MN débloqué'),
);
$LNG['of_classes_empty']					= 'Aucune capacité de classe n’est disponible pour le moment.';
$LNG['of_wallet_title']						= 'Matière Noire et Boîte aux Lettres';
$LNG['of_wallet_balance']					= 'Votre Matière Noire';
$LNG['of_mail_daily']						= 'À 23 h, le facteur apporte';
$LNG['of_mail_gauge']						= 'Jauge du niveau suivant';
$LNG['of_mail_progress']					= 'MN gardées aux relevés de 23 h : jauge pleine, niveau suivant.';
$LNG['of_mail_none']						= 'Construisez la Boîte aux Lettres sur votre planète mère : chaque soir à 23 h, votre Matière Noire est portée à 100 par niveau.';
$LNG['of_tree_title']						= 'Arbre des officiers';
$LNG['of_tree_subtitle']					= 'Deux branches, un seul sommet.';
$LNG['of_branch_economy']					= 'Économie';
$LNG['of_branch_military']					= 'Militaire';
$LNG['of_tier']								= 'Palier';
$LNG['of_tier_apex']						= 'Sommet';
$LNG['of_others']							= 'Autres officiers';
$LNG['of_exclusive_with']					= 'Exclusif avec';
$LNG['of_locked_by']						= 'Verrouillé par';
$LNG['of_reqs_missing']						= 'Prérequis manquants';
$LNG['of_infinite_title']					= 'Officiers infinis';
$LNG['of_infinite_subtitle']				= 'Sans niveau maximum.';
$LNG['of_infinite_gate']					= 'Prérequis';
$LNG['of_or']								= 'OU';
$LNG['of_infinite_levels']					= 'Niveaux cumulés';
$LNG['of_infinite_price']					= 'Prix partagé';

//----------------------------------------------------------------------------//
//TRADER

$LNG['tr_not_enought']						= 'Vous ne possédez pas assez de %s.';
$LNG['tr_exchange_done']					= 'Échange réussi';
$LNG['tr_exchange_error']					= 'Le montant des ressources est erronés ou sont insuffisantes';
$LNG['tr_call_trader_submit']				= 'Appeler un Marchand';
$LNG['tr_exchange']							= 'Échanger';
$LNG['tr_trader_margin']					= 'Dont frais du marchand :';
$LNG['tr_trade_dm_cost']					= 'Coût de l\'échange : %s %s';
$LNG['tr_max_long']						= 'Le maximum que vos ressources permettent d\'acheter';
$LNG['tr_trader_preview']					= 'Il vous faut %s %s pour valider l\'échange.';
$LNG['tr_pick_resource']					= 'Choisissez la ressource que vous vendez.';
$LNG['tr_card_for']						= 'Contre %s et %s';
$LNG['tr_stock']							= 'Sur la planète';
$LNG['tr_you_get']							= 'Vous recevez';
$LNG['tr_you_pay']							= 'Vous payez';
$LNG['tr_change_resource']					= 'Changer de ressource';

//----------------------------------------------------------------------------//
//TECHTREE
$LNG['tt_requirements']						= 'Prérequis';
$LNG['tt_effects']							= 'Effets';
$LNG['tt_lvl']								= 'niveau ';
$LNG['tt_or']								= 'ou';

//----------------------------------------------------------------------------//
//INFOS
$LNG['in_jump_gate_no_target']				= 'Cette cible n\est pas disponible a travers le portail.';
$LNG['in_jump_gate_done']					= 'La porte de sauts vient d\'être utilisée, le prochain saut pourra être effectué dans : %s';
$LNG['in_jump_gate_error_data']				= 'Erreur, données pour le saut incorrectes !';
$LNG['in_jump_gate_not_ready_target']		= 'La porte de sauts n\'est pas prête sur la lune d\'arrivée, elle sera prête dans ';
$LNG['in_jump_gate_doesnt_have_one']		= 'Vous n\'avez pas de porte de sauts sur la lune !';
$LNG['in_jump_gate_already_used']			= 'La porte de sauts a été utilisé, temps pour recharger son énergie : ';
$LNG['in_jump_gate_available']				= 'disponible';
$LNG['in_rf_again']    						= 'Rapidfire contre';
$LNG['in_rf_from']     						= 'Rapidfire depuis';
$LNG['in_level']       						= 'Niveau';
$LNG['in_storage'] 							= 'Stockage';
$LNG['in_prod_p_hour'] 						= 'production/heure';
$LNG['in_difference']  						= 'Différence';
$LNG['in_range']       						= 'Plage du capteur';
$LNG['in_title_head']  						= 'Information de';
$LNG['in_name']        						= 'Nom';
$LNG['in_struct_pt']   						= 'Intégrité structurelle';
$LNG['in_shield_pt']   						= 'Force du bouclier';
$LNG['in_attack_pt']   						= 'Force d\'attaque';
$LNG['in_capacity']    						= 'Capacité de chargement';
$LNG['in_units']       						= 'unités';
$LNG['in_base_speed'] 						= 'Vitesse de base';
$LNG['in_consumption'] 						= 'Utilisation de carburant (Deutérium)';
$LNG['in_jump_gate_start_moon']				= 'Lune de départ';
$LNG['in_jump_gate_finish_moon']			= 'Lune d\'arrivée';
$LNG['in_jump_gate_select_ships']			= 'Utiliser Porte de sauts: nombre de vaisseaux';
$LNG['in_jump_gate_wait_time']				= 'Prochaine utilisation possible dans : ';
$LNG['in_jump_gate_jump']					= 'Sauter';
$LNG['in_destroy']     						= 'Détruire :';
$LNG['in_needed']      						= 'Requière';
$LNG['in_dest_durati'] 						= 'Temps de destruction';
$LNG['in_missilestype']   					= 'Type de Missiles';
$LNG['in_missilesamount']    				= 'Montant de missiles disponibles';
$LNG['in_engine'] 							= 'Moteur';
$LNG['in_bonus'] 							= 'Bonus:';

//----------------------------------------------------------------------------//
//MESSAGES
$LNG['mg_type'][0]    						= 'Contre-espionnage';
$LNG['mg_type'][1]    						= 'Messages de joueurs';
$LNG['mg_type'][2]   						= 'Messages d\'alliance';
$LNG['mg_type'][3]    						= 'Rapports de combat';
$LNG['mg_type'][4]    						= 'Messages du système';
$LNG['mg_type'][5]    						= 'Flottes';
$LNG['mg_type'][15]   						= 'Rapports d\'expédition';
$LNG['mg_type'][50]							= 'Nouvelles du jeu';
$LNG['mg_type'][99]   						= 'Rapports de construction';
$LNG['mg_type'][100]						= 'Tous les messages';
$LNG['mg_type'][999]						= 'Boîte d\'envoi';
$LNG['mg_no_subject']						= 'Pas de sujet';
$LNG['mg_no_text']							= 'Aucun texte fourni';
$LNG['mg_msg_sended']						= 'Message envoyé !';
$LNG['mg_delete_marked']					= 'Supprimer le(s) message(s) sélectionné(s)';
$LNG['mg_clear_outbox'] = 'Vider la boîte d’envoi';
$LNG['mg_delete_type_all']					= 'Supprimer tous les messages de ce type';
$LNG['mg_delete_unmarked']					= 'Supprimer tous les messages non sélectionnés';
$LNG['mg_delete_all']						= 'Supprimer tous les messages';
$LNG['mg_show_only_header_spy_reports']		= 'Montrer seulement une partie des rapports d\'espionnage';
$LNG['mg_action']							= 'Action';
$LNG['mg_date']								= 'Date';
$LNG['mg_from']								= 'depuis';
$LNG['mg_to']								= 'vers';
$LNG['mg_subject']							= 'Sujet';
$LNG['mg_message_title']					= 'Messages';
$LNG['mg_message_type']						= 'Type de message';
$LNG['mg_total']							= 'Total';
$LNG['mg_game_operators']					= 'Opérateurs de jeu';
$LNG['mg_error']							= 'Destinataire introuvable !';
$LNG['mg_overview']							= 'Nouvelles Administration';
$LNG['mg_send_new']							= 'Écrire un message';
$LNG['mg_send_to']							= 'Destinataire';
$LNG['mg_message']							= 'Message';
$LNG['mg_characters']						= 'Caractères';
$LNG['mg_send']								= 'Envoyer';
$LNG['mg_game_message']						= 'Message du jeu';
$LNG['mg_message_send']						= 'Message envoyé !';
$LNG['mg_empty_text']						= 'Entrer un texte';
$LNG['mg_answer_to']						= 'Répondre à:';
$LNG['mg_write_mail_to_ops']				= 'Rédiger un e-mail à';
$LNG['mg_page']								= 'Page';
$LNG['mg_read_marked']						= 'Marquer les messages sélectionnés comme lus';
$LNG['mg_read_type_all']					= 'Tous les messages de ce type comme lus';
$LNG['mg_read_all']							= 'Marquer tous les messages comme lus';
$LNG['mg_confirm']							= 'Confirmer';
$LNG['mg_receiver_block_pm']				= 'Le destinataire block la réception de message privé...';
$LNG['mg_no_messages']						= 'Aucun message';
$LNG['mg_fleet_kind'][0]					= 'Tous';
$LNG['mg_fleet_kind'][1]					= 'Retours';
$LNG['mg_fleet_kind'][2]					= 'Transports reçus';
$LNG['mg_fleet_kind'][3]					= 'Recyclage';
$LNG['mg_fleet_kind'][4]					= 'Stationnement';
$LNG['mg_fleet_kind'][5]					= 'Transports internes';
$LNG['mg_fleet_kind'][6]					= 'Transports envoyés';


//----------------------------------------------------------------------------//
//ALLIANCE

$LNG['al_not_exists']                       = 'L\'alliance n\'existe pas.';
$LNG['al_newname_specialchar']				= 'L\'alliance et le TAG doivent être écrits avec des caractères alphanumériques, mot, _, -,.!';
$LNG['al_description_message'] 				= 'Message de description de l\'Alliance';
$LNG['al_web_text']							= 'Site Web de l\'Alliance';
$LNG['al_request'] 							= 'Candidature';
$LNG['al_click_to_send_request'] 			= 'Cliquer ici pour envoyer votre candidature à l\'Alliance';
$LNG['al_tag_required'] 					= 'Tag Alliance manquant.';
$LNG['al_name_required'] 					= 'Nom d\'alliance manquant.';
$LNG['al_tag_taken'] = 'Le tag %s est déjà utilisé.';
$LNG['al_already_exists'] 					= 'L\'Alliance %s existe déjà.';
$LNG['al_created'] 							= 'L\'Alliance %s a été créée !';
$LNG['al_continue'] 						= 'continuer';
$LNG['al_alliance_closed'] 					= 'Cette Alliance n\'accepte pas de nouveaux membres.';
$LNG['al_alliance_full']					= 'Cette alliance est complète : %d membres maximum.';
$LNG['al_request_confirmation_message']		= 'Message envoyé. Vous allez recevoir un message vous signalant si vous êtes accepté ou non.';
$LNG['al_default_request_text']				= 'Le fondateur de l\'Alliance n\'a pas créé de texte de candidature type ou n\'a pas d\'exigences particulières.';
$LNG['al_write_request'] 					= 'Rédiger une candidature à l\'Alliance %s';
$LNG['al_request_deleted'] 					= 'Vous avez supprimé la candidature. <br> Vous pouvez créer votre Alliance ou en rejoindre une autre.';
$LNG['al_request_wait_message'] 			= 'Vous avez déjà envoyé une candidature à l\'Alliance %s.';
$LNG['al_delete_request'] 					= 'Supprimer la candidature';
$LNG['al_cancel_request']					= 'Annuler ma candidature';
$LNG['al_cancel_request_confirm']			= 'Souhaitez-vous vraiment annuler votre candidature à l\'Alliance %s ?';
$LNG['al_unknown_alliance']					= 'inconnue';
$LNG['al_founder_cant_leave_alliance'] 		= 'Le fondateur ne peut abandonner l\'Alliance.';
$LNG['al_leave_sucess'] 					= 'Vous avez quitté l\'Alliance %s avec succès.';
$LNG['al_do_you_really_want_to_go_out'] 	= 'Souhaitez-vous vraiment quitter l\'Alliance %s ?';
$LNG['al_go_out_yes'] 						= 'Oui';
$LNG['al_go_out_no'] 						= 'Non';
$LNG['al_close_ally'] 						= 'Souhaitez-vous réellement dissoudre l\'Alliance ?';
$LNG['al_kick_player']						= 'Voulez-vous vraiment supprimer le joueur %s de l\'Alliance ?';
$LNG['al_circular_sended'] 					= 'Un message global a été envoyé, les joueurs suivants le recevront :';
$LNG['al_all_players'] 						= 'Tous les joueurs';
$LNG['al_no_ranks_defined'] 				= 'Pas de rang défini.';
$LNG['al_request_text']						= 'Texte de candidature';
$LNG['al_inside_text']						= 'Texte interne';
$LNG['al_outside_text']						= 'Texte externe';
$LNG['al_transfer_alliance']				= 'Transférer la direction de l\'Alliance';
$LNG['al_disolve_alliance']					= 'Dissoudre l\'Alliance';
$LNG['al_founder_rank_text']				= 'Fondateur';
$LNG['al_new_member_rank_text']				= 'Nouveau membre';
$LNG['al_acept_request']					= 'Accepter';
$LNG['al_you_was_acceted']					= 'Vous êtes accepté au sein de ';
$LNG['al_hi_the_alliance']					= 'Bonjour !<br>L\'alliance <b>';
$LNG['al_has_accepted']						= '</b> a accepté votre candidature !<br>Message des fondateurs : <br>';
$LNG['al_decline_request']					= 'Rejeter';
$LNG['al_you_was_declined']					= 'Vous n\'avez pas été accepté dans ';
$LNG['al_has_declined']						= '</b> a rejeté votre candidature !<br>Message des fondateurs : <br>';
$LNG['al_no_requests']						= 'Pas de requêtes';
$LNG['al_request_from']						= 'Candidature de "%s"';
$LNG['al_no_request_pending']				= 'Il y a %d candidature(s)';
$LNG['al_name']								= 'Nom';
$LNG['al_new_name']							= 'Nouveau nom (3-30 Caractères) :';
$LNG['al_tag']								= 'Tag';
$LNG['al_new_tag']							= 'Nouveau tag (3-8 Caractères) :';
$LNG['al_user_list']						= 'Liste des membres';
$LNG['al_users_list']						= 'liste de membres (joueurs: %d)';
$LNG['al_manage_alliance']					= 'Gérer l\'Alliance';
$LNG['al_send_circular_message']			= 'envoyer un message global';
$LNG['al_circular_front_text']				= 'Le joueur %s écrit ce qui suit:';
$LNG['al_new_requests']						= '%d nouvelle(s) requête(s)';
$LNG['al_goto_chat']						= 'Rejoindre le Chat de l\'Alliance';
$LNG['al_save']								= 'Sauvegarder';
$LNG['al_dlte']								= 'Supprimer';
$LNG['al_rank_name']						= 'Nom rang';
$LNG['al_ok']								= 'OK';
$LNG['al_num']								= 'ID';
$LNG['al_member']							= 'Nom';
$LNG['al_request_from_user']				= 'Candidature du joueur';
$LNG['al_request_register_time']            = 'Inscrit à';
$LNG['al_request_last_onlinetime']          = 'Dernière Activité';
$LNG['al_message']							= 'Message';
$LNG['al_position']							= 'Rang';
$LNG['al_points']							= 'Points';
$LNG['al_coords']							= 'Coords';
$LNG['al_member_since']						= 'a joint';
$LNG['al_estate']							= 'En ligne';
$LNG['al_back']								= 'Retour';
$LNG['al_actions']							= 'Actions';
$LNG['al_sensitive_actions']				= 'Actions sensibles';
$LNG['al_change_title']						= 'Changer';
$LNG['al_the_alliance']						= 'de l\'alliance ';
$LNG['al_change_submit']					= 'Changer';
$LNG['al_reply_to_request']					= 'Réponse à la candidature';
$LNG['al_reason']							= 'Raison';
$LNG['al_characters']						= 'caractères';
$LNG['al_request_list']						= 'Liste des requêtes';
$LNG['al_candidate']						= 'Nom';
$LNG['al_request_date']						= 'Date';
$LNG['al_transfer_alliance']				= 'Transférer la direction de l\'Alliance';
$LNG['al_transfer_to']						= 'Nouveau dirigeant';
$LNG['al_transfer_submit']					= 'Transférer la direction';
$LNG['al_ally_information']					= 'Information sur l\'Alliance';
$LNG['al_ally_info_tag']					= 'Tag';
$LNG['al_ally_info_name']					= 'Nom';
$LNG['al_ally_info_members']				= 'Membres';
$LNG['al_your_request_title']				= 'Votre candidature';
$LNG['al_applyform_send']					= 'Envoyer';
$LNG['al_applyform_reload']					= 'Recharger';
$LNG['al_apply_not_exists']					= 'La candidature n\'existe pas.';
$LNG['al_circular_send_ciruclar']			= 'Envoyer un message global';
$LNG['al_circular_alliance']                = 'Alliance ';
$LNG['al_receiver']							= 'Bénéficiaire';
$LNG['al_circular_send_submit']				= 'Envoyer';
$LNG['al_circular_reset']					= 'Revenir';
$LNG['al_alliance']							= 'Alliances ';
$LNG['al_alliance_make']					= 'Fonder votre propre Alliance';
$LNG['al_alliance_search']					= 'Chercher une Alliance';
$LNG['al_your_ally']						= 'Votre Alliance';
$LNG['al_rank']								= 'Rang';
$LNG['al_web_site']							= 'Accueil';
$LNG['al_inside_section']					= 'Zone interne';
$LNG['al_make_alliance']					= 'Fonder une alliance';
$LNG['al_make_ally_tag_required']			= 'Tag Alliance (3-7 caractères)';
$LNG['al_make_ally_name_required']			= 'Nom de l\'Alliance (3-25 caractères)';
$LNG['al_tag_length']						= 'Le tag de l\'alliance doit contenir entre %d et %d caractères.';
$LNG['al_name_length']						= 'Le nom de l\'alliance doit contenir entre %d et %d caractères.';
$LNG['al_make_submit']						= 'Fonder';
$LNG['al_find_alliances']					= 'Chercher l\'Alliance';
$LNG['al_find_text']						= 'Chercher';
$LNG['al_find_no_alliances']				= 'Aucune alliance trouvée !';
$LNG['al_find_submit']						= 'Chercher';
$LNG['al_manage_ranks']						= 'Gérer les rangs';
$LNG['al_manage_members']					= 'Gérer les membres';
$LNG['al_manage_change_tag']				= 'Modifier le tag de l\'Alliance';
$LNG['al_manage_change_name']				= 'Modifier le nom de l\'Alliance';
$LNG['al_set_max_members']					= 'Nombre maximum de membres';
$LNG['al_manage_request_min_points']        = 'Minimum de Points';
$LNG['al_texts']							= 'Gestion des textes';
$LNG['al_manage_options']					= 'Options';
$LNG['al_manage_image']						= 'Logo Alliance';
$LNG['al_manage_requests']					= 'Candidatures';
$LNG['al_manage_diplo']                    	= 'Gérer la diplomatie';
$LNG['al_requests_not_allowed']				= 'Alliance fermée';
$LNG['al_requests_allowed']					= 'Alliance ouverte';
$LNG['al_requests_min_points']              = ' %s points';
$LNG['al_manage_founder_rank']				= 'Nom du rang du fondateur';
$LNG['al_configura_ranks']					= 'Configurer mes droits';
$LNG['al_create_new_rank']					= 'Créer un nouveau rang';
$LNG['al_create']							= 'Créer';
$LNG['al_legend']							= 'Description des droits';
$LNG['al_legend_disolve_alliance']			= 'Dissoudre l\'Alliance';
$LNG['al_legend_kick_users']				= 'Supprimer un utilisateur';
$LNG['al_legend_see_requests']				= 'Afficher les candidatures';
$LNG['al_legend_see_users_list']			= 'Afficher la liste des membres';
$LNG['al_legend_check_requests']			= 'Traiter les candidatures';
$LNG['al_legend_admin_alliance']			= 'Gérer l\'Alliance';
$LNG['al_legend_see_connected_users']		= 'Montrer le statut online dans la liste des membres';
$LNG['al_legend_create_circular']			= 'Ecrire un message global';
$LNG['al_legend_right_hand']				= 'Bras droit (nécessaire pour transférer le rang de fondateur)';
$LNG['al_requests']							= 'Requêtes';
$LNG['al_circular_message']					= 'Message global';
$LNG['al_leave_alliance']					= 'Quitter l\'Alliance';
$LNG['al_unitsshut']    					= 'Unités détruites';
$LNG['al_unitsloos']    					= 'Unités perdues';
$LNG['al_tfmetall']     					= 'Débris de métal';
$LNG['al_tfkristall']   					= 'Débris de Cristal';
$LNG['al_view_stats']						= 'Publier les records de combat ?';
$LNG['al_view_diplo']                      	= 'Publier la diplomatie ?';
$LNG['al_view_events']						= 'Affichage des événements';
$LNG['al_memberlist_min']					= 'min';
$LNG['al_memberlist_on']					= 'En ligne';
$LNG['al_memberlist_off']					= 'Hors ligne';
$LNG['al_diplo']                            = 'Diplomatie';
$LNG['al_no_diplo']							= '-';
$LNG['al_events']							= 'Evénements';
$LNG['al_no_events']						= 'Il n\'y a aucun événement pour le moment.';
$LNG['al_diplo_level'][1]                   = 'Wing';
$LNG['al_diplo_level'][2]                   = 'Alliance';
$LNG['al_diplo_level'][3]                   = 'Pacte commercial';
$LNG['al_diplo_level'][4]                   = 'Pacte de non-agression';
$LNG['al_diplo_level'][5]                   = 'Guerre';
$LNG['al_diplo_level'][6]					= 'Alliance secrète';
$LNG['al_diplo_no_entry']                   = '- Pas de pactes existants -';
$LNG['al_diplo_no_accept']                  = '- Pas de requête disponible -';
$LNG['al_diplo_accept']                    	= 'Requêtes entrantes';
$LNG['al_diplo_exists']						= 'Il existe déjà une relation diplomatique, acceptée ou en attente, avec l\'alliance « %s » !';
$LNG['al_diplo_accept_send']                = 'Requêtes sortantes';
$LNG['al_diplo_create']                    	= 'Créer un nouveau pacte.';
$LNG['al_diplo_request']                    = 'Demande diplomatique';
$LNG['al_diplo_war_sent'] = 'Déclaration de guerre envoyée.';
$LNG['al_diplo_create_done']                = 'Pacte créé avec succès.';
$LNG['al_diplo_ally']                       = 'Alliance ';
$LNG['al_diplo_level_des']                  = 'Arche d\'Alliance';
$LNG['al_diplo_text']                       = 'Message';
$LNG['al_diplo_accept_yes']                	= 'Pacte signé.';
$LNG['al_diplo_accept_yes_mes']            	= 'Le pacte de %s a été créé entre les alliances %s et %s !';
$LNG['al_diplo_accept_yes_confirm']			= 'Acceptez-vous vraiment la demande de pacte ?';
$LNG['al_diplo_accept_no']                  = 'Pacte rejeté.';
$LNG['al_diplo_accept_no_mes']              = 'Le pacte de %s entre l\'Alliance %s et %s a été rejeté !';
$LNG['al_diplo_accept_no_confirm']			= 'Déclinez-vous vraiment la demande de pacte ? ';
$LNG['al_diplo_delete']                    	= 'Abolir le pacte.';
$LNG['al_diplo_delete_mes']                	= 'Le pacte de %s entre les alliances %s et %s  a été levé !';
$LNG['al_diplo_confirm_delete']           	= 'Souhaitez-vous vraiment supprimer le pacte ?';
$LNG['al_diplo_ground']                    	= 'Raison :';
$LNG['al_diplo_ask']                        = 'Proposition de pacte';
$LNG['al_diplo_ask_mes'] = '%2$s propose à %3$s le pacte suivant : %1$s.<br>Motif : %4$s';
$LNG['al_diplo_war']                        = 'Déclaration de guerre';
$LNG['al_diplo_war_mes'] = 'L’alliance %1$s déclare la guerre à l’alliance %2$s.<br>Motif : %4$s<br><br>Pour plus d’informations, consultez le <a href="index.php?page=rules" target="_blank">règlement</a>.';
$LNG['al_diplo_head']						= 'Gestion de la diplomatie';
$LNG['al_diplo_same_alliance']				= 'Vous ne pouvez pas faire un pacte avec votre propre Alliance!';
$LNG['al_diplo_no_alliance']				= 'Il n\'y a pas d\'alliance avec le nom de %s!';
$LNG['al_diplo_info']						= '<p>Gérez ici les accords de votre alliance : pactes en cours, demandes reçues et demandes envoyées.</p>';
$LNG['al_leave_ally']						= 'Souhaitez-vous réellement quitter l\'Alliance ?';
$LNG['al_default_leader_name']				= 'Fondateur';
$LNG['al_default_member_rank']				= 'Membre';
$LNG['al_default_leader_rank']				= 'Bras droit';
$LNG['al_rank_name']						= 'Nom';
$LNG['al_rank_desc']['MEMBERLIST']			= 'Peut voir les membres';
$LNG['al_rank_desc']['ONLINESTATE']			= 'Peut voir qui est en ligne';
$LNG['al_rank_desc']['TRANSFER']			= 'Peut recevoir le rang de fondateur';
$LNG['al_rank_desc']['SEEAPPLY']			= 'Peut afficher les candidatures';
$LNG['al_rank_desc']['MANAGEAPPLY']			= 'Peut traiter les candidatures';
$LNG['al_rank_desc']['ROUNDMAIL']			= 'Peut envoyer message global';
$LNG['al_rank_desc']['ADMIN']				= 'Peut modifier l\'Alliance';
$LNG['al_rank_desc']['KICK']				= 'Peut supprimer des membres';
$LNG['al_rank_desc']['DIPLOMATIC']			= 'Peut gérer la diplomatie';
$LNG['al_rank_desc']['RANKS']				= 'Peut configurer les rangs';
$LNG['al_rank_desc']['MANAGEUSERS']			= 'Peut gérer les membres';
$LNG['al_rank_desc']['EVENTS']			= 'Peut voir les événements';
$LNG['al_invalid_rank_name']				= 'Le nom d\'un rang ne peut contenir que des lettres, des chiffres, des espaces et les signes _ - . !';
$LNG['al_make_ally_insufficient_points']	= 'Vous n\'avez pas assez de points pour créer une alliance.<br>Il est requis %s points, vous avez %s points.';
// S20 alliance pages and BBCode editor
$LNG['bb_image_refused']					= 'Image refusée';
$LNG['al_nav_overview']						= 'Vue d\'ensemble';
$LNG['al_nav_members']						= 'Membres';
$LNG['al_nav_ranks']						= 'Rangs & droits';
$LNG['al_nav_applies']						= 'Candidatures';
$LNG['al_nav_diplomacy']					= 'Diplomatie';
$LNG['al_home_rank']						= 'Votre rang';
$LNG['al_home_presentation']				= 'Présentation';
$LNG['al_home_no_internal']					= 'Aucun texte interne pour le moment.';
$LNG['al_info_apply']						= 'Postuler';
$LNG['al_info_min_points']					= 'Points minimum requis pour postuler :';
$LNG['al_choice_create_text']				= 'Fondez votre alliance, choisissez son tag et recrutez vos alliés.';
$LNG['al_choice_search_text']				= 'Trouvez une alliance existante et envoyez votre candidature.';
$LNG['al_search_results']					= 'Résultats';
$LNG['al_kick_title']						= 'Exclure de l\'alliance';
$LNG['al_diplo_new']						= 'Nouveau';
$LNG['al_transfer_hint']					= 'Seuls les membres dont le rang peut recevoir le rang de fondateur apparaissent ici. Vous deviendrez simple membre.';
$LNG['al_transfer_nobody']					= 'Aucun membre ne peut recevoir la direction : donnez d\'abord à un rang le droit « Peut recevoir le rang de fondateur ».';
$LNG['al_options_identity']					= 'Identité';
$LNG['al_options_public']					= 'Profil public';
$LNG['al_options_current']					= 'actuellement';
$LNG['al_options_max']						= 'maximum';
$LNG['al_text_hint_external']				= 'Visible par tous les joueurs sur la fiche de l\'alliance.';
$LNG['al_text_hint_internal']				= 'Visible uniquement par les membres, sur la page de l\'alliance.';
$LNG['al_text_hint_apply']					= 'Pré-rempli dans le formulaire des joueurs qui postulent.';
$LNG['al_saved_notice']						= 'Modifications enregistrées.';
$LNG['al_image_refused_notice']				= 'Image refusée : utilisez un lien HTTPS direct (.png, .jpg, .webp, .gif) depuis un hébergeur autorisé. Le logo précédent est conservé.';
$LNG['al_bb_toolbar']						= 'Mise en forme';
$LNG['al_bb_bold']							= 'Gras';
$LNG['al_bb_italic']						= 'Italique';
$LNG['al_bb_underline']						= 'Souligné';
$LNG['al_bb_strike']						= 'Barré';
$LNG['al_bb_heading']						= 'Titre';
$LNG['al_bb_center']						= 'Centrer';
$LNG['al_bb_color']							= 'Couleur';
$LNG['al_bb_quote']							= 'Citation';
$LNG['al_bb_list']							= 'Liste';
$LNG['al_bb_link']							= 'Lien';
$LNG['al_bb_image'] = 'Image ou vidéo';
$LNG['al_bb_preview']						= 'Aperçu';
$LNG['al_bb_edit']							= 'Édition';
$LNG['al_bb_preview_empty']					= 'Rien à afficher pour le moment.';
$LNG['al_bb_insert']						= 'Insérer';
$LNG['al_bb_cancel']						= 'Annuler';
$LNG['al_bb_link_url']						= 'Adresse du lien';
$LNG['al_bb_link_text']						= 'Texte affiché (facultatif)';
$LNG['al_bb_image_url']						= 'Adresse directe de l’image ou du MP4';
$LNG['al_bb_image_rule']					= 'Lien HTTPS direct (.png, .jpg, .webp, .gif) depuis un hébergeur autorisé :';
$LNG['al_bb_media_rule'] = 'Image ou vidéo MP4 en HTTPS, depuis un hébergeur autorisé.';
$LNG['al_bb_bad_image']						= 'Média refusé : lien HTTPS direct (.png, .jpg, .webp, .gif, .mp4) depuis un hébergeur autorisé uniquement.';
$LNG['al_bb_bad_link']						= 'Lien refusé : adresse http:// ou https:// uniquement.';

//----------------------------------------------------------------------------//
//BUDDY
$LNG['bu_request_exists']					= 'Il y a déjà une candidature pour ce joueur !';
$LNG['bu_cannot_request_yourself']			= 'Vous ne pouvez pas vous rajouter à votre liste d\'amis';
$LNG['bu_request_message']					= 'Demande d\'ami';
$LNG['bu_player']							= 'Joueur';
$LNG['bu_request_text']						= 'Message';
$LNG['bu_characters']						= 'caractères';
$LNG['bu_back']								= 'Retour';
$LNG['bu_send']								= 'Envoyer';
$LNG['bu_cancel_request']					= 'Annuler la requête';
$LNG['bu_accept']							= 'Accepter';
$LNG['bu_decline']							= 'Rejeter';
$LNG['bu_connected']						= 'Connecté';
$LNG['bu_minutes']							= ' min';
$LNG['bu_online']							= 'En ligne';
$LNG['bu_disconnected']						= 'Hors ligne';
$LNG['bu_buddy_list']						= 'Liste d\'amis';
$LNG['bu_requests']							= 'Candidatures';
$LNG['bu_alliance']							= 'Alliance';
$LNG['bu_coords']							= 'Coordonnées';
$LNG['bu_text']								= 'Texte';
$LNG['bu_action']							= 'Action';
$LNG['bu_my_requests']						= 'Mes requêtes';
$LNG['bu_partners']							= 'Amis';
$LNG['bu_delete']							= 'Supprimer';
$LNG['bu_no_request']						= 'Pas de requête !';
$LNG['bu_no_buddys']						= 'Aucun ami actuellement !';
$LNG['bu_request_send']						= 'Requête envoyée !';
$LNG['bu_new_request_title']				= 'Nouvelle demande d\'ami!';
$LNG['bu_new_request_body']					= 'Bonjour %s,<br>%s a envoyé une demande d\'ami!';
$LNG['bu_accepted_request_title']			= 'Accepter l\'invitation d\'un ami!';
$LNG['bu_accepted_request_body']			= 'Bonjour %s,<br>%s a accepté votre demande d\'ami!';
$LNG['bu_rejected_request_title']			= 'Ami demande refusée!';
$LNG['bu_rejected_request_body']			= 'Bonjour %s,<br>%s a refusé votre demande d\'amitié!';
$LNG['bu_search_title']							= 'Chercher un joueur';
$LNG['bu_search_is_friend']						= 'Ami';
$LNG['bu_search_pending']						= 'Demande en cours';
$LNG['bu_search_none']							= 'Aucun joueur trouvé';

//----------------------------------------------------------------------------//
//NOTES
$LNG['nt_important']						= 'Important';
$LNG['nt_normal']							= 'Normal';
$LNG['nt_unimportant']						= 'Non important';
$LNG['nt_create_note']						= 'Créer une note';
$LNG['nt_you_dont_have_notes']				= 'Pas de notes disponibles';
$LNG['nt_notes']							= 'Notes';
$LNG['nt_create_new_note']					= 'Créer une nouvelle note';
$LNG['nt_edit_note']						= 'Editer Note';
$LNG['nt_date_note']						= 'Date';
$LNG['nt_subject_note']						= 'Sujet';
$LNG['nt_size_note']						= 'Taille';
$LNG['nt_dlte_note']						= 'Supprimer';
$LNG['nt_priority']							= 'Priorité';
$LNG['nt_note']								= 'Remarque';
$LNG['nt_characters']						= 'caractères';
$LNG['nt_back']								= 'Retour';
$LNG['nt_reset']							= 'Reset';
$LNG['nt_save']								= 'Sauvegarder';
$LNG['nt_no_title']							= 'Sans titre';
$LNG['nt_no_text']							= 'Pas de texte';

//----------------------------------------------------------------------------//
//STATISTICS
$LNG['st_player']							= 'Joueur';
$LNG['st_alliance']							= 'Alliance';
$LNG['st_points']							= 'Points';
$LNG['st_fleets']							= 'Flotte';
$LNG['st_researh']							= 'Recherche';
$LNG['st_buildings']						= 'Bâtiments';
$LNG['st_defenses']							= 'Défense';
$LNG['st_position']							= 'Rang';
$LNG['st_members']							= 'Membre';
$LNG['st_per_member']						= 'Par membre';
$LNG['st_role_corsair'] = 'Corsaire';
$LNG['st_role_admin'] = 'Admin';
$LNG['st_role_staff'] = 'Staff';
$LNG['st_players_tab'] = 'Joueurs';
$LNG['st_alliances_tab'] = 'Alliances';
$LNG['st_draw_date'] = 'Tirage du %s';
$LNG['st_draw_minimum'] = 'Dès %s pts';
$LNG['st_over_day'] = 'Sur 24 h';
$LNG['st_stable'] = 'Rang stable';
$LNG['st_place'] = '%s place';
$LNG['st_places'] = '%s places';
$LNG['st_change_points'] = '%s points';
$LNG['st_statistics']						= 'Statistiques';
$LNG['st_updated']							= 'Mis à jour';
$LNG['st_show']								= 'afficher';
$LNG['st_per']								= 'par';
$LNG['st_in_the_positions']					= 'dans les rangs';
$LNG['st_write_message']					= 'Message privé';

//----------------------------------------------------------------------------//
//SEARCH
$LNG['sh_tag']								= 'Tag';
$LNG['sh_name']								= 'Nom';
$LNG['sh_members']							= 'Membre';
$LNG['sh_points']							= 'Points';
$LNG['sh_search_in_the_universe']			= 'Chercher dans l\'Univers';
$LNG['sh_player_name']						= 'Nom de joueur';
$LNG['sh_planet_name']						= 'Nom de planète';
$LNG['sh_alliance_tag']						= 'Tag d\'une Alliance';
$LNG['sh_alliance_name']					= 'Nom d\'une alliance';
$LNG['sh_search']							= 'Chercher';
$LNG['sh_write_message']					= 'Message privé';
$LNG['sh_buddy_request']					= 'Demande d\'ami';
$LNG['sh_alliance']							= 'Alliance';
$LNG['sh_planet']							= 'Planète';
$LNG['sh_coords']							= 'Position';
$LNG['sh_position']							= 'Rang';
$LNG['sh_loading']							= '(Chargement ...)';

//----------------------------------------------------------------------------//
//OPTIONS
$LNG['op_error']							= 'Erreur';
$LNG['op_cant_activate_vacation_mode']		= 'Vous ne pouvez pas vous mettre en mode vacances lorsque vous construisez ou que vos flottes sont en mouvement.';
$LNG['op_password_changed']					= 'Le Mot de Passe a été changé avec succès<br><a href="index.php" target="_top">Retour</a>';
$LNG['op_username_changed']					= 'Nom d\'Utilisateur modifié avec succès<br><a href="index.php" target="_top">Retour</a>';
$LNG['op_options_changed']					= 'Modifications sauvegardées.<br><a href="game.php?page=options">Retour</a>';
$LNG['op_vacation_mode_active_message']		= 'Le mode vacances est actif ! Vous serez en vacances au moins jusqu\'à : ';
$LNG['op_end_vacation_mode']				= 'Sortir du mode vacances';
$LNG['op_save_changes']						= 'Enregistrer les changements';
$LNG['op_admin_title_options']				= 'Options disponibles pour la gestion de votre compte';
$LNG['op_admin_planets_protection']			= 'Protection des planètes';
$LNG['op_user_data']						= 'Données Utilisateur';
$LNG['op_username']							= 'Nom d\'Utilisateur';
$LNG['op_old_pass']							= 'Mot de passe actuel';
$LNG['op_new_pass']							= 'Nouveau Mot de Passe (min. 8 caractères)';
$LNG['op_repeat_new_pass']					= 'Nouveau Mot de Passe (répéter)';
$LNG['op_email_adress']						= 'Adresse Email';
$LNG['op_permanent_email_adress']			= 'Adresse Email permanente';
$LNG['op_general_settings']					= 'Options générales';
$LNG['op_sort_planets_by']					= 'Tri des planètes';
$LNG['op_sort_kind']						= 'Ordre';
$LNG['op_planet_list']						= 'Liste des planètes';
$LNG['op_planet_list_new']					= 'Nouvelle';
$LNG['op_planet_list_classic']				= 'D\'origine';
$LNG['op_lang']								= 'Langage';
$LNG['op_skin_example']						= 'Chemin du Skin';
$LNG['op_show_skin']						= 'Affichage Skin';
$LNG['op_deactivate_ipcheck']				= 'Désactiver la vérification d\'IP';
$LNG['op_galaxy_settings']					= 'Paramétrage de la vue de la galaxie ';
$LNG['op_spy_probes_number']				= 'Nombre de sondes d\'espionnage';
$LNG['op_toolt_data']						= 'Afficher tooltips pour';
$LNG['op_seconds']							= 'secondes';
$LNG['op_max_fleets_messages']				= 'Messages d\'envoi en vue Galaxie';
$LNG['op_show_planetmenu']					= 'Menu Vue Planète';
$LNG['op_shortcut']							= 'Raccourcis';
$LNG['op_show']								= 'Afficher';
$LNG['op_spy']								= 'Espionner';
$LNG['op_write_message']					= 'Ecrire un message';
$LNG['op_add_to_buddy_list']				= 'Ajouter à la liste d\'amis';
$LNG['op_missile_attack']					= 'Attaquer avec les missiles';
$LNG['op_send_report']						= 'Envoyer un rapport';
$LNG['op_vacation_delete_mode']				= 'Activer le mode vacances/Supprimer compte';
$LNG['op_activate_vacation_mode']			= 'Activer le mode vacances';
$LNG['op_dlte_account']						= 'Supprimer le compte';
$LNG['op_email_adress_descrip']				= 'Vous pouvez changer cette adresse Email à tout moment. Celle-ci remplacera l\'adresse permanente après 7 jours sans changement.';
$LNG['op_deactivate_ipcheck_descrip']		= 'Vérifier l\'IP signifie que la déconnexion de sécurité se produit automatiquement lorsque l\'IP change ou que deux personnes sont connectés sur un compte à partir de différentes adresses IP. Désactiver la vérification IP peut représenter un risque pour la sécurité !';
$LNG['op_spy_probes_number_descrip']		= 'Nombre de sondes d\'espionnage qui peuvent être envoyées directement à partir de chaque scan dans le menu Galaxie.';
$LNG['op_activate_vacation_mode_descrip']	= 'Protège vos planètes des nouvelles attaques pendant une absence. S\'active seulement sans construction en cours ni flotte en vol. Dure au moins %s ; la production est à 0 jusqu\'à la sortie.';
$LNG['op_dlte_account_descrip']				= 'Votre compte sera supprimé %d jour%s après avoir coché cette case. Décochez-la avant pour annuler.';
$LNG['op_help']							= 'Aide';
$LNG['op_planet_list_descrip']				= 'Nouvelle : planètes avec leur image, lunes rangées sous leur planète. D\'origine : liste simple.';
$LNG['op_fleet_presets_descrip']			= 'Flottes enregistrées sur la page Flotte, à envoyer en un clic.';
$LNG['op_sim_runs_descrip']				= 'Combats joués à chaque simulation : plus il y en a, plus le résultat est fiable, mais plus c\'est long.';
$LNG['op_spy_reports_keep_descrip']		= 'Pour chaque planète ou lune espionnée, au-delà de ce nombre, les plus anciens rapports sont supprimés.';
$LNG['op_max_fleets_messages_descrip']	= 'Lignes de suivi gardées en bas de la vue Galaxie quand vous envoyez des sondes ou des missiles depuis celle-ci.';
$LNG['op_vacation_confirm']				= 'Le mode vacances dure au moins %s : impossible d\'en sortir avant. La production de vos planètes passe à 0. L\'activer ?';
$LNG['op_vacation_confirm_yes']			= 'Activer';
$LNG['op_vacation_confirm_no']			= 'Annuler';
$LNG['op_vacation_units']				= array('day' => 'jour', 'days' => 'jours', 'hour' => 'heure', 'hours' => 'heures');
$LNG['op_need_pass_mail']					= 'Pour changer votre adresse e-mail, vous devez entrer votre mot de passe!';
$LNG['op_need_pass_delete']					= 'Pour supprimer votre compte, vous devez entrer votre mot de passe actuel !';
$LNG['op_not_vaild_mail']					= 'L\'Email entré est invalide !';
$LNG['op_change_mail_exist']				= 'L\'Email %s est déjà utilisé !';
$LNG['op_sort_normal']						= 'Ordre de création';
$LNG['op_sort_koords']						= 'Coordonnées';
$LNG['op_sort_abc']							= 'Alphabétique';
$LNG['op_sort_up']							= 'Croissant';
$LNG['op_sort_down']						= 'Décroissant';
$LNG['op_user_name_no_alphanumeric']		= 'Merci d\'entrer un nom d\'Utilisateur à base de caractères alphanumériques !';
$LNG['op_change_name_pro_week']				= 'Vous pouvez modifier votre nom d\'Utilisateur une fois par semaine';
$LNG['op_change_name_exist']				= 'Le nom %s existe déjà';
$LNG['op_active_build_messages']			= 'Actualités queue de construction';
$LNG['op_active_spy_messages_mode']			= 'Rapports d\'espionnage résumés (sans les lignes à 0)';
$LNG['op_spy_reports_view']					= 'Page Espionnage';
$LNG['op_spy_view_cards']					= 'Vue cartes';
$LNG['op_spy_view_empire']					= 'Vue tableau';
$LNG['op_spy_reports_keep']					= 'Rapports gardés par corps espionné';
$LNG['op_spy_delete_confirm']					= 'Confirmer la suppression des rapports d\'espionnage';
$LNG['op_spy_keep_n']						= '%d derniers';
$LNG['op_block_pm']							= 'Bloquer les messages privés';
$LNG['op_combat_report_classic']			= 'Afficher les rapports de combat en format classique';
$LNG['op_old_simulator'] = 'Ancien simulateur';
$LNG['op_sim_runs'] = 'Combats simulés par défaut';
$LNG['op_fleet_presets'] = 'Afficher les raccourcis de flotte';
$LNG['op_build_sub'] = 'Niveau des bâtiments';
$LNG['op_build_sub_options'] = array(0 => 'Badge en bas à droite', 1 => 'Badge en haut à gauche', 4 => 'Badge en haut à droite', 2 => 'Sous le nom', 3 => 'En bas de la carte');
$LNG['op_tabs'] = array('account' => 'Compte', 'display' => 'Affichage', 'messages' => 'Messages', 'galaxy' => 'Galaxie', 'vacation' => 'Vacances', 'staff' => 'Staff');
$LNG['sim_tools'] = [
    'title'=>'Simulateurs', 'combat'=>'Combat', 'flight'=>'Trajets', 'cost'=>'Coûts',
    'moon'=>'Lune', 'missiles'=>'Missiles', 'planet'=>'Planète', 'dock'=>'Ma flotte',
	'legacy'=>'Les combats utilisent en ce moment l\'ancien moteur (S19) : le simulateur calcule avec le moteur S20, les résultats peuvent différer.',
    'latest'=>'Dernier rapport', 'link'=>'Lien du rapport de combat',
    'replay'=>'Rejouer', 'replayOpen'=>'Rejouer un combat', 'pasteOpen'=>'Coller un rapport',
    'pasteHint'=>'Rapport d\'espionnage copié', 'pasteLoad'=>'Charger', 'pasted'=>'Rapport collé', 'pasteNone'=>'Aucune unité reconnue dans le texte collé',
    'date'=>'Rapport du %s', 'format'=>'d/m à H:i', 'current'=>'rejoué avec le moteur actuel', 'absent'=>'Rapport introuvable',
    'unseen'=>'non vu', 'origin'=>'Départ', 'target'=>'Destination', 'speed'=>'Vitesse', 'time'=>'Durée',
    'fuel'=>'Consommation', 'calculate'=>'Calculer', 'diameter'=>'Diamètre de la lune (km)',
    'destruction'=>'Destruction de la lune', 'fleetloss'=>'Perte des vaisseaux', 'flybonus'=>'Réduction de la durée de vol (%)', 'fuelbonus'=>'Réduction de la consommation (%)',
    'timebonus'=>'Réduction de la durée (%)', 'labs'=>'Laboratoires',
    'weapons'=>'Technologie Armes', 'shield'=>'Technologie Bouclier', 'interceptors'=>'Missiles d\'Interception', 'primary'=>'Cible principale', 'bonus'=>'Bonus de combat (%)', 'arrival'=>'Heure d\'arrivée', 'departure'=>'Départ', 'back'=>'Retour', 'clock'=>'d/m H:i:s', 'datehint'=>'jj/mm', 'arrivalhint'=>'Arrivée à', 'departurehint'=>'Départ à', 'landing'=>'Arrivée', 'timehint'=>'hh:mm:ss', 'sent'=>'Missiles envoyés', 'coords'=>'Cible', 'load'=>'Charger', 'mailDm'=>'MN à 23 h', 'mailNights'=>'Nuits', 'mailNightsTip'=>'Sans dépenser la matière noire reçue', 'route'=>'Trajet', 'pilot'=>'Réacteurs et réductions', 'attacker'=>'Attaquant', 'defender'=>'Défenseur', 'needed'=>'Missiles pour tout détruire', 'stopped'=>'Missiles arrêtés', 'present'=>'Présentes', 'destroyed'=>'Détruites', 'left'=>'Restantes', 'range'=>'Portée', 'systems'=>'%s systèmes · %d:%d à %d:%d',
    'from'=>'De', 'to'=>'À', 'level'=>'Niveau', 'total'=>'Total', 'invalid'=>'Vérifiez les valeurs',
    'build'=>'Bâtiments', 'tech'=>'Recherches', 'fleet'=>'Vaisseaux', 'defense'=>'Défenses', 'quantity'=>'Quantité',
    'production'=>'Production', 'payback'=>'Rentabilité', 'probes'=>'Sondes', 'position'=>'Position', 'temp'=>'Température max (°C)',
    'boosts'=>'Recherches et bonus', 'rates'=>'Équivalences', 'day'=>'j', 'hour'=>'h', 'minute'=>'min', 'resbonus'=>'Bonus classe et officiers (%)', 'energybonus'=>'Bonus d\'énergie (%)',
    'solar'=>'Satellites solaires', 'wanted'=>'Énergie voulue', 'satellites'=>'Satellites nécessaires',
    'planetfields'=>'Cases', 'posbonus'=>'Bonus de position', 'satyield'=>'Énergie par satellite', 'between'=>'%s à %s',
    'price'=>'Coût (éq. métal)', 'gain'=>'Gain par heure (éq. métal)', 'refund'=>'Remboursement',
    'spyown'=>'Votre Espionnage', 'spytarget'=>'Espionnage de la cible', 'resources'=>'Ressources', 'hidden'=>'Non visible', 'probeone'=>'sonde', 'probemany'=>'sondes',
];
$LNG['bs_series'] = [
    'real'=>'Réel', 'bonus' => 'Bonus', 'total' => 'Total', 'included' => 'technologie et bonus compris',
    'run' => 'combat', 'runs' => 'Combats', 'result' => 'Résultat', 'of' => 'sur', 'stop' => 'Arrêter',
    'again' => 'Relancer', 'edit' => 'Modifier les flottes', 'issue' => 'Issue',
    'victory' => 'victoire attaquant', 'drawn' => 'nul', 'defeat' => 'victoire défenseur', 'draw' => 'Nul', 'round' => 'tour en moyenne', 'rounds' => 'tours en moyenne',
    'attLoss' => 'Pertes attaquant', 'defLoss' => 'Pertes défenseur', 'range' => '9 combats sur 10 entre %1 et %2', 'worstAtt' => 'Pire résultat pour l\'attaquant', 'bestAtt' => 'Meilleur résultat pour l\'attaquant', 'worstDef' => 'Pire résultat pour le défenseur', 'bestDef' => 'Meilleur résultat pour le défenseur',
    'debris' => 'Débris & lune', 'moon' => 'Lune', 'balance' => 'Bilan attaquant',
    'loot' => 'Pillage', 'fuel' => 'Carburant', 'unknown' => 'carburant non compté',
    'none' => 'sans débris', 'half' => 'moitié', 'unit' => 'Unité',
    'sent' => 'Envoyées', 'present' => 'Présentes', 'min' => 'Min', 'mean' => 'Moyenne', 'max' => 'Max',
    'band' => 'Bande', 'lost' => 'Perdues', 'repaired' => 'réparées',
    'typical' => 'Voir un combat type', 'best' => 'Voir le plus favorable', 'worst' => 'Voir le plus défavorable',
];
$LNG['bs_page'] = [
    'loadSpy' => 'Charger le dernier espionnage', 'spied' => 'Espionnage du %s',
    'unseen' => [900 => 'ressources non vues', 100 => 'recherches non vues', 200 => 'flotte non vue', 400 => 'défenses non vues'],
    'search' => 'Chercher une unité', 'present' => 'Seulement les unités présentes', 'open' => 'Tout déplier', 'shut' => 'Tout replier',
    'fleet' => 'Flotte %d', 'ally' => 'Allié %d', 'planet' => 'Planète', 'moon' => 'Lune',
    'addFleet' => 'Ajouter une flotte', 'addAlly' => 'Ajouter un allié', 'clear' => 'Vider', 'dockDefence' => 'Ma défense',
    'tech' => 'Technologies', 'cargo' => 'Fret', 'defense' => 'Défenses',
    'class' => [1 => 'Auxiliaires', 2 => 'Frégates', 4 => 'Escortes', 5 => 'Cuirassés', 6 => 'Capitaux', 3 => 'Orbitaux', 7 => 'Spéciaux'],
    'oneFleet' => '1 flotte', 'fleets' => '%d flottes', 'against' => '%1 contre %2', 'thePlanet' => 'la planète', 'theMoon' => 'la lune',
    'oneAlly' => '%1 et 1 allié', 'allies' => '%1 et %2 alliés',
];
$LNG['op_combat_report_tab']				= 'Ouvrir les rapports de combat dans un nouvel onglet';
$LNG['op_dst_mode']							= 'Heure d\été ?';
$LNG['op_dst_mode_sel'][0]					= 'Non';
$LNG['op_dst_mode_sel'][1]					= 'Oui';
$LNG['op_dst_mode_sel'][2]					= 'Automatique';
$LNG['op_timezone']							= 'Fuseau Horaire';

//----------------------------------------------------------------------------//
//BANNED
$LNG['bn_no_players_banned']				= 'Pas de joueurs bannis';
$LNG['bn_exists']							= '';
$LNG['bn_players_banned']					= ' joueurs bannis';
$LNG['bn_player_banned']					= ' joueur banni';
$LNG['bn_players_banned_list']				= 'Liste des joueurs bannis';
$LNG['bn_player']							= 'Joueur';
$LNG['bn_reason']							= 'Raison';
$LNG['bn_from']								= 'Depuis';
$LNG['bn_until']							= 'Jusqu\'à';
$LNG['bn_by']								= 'par';
$LNG['bn_writemail']						= 'Ecrire un mail à %s';
$LNG['bn_staff']							= 'Équipe d\'administration';
$LNG['bn_staff_role']						= 'Rôle';
$LNG['bn_staff_contact']					= 'Message';

//----------------------------------------------------------------------------//
//class.CheckSession.php


$LNG['css_account_banned_message']			= 'Votre compte a été suspendu ! ';
$LNG['css_account_banned_expire']			= 'Vous avez été banni jusqu\'au %s !<br><a href="./index.php?page=pranger">Pilori</a>';
$LNG['css_goto_homeside']					= '<a href="./index.php">Se rendre à la page d\'accueil</a>';
$LNG['css_server_maintrace']				= 'Maintenance du serveur<br><br>Le jeu est momentanément suspendu. <br><br>Raison : %s';

//----------------------------------------------------------------------------//
//class.FlyingFleetsTable.php

$LNG['cff_aproaching']						= 'La flotte est composée de ';
$LNG['cff_ships']							= ' unités';
$LNG['cff_no_fleet_data']					= 'Pas d\'information sur le vaisseau';
$LNG['cff_fleet_own']						= 'Flotte';
$LNG['cff_fleet_target']					= 'Flottes';
$LNG['cff_acs_fleet']						= 'flotte associée';
$LNG['cff_mission_acs']						= 'Une %s partie de %s %s %s atteint %s %s %s. Mission : %s';
$LNG['cff_mission_own_0']					= 'Votre %s partie de %s %s %s atteint %s %s %s. Mission : %s';
$LNG['cff_mission_own_1']					= 'Votre %s revient de %s %s %s vers %s %s %s. Mission : %s';
$LNG['cff_mission_own_2']					= 'Votre %s partie de %s %s %s est en orbite autour de %s %s %s. Mission : %s';
$LNG['cff_mission_own_mip']					= 'Attaque par missile (%d) de %s %s %s par %s %s %s.';
$LNG['cff_mission_own_expo_0']				= 'Votre %s partie de %s %s %s atteint la position %s. Mission : %s';
$LNG['cff_mission_own_expo_1']				= 'Votre %s revient de la position %s vers %s %s %s. Mission : %s';
$LNG['cff_mission_own_expo_2']				= 'Votre %s partie de %s %s %s est en expédition à la position %s. Mission : %s';
$LNG['cff_mission_own_recy_0']				= 'Votre %s partie de %s %s %s atteint le champ de débris %s. Mission : %s';
$LNG['cff_mission_own_recy_1']				= 'Votre %s revient du champ de débris %s vers %s %s %s. Mission : %s';
$LNG['cff_mission_target_bad']				= 'Une %s hostile du joueur %s, partie de %s %s %s, atteint %s %s %s. Mission : %s';
$LNG['cff_mission_target_return'] = 'Une %1$s du joueur %2$s revient de %6$s %7$s %8$s vers %3$s %4$s %5$s. Mission : %9$s';
$LNG['cff_mission_target_good']				= 'Une %s du joueur %s, partie de %s %s %s, atteint %s %s %s. Mission : %s';
$LNG['cff_mission_target_stay']				= 'Une %s amie du joueur %s, partie de %s %s %s, est en orbite autour de %s %s %s. Mission : %s';
$LNG['cff_mission_target_mip']				= 'Attaque par missile (%d) du joueur %s de %s %s %s sur %s %s %s.';

//----------------------------------------------------------------------------//
// EXTRA LANGUAGE FUNCTIONS
$LNG['fcm_universe']						= 'Univers';
$LNG['fcm_mainplanet']						= 'Planète mère';
$LNG['fcm_planet']							= 'Planète';
$LNG['fcm_moon']							= 'Lune';
$LNG['fcm_info']							= 'Information';
$LNG['fcp_colony']							= 'Colonie';
$LNG['fgp_require']							= 'Requiert : ';
$LNG['fgf_time']							= 'Temps';
$LNG['sys_module_inactive']        	 		= 'Module inactif';
$LNG['sys_darkmatter_changed']			= 'Votre matière noire a changé entre-temps dans une autre session. Rien n\'a été enregistré, réessayez.';
$LNG['sys_refferal_from']        	 		= 'Système';
$LNG['sys_refferal_title']        	 		= 'Bonus pour les joueurs %s';
$LNG['sys_refferal_text']					= 'Les joueurs recrutés par %s, vous avez maintenant atteint %s points <br> Vous avez promu un joueur actif, vous obtenez %s %s';
$LNG['sys_closed_game']        	 			= 'Le jeu est actuellement pas disponible:';
$LNG['spec_mail_inactive_title']  			= '%s - Rappel';
$LNG['sys_back']							= 'Retour';
$LNG['sys_forward']							= 'Suivant';

//----------------------------------------------------------------------------//
// CombatReport.php
$LNG['cr_lost_contact']						= 'Le contact a été perdu avec la flotte. ';
$LNG['cr_first_round']						= '(La flotte a été détruite au 1er tour.) ';
$LNG['cr_type']								= 'Type';
$LNG['cr_total']							= 'Total';
$LNG['cr_weapons']							= 'Armes';
$LNG['cr_shields']							= 'Boucliers';
$LNG['cr_armor']							= 'Structure';
$LNG['cr_destroyed']						= 'Détruite !';

//----------------------------------------------------------------------------//
// FleetAjax.php
$LNG['fa_not_enough_probes']				= 'Erreur, pas assez de sondes disponibles';
$LNG['fa_galaxy_not_exist']					= 'Erreur, la galaxie n\'existe pas';
$LNG['fa_system_not_exist']					= 'Erreur, la système n\'existe pas';
$LNG['fa_planet_not_exist']					= 'Erreur, la planète n\'existe pas';
$LNG['fa_not_enough_fuel']					= 'Erreur, il vous manque du carburant';
$LNG['fa_no_more_slots']					= 'Erreur, plus de Slots disponibles';
$LNG['fa_no_recyclers']						= 'Erreur, pas de recycleurs disponibles';
$LNG['fa_no_fleetroom']						= 'Erreur, la consommation de carburant est supérieure à la capacité de chargement';
$LNG['fa_mission_not_available']			= 'Erreur, pas de mission disponible';
$LNG['fa_no_spios']							= 'Erreur, pas de sondes disponibles';
$LNG['fa_vacation_mode']					= 'Erreur, le joueur cible est en mode vacances';
$LNG['fa_week_player']						= 'Erreur, ce joueur est trop faible';
$LNG['fa_strong_player']					= 'Erreur, ce joueur est trop fort';
$LNG['fa_not_spy_yourself']					= 'Erreur, vous ne pouvez vous espionner vous-même';
$LNG['fa_not_attack_yourself']				= 'Erreur, vous ne pouvez vous attaquer vous-même';
$LNG['fa_action_not_allowed']				= 'Erreur système, action non autorisée';
$LNG['fa_vacation_mode_current']			= 'Erreur, vous êtes actullement en mode vacances';
$LNG['fa_sending']							= 'Envoi de';
$LNG['fa_ships_plural'] = [6 => 'sondes d’espionnage', 8 => 'recycleurs'];

//----------------------------------------------------------------------------//
// MissilesAjax.php
$LNG['ma_silo_level']						= 'Vous avez besoin d\'un Silo de missiles Niveau 4 ! ';
$LNG['ma_impulse_drive_required']			= 'Vous devez faire la recherche suivante: Réacteur à impulsion Niveau 1';
$LNG['ma_not_send_other_galaxy']			= 'Vous ne pouvez pas envoyer de missiles dans une autre galaxie. ';
$LNG['ma_planet_doesnt_exists']				= 'La planète n\'existe pas. ';
$LNG['ma_wrong_target']						= 'Aucun objectif';
$LNG['ma_no_missiles']						= 'Vous de disposez pas de missiles interplanétaires';
$LNG['ma_add_missile_number']				= 'Vous devez entre un nombre ! ';
$LNG['ma_misil_launcher']					= 'Lanceur de missiles';
$LNG['ma_small_laser']						= 'Canon laser léger';
$LNG['ma_big_laser']						= 'Canon laser puissant';
$LNG['ma_gauss_canyon']						= 'Canon de Gauss';
$LNG['ma_ionic_canyon']						= 'Artillerie à Ions';
$LNG['ma_buster_canyon']					= 'Lanceur de Plasma';
$LNG['ma_small_protection_shield']			= 'Petit bouclier';
$LNG['ma_big_protection_shield']			= 'Grand bouclier';
$LNG['ma_all']								= 'Tous';
$LNG['ma_missiles_sended']					= ' missile(s) envoyé(s). Cible : ';

//----------------------------------------------------------------------------//
// topkb.php
$LNG['tkb_top']                  			= 'Hall of Fame';
$LNG['tkb_gratz']                  			= 'Toute l\'équipe tient à féliciter le Top 100';
$LNG['tkb_platz']                  			= 'Rang';
$LNG['tkb_owners']             				= 'Impliqués';
$LNG['tkb_datum']                  			= 'Date';
$LNG['tkb_units']             				= 'Unités';
$LNG['tkb_legende']               		 	= '<b>Légende : </b>';
$LNG['tkb_gewinner']              		 	= '<b>-Gagnant-</b>';
$LNG['tkb_verlierer']              			= '<b>-Perdant-</b>';
$LNG['tkb_unentschieden']         			= '<b>-Match Nul- </b>';
$LNG['tkb_missing']              		  	= '<br>Manquant : Le compte utilisateur impliqué n\'existe plus.';
// Short units of the Records and the Hall of Fame (K, M and T read the same in French).
$LNG['short_unit']							= array('B' => 'Md');
$LNG['hall_list_players']					= 'Joueurs';
$LNG['hall_list_pve']						= 'Repaires & expéditions';
$LNG['hall_delay']							= 'Combats visibles %d h après';
$LNG['hall_empty']							= 'Aucun combat pour le moment.';
$LNG['hall_fight']							= 'Combat';
$LNG['hall_when']							= 'Quand';
$LNG['hall_units']							= 'Unités détruites';
$LNG['hall_ago_hours']						= 'il y a %d h';
$LNG['hall_ago_days']						= 'il y a %d j';
$LNG['hall_winner']							= 'Vainqueur :';
$LNG['hall_draw']							= 'Match nul';
$LNG['hall_moon_destroyed']					= 'Lune détruite';
$LNG['hall_moon_saved']						= 'Lune épargnée';
$LNG['hall_lair']							= 'Repaire';
$LNG['hall_expedition']						= 'Expédition';
$LNG['hall_report']							= 'Voir le rapport de combat';
$LNG['hall_share']							= 'Partager';
$LNG['hall_share_done']						= 'Lien copié';
$LNG['hall_share_later']					= 'Partageable 2 h après le combat';

//----------------------------------------------------------------------------//
// playercard.php
$LNG['pl_overview']  						= 'Présentation du joueur';
$LNG['pl_not_exists']						= 'Le joueur n\'existe pas.';
$LNG['pl_name'] 							= 'Nom d\'Utilisateur';
$LNG['pl_homeplanet'] 						= 'Planète mère';
$LNG['pl_ally']     						= 'Alliance';
$LNG['pl_message']    						= 'Message privé';
$LNG['pl_buddy']        					= 'Demande d\'ami';
$LNG['pl_points']      						= 'Points';
$LNG['pl_range']         					= 'Rang';
$LNG['pl_builds']     						= 'Bâtiments';
$LNG['pl_tech']    							= 'Recherche';
$LNG['pl_fleet']       						= 'Flotte';
$LNG['pl_def']         						= 'Défense';
$LNG['pl_total']       						= 'Total';
$LNG['pl_fightstats'] 						= 'Statistiques combats';
$LNG['pl_fights']     						= 'Combats';
$LNG['pl_fprocent']       					= 'Taux combats ';
$LNG['pl_fightwon']  						= 'Victoires';
$LNG['pl_fightdraw']  						= 'Matchs Nuls';
$LNG['pl_fightlose']  						= 'Perdus';
$LNG['pl_totalfight']      					= 'Tous les combats';
$LNG['pl_destroy']    						= '%s a été impliqué dans les destructions suivantes';
$LNG['pl_unitsshot']    					= 'Unités détruites';
$LNG['pl_unitslose']    					= 'Unités perdues';
$LNG['pl_dermetal']    						= 'Total champs de débris en métal';
$LNG['pl_dercrystal']   					= 'Total champs de débris en cristal';
$LNG['pl_etc']   							= 'Divers ';

//----------------------------------------------------------------------------//
// Support

$LNG['ti_header'] 							= 'Système de support';
$LNG['ti_overview'] 						= 'Retour';
$LNG['ti_id'] 								= 'Ticket';
$LNG['ti_username'] 						= 'Joueur';
$LNG['ti_subject'] 							= 'Sujet';
$LNG['ti_status'] 							= 'Statut';
$LNG['ti_date'] 							= 'Date';
$LNG['ti_answers'] 							= 'Répondre';
$LNG['ti_close'] 							= 'Ticket fermé';
$LNG['ti_open'] 							= 'Ticket ouvert';
$LNG['ti_new'] 								= 'Nouveau Ticket';
$LNG['ti_status_open'] 						= 'Ouvert';
$LNG['ti_status_closed'] 					= 'Fermé';
$LNG['ti_status_answer'] 					= 'Réponse';
$LNG['ti_admin_open'] 						= 'Le ticket a été ouvert!';
$LNG['ti_admin_close'] 						= 'Le ticket a été fermé!';
$LNG['ti_error_closed'] 					= 'Aucune réponse ne peut être créée sur ce billet, car il était déjà fermé!';
$LNG['ti_create_info']						= '<p>Décrivez votre problème avec le plus de détails possible.</p>
<p>Une description précise permet de le régler plus vite.</p>
<p>Pour une question sur un compte, indiquez lequel : la demande sera traitée plus vite.</p>';
$LNG['ti_create_head']						= 'Créer un ticket';
$LNG['ti_category']							= 'Catégorie';
$LNG['ti_subject']							= 'Sujet';
$LNG['ti_message']							= 'Message';
$LNG['ti_submit']							= 'Envoyer';
$LNG['ti_read']								= 'Ticket à lire';
$LNG['ti_answer']							= 'Répondre';
$LNG['ti_create']							= 'Ticket créé le ';
$LNG['ti_responded']						= 'Ticket répondu le ';
$LNG['ti_not_exist']						= 'Le ticket #%d n\'existe pas!';
$LNG['ti_from']								= 'par';
$LNG['ti_re']								= 'RE:';
$LNG['ti_error_no_subject']					= 'Vous devez entrer un sujet!';
$LNG['ti_msgtime']							= 'Message posté le';

//----------------------------------------------------------------------------//
// Rekorde

$LNG['rec_mine'] = 'Mes records';
$LNG['rec_holders'] = 'Détenteurs';
$LNG['rec_players']  						= 'Joueur';
$LNG['rec_level']  							= 'Niveau';
$LNG['rec_count']   						= 'Nombre';
$LNG['rec_last_update_on']   				= 'Dernière mise à jour';

//----------------------------------------------------------------------------//
// BattleSimulator

$LNG['bs_derbis_raport']					= "Le champ de débris se compose de %s %s et %s %s. ";
$LNG['bs_steal_raport']						= "Le butin de la bataille se compose de %s %s de %s %s et de %s %s.";
$LNG['bs_names']							= "Noms des vaisseaux";
$LNG['bs_defense_names']					= "Nom des défenses";
$LNG['bs_atter']							= "Attaquant";
$LNG['bs_deffer']							= "Défenseur";
$LNG['bs_steal']							= "Les matières premières (à dérober).) :";
$LNG['bs_techno']							= "Technologie";
$LNG['bs_send']								= "Simuler";
$LNG['bs_cancel']							= "Tout réinitialiser";
$LNG['bs_wait']								= "Attendre 10 secondes pour la prochaine simulation";
$LNG['bs_acs_slot']							= 'ACS-Slot';
$LNG['bs_add_acs_slot']						= 'Ajouter ACS-Slot';
$LNG['bs_reset']							= 'Reset';

//----------------------------------------------------------------------------//
// Fleettrader
$LNG['ft_head']								= 'Ferrailleur Intergalactique';
$LNG['ft_count']							= 'Nombre de vaisseaux ';
$LNG['ft_max']								= 'max';
$LNG['ft_total']							= 'Le ferrailleur livre ';
$LNG['ft_charge']							= 'Taux d\'échange avec le ferrailleur ';
$LNG['ft_absenden']							= 'Envoyer';
$LNG['ft_empty']							= 'Vous n\'avez rien à faire avec le ferrailleur !';

//------------------------------------------------------------------------------//
// Logout
$LNG['lo_title']						= 'Déconnexion réussie ! A bientôt ! :)';
$LNG['lo_logout']						= 'Session terminée';
$LNG['lo_redirect']						= 'Redirection';
$LNG['lo_notify']						= 'Vous serez redirigé dans <span id="seconds">5</span> secondes';
$LNG['lo_continue']						= 'Cliquez ici pour être redirigé immédiatement.';

//------//
// Succès

$LNG['lm_achievements']							 	    = 'Succès';
$LNG['achievements_name']								= 'Succès';
$LNG['achievements_badges']								= 'Vos badges';
$LNG['achievements_welcome'] = 'Ouvrir la page Succès.';
$LNG['achievements_grades'] = ['locked' => 'Verrouillé', 'bronze' => 'Palier 1', 'silver' => 'Palier 2', 'gold' => 'Palier 3', 'diamond' => 'Maîtrisé'];
$LNG['achievements_to_claim'] = 'à réclamer';
$LNG['achievements_mastered'] = 'Maîtrisé';
$LNG['achievements_mastered_plural'] = 'Maîtrisés';
$LNG['achievements_active_bonuses'] = 'Bonus actifs';
$LNG['achievements_filters'] = 'Affichage des succès';
$LNG['achievements_obtained'] = 'obtenu';
$LNG['achievements_obtained_plural'] = 'obtenus';
$LNG['achievements_claimed'] = 'Obtenu';
$LNG['achievements_claim'] = 'Réclamer';
$LNG['achievements_in_progress'] = 'En cours';
$LNG['achievements_locked'] = 'Verrouillé';
$LNG['achievements_progress'] = 'Progression';
$LNG['achievements_nav_badge'] = 'Succès à réclamer';
$LNG['achievements_intro'] = 'Pour les mines et les hangars, le meilleur niveau de chaque bâtiment sur l\'empire compte.';
$LNG['achievements_metrics'] = [
    'metal_mine' => 'Mine de métal', 'crystal_mine' => 'Mine de cristal', 'deuterium_sintetizer' => 'Synthétiseur de deutérium',
    'metal_perhour' => 'Métal/h', 'crystal_perhour' => 'Cristal/h', 'deuterium_perhour' => 'Deutérium/h',
    'military_tech' => 'Armes', 'defence_tech' => 'Blindage', 'shield_tech' => 'Bouclier',
    'wons' => 'Victoires', 'combustion_tech' => 'Combustion', 'impulse_motor_tech' => 'Impulsion',
    'hyperspace_motor_tech' => 'Hyperespace', 'kbmetal' => 'Métal en débris', 'kbcrystal' => 'Cristal en débris',
    'planets' => 'Planètes', 'moons' => 'Lunes',
    'long_build' => 'Construction de plus de %d h en cours',
    'long_research' => 'Recherche de plus de %d h en cours',
    'active_build_planets' => 'Constructions simultanées sur planètes',
    'metal_store' => 'Hangar de métal', 'crystal_store' => 'Hangar de cristal', 'deuterium_store' => 'Réservoir de deutérium',
    'ally_id' => 'Faire partie d’une alliance', 'ach_stay_ally_done' => 'Combattre aux côtés d’un allié avec une flotte stationnée chez lui',
    'ach_moon_destroyed' => 'Perdre une lune', 'ach_attacks' => 'Attaques menées',
    'ach_recycling_done' => 'Recycler %s de métal et %s de cristal en une mission',
    'ach_expedition_done' => 'Expéditions menées', 'ach_acs_done' => 'Combattre en tant qu’attaquant dans une attaque groupée',
    'post_mail' => 'Boîte aux Lettres', 'metal_proc_tech' => 'Optimisation du métal',
    'crystal_proc_tech' => 'Optimisation du cristal', 'deuterium_proc_tech' => 'Optimisation du deutérium',
    'spy_tech' => 'Espionnage', 'graviton_tech' => 'Graviton', 'rpg_empereur' => 'Recruter l’Empereur',
    'rpg_horus' => 'Recruter Horus',
];
$LNG['achievements_fleet_slots_plural'] = 'slots de flotte';
$LNG['achievements_rewards'] = [
    'Resource' => 'production des mines', 'Energy' => 'énergie', 'ResourceStorage' => 'capacité des hangars',
    'ShipStorage' => 'fret', 'FleetSlots' => 'slot de flotte', 'Attack' => 'attaque', 'Defensive' => 'blindage',
    'Shield' => 'bouclier', 'BuildTime' => 'temps de construction', 'ResearchTime' => 'temps de recherche',
    'ShipTime' => 'temps de construction des vaisseaux', 'DefensiveTime' => 'temps de construction des défenses',
];
