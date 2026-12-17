-- Keep each planet or moon in a unique slot. Stop on conflicts before changing player data.
-- Insert each conflicting coordinate twice so the duplicate-key error identifies the slot.
-- The original rows and their owners stay intact.
CREATE TEMPORARY TABLE duplicate_planet_coordinates (
  coordinate varchar(100) NOT NULL,
  UNIQUE KEY duplicate_planet_coordinate (coordinate)
);
INSERT INTO duplicate_planet_coordinates (coordinate)
SELECT conflicts.coordinate FROM (
  SELECT CONCAT_WS(':', universe, galaxy, `system`, planet, planet_type) AS coordinate
  FROM `%PREFIX%planets`
  GROUP BY universe, galaxy, `system`, planet, planet_type
  HAVING COUNT(*) > 1
) AS conflicts CROSS JOIN (SELECT 1 UNION ALL SELECT 2) AS copies
ORDER BY conflicts.coordinate;
DROP TEMPORARY TABLE duplicate_planet_coordinates;
ALTER TABLE `%PREFIX%planets` DROP INDEX `universe`,
  ADD UNIQUE KEY `planet_coordinate` (`universe`,`galaxy`,`system`,`planet`,`planet_type`);
CREATE TABLE `%PREFIX%placement_zones` (
  `universe` tinyint unsigned NOT NULL,
  `galaxy` int unsigned NOT NULL,
  `expansions` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`universe`, `galaxy`)
) ENGINE=InnoDB;

-- Player activity records include forwarded addresses on all S19 installations.
SET @network_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%telemetry_network` ADD `forwarded_ip` varchar(45) CHARACTER SET ascii NOT NULL DEFAULT '''' AFTER `ip`, DROP PRIMARY KEY, ADD PRIMARY KEY (universe,actor,day,ip,forwarded_ip,client)',
  'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%telemetry_network'
    AND COLUMN_NAME = 'forwarded_ip');
PREPARE network_stmt FROM @network_sql;
EXECUTE network_stmt;
DEALLOCATE PREPARE network_stmt;

-- Universe rules for trading, debris, rankings, alliances, cleanup, combat and Corsair moons.
ALTER TABLE `%PREFIX%config` MODIFY `telemetry_settings` VARCHAR(4096) NOT NULL DEFAULT '{}' FIRST,
  MODIFY `Fleet_Cdr` tinyint(3) UNSIGNED NOT NULL DEFAULT '50',
  MODIFY `Defs_Cdr` tinyint(3) UNSIGNED NOT NULL DEFAULT '50',
  ADD `ranking_draw_points` bigint unsigned NOT NULL DEFAULT 0 AFTER `stat_last_update`,
  ADD `ranking_draw_date` varchar(10) NOT NULL DEFAULT '' AFTER `ranking_draw_points`,
  MODIFY `trade_allowed_ships` varchar(255) NOT NULL DEFAULT '202,203,204,205,206,207,208,209,210,211,212,213,214,215,216,217,218,219,220,221,222,223,224,227,228,229,230,231,232,233,234,235,236,237,239,249',
  MODIFY `trade_charge` varchar(5) NOT NULL DEFAULT '55',
  ADD `trader_fee` tinyint(3) UNSIGNED NOT NULL DEFAULT '20' AFTER `darkmatter_cost_trader`,
  MODIFY `debris_moon` tinyint(3) UNSIGNED NOT NULL DEFAULT '50',
  MODIFY `del_oldstuff` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  ADD `expedition_report_days` tinyint(3) UNSIGNED NOT NULL DEFAULT '7' AFTER `del_oldstuff`,
  ADD `hall_combat_days` smallint(5) UNSIGNED NOT NULL DEFAULT '0' AFTER `expedition_report_days`,
  ADD `hall_expedition_days` smallint(5) UNSIGNED NOT NULL DEFAULT '0' AFTER `hall_combat_days`,
  MODIFY `del_user_manually` tinyint(3) UNSIGNED NOT NULL DEFAULT '14',
  MODIFY `del_user_automatic` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  ADD `cleaner_last_run` varchar(500) NOT NULL DEFAULT '' AFTER `del_user_sendmail`,
  ADD `alliance_max_members` smallint(5) UNSIGNED NOT NULL DEFAULT '10' AFTER `alliance_create_min_points`,
  ADD `alliance_hostile_fleets` tinyint(1) UNSIGNED NOT NULL DEFAULT '1' AFTER `alliance_max_members`,
  MODIFY `achievements_colonization` int(11) NOT NULL DEFAULT '4',
  MODIFY `achievements_moon` int(11) NOT NULL DEFAULT '4',
  MODIFY `achievements_war` int(11) NOT NULL DEFAULT '4',
  MODIFY `achievements_time` int(11) NOT NULL DEFAULT '4',
  MODIFY `achievements_community` int(11) NOT NULL DEFAULT '4',
  MODIFY `achievements_darkmatter` int(11) NOT NULL DEFAULT '4',
  ADD `lair_start` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `achievements_lab`,
  ADD `combat_engine_level` tinyint(3) UNSIGNED NOT NULL DEFAULT '2' AFTER `lair_start`,
  ADD `combat_telemetry_until` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `combat_engine_level`,
  ADD `bastion_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `combat_telemetry_until`,
  ADD `corsair_moon_stops` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `bastion_chance`,
  ADD `corsair_mobile_moons` tinyint(3) UNSIGNED NOT NULL DEFAULT '1' AFTER `corsair_moon_stops`,
  ADD `mobile_moon_chance` tinyint(3) UNSIGNED NOT NULL DEFAULT '100' AFTER `corsair_mobile_moons`,
  ADD `mobile_moon_respawn` tinyint(1) UNSIGNED NOT NULL DEFAULT '1' AFTER `mobile_moon_chance`,
  ADD `bastion_respawn` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `mobile_moon_respawn`,
  ADD `corsair_moon_respawn` smallint(5) UNSIGNED NOT NULL DEFAULT '12' AFTER `bastion_respawn`,
  ADD `corsair_moon_trip` smallint(5) UNSIGNED NOT NULL DEFAULT '12' AFTER `corsair_moon_respawn`,
  ADD `corsair_daily_corvettes` smallint(5) UNSIGNED NOT NULL DEFAULT '100' AFTER `corsair_moon_trip`,
  ADD `corsair_bash` tinyint(1) UNSIGNED NOT NULL DEFAULT '1' AFTER `corsair_daily_corvettes`,
  ADD `post_mail_mode` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `corsair_bash`,
  ADD `post_mail_carry` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `post_mail_mode`,
  ADD `spawn_center` smallint(5) UNSIGNED NOT NULL DEFAULT '150' AFTER `post_mail_carry`,
  ADD `spawn_width` smallint(5) UNSIGNED NOT NULL DEFAULT '50' AFTER `spawn_center`,
  ADD `spawn_grow` smallint(5) UNSIGNED NOT NULL DEFAULT '10' AFTER `spawn_width`,
  ADD `spawn_fill` tinyint(3) UNSIGNED NOT NULL DEFAULT '30' AFTER `spawn_grow`,
  ADD `spawn_reserved` smallint(5) UNSIGNED NOT NULL DEFAULT '5' AFTER `spawn_fill`,
  ADD `spawn_neighbours` tinyint(1) UNSIGNED NOT NULL DEFAULT '1' AFTER `spawn_reserved`,
  ADD `spawn_one_per_system` tinyint(1) UNSIGNED NOT NULL DEFAULT '1' AFTER `spawn_neighbours`;
ALTER TABLE `%PREFIX%alliance` ADD `ally_member_rank` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `ally_events`;

-- Set season values and refresh the stock welcome text and module list.
UPDATE `%PREFIX%config` SET
  `fleet_speed` = 12500,
  `Defs_Cdr` = IF(`Defs_Cdr` = 0, 50, `Defs_Cdr`),
  `close_reason` = IF(`close_reason` = 'La V19 est arrivée!', 'La Saison 20 est arrivée !', `close_reason`),
  `OverviewNewsText` = IF(`OverviewNewsText` = 'La V19 se prépare!', 'La Saison 20 est lancée !', `OverviewNewsText`),
  `moduls` = IF(`moduls` = '1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;0;1', '1;1;1;1;1;1;1;1;0;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;1;0;1;1;1;1;1;1;0;1;1;1;1;1;1', `moduls`),
  `trade_allowed_ships` = '202,203,204,205,206,207,208,209,210,211,212,213,214,215,216,217,218,219,220,221,222,223,224,227,228,229,230,231,232,233,234,235,236,237,239,249',
  `trade_charge` = '55',
  `planet_factor` = 1.0,
  `debris_moon` = IF(`debris_moon` = 1, 50, `debris_moon`),
  `del_oldstuff` = 0,
  `del_user_manually` = 14,
  `del_user_automatic` = 0,
  `achievements_colonization` = 4,
  `achievements_moon` = 4,
  `achievements_war` = 4,
  `achievements_time` = 4,
  `achievements_community` = 4,
  `achievements_darkmatter` = 4;
