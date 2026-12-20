ALTER TABLE `%PREFIX%config`
  ADD `ranking_corsair` tinyint unsigned NOT NULL DEFAULT 0,
  ADD `ranking_staff` tinyint unsigned NOT NULL DEFAULT 0,
  ADD `ranking_admin` tinyint unsigned NOT NULL DEFAULT 0,
  ADD `activity_mode` tinyint unsigned NOT NULL DEFAULT 0 AFTER `alliance_hostile_fleets`,
  ADD `galaxy_star_minutes` smallint unsigned NOT NULL DEFAULT 15,
  ADD `galaxy_activity_minutes` smallint unsigned NOT NULL DEFAULT 60,
  ADD `galaxy_activity_steps` varchar(60) NOT NULL DEFAULT '',
  ADD `activity_galaxy_minutes` smallint unsigned NOT NULL DEFAULT 60 AFTER `activity_mode`,
  ADD `activity_steps` varchar(60) NOT NULL DEFAULT '5,10,15,30,60' AFTER `activity_galaxy_minutes`,
  ADD `attack_pause_from` int(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `activity_steps`,
  ADD `attack_pause_to` int(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `attack_pause_from`,
  ADD `attack_pause_recall` smallint(5) UNSIGNED NOT NULL DEFAULT 2 AFTER `attack_pause_to`;

-- Preserve hidden staff on existing universes.
UPDATE `%PREFIX%config` SET ranking_admin = 2,
  ranking_staff = IF(stat_level <= 1, 2, 0), stat = 1
WHERE stat = 2;

-- Halve Bomber rapidfire against Gauss Cannon (404) and Ion Cannon (405).
UPDATE `%PREFIX%vars_rapidfire` SET `shoots` = 5 WHERE `elementID` = 211 AND `rapidfireID` IN (404, 405);

-- Raise Couronne de Patates (664) resource bonus from +10% to +12% per level.
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.12 WHERE `elementID` = 664;

-- Raise Production achievements (1153-1156) resource bonus to +2/+2/+2/+6%.
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.02 WHERE `elementID` IN (1153, 1154, 1155);
UPDATE `%PREFIX%vars` SET `bonusResource` = 0.06 WHERE `elementID` = 1156;

-- Le dépôt permet aussi le stationnement allié sur la lune qui le construit.
UPDATE `%PREFIX%vars` SET `onPlanetType` = '1,3' WHERE `elementID` = 34;
