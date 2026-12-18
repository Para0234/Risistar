<?php

require_once __DIR__.'/../scripts/split_sql_statements.php';

/** MySQL commits DDL immediately. The old dump can restore existing tables, but not remove new ones. */
function runSqlUpgrade(array $files, string $prefix, array $originalTables, SQLDumper $dump, string $backup): void
{
    $db = Database::get();
    $created = [];
    if (!SQLDumper::isCompleteDump($backup)) {
        throw new RuntimeException('Incomplete backup. Upgrade cancelled.');
    }

    try {
        foreach ($files as $version => $path) {
            $sql = file_get_contents($path);
            if ($sql === false || trim($sql) === '') {
                throw new RuntimeException('Cannot read migration '.(int) $version);
            }
            foreach (splitSqlStatements($sql) as $statement) {
                $db->nativeQuery(str_replace('%PREFIX%', $prefix, $statement));
                // Only successful, permanent CREATEs from our own scripts. Never sweep the shared database.
                if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?%PREFIX%([a-z0-9_]+)`?\s*\(/i', $statement, $match)) {
                    $name = $prefix.$match[1];
                    if (!in_array($name, $originalTables, true)) {
                        $created[$name] = true;
                    }
                }
            }
        }
        $db->update('UPDATE %%SYSTEM%% SET dbVersion = '.(int) $version);
    } catch (Throwable $failure) {
        try {
            foreach (array_reverse(array_keys($created)) as $name) {
                $db->nativeQuery('DROP TABLE IF EXISTS `'.str_replace('`', '``', $name).'`');
            }
            $dump->restoreDatabase($backup);
        } catch (Throwable $restore) {
            throw new RuntimeException('Update failed: '.$failure->getMessage().'. Restore failed: '.$restore->getMessage(), 0, $restore);
        }
        throw new RuntimeException('Update failed: '.$failure->getMessage().'. Backup restored.', 0, $failure);
    }
}