-- Missing modules are on, Player activity (43) included, as on a new install.
UPDATE `%PREFIX%config` SET `moduls` = CONCAT(`moduls`,
  REPEAT(';1', 45 - (CHAR_LENGTH(`moduls`) - CHAR_LENGTH(REPLACE(`moduls`, ';', '')) + 1)))
WHERE CHAR_LENGTH(`moduls`) - CHAR_LENGTH(REPLACE(`moduls`, ';', '')) + 1 < 45;

-- Cancellation refunds
SET @queue_refund_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%config` ADD COLUMN `build_cancel_refund` tinyint(3) UNSIGNED NOT NULL DEFAULT ''75'' AFTER `max_elements_tech`',
  'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%config' AND COLUMN_NAME = 'build_cancel_refund');
PREPARE queue_refund_stmt FROM @queue_refund_sql;
EXECUTE queue_refund_stmt;
DEALLOCATE PREPARE queue_refund_stmt;

SET @queue_refund_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%config` ADD COLUMN `research_cancel_refund` tinyint(3) UNSIGNED NOT NULL DEFAULT ''100'' AFTER `build_cancel_refund`',
  'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%config' AND COLUMN_NAME = 'research_cancel_refund');
PREPARE queue_refund_stmt FROM @queue_refund_sql;
EXECUTE queue_refund_stmt;
DEALLOCATE PREPARE queue_refund_stmt;

