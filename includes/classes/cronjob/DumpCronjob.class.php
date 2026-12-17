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

require_once 'includes/classes/cronjob/CronjobTask.interface.php';

class DumpCronjob implements CronjobTask
{
	const BACKUP_DIR	= 'includes/backups/';
	/**
	 * Name prefix of the weekly job's own backups. Backups made from the admin page and
	 * by install/index.php before an update keep the plain 2MoonsBackup_ prefix and are
	 * never rotated.
	 */
	const FILE_PREFIX	= '2MoonsBackup_auto_';
	/** Weekly backups kept by the job. */
	const KEEP_BACKUPS	= 4;

	function run()
	{
		$prefixCounts	= strlen(DB_PREFIX);
		$dbTables		= array();
		$tableNames		= Database::get()->nativeQuery('SHOW TABLE STATUS FROM '.DB_NAME.';');

		foreach($tableNames as $table)
		{
			if(DB_PREFIX == substr($table['Name'], 0, $prefixCounts))
			{
				$dbTables[]	= $table['Name'];
			}
		}
		
		if(empty($dbTables))
		{
			throw new Exception('No tables found for dump.');
		}
		
		$fileName	= self::FILE_PREFIX.date('d_m_Y_H_i_s', TIMESTAMP).'.sql.gz';
		$filePath	= self::BACKUP_DIR.$fileName;

		$dump	= $this->createDumper();
		try
		{
			$dump->dumpTablesToFile($dbTables, $filePath);
			if(!SQLDumper::isCompleteDump($filePath))
			{
				throw new Exception('Database dump is incomplete (no "-- Dump completed" line).');
			}
		}
		catch (\Throwable $e)
		{
			// A half-written file must not count as a backup and push a good one out.
			// A complete one is kept.
			if(is_file($filePath) && !SQLDumper::isCompleteDump($filePath))
			{
				@unlink($filePath);
			}
			throw $e;
		}

		self::rotateBackups(self::BACKUP_DIR, self::KEEP_BACKUPS);
	}

	/** The dumper run() writes the backup with. */
	protected function createDumper()
	{
		require_once 'includes/classes/SQLDumper.class.php';
		return new SQLDumper;
	}

	/**
	 * Delete the oldest weekly backups (2MoonsBackup_auto_*.sql / .sql.gz) of $directory so
	 * that $keep remain. Manual backups (admin page, install/index.php) and anything else in
	 * the directory are never touched.
	 *
	 * @return string[] deleted file names
	 */
	public static function rotateBackups($directory, $keep = self::KEEP_BACKUPS)
	{
		$directory	= rtrim($directory, '/').'/';
		$backups	= array();
		foreach(array_merge((array) glob($directory.self::FILE_PREFIX.'*.sql'), (array) glob($directory.self::FILE_PREFIX.'*.sql.gz')) as $path)
		{
			$name = basename($path);
			if(!preg_match('/^'.preg_quote(self::FILE_PREFIX, '/').'[0-9_]+\.sql(\.gz)?$/', $name) || !is_file($path) || is_link($path))
			{
				continue;
			}
			$backups[$name] = (int) filemtime($path);
		}

		// Newest first; the name breaks ties so the order never depends on the file system.
		uksort($backups, function ($a, $b) use ($backups) {
			return $backups[$b] <=> $backups[$a] ?: strcmp($b, $a);
		});

		$deleted = array();
		foreach(array_slice(array_keys($backups), max(0, (int) $keep)) as $name)
		{
			if(@unlink($directory.$name))
			{
				$deleted[] = $name;
			}
		}

		return $deleted;
	}
}