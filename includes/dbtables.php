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

define('DB_VERSION_REQUIRED', 11);
define('DB_NAME'			, $database['databasename']);
define('DB_PREFIX'			, $database['tableprefix']);

// Data Tabells
$dbTableNames	= array(
	'TELEMETRY_DAILY' => DB_PREFIX.'telemetry_daily',
	'TELEMETRY_ACTIONS' => DB_PREFIX.'telemetry_actions',
	'TELEMETRY_EVENTS' => DB_PREFIX.'telemetry_events',
	'TELEMETRY_NETWORK' => DB_PREFIX.'telemetry_network',
	'TELEMETRY_PAIRS' => DB_PREFIX.'telemetry_pairs',
	'TELEMETRY_WARNINGS' => DB_PREFIX.'telemetry_warnings',
	'TELEMETRY_AUDIT' => DB_PREFIX.'telemetry_audit',
	'AKS'				=> DB_PREFIX.'aks',
	'ALLIANCE'			=> DB_PREFIX.'alliance',
	'ALLIANCE_RANK'		=> DB_PREFIX.'alliance_ranks',
	'ALLIANCE_REQUEST'	=> DB_PREFIX.'alliance_request',
	'BANNED'			=> DB_PREFIX.'banned',
	'BUDDY'				=> DB_PREFIX.'buddy',
	'BUDDY_REQUEST'		=> DB_PREFIX.'buddy_request',
	'CHAT_BAN'			=> DB_PREFIX.'chat_bans',
	'CHAT_INV'			=> DB_PREFIX.'chat_invitations',
	'CHAT_MES'			=> DB_PREFIX.'chat_messages',
	'CHAT_ON'			=> DB_PREFIX.'chat_online',
	'PLACEMENT_ZONES' => DB_PREFIX.'placement_zones',
	'LAIR_TEMPLATES' => DB_PREFIX.'lair_templates',
	'LAIR_DOCTRINES' => DB_PREFIX.'lair_doctrines',
	'CONFIG'			=> DB_PREFIX.'config',
	'CRONJOBS'			=> DB_PREFIX.'cronjobs',
	'CRONJOBS_LOG'		=> DB_PREFIX.'cronjobs_log',
	'DIPLO'				=> DB_PREFIX.'diplo',
	'COMBAT_FAILURES' => DB_PREFIX.'combat_failures',
	'COMBAT_TELEMETRY'	=> DB_PREFIX.'combat_telemetry',
	'EXPEDITION_CONFIG'	=> DB_PREFIX.'expedition_config',
	'EXPEDITION_DAILY'	=> DB_PREFIX.'expedition_daily',
	'EXPEDITION_FOUND'	=> DB_PREFIX.'expedition_found',
	'EXPEDITION_LOG'		=> DB_PREFIX.'expedition_log',
	'FLEETS'			=> DB_PREFIX.'fleets',
	'RAID_LOG'		=> DB_PREFIX.'raid_log',
	'FLEETS_EVENT'		=> DB_PREFIX.'fleet_event',
	'LOG'				=> DB_PREFIX.'log',
	'LOG_FLEETS'		=> DB_PREFIX.'log_fleets',
	'LOSTPASSWORD'		=> DB_PREFIX.'lostpassword',
	'NEWS'				=> DB_PREFIX.'news',
	'NOTES'				=> DB_PREFIX.'notes',
	'MESSAGES'			=> DB_PREFIX.'messages',
	'MULTI'				=> DB_PREFIX.'multi',
	'PLANETS'			=> DB_PREFIX.'planets',
	'RW'				=> DB_PREFIX.'raports',
	'RECORDS'			=> DB_PREFIX.'records',
	'SESSION'			=> DB_PREFIX.'session',
	'SHORTCUTS'			=> DB_PREFIX.'shortcuts',
	'SPY_REPORTS'			=> DB_PREFIX.'spy_reports',
	'STATPOINTS'		=> DB_PREFIX.'statpoints',
	'RANKING_HOURLY'	=> DB_PREFIX.'ranking_hourly',
	'STATPOINTS_BUILD'	=> DB_PREFIX.'statpoints_build',
	'STATPOINTS_PREV'	=> DB_PREFIX.'statpoints_prev',
	'SYSTEM'		    => DB_PREFIX.'system',
	'TICKETS'			=> DB_PREFIX.'ticket',
	'TICKETS_ANSWER'	=> DB_PREFIX.'ticket_answer',
	'TICKETS_CATEGORY'	=> DB_PREFIX.'ticket_category',
	'TOPKB'				=> DB_PREFIX.'topkb',
	'TOPKB_USERS'		=> DB_PREFIX.'users_to_topkb',
	'USERS'				=> DB_PREFIX.'users',
	'USERS_ACS'			=> DB_PREFIX.'users_to_acs',
	'USERS_AUTH'		=> DB_PREFIX.'users_to_extauth',
	'USERS_VALID'	 	=> DB_PREFIX.'users_valid',
	'VARS'	 			=> DB_PREFIX.'vars',
	'VARS_RAPIDFIRE'	=> DB_PREFIX.'vars_rapidfire',
	'VARS_REQUIRE'	 	=> DB_PREFIX.'vars_requriements',
	'VARS_LOCK'	 		=> DB_PREFIX.'vars_lock',
);
// MOD-TABLES