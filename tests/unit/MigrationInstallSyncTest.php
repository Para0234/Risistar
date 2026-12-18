<?php

namespace Risistar\Tests\Unit;

/**
 * A fresh install (install/install.sql) and an upgraded database (install/migrations) end up the same:
 * same element data, same columns and same indexes. A later migration may change or delete what an earlier
 * one added; only the last change counts.
 */
class MigrationInstallSyncTest extends UnitTestCase
{
    private static string $install = '';

    /** @var array<int, string> */
    private static array $migrations = array();

    public static function setUpBeforeClass(): void
    {
        self::$install = (string) file_get_contents(self::rootPath() . 'install/install.sql');
        foreach (glob(self::rootPath() . 'install/migrations/migration_*.sql') ?: array() as $path) {
            preg_match('/migration_(\d+)\.sql$/', $path, $match);
            self::$migrations[(int) $match[1]] = (string) file_get_contents($path);
        }
        ksort(self::$migrations);
    }

    /** vars, vars_rapidfire, vars_requriements, vars_lock: rows added, changed or deleted by the migrations. */
    public function testFreshInstallHoldsTheElementDataTheMigrationsLeave(): void
    {
        $this->assertNotEmpty(SqlDataReplay::installState(self::$install)['vars_rapidfire']);

        $this->assertSame(array(), SqlDataReplay::mismatches(self::$install, self::$migrations));
    }

    /**
     * Columns and indexes added or dropped through an information_schema guard (so the file also runs on a database
     * that already has the new layout): the guard checks the same table and name, and install.sql declares the same
     * definition, or no longer declares a dropped column.
     */
    public function testGuardedColumnsAndIndexesMatchTheFreshInstall(): void
    {
        $checked = 0;
        foreach (self::$migrations as $number => $sql) {
            preg_match_all("/'ALTER TABLE `%PREFIX%(\\w+)` ADD (COLUMN|KEY) `(\\w+)` ((?:[^']|'')*)'/", $sql, $alters, PREG_SET_ORDER);
            preg_match_all(
                "/information_schema\\.(COLUMNS|STATISTICS)\\s+WHERE TABLE_SCHEMA = DATABASE\\(\\) AND TABLE_NAME = '%PREFIX%(\\w+)' AND (?:COLUMN_NAME|INDEX_NAME) = '(\\w+)'/",
                $sql,
                $guards,
                PREG_SET_ORDER
            );
            $guarded = array();
            foreach ($guards as [, $schema, $table, $name]) {
                $guarded[] = ($schema === 'COLUMNS' ? 'COLUMN' : 'KEY') . " $table.$name";
            }

            $added = array();
            foreach ($alters as [, $table, $kind, $name, $definition]) {
                $what = "migration_$number: $kind $table.$name";
                $added[] = "$kind $table.$name";
                $definition = str_replace("''", "'", $definition);
                if ($kind === 'KEY') {
                    $this->assertContains("ADD KEY `$name` $definition", self::indexBlock($table), $what);
                } else {
                    $after = null;
                    if (preg_match('/^(.*) AFTER `(\w+)`$/', $definition, $match)) {
                        [, $definition, $after] = $match;
                    }
                    $columns = self::installColumns($table);
                    $this->assertSame($definition, $columns[$name] ?? null, $what);
                    if ($after !== null) {
                        $names = array_keys($columns);
                        $this->assertSame($after, $names[array_search($name, $names, true) - 1] ?? null, "$what comes after $after");
                    }
                }
                $checked++;
            }
            // A guarded DROP COLUMN: the fresh install no longer declares the column.
            preg_match_all("/'ALTER TABLE `%PREFIX%(\\w+)` DROP COLUMN `(\\w+)`'/", $sql, $drops, PREG_SET_ORDER);
            foreach ($drops as [, $table, $name]) {
                $added[] = "COLUMN $table.$name";
                $this->assertArrayNotHasKey($name, self::installColumns($table), "migration_$number: DROP COLUMN $table.$name");
                $checked++;
            }
            sort($added);
            sort($guarded);
            $this->assertSame($guarded, $added, "migration_$number: one guard per added column or index");
        }
        $this->assertGreaterThan(0, $checked);
    }

    /**
     * Columns, keys, engine and character set: the last thing the migrations say about each one is what install.sql
     * declares. A table they create has nothing more and nothing less in install.sql.
     */
    public function testTablesMatchTheFreshInstall(): void
    {
        $install = self::tables(array(self::$install));
        $fresh = $upgraded = array();
        foreach (self::tables(self::$migrations) as $table => $parts) {
            // A table older than the migrations: they only tell what they changed.
            $fresh[$table] = isset($parts['created']) ? $install[$table] ?? array() : array_intersect_key($install[$table] ?? array(), $parts);
            $upgraded[$table] = array_filter($parts, 'is_string');
            ksort($fresh[$table]);
            ksort($upgraded[$table]);
        }
        foreach (['lair_templates', 'lair_doctrines', 'expedition_config'] as $table) {
            $this->assertArrayHasKey('created', $upgraded[$table]);
        }
        foreach (['build_cancel_refund', 'research_cancel_refund'] as $column) {
            $this->assertArrayHasKey($column, $upgraded['config']);
        }
        // The legacy version table still differs in storage engine, row format and dbVersion definition.
        foreach (['engine', 'row_format', 'dbversion'] as $legacy) {
            unset($fresh['system'][$legacy], $upgraded['system'][$legacy]);
        }
        $this->assertSame($fresh, $upgraded, 'Expected: install.sql. Actual: the migrations.');
    }

