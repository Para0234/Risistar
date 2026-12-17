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

/**
 * Database backups. A path ending in .gz is written gzip compressed; restoreDatabase() reads
 * both forms. Neither dumper locks the InnoDB tables: they read one consistent snapshot.
 */
class SQLDumper
{
	/** Rows read per query by the PHP dumper, so a large table never has to fit in memory. */
	const ROWS_PER_BATCH = 1000;
	/** Prefix of the lines the dump command prints with the exit status of mysqldump and gzip. */
	const EXIT_MARKER = '2moons-exit:';

	/**
	 * Writes the backup with mysqldump when the host allows it, otherwise (or when mysqldump
	 * fails) with the PHP dumper. A backup counts as written when it ends with the
	 * "-- Dump completed" line; warnings printed on the way do not make it fail.
	 */
	public function dumpTablesToFile($dbTables, $filePath)
	{
		$nativeError = NULL;
		if($this->canNative('mysqldump') && (!self::isCompressedPath($filePath) || $this->canNative('gzip')))
		{
			try
			{
				return $this->nativeDumpToFile($dbTables, $filePath);
			}
			catch (Exception $e)
			{
				$nativeError = $e->getMessage();
				error_log('Database backup: mysqldump failed, the PHP dumper writes '.$filePath.' instead. '.$nativeError);
				self::removeFile($filePath);
			}
		}

		try
		{
			return $this->softwareDumpToFile($dbTables, $filePath);
		}
		catch (Exception $e)
		{
			if($nativeError === NULL)
			{
				throw $e;
			}
			throw new Exception("mysqldump: ".$nativeError."\nPHP dumper: ".$e->getMessage(), 0, $e);
		}
	}

	/**
	 * True when $filePath (.sql or .sql.gz) ends with the "-- Dump completed" line that
	 * mysqldump and the PHP dumper write last. An empty .gz (about 20 bytes) or a dump cut
	 * off by an error does not.
	 */
	public static function isCompleteDump($filePath, $tailBytes = 512)
	{
		clearstatcache(true, $filePath);
		if(!is_file($filePath) || filesize($filePath) === 0)
		{
			return false;
		}

		$tail = '';
		if(self::isCompressedPath($filePath))
		{
			// The end of a gzip stream is only known after reading all of it.
			$fp = @gzopen($filePath, 'rb');
			if($fp === false)
			{
				return false;
			}
			while(!gzeof($fp))
			{
				$chunk = @gzread($fp, 1048576);
				if($chunk === false || $chunk === '')
				{
					break;
				}
				$tail = substr($tail.$chunk, -$tailBytes);
			}
			gzclose($fp);
		}
		else
		{
			$fp = @fopen($filePath, 'rb');
			if($fp === false)
			{
				return false;
			}
			fseek($fp, -min($tailBytes, filesize($filePath)), SEEK_END);
			$tail = (string) stream_get_contents($fp);
			fclose($fp);
		}

		return preg_match('/(^|\n)-- Dump completed[^\n]*\s*$/', $tail) === 1;
	}

	private static function removeFile($filePath)
	{
		clearstatcache(true, $filePath);
		if(is_file($filePath))
		{
			@unlink($filePath);
		}
	}

	public static function isCompressedPath($filePath)
	{
		return strtolower(substr($filePath, -3)) === '.gz';
	}

	private function setTimelimit()
	{
		@set_time_limit(600); // 10 Minutes
	}

	protected function canNative($command)
	{
		if (PHP_OS_FAMILY === 'Windows' || !function_exists('shell_exec') || !function_exists('escapeshellarg')) {
			return false;
		}

		$output = trim((string) @shell_exec("which " . escapeshellcmd($command) . " 2>/dev/null"));
		return !empty($output) && $output[0] === '/';
	}

