ALTER TABLE `%PREFIX%config`
  ADD `ranking_corsair` tinyint unsigned NOT NULL DEFAULT 0,
  ADD `ranking_staff` tinyint unsigned NOT NULL DEFAULT 0,
  ADD `ranking_admin` tinyint unsigned NOT NULL DEFAULT 0;

-- Preserve hidden staff on existing universes.
UPDATE `%PREFIX%config` SET ranking_admin = 2,
  ranking_staff = IF(stat_level <= 1, 2, 0), stat = 1
WHERE stat = 2;