-- A deleted inbox message was also hidden in Sent before this upgrade.
ALTER TABLE `%PREFIX%messages` ADD `outbox_hidden` tinyint(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `message_deleted`;
UPDATE `%PREFIX%messages` SET `outbox_hidden` = 1 WHERE `message_deleted` IS NOT NULL AND `message_sender` > 0;

-- Cleanup indexes
SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%messages` ADD KEY `owner_deleted_time` (`message_owner`,`message_deleted`,`message_time`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%messages' AND INDEX_NAME = 'owner_deleted_time');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%messages` ADD KEY `type_time` (`message_type`,`message_time`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%messages' AND INDEX_NAME = 'type_time');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%cronjobs_log` ADD KEY `executionTime` (`executionTime`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%cronjobs_log' AND INDEX_NAME = 'executionTime');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

-- Inbox, referral and Hall of Fame indexes
SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%messages` ADD KEY `idx_messages_owner_unread` (`message_owner`,`message_unread`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%messages' AND INDEX_NAME = 'idx_messages_owner_unread');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%messages` ADD KEY `idx_messages_owner_type_del_time` (`message_owner`,`message_type`,`message_deleted`,`message_time`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%messages' AND INDEX_NAME = 'idx_messages_owner_type_del_time');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%messages` ADD KEY `idx_messages_outbox` (`message_sender`,`outbox_hidden`,`message_time`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%messages' AND INDEX_NAME = 'idx_messages_outbox');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%users` ADD KEY `idx_users_ref_id` (`ref_id`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%users' AND INDEX_NAME = 'idx_users_ref_id');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

SET @db_opt_sql := (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `%PREFIX%topkb` ADD KEY `idx_topkb_rid` (`rid`)',
  'DO 0')
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%topkb' AND INDEX_NAME = 'idx_topkb_rid');
PREPARE db_opt_stmt FROM @db_opt_sql;
EXECUTE db_opt_stmt;
DEALLOCATE PREPARE db_opt_stmt;

-- Scheduled maintenance and staff roles.
-- Retire unused legacy cronjobs (referral, teamspeak, tracking, S19 spy report import) and disable inactive-mail by default.
-- The weekly PHP database dump (DumpCronjob) is left untouched and stays active.
DELETE FROM `%PREFIX%cronjobs` WHERE `class` IN ('ReferralCronjob', 'TeamSpeakCronjob', 'TrackingCronjob', 'SpyReportImportCronjob');
UPDATE `%PREFIX%cronjobs` SET `isActive` = 0 WHERE `class` = 'InactiveMailCronjob';
-- The next free id, so that an install and an upgrade give it the same one.
INSERT INTO `%PREFIX%cronjobs` (cronjobID,name,isActive,min,hours,dom,month,dow,class,nextTime)
SELECT COALESCE(MAX(cronjobID), 0) + 1,'Lair moves',1,'*/10','*','*','*','*','LairMoveCronjob',0 FROM `%PREFIX%cronjobs`
HAVING SUM(class = 'LairMoveCronjob') = 0;

-- Staff roles are now Joueur (0) / Moderateur (1) / Administrateur (3).
-- Legacy Operateur (2) rows become Moderateur, and per-page rights are dropped (access now follows the role).
UPDATE `%PREFIX%users` SET `authlevel` = 1 WHERE `authlevel` = 2;
UPDATE `%PREFIX%users` SET `rights` = NULL WHERE `rights` IS NOT NULL;

-- Combat and spy reports, simulator and player display preferences.
ALTER TABLE `%PREFIX%users` ADD `is_corsair` tinyint(1) NOT NULL DEFAULT '0' AFTER `authattack`,
  ADD `planet_list_style` tinyint(1) NOT NULL DEFAULT '1' AFTER `planet_sort_order`,
  MODIFY `settings_bud` tinyint(1) NOT NULL DEFAULT '0',
  ADD `class_corsair` tinyint(4) NOT NULL DEFAULT '0' AFTER `class_merchant`,
  ADD `corsair_moons_given` tinyint(1) NOT NULL DEFAULT '0' AFTER `class_corsair`,
  ADD `combatReportClassic` tinyint(1) NOT NULL DEFAULT '0' AFTER `spyMessagesMode`,
  ADD `spy_reports_view` tinyint(1) NOT NULL DEFAULT '1' AFTER `combatReportClassic`,
  ADD `spy_reports_keep` tinyint(3) unsigned NOT NULL DEFAULT '10' AFTER `spy_reports_view`,
  ADD `spy_delete_confirm` tinyint(1) NOT NULL DEFAULT '1' AFTER `spy_reports_keep`,
  ADD `oldSimulator` tinyint(1) NOT NULL DEFAULT '0' AFTER `spy_delete_confirm`,
  ADD `combatReportTab` tinyint(1) NOT NULL DEFAULT '0' AFTER `oldSimulator`,
  ADD `build_sub_style` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `combatReportTab`,
  ADD `sim_runs` smallint(5) UNSIGNED NOT NULL DEFAULT '200' AFTER `build_sub_style`;
-- Battle reports of large ACS fights are larger than TEXT (64 KB): MEDIUMTEXT holds 16 MB.
ALTER TABLE `%PREFIX%raports` MODIFY `raport` mediumtext NOT NULL;
ALTER TABLE `%PREFIX%topkb` ADD `moon` tinyint(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `universe`,
  ADD `kind` tinyint(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `moon`,
  ADD `category` tinyint(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `kind`,
  DROP INDEX `time`,
  ADD KEY `idx_topkb_category_units` (`universe`,`category`,`units`,`time`),
  ADD KEY `idx_topkb_category_time` (`universe`,`category`,`time`);
UPDATE `%PREFIX%users` SET `dpath` = 'gow' WHERE `dpath` = 'gaw';
CREATE TABLE `%PREFIX%combat_telemetry` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `time` int(11) UNSIGNED NOT NULL,
  `source` varchar(8) NOT NULL DEFAULT 'game',
  `level` tinyint(3) UNSIGNED NOT NULL DEFAULT 2,
  `engine` varchar(12) NOT NULL DEFAULT 'ronch',
  `fallback` tinyint(1) UNSIGNED NOT NULL DEFAULT 0,
  `ms` float NOT NULL DEFAULT 0,
  `peak_mb` float NOT NULL DEFAULT 0,
  `units` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `stacks` smallint(5) UNSIGNED NOT NULL DEFAULT 0,
  `players` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `rounds` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `time` (`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `%PREFIX%combat_failures` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `time` int(11) UNSIGNED NOT NULL,
  `level` tinyint(3) UNSIGNED NOT NULL,
  `source` varchar(16) NOT NULL,
  `attempt` tinyint(3) UNSIGNED NOT NULL,
  `seed` bigint DEFAULT NULL,
  `error` text NOT NULL,
  `composition` mediumtext NOT NULL,
  PRIMARY KEY (`id`),
  KEY `time` (`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fleet history, expedition outcomes, hourly rankings and raid totals.
ALTER TABLE `%PREFIX%log_fleets` ADD KEY `fleet_owner` (`fleet_owner`, `fleet_start_time`);
DELETE FROM `%PREFIX%log_fleets` WHERE `fleet_id` = 0;
ALTER TABLE `%PREFIX%log_fleets`
MODIFY `fleet_id` bigint(11) UNSIGNED NOT NULL AUTO_INCREMENT;
ALTER TABLE `%PREFIX%fleets` ADD `fleet_expedition_state` text DEFAULT NULL AFTER `hasCanceled`;
CREATE TABLE `%PREFIX%expedition_config` (
  `universe` tinyint(3) UNSIGNED NOT NULL,
  `settings` text NOT NULL,
  `updated_at` int(11) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`universe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;
CREATE TABLE `%PREFIX%expedition_log` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `owner` int(11) UNSIGNED NOT NULL,
  `universe` tinyint(3) UNSIGNED NOT NULL,
  `fleet_id` bigint(20) UNSIGNED NOT NULL,
  `ended_at` int(11) UNSIGNED NOT NULL,
  `galaxy` tinyint(3) UNSIGNED NOT NULL,
  `solar_system` smallint(5) UNSIGNED NOT NULL,
  `hours` tinyint(3) UNSIGNED NOT NULL,
  `hours_played` tinyint(3) UNSIGNED NOT NULL,
  `outcome` varchar(12) NOT NULL,
  `sent_metal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `sent_crystal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `sent_deuterium` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `net_metal` bigint(20) NOT NULL DEFAULT 0,
  `net_crystal` bigint(20) NOT NULL DEFAULT 0,
  `net_deuterium` bigint(20) NOT NULL DEFAULT 0,
  `lost_metal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `lost_crystal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `lost_deuterium` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `ships_found` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `ships_lost` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `treasures_spotted` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `treasures_kept` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `report_id` int(11) UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `owner_ended` (`owner`, `ended_at`),
  KEY `universe_ended` (`universe`, `ended_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `%PREFIX%expedition_daily` (
  `owner` int(11) UNSIGNED NOT NULL,
  `day` int(8) UNSIGNED NOT NULL,
  `universe` tinyint(3) UNSIGNED NOT NULL,
  `trips` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `sent_metal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `sent_crystal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `sent_deuterium` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `net_metal` bigint(20) NOT NULL DEFAULT 0,
  `net_crystal` bigint(20) NOT NULL DEFAULT 0,
  `net_deuterium` bigint(20) NOT NULL DEFAULT 0,
  `lost_metal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `lost_crystal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `lost_deuterium` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `ships_found` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `ships_lost` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `treasures_spotted` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `treasures_kept` int(11) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`owner`, `day`),
  KEY `universe_day` (`universe`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Season 20: ships found by expeditions, per player, day and ship, for the Expéditions pages.
CREATE TABLE `%PREFIX%expedition_found` (
  `owner` int(11) UNSIGNED NOT NULL,
  `day` int(8) UNSIGNED NOT NULL,
  `universe` tinyint(3) UNSIGNED NOT NULL,
  `ship_id` smallint(5) UNSIGNED NOT NULL,
  `amount` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`owner`, `day`, `ship_id`),
  KEY `universe_day` (`universe`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `%PREFIX%ranking_hourly` (
  `hour_id` int unsigned NOT NULL,
  `universe` tinyint unsigned NOT NULL,
  `id_owner` int unsigned NOT NULL,
  `points` double NOT NULL,
  `position` int unsigned NOT NULL,
  PRIMARY KEY (`hour_id`, `universe`, `id_owner`)
) ENGINE=InnoDB;
CREATE TABLE `%PREFIX%raid_log` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `owner` int(11) UNSIGNED NOT NULL,
  `universe` tinyint(3) UNSIGNED NOT NULL,
  `at` int(11) UNSIGNED NOT NULL,
  `kind` tinyint(1) UNSIGNED NOT NULL,
  `metal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `crystal` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `deuterium` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `universe_at` (`universe`, `at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Put fleet events in the Fleets tab and keep personal messages in the inbox.
ALTER TABLE `%PREFIX%messages` ADD `message_kind` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `message_type`;
UPDATE `%PREFIX%messages` SET `message_type` = IF(`message_sender` <> 0, 1, 5) WHERE `message_type` = 4;

-- Move the mailbox to the home planet at level one or higher. Cap jump gates at three.
ALTER TABLE `%PREFIX%planets` ADD `post_mail` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `sprungtor`;
UPDATE `%PREFIX%planets` p INNER JOIN `%PREFIX%users` u ON u.id_planet = p.id
SET p.post_mail = GREATEST(1, u.post_mail);
UPDATE `%PREFIX%planets` SET `sprungtor` = 3 WHERE `sprungtor` > 3;
ALTER TABLE `%PREFIX%users` DROP COLUMN `post_mail`,
  ADD `post_mail_progress` int(10) UNSIGNED NOT NULL DEFAULT '0' AFTER `darkmatter`;

-- Corsair corvettes, mobile moons, bastions and pirate lairs.
ALTER TABLE `%PREFIX%planets` ADD `corsair_corvette` bigint(20) UNSIGNED NOT NULL DEFAULT '0' AFTER `battleship_two_shipment`,
  ADD `lair_tier` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `percentShield`,
  ADD `moon_role` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `lair_tier`,
  ADD `moon_arrival` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `moon_role`,
  ADD `moon_origin` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `moon_arrival`,
  ADD `moon_departure` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `moon_origin`,
  ADD `lair_home_galaxy` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `moon_departure`,
  ADD `lair_home_system` smallint(5) UNSIGNED NOT NULL DEFAULT '0' AFTER `lair_home_galaxy`,
  ADD `lair_night` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `lair_home_system`,
  ADD `lair_step` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `lair_night`,
  ADD `abandoned_until` int(11) UNSIGNED NOT NULL DEFAULT '0' AFTER `lair_step`,
  ADD KEY `lair_tier` (`lair_tier`);
CREATE TABLE `%PREFIX%lair_templates` (
  `tier` tinyint(3) UNSIGNED NOT NULL AUTO_INCREMENT,
  `universe` tinyint(3) UNSIGNED NOT NULL,
  `name` varchar(32) NOT NULL DEFAULT 'Repaire Pirate',
  `owner_id` int(11) UNSIGNED NOT NULL DEFAULT '0',
  `target` smallint(5) UNSIGNED NOT NULL DEFAULT '0',
  `scaling` tinyint(1) UNSIGNED NOT NULL DEFAULT '1',
  `value` double(50,0) UNSIGNED NOT NULL DEFAULT '0',
  `curve` varchar(255) NOT NULL DEFAULT '',
  `leaning` decimal(3,2) UNSIGNED NOT NULL DEFAULT '0.50',
  `renewal_hour` tinyint(2) UNSIGNED NOT NULL DEFAULT '23',
  `daily_attacks` tinyint(3) UNSIGNED NOT NULL DEFAULT '3',
  `lair_attacks` tinyint(3) UNSIGNED NOT NULL DEFAULT '1',
  `size_min` decimal(3,2) UNSIGNED NOT NULL DEFAULT '0.60',
  `size_max` decimal(3,2) UNSIGNED NOT NULL DEFAULT '1.40',
  `depot_min` decimal(3,2) UNSIGNED NOT NULL DEFAULT '0.70',
  `depot_max` decimal(3,2) UNSIGNED NOT NULL DEFAULT '1.30',
  `mix_spread` decimal(3,2) UNSIGNED NOT NULL DEFAULT '0.30',
  `move_every` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  `move_radius` tinyint(3) UNSIGNED NOT NULL DEFAULT '10',
  PRIMARY KEY (`tier`),
  UNIQUE KEY `universe` (`universe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `%PREFIX%lair_doctrines` (
  `tier` tinyint(3) UNSIGNED NOT NULL,
  `slot` tinyint(3) UNSIGNED NOT NULL,
  `name` varchar(32) NOT NULL,
  `min_day` smallint(5) UNSIGNED NOT NULL DEFAULT '1',
  `force_factor` decimal(5,2) UNSIGNED NOT NULL DEFAULT '1.00',
  `weight` smallint(5) UNSIGNED NOT NULL DEFAULT '10',
  `garrison` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`tier`, `slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `%PREFIX%lair_templates` (`universe`, `name`, `target`, `scaling`, `value`, `curve`, `leaning`)
SELECT c.`uni`, 'Repaire Pirate', 18, 1, 280000, '1:30000:4.485:15;3:60000:5.692:55;7:240000:5.462:85;14:550000:3.65:125;21:876350:4.175:140;30:1390046:5.0:170;40:2150000:6.0:190;63:4540000:9.4:220;100:6810000:19.3:260', 0.50
FROM `%PREFIX%config` c
WHERE NOT EXISTS (SELECT 1 FROM `%PREFIX%lair_templates` t WHERE t.`universe` = c.`uni`)
ORDER BY c.`uni`;

INSERT INTO `%PREFIX%lair_doctrines` (`tier`, `slot`, `name`, `min_day`, `force_factor`, `weight`, `garrison`)
SELECT t.`tier`, d.`slot`, d.`name`, d.`min_day`, d.`force_factor`, d.`weight`, d.`garrison` FROM `%PREFIX%lair_templates` t
CROSS JOIN (SELECT 1 AS slot, 'Essaim' AS name, 3 AS min_day, 1.36 AS force_factor, 100 AS weight, '240,369;242,8;245,4;252,3' AS garrison
  UNION ALL SELECT 2, 'Rempart', 3, 1.50, 50, '240,308;242,44;245,16;252,7'
  UNION ALL SELECT 3, 'Rempart lourd', 3, 1.85, 50, '240,77;242,11;245,4;252,4'
  UNION ALL SELECT 4, 'Avant-garde', 3, 1.51, 100, '240,182;245,6;252,5'
  UNION ALL SELECT 5, 'Armada', 3, 1.55, 50, '240,232;242,24;245,6;252,5'
  UNION ALL SELECT 6, 'Armada lourde', 3, 1.92, 50, '240,232;242,24;245,6;252,9'
  UNION ALL SELECT 7, 'Frappe', 1, 1.62, 100, '245,12;252,11'
  UNION ALL SELECT 8, 'Lames', 3, 1.37, 100, '245,4;251,9;252,3'
  UNION ALL SELECT 9, 'Garde', 1, 1.42, 100, '242,22;245,3;252,2'
  UNION ALL SELECT 10, 'Bastion', 3, 1.18, 100, '240,137;245,3;252,1'
  UNION ALL SELECT 11, 'Maraudeurs', 3, 1.36, 100, '240,386;245,4;251,7;252,5'
  UNION ALL SELECT 12, 'Meute', 3, 1.40, 100, '242,13;245,2;251,8;252,3'
  UNION ALL SELECT 13, 'Voile', 1, 1.78, 100, '242,8;245,1;252,2'
  UNION ALL SELECT 14, 'Nuée', 3, 1.30, 100, '240,290;245,5;251,10;252,3'
  UNION ALL SELECT 15, 'Épée', 1, 1.42, 100, '245,3;251,19;252,6'
  UNION ALL SELECT 16, 'Mirage', 5, 2.10, 20, '252,1'
  UNION ALL SELECT 17, 'Colosse', 55, 1.25, 100, '245,49;246,1;251,88') d
WHERE NOT EXISTS (SELECT 1 FROM `%PREFIX%lair_doctrines` x WHERE x.`tier` = t.`tier`)
ORDER BY t.`tier`, d.`slot`;

-- Give populated universes a pirate account. New universes get one during account setup.
INSERT INTO `%PREFIX%users` (`username`, `password`, `email`, `email_2`, `lang`, `universe`, `ip_at_reg`, `register_time`, `onlinetime`, `dpath`, `timezone`, `is_corsair`, `inactive_mail`)
SELECT t.`name`, '!', CONCAT('lair', t.`tier`, '@corsairs.invalid'), CONCAT('lair', t.`tier`, '@corsairs.invalid'), c.`lang`, t.`universe`, '127.0.0.1', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 'gow', c.`timezone`, 1, 1
FROM `%PREFIX%lair_templates` t INNER JOIN `%PREFIX%config` c ON c.`uni` = t.`universe`
WHERE t.`owner_id` = 0 AND EXISTS (SELECT 1 FROM `%PREFIX%users` p WHERE p.`universe` = t.`universe`)
AND NOT EXISTS (SELECT 1 FROM `%PREFIX%users` u WHERE u.`universe` = t.`universe` AND u.`username` = t.`name`)
ORDER BY t.`tier`;

UPDATE `%PREFIX%lair_templates` t INNER JOIN `%PREFIX%users` u ON u.`universe` = t.`universe`
AND u.`email` = CONCAT('lair', t.`tier`, '@corsairs.invalid') AND u.`is_corsair` = 1
SET t.`owner_id` = u.`id` WHERE t.`owner_id` = 0;

-- Officer levels and alternative research requirements.
ALTER TABLE `%PREFIX%users` ADD `rpg_infini_prod` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `rpg_horus`,
  ADD `rpg_infini_combat` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `rpg_infini_prod`;
ALTER TABLE `%PREFIX%vars_requriements` ADD `anyGroup` tinyint(3) UNSIGNED NOT NULL DEFAULT '0' AFTER `requireLevel`;
UPDATE `%PREFIX%users` SET `rpg_geologue` = 15 WHERE `rpg_geologue` > 15;
UPDATE `%PREFIX%users` SET `rpg_amiral` = 15 WHERE `rpg_amiral` > 15;
UPDATE `%PREFIX%users` SET `rpg_technocrate` = 8 WHERE `rpg_technocrate` > 8;
UPDATE `%PREFIX%users` SET `rpg_defenseur` = 5 WHERE `rpg_defenseur` > 5;
UPDATE `%PREFIX%users` SET `rpg_espion` = 2 WHERE `rpg_espion` > 2;
UPDATE `%PREFIX%users` SET `rpg_commandant` = 8 WHERE `rpg_commandant` > 8;

-- Achievement milestones and totals from the rewards already claimed.
ALTER TABLE `%PREFIX%users` ADD `achievements_colonization4` int(11) NOT NULL DEFAULT '0' AFTER `achievements_colonization3`,
  ADD `achievements_moon4` int(11) NOT NULL DEFAULT '0' AFTER `achievements_moon3`,
  ADD `achievements_war4` int(11) NOT NULL DEFAULT '0' AFTER `achievements_war3`,
  ADD `achievements_time4` int(11) NOT NULL DEFAULT '0' AFTER `achievements_time3`,
  ADD `achievements_community4` int(11) NOT NULL DEFAULT '0' AFTER `achievements_community3`,
  ADD `ach_stay_ally_done` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `achievements_community4`,
  ADD `ach_moon_destroyed` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `ach_stay_ally_done`,
  ADD `ach_attacks` int(10) UNSIGNED NOT NULL DEFAULT '0' AFTER `ach_moon_destroyed`,
  ADD `ach_recycling_done` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `ach_attacks`,
  ADD `ach_expedition_done` int(10) UNSIGNED NOT NULL DEFAULT '0' AFTER `ach_recycling_done`,
  ADD `ach_acs_done` tinyint(1) UNSIGNED NOT NULL DEFAULT '0' AFTER `ach_expedition_done`,
  DROP COLUMN `achievements_darkmatter5`;
UPDATE `%PREFIX%users` SET
  achievements_mines = achievements_mines1 + achievements_mines2 + achievements_mines3 + achievements_mines4,
  achievements_tech = achievements_tech1 + achievements_tech2 + achievements_tech3 + achievements_tech4,
  achievements_engine = achievements_engine1 + achievements_engine2 + achievements_engine3 + achievements_engine4,
  achievements_colonization = achievements_colonization1 + achievements_colonization2 + achievements_colonization3 + achievements_colonization4,
  achievements_moon = achievements_moon1 + achievements_moon2 + achievements_moon3 + achievements_moon4,
  achievements_war = achievements_war1 + achievements_war2 + achievements_war3 + achievements_war4,
  achievements_destroy = achievements_destroy1 + achievements_destroy2 + achievements_destroy3 + achievements_destroy4,
  achievements_time = achievements_time1 + achievements_time2 + achievements_time3 + achievements_time4,
  achievements_storage = achievements_storage1 + achievements_storage2 + achievements_storage3 + achievements_storage4,
  achievements_community = achievements_community2 + achievements_community3 + achievements_community1 + achievements_community4,
  achievements_fleet = achievements_fleet1 + achievements_fleet2 + achievements_fleet3 + achievements_fleet4,
  achievements_darkmatter = achievements_darkmatter1 + achievements_darkmatter2 + achievements_darkmatter3 + achievements_darkmatter4,
  achievements_planet = achievements_planet1 + achievements_planet2 + achievements_planet3 + achievements_planet4,
  achievements_lab = achievements_lab1 + achievements_lab2 + achievements_lab3 + achievements_lab4;
UPDATE `%PREFIX%users` SET achievements =
  achievements_mines + achievements_tech + achievements_engine + achievements_colonization +
  achievements_moon + achievements_war + achievements_destroy + achievements_time +
  achievements_storage + achievements_community + achievements_fleet + achievements_darkmatter +
  achievements_planet + achievements_lab;

-- Tech tree visibility
SET @techtree_visible_missing := (SELECT COUNT(*) = 0
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '%PREFIX%vars' AND COLUMN_NAME = 'techtreeVisible');
SET @techtree_visible_sql := IF(@techtree_visible_missing = 1,
  'ALTER TABLE `%PREFIX%vars` ADD COLUMN `techtreeVisible` tinyint(1) UNSIGNED NOT NULL DEFAULT ''0''',
  'DO 0');
PREPARE techtree_visible_stmt FROM @techtree_visible_sql;
EXECUTE techtree_visible_stmt;
DEALLOCATE PREPARE techtree_visible_stmt;

-- Same elements as the former hardcoded list (DéDéBé 226, QuatSansDisse 238, Corvette 280, Corsaire 667).
-- Only set when the column was just added, so a second run never overwrites choices made on the admin page.
UPDATE `%PREFIX%vars` SET `techtreeVisible` = 1 WHERE `elementID` IN (226, 238, 667) AND @techtree_visible_missing = 1;

-- Retire obsolete ships.
DELETE FROM `%PREFIX%vars` WHERE `elementID` IN (225, 241, 243, 244, 247, 248, 250, 253, 254);

-- Buildings and research.
UPDATE `%PREFIX%vars` SET `factor` = 1.9, `production903` = '- (65 * $BuildLevel * pow(1.1, $BuildLevel) * (0.1 * $BuildLevelFactor))' WHERE `elementID` = 12;
UPDATE `%PREFIX%vars` SET `factor` = 3.0, `maxLevel` = 3 WHERE `elementID` = 43;
UPDATE `%PREFIX%vars` SET `class` = 0, `onPlanetType` = '1' WHERE `elementID` = 135;
UPDATE `%PREFIX%vars` SET `factor` = 5.0, `maxLevel` = 5, `cost901` = 10000, `cost902` = 8000, `cost903` = 3000 WHERE `elementID` = 140;

-- Ship costs, speed, cargo and combat stats.
UPDATE `%PREFIX%vars` SET `speed2` = 10000 WHERE `elementID` = 205;
UPDATE `%PREFIX%vars` SET `speedTech` = 5, `speed2` = 6000 WHERE `elementID` = 211;
UPDATE `%PREFIX%vars` SET `consumption1` = 750, `consumption2` = 750 WHERE `elementID` = 213;
UPDATE `%PREFIX%vars` SET `defend` = 500 WHERE `elementID` = 215;
UPDATE `%PREFIX%vars` SET `cost901` = 20000, `cost903` = 1000, `consumption1` = 60, `consumption2` = 60, `speed1` = 5000, `speed2` = 5000, `capacity` = 100000, `attack` = 5, `defend` = 100 WHERE `elementID` = 217;
UPDATE `%PREFIX%vars` SET `cost901` = 30000, `cost902` = 20000, `cost903` = 5000, `consumption2` = 300, `speed1` = 3000, `speed2` = 3000, `capacity` = 80000, `defend` = 200 WHERE `elementID` = 219;
UPDATE `%PREFIX%vars` SET `consumption2` = 10000 WHERE `elementID` = 220;
UPDATE `%PREFIX%vars` SET `defend` = 400 WHERE `elementID` = 221;
UPDATE `%PREFIX%vars` SET `speedTech` = 2, `speed1` = 12000, `speed2` = 12000, `attack` = 120, `defend` = 40 WHERE `elementID` = 223;
UPDATE `%PREFIX%vars` SET `speed1` = 13000, `speed2` = 13000 WHERE `elementID` = 224;
UPDATE `%PREFIX%vars` SET `cost902` = 1500, `cost903` = 1000, `cost921` = 2, `speed1` = 12000, `speed2` = 12000, `attack` = 165, `defend` = 80 WHERE `elementID` = 234;
UPDATE `%PREFIX%vars` SET `cost902` = 40000, `cost903` = 40000, `cost921` = 10, `speed1` = 15000, `speed2` = 15000 WHERE `elementID` = 235;
UPDATE `%PREFIX%vars` SET `cost901` = 60000, `cost902` = 30000, `cost921` = 10, `speed1` = 12000, `speed2` = 12000, `defend` = 1200 WHERE `elementID` = 236;
UPDATE `%PREFIX%vars` SET `cost901` = 60000, `cost902` = 50000, `cost903` = 15000, `cost921` = 20, `speed1` = 8000, `speed2` = 8000, `defend` = 1500 WHERE `elementID` = 237;
UPDATE `%PREFIX%vars` SET `cost901` = 1500, `cost902` = 750, `cost903` = 250, `speed1` = 13500, `speed2` = 13500 WHERE `elementID` = 240;
UPDATE `%PREFIX%vars` SET `cost901` = 17000, `cost902` = 8000, `cost903` = 4000, `speed1` = 15000, `speed2` = 15000, `attack` = 350, `defend` = 150 WHERE `elementID` = 242;
UPDATE `%PREFIX%vars` SET `cost901` = 55000, `cost902` = 50000, `cost903` = 21500, `cost921` = 0, `speed1` = 7000, `speed2` = 7000, `defend` = 900 WHERE `elementID` = 245;
UPDATE `%PREFIX%vars` SET `cost901` = 10000000, `cost903` = 2850000, `speed1` = 2000, `speed2` = 2000, `attack` = 175000, `defend` = 110000 WHERE `elementID` = 246;
UPDATE `%PREFIX%vars` SET `cost903` = 116500000 WHERE `elementID` = 255;
UPDATE `%PREFIX%vars` SET `cost901` = 20000, `cost902` = 20000, `cost903` = 1000, `cost921` = 1, `consumption1` = 90, `consumption2` = 90, `speedTech` = 3, `speed1` = 5500, `speed2` = 5500, `capacity` = 150000, `attack` = 150, `defend` = 250, `carriercapacity` = '' WHERE `elementID` = 249;
UPDATE `%PREFIX%vars` SET `cost901` = 50000, `cost902` = 25000, `cost903` = 10000, `speed1` = 11500, `speed2` = 11500, `attack` = 1600, `defend` = 850 WHERE `elementID` = 251;
UPDATE `%PREFIX%vars` SET `cost901` = 25000, `cost903` = 45000, `cost921` = 0, `consumption1` = 250, `consumption2` = 250, `speed1` = 14000, `speed2` = 14000, `attack` = 2200, `defend` = 1200 WHERE `elementID` = 252;
UPDATE `%PREFIX%vars` SET `speed2` = 10000 WHERE `elementID` = 266;
UPDATE `%PREFIX%vars` SET `speed2` = 12000 WHERE `elementID` = 267;
UPDATE `%PREFIX%vars` SET `speed2` = 12000 WHERE `elementID` = 268;
UPDATE `%PREFIX%vars` SET `speed2` = 12000 WHERE `elementID` = 269;
UPDATE `%PREFIX%vars` SET `speed2` = 14000 WHERE `elementID` = 270;
UPDATE `%PREFIX%vars` SET `speed2` = 14000 WHERE `elementID` = 271;
UPDATE `%PREFIX%vars` SET `speed2` = 14000 WHERE `elementID` = 272;
UPDATE `%PREFIX%vars` SET `speed2` = 14000 WHERE `elementID` = 273;
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(280, 'corsair_corvette', 200, '1,3', 0, 1.0, NULL, 12000, 2000, 12000, 0, 0, 100, 100, 6, 15000, 15000, NULL, NULL, NULL, NULL, 5000, 3000, 600, NULL, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 7, 0, NULL, 0);

-- Officers and class bonuses.
UPDATE `%PREFIX%vars` SET `maxLevel` = 15, `bonusResource` = 0.04 WHERE `elementID` = 601;
UPDATE `%PREFIX%vars` SET `maxLevel` = 15, `bonusAttack` = 0.03, `bonusDefensive` = 0.03, `bonusShield` = 0.03 WHERE `elementID` = 602;
UPDATE `%PREFIX%vars` SET `bonusAttack` = 0.0, `bonusDefensive` = 0.0, `bonusResourceStorage` = 0.1 WHERE `elementID` = 603;
UPDATE `%PREFIX%vars` SET `maxLevel` = 8, `bonusShipTime` = -0.04 WHERE `elementID` = 604;
UPDATE `%PREFIX%vars` SET `bonusBuildTime` = -0.03 WHERE `elementID` = 605;
UPDATE `%PREFIX%vars` SET `bonusResearchTime` = -0.06 WHERE `elementID` = 606;
UPDATE `%PREFIX%vars` SET `maxLevel` = 4, `bonusShipStorage` = 0.05 WHERE `elementID` = 607;
UPDATE `%PREFIX%vars` SET `maxLevel` = 5, `bonusDefensiveTime` = -0.06 WHERE `elementID` = 608;
UPDATE `%PREFIX%vars` SET `cost921` = 300, `bonusShield` = 0.15, `bonusResourceStorage` = 0.2 WHERE `elementID` = 609;
UPDATE `%PREFIX%vars` SET `maxLevel` = 2, `bonusSpyPower` = 1.0, `bonusSpyPowerUnit` = 1 WHERE `elementID` = 610;
UPDATE `%PREFIX%vars` SET `maxLevel` = 8 WHERE `elementID` = 611;
UPDATE `%PREFIX%vars` SET `cost921` = 200 WHERE `elementID` = 612;
UPDATE `%PREFIX%vars` SET `cost921` = 300, `bonusFleetSlots` = 2.0, `bonusFleetSlotsUnit` = 1 WHERE `elementID` = 614;
UPDATE `%PREFIX%vars` SET `cost921` = 800, `bonusBuildTime` = -0.1, `bonusResearchTime` = -0.1, `bonusResource` = 0.1 WHERE `elementID` = 615;
UPDATE `%PREFIX%vars` SET `cost921` = 800, `bonusAttack` = 0.2, `bonusDefensive` = 0.2, `bonusShield` = 0.2, `bonusResource` = 0.0, `bonusFlyTime` = -0.1, `bonusFleetSlots` = 10.0, `bonusPlanets` = 1.0, `bonusFleetSlotsUnit` = 1, `bonusPlanetsUnit` = 1 WHERE `elementID` = 616;
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(617, 'rpg_infini_prod', 600, '1,3', 0, 1.0, 255, 0, 0, 0, 0, 100, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.02, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(618, 'rpg_infini_combat', 600, '1,3', 0, 1.0, 255, 0, 0, 0, 0, 100, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.02, 0.02, 0.02, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
UPDATE `%PREFIX%vars` SET `factor` = 1.0 WHERE `elementID` = 658;
UPDATE `%PREFIX%vars` SET `factor` = 1.0, `bonusShipStorage` = 0.1 WHERE `elementID` = 659;
UPDATE `%PREFIX%vars` SET `factor` = 1.0, `bonusSpyPower` = 1.0, `bonusGateCoolTime` = -0.1, `bonusSpyPowerUnit` = 1 WHERE `elementID` = 660;
UPDATE `%PREFIX%vars` SET `factor` = 1.0, `bonusEnergy` = 0.4 WHERE `elementID` = 661;
UPDATE `%PREFIX%vars` SET `factor` = 1.0, `bonusMoreFound` = 0.01 WHERE `elementID` = 662;
UPDATE `%PREFIX%vars` SET `factor` = 1.0, `maxLevel` = 5, `cost921` = 100 WHERE `elementID` = 663;
UPDATE `%PREFIX%vars` SET `factor` = 1.0 WHERE `elementID` = 664;
UPDATE `%PREFIX%vars` SET `factor` = 1.0, `bonusBuildTime` = -0.1 WHERE `elementID` = 665;
UPDATE `%PREFIX%vars` SET `factor` = 1.0 WHERE `elementID` = 666;
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(667, 'class_corsair', 600, '1,3', 0, 1.0, 1, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 1);

-- Achievement bonuses.
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.03 WHERE `elementID` = 1113;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.03 WHERE `elementID` = 1114;
UPDATE `%PREFIX%vars` SET `bonusDefensiveTime` = -0.02, `bonusResource` = 0.0 WHERE `elementID` = 1115;
UPDATE `%PREFIX%vars` SET `bonusDefensiveTime` = -0.03, `bonusResource` = 0.0 WHERE `elementID` = 1116;
UPDATE `%PREFIX%vars` SET `bonusDefensiveTime` = -0.05, `bonusResource` = 0.0 WHERE `elementID` = 1117;
UPDATE `%PREFIX%vars` SET `bonusDefensiveTime` = -0.05, `bonusResource` = 0.0 WHERE `elementID` = 1118;
UPDATE `%PREFIX%vars` SET `bonusFlyTime` = 0.0, `bonusFleetSlots` = 1.0 WHERE `elementID` = 1119;
UPDATE `%PREFIX%vars` SET `bonusFlyTime` = 0.0, `bonusFleetSlots` = 1.0 WHERE `elementID` = 1120;
UPDATE `%PREFIX%vars` SET `bonusFlyTime` = 0.0, `bonusFleetSlots` = 1.0 WHERE `elementID` = 1121;
UPDATE `%PREFIX%vars` SET `bonusFlyTime` = 0.0, `bonusFleetSlots` = 1.0 WHERE `elementID` = 1122;
UPDATE `%PREFIX%vars` SET `bonusEnergy` = 0.02, `bonusFlyTime` = 0.0 WHERE `elementID` = 1123;
UPDATE `%PREFIX%vars` SET `bonusEnergy` = 0.03, `bonusFlyTime` = 0.0 WHERE `elementID` = 1124;
UPDATE `%PREFIX%vars` SET `bonusEnergy` = 0.04, `bonusPlanets` = 0.0, `bonusPlanetsUnit` = 0 WHERE `elementID` = 1125;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.0, `bonusResourceStorage` = 0.02 WHERE `elementID` = 1126;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.0, `bonusResourceStorage` = 0.04 WHERE `elementID` = 1127;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.05, `bonusPlanets` = 0.0, `bonusPlanetsUnit` = 0 WHERE `elementID` = 1128;
UPDATE `%PREFIX%vars` SET `bonusAttack` = 0.02, `bonusDefensive` = 0.02, `bonusShield` = 0.02 WHERE `elementID` = 1130;
UPDATE `%PREFIX%vars` SET `bonusAttack` = 0.03, `bonusDefensive` = 0.03, `bonusShield` = 0.03 WHERE `elementID` = 1131;
UPDATE `%PREFIX%vars` SET `bonusShipTime` = -0.02, `bonusFlyTime` = 0.0 WHERE `elementID` = 1132;
UPDATE `%PREFIX%vars` SET `bonusShipTime` = -0.03, `bonusFlyTime` = 0.0 WHERE `elementID` = 1133;
UPDATE `%PREFIX%vars` SET `bonusShipTime` = -0.05, `bonusFlyTime` = 0.0 WHERE `elementID` = 1134;
UPDATE `%PREFIX%vars` SET `bonusShipTime` = -0.05, `bonusFlyTime` = 0.0 WHERE `elementID` = 1135;
UPDATE `%PREFIX%vars` SET `bonusBuildTime` = -0.03, `bonusResearchTime` = -0.03, `bonusShipTime` = 0.0 WHERE `elementID` = 1136;
UPDATE `%PREFIX%vars` SET `bonusBuildTime` = -0.01 WHERE `elementID` = 1137;
UPDATE `%PREFIX%vars` SET `bonusResearchTime` = -0.02 WHERE `elementID` = 1138;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.03 WHERE `elementID` = 1139;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.05 WHERE `elementID` = 1140;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.08 WHERE `elementID` = 1141;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.12 WHERE `elementID` = 1142;
UPDATE `%PREFIX%vars` SET `bonusDefensive` = 0.01, `bonusFlyTime` = 0.0 WHERE `elementID` = 1143;
UPDATE `%PREFIX%vars` SET `bonusShipStorage` = 0.02, `bonusFlyTime` = 0.0 WHERE `elementID` = 1146;
UPDATE `%PREFIX%vars` SET `bonusShipStorage` = 0.02, `bonusFlyTime` = 0.0 WHERE `elementID` = 1147;
UPDATE `%PREFIX%vars` SET `bonusShipStorage` = 0.02, `bonusFlyTime` = 0.0 WHERE `elementID` = 1148;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.0, `bonusShipStorage` = 0.02 WHERE `elementID` = 1149;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.0, `bonusShipStorage` = 0.03 WHERE `elementID` = 1150;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.0, `bonusShipStorage` = 0.04 WHERE `elementID` = 1151;
UPDATE `%PREFIX%vars` SET `bonusResourceStorage` = 0.0, `bonusShipStorage` = 0.05 WHERE `elementID` = 1152;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.01 WHERE `elementID` = 1154;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.01 WHERE `elementID` = 1155;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.03 WHERE `elementID` = 1156;
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.0 WHERE `elementID` = 1160;
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(1161, 'achievements_community1', 800, '1,3', 0, 1.0, NULL, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.01, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(1162, 'achievements_community4', 800, '1,3', 0, 1.0, NULL, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, -0.01, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(1163, 'achievements_colonization4', 800, '1,3', 0, 1.0, NULL, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.06, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(1164, 'achievements_moon4', 800, '1,3', 0, 1.0, NULL, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.06, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(1165, 'achievements_war4', 800, '1,3', 0, 1.0, NULL, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.03, 0.03, 0.03, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);
INSERT INTO `%PREFIX%vars` (`elementID`, `name`, `class`, `onPlanetType`, `onePerPlanet`, `factor`, `maxLevel`, `cost901`, `cost902`, `cost903`, `cost911`, `cost921`, `consumption1`, `consumption2`, `speedTech`, `speed1`, `speed2`, `speed2Tech`, `speed2onLevel`, `speed3Tech`, `speed3onLevel`, `capacity`, `attack`, `defend`, `timeBonus`, `bonusAttack`, `bonusDefensive`, `bonusShield`, `bonusBuildTime`, `bonusResearchTime`, `bonusShipTime`, `bonusDefensiveTime`, `bonusResource`, `bonusEnergy`, `bonusResourceStorage`, `bonusShipStorage`, `bonusFlyTime`, `bonusFleetSlots`, `bonusPlanets`, `bonusSpyPower`, `bonusExpedition`, `bonusGateCoolTime`, `bonusMoreFound`, `bonusAttackUnit`, `bonusDefensiveUnit`, `bonusShieldUnit`, `bonusBuildTimeUnit`, `bonusResearchTimeUnit`, `bonusShipTimeUnit`, `bonusDefensiveTimeUnit`, `bonusResourceUnit`, `bonusEnergyUnit`, `bonusResourceStorageUnit`, `bonusShipStorageUnit`, `bonusFlyTimeUnit`, `bonusFleetSlotsUnit`, `bonusPlanetsUnit`, `bonusSpyPowerUnit`, `bonusExpeditionUnit`, `bonusGateCoolTimeUnit`, `bonusMoreFoundUnit`, `speedFleetFactor`, `production901`, `production902`, `production903`, `production911`, `production921`, `storage901`, `storage902`, `storage903`, `shipclass`, `nodebris`, `carriercapacity`, `techtreeVisible`) VALUES
(1166, 'achievements_time4', 800, '1,3', 0, 1.0, NULL, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0, 0.0, 0.0, -0.03, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, NULL, 0);

-- Shipyard locks.
DELETE FROM `%PREFIX%vars_lock` WHERE (`elementID`, `lockID`) IN (
  (241, 21), (242, 21), (243, 21), (244, 21), (247, 21), (248, 21), (249, 21),
  (250, 21), (251, 21), (253, 21), (254, 21));
INSERT INTO `%PREFIX%vars_lock` (`elementID`, `lockID`, `locked`) VALUES
(242, 21, 1),
(251, 21, 1),
(652, 667, 1),
(653, 667, 1),
(654, 667, 1),
(655, 667, 1),
(656, 667, 1),
(667, 652, 1),
(667, 653, 1),
(667, 654, 1),
(667, 655, 1),
(667, 656, 1);

-- Elements that need a class or a research switched off at install start switched off too.
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `requireID`, `requireLevel`, `anyGroup`) VALUES
(137, 651, 1, 0),
(138, 651, 1, 0),
(139, 651, 1, 0),
(143, 651, 1, 0),
(144, 651, 1, 0),
(232, 651, 1, 0),
(239, 651, 1, 0),
(266, 651, 1, 0),
(267, 651, 1, 0),
(268, 651, 1, 0),
(269, 651, 1, 0),
(270, 651, 1, 0),
(271, 651, 1, 0),
(272, 651, 1, 0),
(273, 651, 1, 0),
(274, 651, 1, 0),
(275, 651, 1, 0),
(276, 651, 1, 0),
(277, 651, 1, 0),
(278, 651, 1, 0),
(279, 651, 1, 0),
(416, 651, 1, 0),
(417, 651, 1, 0);

-- Research, officer and ship prerequisites.
DELETE FROM `%PREFIX%vars_requriements` WHERE (`elementID`, `requireID`) IN (
  (6, 14), (6, 31), (6, 123), (142, 109), (142, 110), (142, 111), (142, 118),
  (214, 136), (216, 136), (217, 21), (217, 111), (217, 117), (218, 109), (218, 110),
  (218, 111), (218, 118), (219, 21), (219, 109), (219, 110), (219, 111), (221, 118),
  (223, 118), (225, 21), (225, 114), (225, 118), (225, 136), (225, 199), (225, 231),
  (233, 136), (234, 117), (234, 136), (234, 663), (235, 136), (235, 663), (236, 663),
  (237, 663), (241, 140), (242, 140), (243, 140), (244, 140), (245, 140), (246, 140),
  (247, 140), (247, 142), (249, 140), (250, 140), (251, 140), (252, 140), (253, 140),
  (254, 140), (255, 140), (603, 601), (604, 602), (605, 601), (605, 603), (606, 601),
  (606, 603), (607, 605), (608, 606), (609, 601), (609, 603), (609, 606), (609, 607),
  (609, 608), (610, 602), (610, 604), (611, 602), (611, 604), (612, 610), (613, 611),
  (614, 602), (614, 604), (614, 610), (614, 611), (614, 613), (615, 614), (616, 609));
INSERT INTO `%PREFIX%vars_requriements` (`elementID`, `requireID`, `requireLevel`, `anyGroup`) VALUES
(6, 14, 12, 0),
(6, 31, 13, 0),
(6, 123, 4, 0),
(142, 109, 18, 0),
(142, 110, 18, 0),
(142, 111, 18, 0),
(142, 118, 18, 0),
(214, 136, 2, 0),
(216, 118, 10, 0),
(216, 136, 3, 0),
(217, 21, 12, 0),
(217, 111, 12, 0),
(217, 118, 12, 0),
(218, 109, 18, 0),
(218, 110, 18, 0),
(218, 111, 18, 0),
(218, 118, 18, 0),
(219, 21, 14, 0),
(219, 109, 14, 0),
(219, 110, 14, 0),
(219, 111, 14, 0),
(221, 118, 7, 0),
(223, 117, 8, 0),
(233, 118, 12, 0),
(233, 136, 5, 0),
(234, 118, 1, 0),
(234, 136, 1, 0),
(234, 666, 1, 0),
(235, 136, 2, 0),
(235, 666, 2, 0),
(236, 666, 3, 0),
(237, 666, 4, 0),
(242, 117, 4, 0),
(242, 140, 1, 0),
(245, 118, 6, 0),
(245, 140, 4, 0),
(246, 118, 10, 0),
(246, 140, 5, 0),
(249, 21, 12, 0),
(249, 110, 10, 0),
(249, 111, 12, 0),
(249, 114, 10, 0),
(249, 118, 10, 0),
(249, 136, 4, 0),
(249, 666, 5, 0),
(251, 118, 5, 0),
(251, 140, 2, 0),
(252, 118, 6, 0),
(252, 140, 3, 0),
(255, 140, 5, 0),
(280, 667, 1, 0),
(603, 601, 3, 0),
(604, 602, 3, 0),
(605, 601, 5, 0),
(606, 601, 5, 0),
(606, 605, 2, 0),
(607, 603, 3, 0),
(608, 603, 5, 0),
(609, 608, 3, 0),
(610, 602, 3, 0),
(611, 602, 5, 0),
(612, 602, 5, 0),
(612, 604, 4, 0),
(613, 602, 8, 0),
(613, 611, 4, 0),
(614, 613, 2, 0),
(615, 601, 10, 0),
(615, 603, 5, 0),
(615, 605, 5, 0),
(615, 606, 5, 0),
(616, 602, 10, 0),
(616, 604, 6, 0),
(616, 611, 6, 0),
(616, 613, 3, 0),
(617, 615, 1, 1),
(617, 616, 1, 1),
(618, 615, 1, 1),
(618, 616, 1, 1);

-- Rapid fire by attacker and target, one row per matchup.
DELETE FROM `%PREFIX%vars_rapidfire` WHERE (`elementID`, `rapidfireID`) IN (
  (205, 241), (205, 249), (206, 204), (206, 240), (206, 248), (211, 239), (211, 401),
  (211, 402), (213, 235), (213, 244), (213, 252), (213, 402), (215, 241), (215, 249),
  (216, 225), (216, 241), (216, 243), (216, 244), (216, 248), (216, 249), (216, 250),
  (216, 253), (218, 241), (218, 243), (218, 244), (218, 248), (218, 249), (218, 250),
  (218, 253), (221, 205), (221, 206), (221, 248), (222, 215), (222, 243), (222, 248),
  (222, 250), (223, 204), (223, 206), (223, 240), (223, 248), (224, 248), (225, 202),
  (225, 203), (225, 204), (225, 205), (225, 206), (225, 207), (225, 208), (225, 209),
  (225, 210), (225, 211), (225, 212), (225, 213), (225, 215), (225, 221), (225, 222),
  (225, 223), (225, 224), (225, 226), (225, 227), (225, 228), (225, 231), (225, 234),
  (225, 235), (225, 236), (225, 237), (225, 239), (225, 240), (225, 241), (225, 242),
  (225, 243), (225, 244), (225, 245), (225, 248), (225, 249), (225, 250), (225, 251),
  (225, 252), (225, 253), (225, 256), (225, 257), (225, 258), (225, 259), (225, 260),
  (225, 261), (225, 262), (225, 263), (225, 264), (225, 265), (225, 266), (225, 267),
  (225, 268), (225, 269), (225, 270), (225, 271), (225, 272), (225, 273), (225, 401),
  (225, 402), (225, 403), (225, 404), (225, 405), (225, 416), (225, 417), (226, 225),
  (226, 241), (226, 243), (226, 244), (226, 247), (226, 248), (226, 250), (226, 253),
  (226, 254), (230, 241), (230, 243), (230, 244), (230, 248), (230, 249), (230, 250),
  (230, 253), (231, 248), (233, 225), (233, 241), (233, 243), (233, 244), (233, 248),
  (233, 249), (233, 250), (233, 253), (233, 254), (234, 206), (234, 248), (235, 243),
  (235, 248), (235, 250), (236, 204), (236, 205), (236, 248), (237, 235), (237, 244),
  (237, 402), (238, 225), (238, 241), (238, 243), (238, 244), (238, 247), (238, 248),
  (238, 250), (238, 253), (238, 254), (241, 210), (241, 212), (241, 226), (242, 223),
  (242, 239), (242, 248), (243, 204), (243, 205), (243, 206), (243, 210), (243, 212),
  (243, 226), (243, 239), (243, 240), (243, 248), (243, 266), (243, 267), (243, 268),
  (243, 269), (243, 270), (243, 271), (243, 272), (243, 273), (244, 204), (244, 205),
  (244, 206), (244, 207), (244, 210), (244, 211), (244, 212), (244, 215), (244, 221),
  (244, 223), (244, 224), (244, 226), (244, 227), (244, 228), (244, 234), (244, 236),
  (244, 239), (244, 240), (244, 242), (244, 243), (244, 248), (244, 250), (244, 251),
  (244, 266), (244, 267), (244, 268), (244, 269), (244, 270), (244, 271), (244, 272),
  (244, 273), (245, 215), (245, 222), (245, 244), (245, 402), (246, 225), (246, 241),
  (246, 243), (246, 244), (246, 245), (246, 248), (246, 249), (246, 250), (246, 253),
  (247, 202), (247, 203), (247, 204), (247, 205), (247, 206), (247, 207), (247, 208),
  (247, 209), (247, 210), (247, 211), (247, 212), (247, 213), (247, 215), (247, 221),
  (247, 222), (247, 223), (247, 224), (247, 226), (247, 227), (247, 228), (247, 231),
  (247, 234), (247, 235), (247, 236), (247, 237), (247, 239), (247, 240), (247, 241),
  (247, 242), (247, 243), (247, 244), (247, 245), (247, 248), (247, 249), (247, 250),
  (247, 251), (247, 252), (247, 253), (247, 266), (247, 267), (247, 268), (247, 269),
  (247, 270), (247, 271), (247, 272), (247, 273), (247, 401), (247, 402), (247, 403),
  (247, 404), (247, 405), (247, 416), (247, 417), (248, 204), (248, 205), (248, 210),
  (248, 212), (248, 226), (248, 239), (248, 256), (248, 257), (248, 258), (248, 259),
  (248, 260), (248, 261), (248, 262), (248, 263), (248, 264), (248, 265), (250, 204),
  (250, 206), (250, 210), (250, 212), (250, 223), (250, 226), (250, 227), (250, 234),
  (250, 239), (250, 240), (250, 248), (250, 266), (250, 267), (250, 268), (250, 269),
  (250, 270), (250, 271), (250, 272), (250, 273), (250, 401), (251, 204), (251, 205),
  (251, 206), (251, 248), (252, 207), (252, 211), (252, 215), (252, 221), (252, 223),
  (252, 243), (252, 248), (252, 250), (253, 210), (253, 212), (253, 215), (253, 222),
  (253, 226), (253, 228), (253, 235), (253, 239), (253, 244), (253, 252), (253, 402),
  (253, 416), (253, 417), (254, 202), (254, 203), (254, 204), (254, 205), (254, 206),
  (254, 207), (254, 208), (254, 209), (254, 210), (254, 211), (254, 212), (254, 213),
  (254, 215), (254, 221), (254, 222), (254, 223), (254, 224), (254, 225), (254, 226),
  (254, 227), (254, 228), (254, 230), (254, 231), (254, 234), (254, 235), (254, 236),
  (254, 237), (254, 239), (254, 240), (254, 241), (254, 242), (254, 243), (254, 244),
  (254, 245), (254, 248), (254, 249), (254, 250), (254, 251), (254, 252), (254, 253),
  (254, 266), (254, 267), (254, 268), (254, 269), (254, 270), (254, 271), (254, 272),
  (254, 273), (254, 274), (254, 401), (254, 402), (254, 403), (254, 404), (254, 405),
  (254, 414), (254, 415), (254, 416), (254, 417), (255, 241), (255, 243), (255, 244),
  (255, 248), (255, 249), (255, 250), (255, 253), (405, 248), (414, 248), (415, 248));
INSERT INTO `%PREFIX%vars_rapidfire` (`elementID`, `rapidfireID`, `shoots`) VALUES
(206, 204, 8),
(206, 234, 2),
(206, 240, 10),
(207, 242, 2),
(207, 280, 5),
(211, 239, 15),
(211, 401, 30),
(211, 402, 30),
(213, 217, 2),
(213, 219, 2),
(213, 224, 2),
(213, 235, 5),
(213, 240, 3),
(213, 242, 3),
(213, 249, 2),
(213, 251, 3),
(213, 252, 5),
(213, 280, 2),
(213, 402, 20),
(215, 204, 3),
(215, 223, 3),
(215, 224, 2),
(215, 240, 10),
(215, 242, 3),
(215, 280, 3),
(216, 217, 15),
(216, 219, 15),
(216, 220, 5),
(216, 249, 15),
(216, 280, 100),
(218, 217, 15),
(218, 219, 15),
(218, 220, 5),
(218, 249, 15),
(218, 280, 100),
(221, 205, 3),
(221, 206, 2),
(222, 202, 5),
(222, 203, 2),
(222, 215, 3),
(222, 217, 2),
(222, 219, 2),
(222, 249, 2),
(222, 280, 6),
(223, 204, 2),
(223, 240, 2),
(224, 202, 3),
(224, 203, 2),
(224, 242, 2),
(226, 280, 1000),
(230, 217, 15),
(230, 219, 15),
(230, 249, 15),
(230, 280, 100),
(232, 280, 3),
(233, 217, 15),
(233, 219, 15),
(233, 220, 5),
(233, 249, 15),
(233, 280, 100),
(234, 242, 3),
(235, 202, 5),
(235, 203, 2),
(235, 217, 2),
(235, 249, 2),
(235, 280, 7),
(236, 204, 6),
(236, 205, 6),
(236, 242, 4),
(236, 280, 3),
(237, 217, 2),
(237, 219, 2),
(237, 224, 2),
(237, 235, 10),
(237, 240, 3),
(237, 251, 3),
(237, 280, 7),
(237, 402, 20),
(238, 280, 1000000),
(242, 223, 3),
(242, 239, 20),
(245, 213, 4),
(245, 215, 7),
(245, 222, 7),
(245, 240, 3),
(245, 246, 2),
(245, 402, 20),
(246, 217, 15),
(246, 219, 15),
(246, 220, 5),
(246, 249, 15),
(246, 280, 100),
(251, 204, 6),
(251, 205, 6),
(251, 245, 2),
(252, 202, 5),
(252, 203, 2),
(252, 207, 8),
(252, 211, 10),
(252, 215, 8),
(252, 217, 2),
(252, 221, 8),
(252, 223, 12),
(252, 249, 2),
(255, 217, 15),
(255, 219, 15),
(255, 220, 5),
(255, 249, 15),
(255, 280, 100),
(280, 202, 5),
(280, 203, 3),
(280, 204, 10),
(280, 205, 6),
(280, 206, 3),
(280, 208, 3),
(280, 209, 3),
(280, 210, 10),
(280, 212, 10),
(280, 217, 2),
(280, 219, 2),
(280, 223, 4),
(280, 234, 4),
(280, 236, 2),
(280, 240, 30),
(280, 242, 5),
(280, 245, 2),
(280, 249, 2),
(280, 251, 3),
(280, 252, 2),
(280, 401, 6),
(280, 402, 6),
(245, 202, 3),
(245, 203, 2),
(245, 217, 2),
(245, 249, 2),
(280, 403, 2);

CREATE TABLE IF NOT EXISTS `%PREFIX%telemetry_actions` (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    universe TINYINT UNSIGNED NOT NULL,
    actor INT UNSIGNED NOT NULL,
    at INT UNSIGNED NOT NULL,
    kind TINYINT UNSIGNED NOT NULL,
    planet INT UNSIGNED NOT NULL DEFAULT 0,
    target INT UNSIGNED NOT NULL DEFAULT 0,
    ref BIGINT UNSIGNED NOT NULL DEFAULT 0,
    element SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    amount DOUBLE NOT NULL DEFAULT 0,
    data VARCHAR(128) DEFAULT NULL,
    PRIMARY KEY (id),
    KEY actor_actions (universe,actor,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Keep four-byte characters (emoji) in every text column, as the connections do.
-- CONVERT TO widens TEXT types; the next statements restore them.
ALTER TABLE `%PREFIX%aks` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%alliance` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%alliance_ranks` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%alliance_request` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%banned` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%buddy` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%buddy_request` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%chat_bans` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%chat_invitations` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%chat_messages` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%chat_online` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%config` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%cronjobs` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%cronjobs_log` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%diplo` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%fleets` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%fleet_event` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%log` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%log_fleets` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%lostpassword` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%messages` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%multi` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%news` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%notes` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%planets` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%raports` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%records` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%session` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%shortcuts` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%spy_reports` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%statpoints` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%system` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%ticket` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%ticket_answer` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%ticket_category` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%topkb` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%users` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%users_to_acs` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%users_to_extauth` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%users_to_topkb` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%users_valid` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%vars` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%vars_lock` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%vars_rapidfire` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%vars_requriements` CONVERT TO CHARACTER SET utf8mb4;
ALTER TABLE `%PREFIX%alliance`
  MODIFY `ally_description` text,
  MODIFY `ally_text` text;
ALTER TABLE `%PREFIX%alliance_request`
  MODIFY `text` text NOT NULL;
ALTER TABLE `%PREFIX%buddy_request`
  MODIFY `text` text NOT NULL;
ALTER TABLE `%PREFIX%chat_messages`
  MODIFY `text` text COLLATE utf8mb4_bin;
ALTER TABLE `%PREFIX%config`
  MODIFY `close_reason` text NOT NULL,
  MODIFY `OverviewNewsText` text NOT NULL,
  MODIFY `disclamerAddress` text NOT NULL,
  MODIFY `disclamerPhone` text NOT NULL,
  MODIFY `disclamerMail` text NOT NULL,
  MODIFY `disclamerNotice` text NOT NULL;
ALTER TABLE `%PREFIX%fleets`
  MODIFY `fleet_array` text,
  MODIFY `fleet_expedition_state` text DEFAULT NULL;
ALTER TABLE `%PREFIX%log`
  MODIFY `data` text NOT NULL;
ALTER TABLE `%PREFIX%log_fleets`
  MODIFY `fleet_array` text;
ALTER TABLE `%PREFIX%messages`
  MODIFY `message_text` text;
ALTER TABLE `%PREFIX%news`
  MODIFY `text` text NOT NULL;
ALTER TABLE `%PREFIX%notes`
  MODIFY `text` text;
ALTER TABLE `%PREFIX%planets`
  MODIFY `b_building_id` text,
  MODIFY `b_hangar_id` text;
ALTER TABLE `%PREFIX%raports`
  MODIFY `raport` mediumtext NOT NULL;
ALTER TABLE `%PREFIX%spy_reports`
  MODIFY `payload` mediumtext NOT NULL;
ALTER TABLE `%PREFIX%ticket_answer`
  MODIFY `message` mediumtext NOT NULL;
ALTER TABLE `%PREFIX%users`
  MODIFY `rights` text,
  MODIFY `b_tech_queue` text;
ALTER TABLE `%PREFIX%vars`
  MODIFY `carriercapacity` text;