	/**
	 * mysqldump command line (POSIX sh). --single-transaction reads one snapshot instead of
	 * locking every table for the whole dump; without it mysqldump locks the tables as the
	 * old backups did. --quick streams the rows instead of buffering each table.
	 * --no-tablespaces: the game tables need no tablespace data, and dumping it needs the
	 * PROCESS privilege that shared hosting does not give (MySQL 5.7.31+ / 8.0.21+).
	 * --set-gtid-purged=OFF (MySQL client only): on a server with GTIDs, no GTID statements
	 * that only SUPER may restore, and no FLUSH TABLES (RELOAD) for --single-transaction
	 * with mysqldump 8.0.32+.
	 * The dump goes to $filePath; the command prints mysqldump's messages, then one
	 * EXIT_MARKER line per program with its exit status (the status of mysqldump is
	 * otherwise lost in the pipe to gzip).
	 */
	public static function buildNativeDumpCommand(array $database, $passwordArgument, array $dbTables, $filePath, $singleTransaction = true, $gtidOff = true)
	{
		$command = "mysqldump --host=".escapeshellarg($database['host'])
			." --port=".((int) $database['port'])
			." --user=".escapeshellarg($database['user'])
			.($passwordArgument === '' ? '' : ' '.$passwordArgument)
			.($singleTransaction ? " --single-transaction" : "")
			.($gtidOff ? " --set-gtid-purged=OFF" : "")
			." --quick --default-character-set=utf8mb4 --no-tablespaces --no-create-db --order-by-primary --add-drop-table --comments --complete-insert --hex-blob "
			.escapeshellarg($database['databasename'])." ".implode(' ', array_map('escapeshellarg', $dbTables));

		$status = function ($program) {
			return "echo ".self::EXIT_MARKER.$program."=\$? >&2;";
		};

		if(self::isCompressedPath($filePath))
		{
			return "{ { ".$command."; ".$status('mysqldump')." } | gzip -6 > ".escapeshellarg($filePath)."; ".$status('gzip')." } 2>&1";
		}

		return "{ ".$command." > ".escapeshellarg($filePath)."; ".$status('mysqldump')." } 2>&1";
	}

	/**
	 * Splits the output of the dump command into mysqldump's messages and the exit status of
	 * each program (NULL when its marker line is missing).
	 *
	 * @return array{messages: string, exit: array{mysqldump: ?int, gzip: ?int}}
	 */
	public static function parseDumpOutput($output)
	{
		$messages	= array();
		$exit		= array('mysqldump' => NULL, 'gzip' => NULL);
		foreach(preg_split('/\r\n|\r|\n/', (string) $output) as $line)
		{
			$line = trim($line);
			if(preg_match('/^'.preg_quote(self::EXIT_MARKER, '/').'(mysqldump|gzip)=(\d+)$/', $line, $match))
			{
				$exit[$match[1]] = (int) $match[2];
			}
			elseif($line !== '')
			{
				$messages[] = $line;
			}
		}

		return array('messages' => implode("\n", $messages), 'exit' => $exit);
	}

	/**
	 * Runs mysqldump into $filePath. The backup is kept when every program exited with 0
	 * and the file ends with "-- Dump completed", even if mysqldump printed warnings (they
	 * are logged). It runs again
	 * - without --set-gtid-purged when the client does not know it (MariaDB, MySQL < 5.6.9);
	 * - without --single-transaction when the server refuses it (RELOAD or FLUSH_TABLES
	 *   missing), so the tables are locked as the old backups did.
	 *
	 * @return string the messages mysqldump printed ('' when none)
	 * @throws Exception when no complete backup could be written; the file is removed
	 */
	public function runNativeDump(array $database, $passwordArgument, array $dbTables, $filePath)
	{
		$failure			= '';
		$singleTransaction	= true;
		$gtidOff			= true;
		for($attempt = 0; $attempt < 3; $attempt++)
		{
			self::removeFile($filePath);
			$run = self::parseDumpOutput($this->runShell(
				self::buildNativeDumpCommand($database, $passwordArgument, $dbTables, $filePath, $singleTransaction, $gtidOff)
			));
			$exitedCleanly = ($run['exit']['mysqldump'] ?? 0) === 0 && ($run['exit']['gzip'] ?? 0) === 0;

			if($exitedCleanly && self::isCompleteDump($filePath))
			{
				if($run['messages'] !== '')
				{
					error_log('Database backup '.$filePath.' is complete; mysqldump printed: '.$run['messages']);
				}
				return $run['messages'];
			}

			$failure = ($run['messages'] !== '' ? $run['messages']."\n" : '')
				.'mysqldump did not write a complete backup (exit status mysqldump='
				.var_export($run['exit']['mysqldump'], true).', gzip='.var_export($run['exit']['gzip'], true).').';

			if($gtidOff && stripos($run['messages'], 'set-gtid-purged') !== false)
			{
				$gtidOff = false;
				error_log('Database backup: this mysqldump has no --set-gtid-purged, dumping again without it.');
			}
			elseif($singleTransaction && preg_match('/RELOAD|FLUSH_TABLES|FLUSH TABLES/i', $run['messages']))
			{
				$singleTransaction = false;
				error_log('Database backup: --single-transaction refused, dumping again with table locks. '.$run['messages']);
			}
			else
			{
				break;
			}
		}

		self::removeFile($filePath);
		throw new Exception($failure);
	}

	/** Runs a shell command and returns what it printed (NULL when nothing or on failure). */
	protected function runShell($command)
	{
		return shell_exec($command);
	}