    /**
     * What the CREATE TABLE and ALTER TABLE of these files, run in order, say about each table. The column order is
     * left out.
     *
     * @param array<int, string> $files
     * @return array<string, array<string, ?string>> table => column, key or option => definition, null once dropped
     */
    private static function tables(array $files): array
    {
        $tables = array();
        foreach ($files as $sql) {
            $sql = preg_replace('/^--.*$/m', '', $sql);
            // A guarded ALTER is a string: 'ALTER TABLE ... DEFAULT ''0'''.
            $sql = preg_replace_callback("/'(ALTER TABLE (?:[^']|'')*)'/", static function (array $match): string {
                return str_replace("''", "'", $match[1]) . ';';
            }, $sql);
            preg_match_all('/(CREATE|ALTER) TABLE (?:IF NOT EXISTS )?`?%PREFIX%(\w+)`?\s(.*?);[ \t]*(?=\n|$|,)/s', $sql, $statements, PREG_SET_ORDER);
            foreach ($statements as [, $verb, $table, $body]) {
                $parts = $tables[$table] ?? array();
                if ($verb === 'CREATE') {
                    self::assertSame(1, preg_match('/^\((.*)\)([^)]*)$/s', trim($body), $match), "CREATE TABLE $table");
                    $parts = array('created' => 'yes') + self::options($match[2]);
                    $body = $match[1];
                }
                foreach (preg_split("/,(?=(?:[^']*'[^']*')*[^']*$)(?![^(]*\))/", $body) as $clause) {
                    $clause = strtolower(trim(preg_replace(array('/\s+/', '/\s*,\s*/'), array(' ', ','), $clause)));
                    $clause = preg_replace('/^add (?:column )?|^modify (?:column )?/', '', $clause);
                    if (preg_match('/^drop (?:column |index |key )?`?(\w+)`?( key)?$/', $clause, $match)) {
                        $name = !empty($match[2]) ? 'primary key' : $match[1];
                        $parts[strpos($clause, 'drop index') === 0 || strpos($clause, 'drop key') === 0 ? "key $name" : $name] = null;
                    } elseif (strpos($clause, 'auto_increment=') === 0) {
                        continue; // the next id, not the layout
                    } elseif (preg_match('/^primary key (.*)$/', $clause, $match)) {
                        $parts['primary key'] = str_replace('`', '', $match[1]);
                    } elseif (preg_match('/^(unique )?(?:key|index) `?(\w+)`? (.*?)(?: using btree)?$/', $clause, $match)) {
                        $parts['key ' . $match[2]] = $match[1] . str_replace(array('`', ' '), '', $match[3]);
                    } elseif (preg_match('/^convert to character set (\w+)$/', $clause, $match)) {
                        $parts['charset'] = $match[1];
                    } elseif (preg_match('/^`?(\w+)`? (.*?)(?: first| after `\w+`)?$/', $clause, $match)) {
                        $parts[$match[1]] = str_replace('unsigned null default', 'unsigned default', $match[2]);
                    } else {
                        self::fail("Clause not understood on $table: $clause");
                    }
                }
                $tables[$table] = $parts;
            }
        }

        return $tables;
    }

    /** @return array<string, string> engine, charset and row_format of a CREATE TABLE */
    private static function options(string $sql): array
    {
        preg_match_all('/\b(engine|charset|row_format)\s*=\s*(\w+)/', strtolower($sql), $matches);

        return array_combine($matches[1], $matches[2]);
    }

    /** @return array<string, string> column => definition, in table order */
    private static function installColumns(string $table): array
    {
        self::assertSame(1, preg_match('/CREATE TABLE `%PREFIX%' . $table . '` \((.*?)\n\) ENGINE/s', self::$install, $block), "install.sql: table $table");
        preg_match_all('/^\s*`(\w+)` (.+?),?$/m', $block[1], $lines, PREG_SET_ORDER);
        $columns = array();
        foreach ($lines as [, $name, $definition]) {
            $columns[$name] = $definition;
        }

        return $columns;
    }

    /** @return list<string> the "ADD ..." lines of the index block of the table */
    private static function indexBlock(string $table): array
    {
        self::assertSame(
            1,
            preg_match('/^ALTER TABLE `%PREFIX%' . $table . '`\n((?:  ADD [^\n]*\n)+)/m', self::$install, $block),
            "install.sql: index block of $table"
        );

        return array_map(static function (string $line): string {
            return rtrim(trim($line), ',;');
        }, explode("\n", rtrim($block[1])));
    }
}