	/**
	 * mysql command line that loads $filePath (.sql or .sql.gz). Prints only error messages.
	 */
	public static function buildNativeRestoreCommand(array $database, $filePath)
	{
		$command = "mysql --host=".escapeshellarg($database['host'])
			." --port=".((int) $database['port'])
			." --user=".escapeshellarg($database['user'])
			." ".escapeshellarg($database['databasename']);

		if(self::isCompressedPath($filePath))
		{
			return "{ gzip -dc ".escapeshellarg($filePath)." | ".$command." > /dev/null; } 2>&1";
		}

		return $command." < ".escapeshellarg($filePath)." 2>&1 1> /dev/null";
	}

	/**
	 * Error lines of a mysql restore run. Warnings (password on the command line,
	 * "Deprecated program name" of MariaDB) do not make the restore fail.
	 */
	public static function commandErrors($output)
	{
		$errors = array();
		foreach(preg_split('/\r\n|\r|\n/', (string) $output) as $line)
		{
			$line = trim($line);
			if($line === '' || stripos($line, '[Warning]') !== false || stripos($line, 'Deprecated program name') !== false)
			{
				continue;
			}
			$errors[] = $line;
		}

		return implode("\n", $errors);
	}

	protected function nativeDumpToFile($dbTables, $filePath)
	{
		$this->setTimelimit();

		$database	= array();
		require 'includes/config.php';

        $dbVersion	= Database::get()->selectSingle('SELECT @@version', array(), '@@version');
        if(version_compare($dbVersion, '5.5') >= 0) {
            putenv('MYSQL_PWD='.$database['userpw']);
            $passwordArgument = '';
        } else {
            $passwordArgument = "--password='".escapeshellarg($database['userpw'])."'";
        }

		return $this->runNativeDump($database, $passwordArgument, $dbTables, $filePath);
	}

	protected function softwareDumpToFile($dbTables, $filePath)
	{
		$this->setTimelimit();

		$db	= Database::get();
		$database	= array();
		require 'includes/config.php';
		$gameVersion	= Config::get()->VERSION;

		// Same as mysqldump --single-transaction: one consistent view of every table, no table lock.
		$handle		= $db->getHandle();
		$snapshot	= !$db->inTransaction();
		if($snapshot)
		{
			$handle->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
			$handle->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
		}

		try
		{
			$result = $this->writeSoftwareDump($db, $database, $gameVersion, $dbTables, $filePath);
		}
		finally
		{
			if($snapshot)
			{
				$handle->exec('COMMIT');
			}
		}

		return $result;
	}

	/**
	 * Rows of a table, read ROWS_PER_BATCH at a time. With a one-column primary key the next
	 * batch starts after the last key read (no OFFSET scan on large tables).
	 *
	 * @param callable $select function(string $sql, array $params): array of rows
	 * @return Generator<array<string, mixed>>
	 */
	public static function readTableInBatches(callable $select, $dbTable, $primaryKey, $batchSize = self::ROWS_PER_BATCH)
	{
		$batchSize	= max(1, (int) $batchSize);
		$lastKey	= NULL;
		$offset		= 0;

		do
		{
			if($primaryKey !== NULL)
			{
				$sql	= "SELECT * FROM `".$dbTable."`"
					.($lastKey === NULL ? "" : " WHERE `".$primaryKey."` > :lastKey")
					." ORDER BY `".$primaryKey."` LIMIT ".$batchSize.";";
				$rows	= $select($sql, $lastKey === NULL ? array() : array(':lastKey' => $lastKey));
			}
			else
			{
				$rows	= $select("SELECT * FROM `".$dbTable."` LIMIT ".$batchSize." OFFSET ".$offset.";", array());
			}

			foreach($rows as $row)
			{
				yield $row;
			}

			$count	= count($rows);
			if($count !== 0 && $primaryKey !== NULL)
			{
				$lastKey	= $rows[$count - 1][$primaryKey];
			}
			$offset	+= $count;
		}
		while($count === $batchSize);
	}

	/** Name of the primary key column, or NULL when the table has none or a composite one. */
	private static function singleColumnPrimaryKey(Database $db, $dbTable)
	{
		$keys = $db->nativeQuery("SHOW KEYS FROM `".$dbTable."` WHERE Key_name = 'PRIMARY'");

		return (is_array($keys) && count($keys) === 1) ? $keys[0]['Column_name'] : NULL;
	}

	/**
	 * The PHP dumper: writes $dbTables to $filePath (gzip when it ends in .gz) batch by batch.
	 */
	public function writeSoftwareDump(Database $db, array $database, $gameVersion, $dbTables, $filePath)
	{
		$integerTypes	= array('tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'real');
		$compress		= self::isCompressedPath($filePath);
		$fp				= $compress ? @gzopen($filePath, 'wb6') : @fopen($filePath, 'w');
		if($fp === false)
		{
			throw new Exception('Can not write the backup file '.$filePath);
		}

		$write = function ($data) use ($fp, $compress) {
			if(($compress ? gzwrite($fp, $data) : fwrite($fp, $data)) === false)
			{
				throw new Exception('Can not write the backup file.');
			}
		};

		try
		{
		$write("-- MySQL dump | 2Moons dumper v{$gameVersion}
--
-- Host: {$database['host']}    Database: {$database['databasename']}
-- ------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

");

		foreach($dbTables as $dbTable)
		{
			$numColumns	= array();
			$firstRow	= true;

			$write("--\n-- Table structure for table `{$dbTable}`\n--\n\nDROP TABLE IF EXISTS `{$dbTable}`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;\n\n");

			$createTable	= $db->nativeQuery("SHOW CREATE TABLE ".$dbTable);
            $createTableSql = isset($createTable['Create Table']) ?
                $createTable['Create Table'] : (
                #old mysql clients
                isset($createTable[0]['Create Table']) ?
                    $createTable[0]['Create Table'] :
                    false
            );

            if($createTableSql === false) {
                throw new Exception("Error after executing SHOW CREATE TABLE ".$dbTable."! Can't find key 'Create Table' in the results. Available data: \n\n".print_r($createTable, true));
            }

			$write($createTableSql.';');
			$write("\n\n/*!40101 SET character_set_client = @saved_cs_client */;");

			$columnsData	= $db->nativeQuery("SHOW COLUMNS FROM `".$dbTable."`");
			$columnNames	= array();
			foreach($columnsData as $columnData)
			{
				$columnNames[]	= $columnData['Field'];
				foreach($integerTypes as $type)
				{
					if(strpos($columnData['Type'], $type.'(') !== false)
					{
						$numColumns[]	= $columnData['Field'];
						break;
					}
				}
			}

			$insertInto	= "INSERT INTO `{$dbTable}` (`".implode("`, `", $columnNames)."`) VALUES\r\n";

			$select		= function ($sql, array $params) use ($db) {
				return $db->select($sql, $params);
			};
			$i = 0;
			foreach(self::readTableInBatches($select, $dbTable, self::singleColumnPrimaryKey($db, $dbTable)) as $tableRow)
			{
				if($i === 0)
				{
					$write("

--
-- Dumping data for table `{$dbTable}`
--

LOCK TABLES `{$dbTable}` WRITE;
/*!40000 ALTER TABLE `{$dbTable}` DISABLE KEYS */;

");
					$write($insertInto);
				}

				$rowData = array();
				$i++;
				if(($i % 50) === 0)
				{
					$firstRow	= true;
					$write(";\r\n");
					$write($insertInto);
				}

				if(!$firstRow)
				{
					$write(",\r\n");
				}
				else
				{
					$firstRow = false;
				}

				foreach($tableRow as $colum => $value)
				{
					if(in_array($colum, $numColumns))
					{
						$rowData[]	= $value === NULL ? 'NULL' : $value;
					}
					else
					{
						$rowData[]	= $value === NULL ? 'NULL' : $db->quote($value);
					}
				}
				$write("(".implode(", ",$rowData).")");
			}

			if($i === 0)
			{
				$write("\n\n--\n-- No data for table `{$dbTable}`\n--\n\n");
				continue;
			}

			$write(";

/*!40000 ALTER TABLE `{$dbTable}` ENABLE KEYS */;
UNLOCK TABLES;

");
		}
		$write("/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on ".date("Y-d-m H:i:s"));
		}
		finally
		{
			$compress ? gzclose($fp) : fclose($fp);
		}

		return self::isCompleteDump($filePath);
	}

	public function restoreDatabase($filePath)
	{
		// Ugly.
		$this->setTimelimit();

		if($this->canNative('mysql') && (!self::isCompressedPath($filePath) || $this->canNative('gzip')))
		{
			$database	= array();
			require 'includes/config.php';
			putenv('MYSQL_PWD='.$database['userpw']);
			$sqlDump	= self::commandErrors(shell_exec(self::buildNativeRestoreCommand($database, $filePath)));
			if(strlen($sqlDump) !== 0) #mysql error
			{
				throw new Exception($sqlDump);
			}
		}
		else
		{
			$data	= file_get_contents(self::isCompressedPath($filePath) ? 'compress.zlib://'.$filePath : $filePath);
			if($data === false)
			{
				throw new Exception('Can not read the backup file '.$filePath);
			}

			require_once __DIR__.'/../../scripts/split_sql_statements.php';
			foreach (splitSqlStatements($data) as $query) {
				// Raw dump text may itself contain game placeholders such as %%USERS%%.
				Database::get()->query($query);
			}
		}
	}
}
