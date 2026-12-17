<?php

namespace Risistar\Tests\Unit;

/**
 * Reads the element data of install/install.sql and of the migrations (tables vars, vars_rapidfire,
 * vars_requriements and vars_lock) and checks that a fresh install holds what the migrations leave behind.
 *
 * A migration only knows the rows it touches, so for every row and every column the last migration statement
 * that decides it is compared with install.sql. A statement whose effect cannot be known without the database
 * (a WHERE on a value column, a SET computed from other columns) decides nothing.
 */
final class SqlDataReplay
{
    /** Key columns of the element tables. */
    public const KEYS = array(
        'vars'              => array('elementID'),
        'vars_rapidfire'    => array('elementID', 'rapidfireID'),
        'vars_requriements' => array('elementID', 'requireID'),
        'vars_lock'         => array('elementID', 'lockID'),
    );

    /** A SET value computed from the row (cost901 / factor): unknown without the database. */
    private const COMPUTED = "\0computed";

    /**
     * Rows of the element tables after install.sql: table => key => column => value.
     *
     * @return array<string, array<string, array<string, ?string>>>
     */
    public static function installState(string $sql): array
    {
        $defaults = self::columnDefaults($sql);
        $state = array_fill_keys(array_keys(self::KEYS), array());
        foreach (self::statements($sql) as $statement) {
            $table = $statement['table'];
            if ($statement['type'] === 'insert') {
                foreach ($statement['rows'] as $row) {
                    $key = self::key($table, $row);
                    $row += $defaults[$table] ?? array();
                    // The same row twice is harmless; two values are not.
                    if (isset($state[$table][$key]) && array_map(array(self::class, 'normalize'), $state[$table][$key]) !== array_map(array(self::class, 'normalize'), $row)) {
                        throw new \RuntimeException("install.sql: $table row $key is inserted twice with different values");
                    }
                    $state[$table][$key] = $row;
                }
                continue;
            }
            foreach ($state[$table] as $key => $row) {
                if (self::evaluate($statement['where'], $row) !== true) {
                    continue;
                }
                if ($statement['type'] === 'delete') {
                    unset($state[$table][$key]);
                } else {
                    foreach ($statement['set'] as $column => $value) {
                        if ($value === self::COMPUTED) {
                            throw new \RuntimeException("install.sql: computed SET of $table.$column is not supported");
                        }
                        $state[$table][$key][$column] = $value;
                    }
                }
            }
        }

        return $state;
    }

    /**
     * Rows and values that install.sql does not hold although a migration leaves them behind.
     *
     * @param array<int, string> $migrations migration number => SQL
     * @return list<string>
     */
    public static function mismatches(string $installSql, array $migrations): array
    {
        $install = self::installState($installSql);
        ksort($migrations);
        $events = array_fill_keys(array_keys(self::KEYS), array());
        foreach ($migrations as $number => $sql) {
            foreach (self::statements($sql) as $statement) {
                $statement['migration'] = $number;
                $events[$statement['table']][] = $statement;
            }
        }

        $problems = array();
        foreach ($events as $table => $tableEvents) {
            $keys = array_keys($install[$table]);
            foreach ($tableEvents as $event) {
                if ($event['type'] === 'insert') {
                    foreach ($event['rows'] as $row) {
                        $keys[] = self::key($table, $row);
                    }
                }
            }
            $reversed = array_reverse($tableEvents);
            foreach (array_unique($keys) as $key) {
                $keyRow = array_combine(self::KEYS[$table], array_map('strval', explode(',', $key)));
                $row = $install[$table][$key] ?? null;
                $where = "$table ($key)";

                $exists = self::lastExistence($reversed, $table, $key, $keyRow);
                if ($exists !== null && $exists[0] !== ($row !== null)) {
                    $problems[] = $exists[0]
                        ? "$where: inserted by migration_{$exists[1]}, missing in install.sql"
                        : "$where: deleted by migration_{$exists[1]}, still in install.sql";
                }
                if ($row === null) {
                    continue;
                }
                foreach (self::lastValues($reversed, $table, $key, $keyRow) as $column => [$value, $number]) {
                    if (self::normalize($row[$column] ?? null) !== self::normalize($value)) {
                        $problems[] = sprintf('%s.%s: migration_%d leaves %s, install.sql has %s', $where, $column, $number,
                            var_export($value, true), var_export($row[$column] ?? null, true));
                    }
                }
            }
        }

        return $problems;
    }

    /**
     * INSERT, UPDATE and DELETE statements of the element tables, in file order.
     *
     * @return list<array{type: string, table: string, rows?: list<array<string, ?string>>, set?: array<string, ?string>, where?: mixed}>
     */
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        $statements = array();
        foreach (explode(";\n", $sql . "\n") as $text) {
            $tokens = self::tokens($text);
            if (count($tokens) < 3) {
                continue;
            }
            $verb = strtoupper($tokens[0][1]);
            $tableToken = $verb === 'UPDATE' ? $tokens[1] : $tokens[2];
            if (!in_array($verb, array('INSERT', 'UPDATE', 'DELETE'), true) || $tableToken[0] !== 'ident') {
                continue;
            }
            $table = preg_replace('/^%PREFIX%/', '', $tableToken[1]);
            if (!isset(self::KEYS[$table])) {
                continue;
            }
            $statements[] = self::parse($verb, $table, $tokens);
        }

        return $statements;
    }

    /** @return array{0: bool, 1: int}|null [the row exists, migration] or null when no migration decides it */
    private static function lastExistence(array $reversed, string $table, string $key, array $keyRow): ?array
    {
        foreach ($reversed as $event) {
            if ($event['type'] === 'insert') {
                foreach ($event['rows'] as $row) {
                    if (self::key($table, $row) === $key) {
                        return array(true, $event['migration']);
                    }
                }
            } elseif ($event['type'] === 'delete') {
                $match = self::evaluate($event['where'], $keyRow);
                if ($match === true) {
                    return array(false, $event['migration']);
                }
                if ($match === null) {
                    return null;
                }
            }
        }

        return null;
    }

    /** @return array<string, array{0: ?string, 1: int}> column => [value, migration] decided by the migrations */
    private static function lastValues(array $reversed, string $table, string $key, array $keyRow): array
    {
        $columns = array();
        foreach ($reversed as $event) {
            foreach (array_keys($event['set'] ?? array()) as $column) {
                $columns[$column] = true;
            }
            foreach ($event['rows'] ?? array() as $row) {
                $columns += array_fill_keys(array_keys($row), true);
            }
        }

        $values = array();
        foreach (array_keys($columns) as $column) {
            foreach ($reversed as $event) {
                if ($event['type'] === 'insert') {
                    $row = null;
                    foreach ($event['rows'] as $candidate) {
                        if (self::key($table, $candidate) === $key) {
                            $row = $candidate;
                        }
                    }
                    if ($row === null) {
                        continue;
                    }
                    if (array_key_exists($column, $row)) {
                        $values[$column] = array($row[$column], $event['migration']);
                    }
                    break;
                }
                $match = self::evaluate($event['where'], $keyRow);
                if ($match === false || ($event['type'] === 'update' && !array_key_exists($column, $event['set']))) {
                    continue;
                }
                if ($match === true && $event['type'] === 'update' && $event['set'][$column] !== self::COMPUTED) {
                    $values[$column] = array($event['set'][$column], $event['migration']);
                }
                break;
            }
        }

        return $values;
    }

    private static function parse(string $verb, string $table, array $tokens): array
    {
        $pos = 0;
        if ($verb === 'INSERT') {
            $pos = 3;
            $columns = self::identList($tokens, $pos);
            self::expectWord($tokens, $pos, 'VALUES');
            $rows = array();
            do {
                self::expect($tokens, $pos, '(');
                $values = array();
                do {
                    $values[] = self::literal($tokens, $pos);
                } while (self::accept($tokens, $pos, ','));
                self::expect($tokens, $pos, ')');
                if (count($values) !== count($columns)) {
                    throw new \RuntimeException("$table: a row has " . count($values) . ' values for ' . count($columns) . ' columns');
                }
                $rows[] = array_combine($columns, $values);
            } while (self::accept($tokens, $pos, ','));

            return array('type' => 'insert', 'table' => $table, 'rows' => $rows);
        }

        if ($verb === 'UPDATE') {
            $pos = 2;
            self::expectWord($tokens, $pos, 'SET');
            $set = array();
            do {
                $column = self::ident($tokens, $pos);
                self::expect($tokens, $pos, '=');
                $start = $pos;
                $value = self::literal($tokens, $pos);
                if (!self::atClauseEnd($tokens, $pos)) {
                    $value = self::COMPUTED;
                    while (!self::atClauseEnd($tokens, $pos)) {
                        $pos++;
                    }
                } elseif ($pos === $start) {
                    $value = self::COMPUTED;
                }
                $set[$column] = $value;
            } while (self::accept($tokens, $pos, ','));
            self::expectWord($tokens, $pos, 'WHERE');

            return array('type' => 'update', 'table' => $table, 'set' => $set, 'where' => self::orExpr($tokens, $pos));
        }

        $pos = 3;
        self::expectWord($tokens, $pos, 'WHERE');

        return array('type' => 'delete', 'table' => $table, 'where' => self::orExpr($tokens, $pos));
    }

    private static function atClauseEnd(array $tokens, int $pos): bool
    {
        return !isset($tokens[$pos]) || $tokens[$pos][1] === ',' || strtoupper($tokens[$pos][1]) === 'WHERE';
    }

    private static function orExpr(array $tokens, int &$pos): array
    {
        $terms = array(self::andExpr($tokens, $pos));
        while (self::acceptWord($tokens, $pos, 'OR')) {
            $terms[] = self::andExpr($tokens, $pos);
        }

        return array('or', $terms);
    }

    private static function andExpr(array $tokens, int &$pos): array
    {
        $terms = array(self::atom($tokens, $pos));
        while (self::acceptWord($tokens, $pos, 'AND')) {
            $terms[] = self::atom($tokens, $pos);
        }

        return array('and', $terms);
    }

    private static function atom(array $tokens, int &$pos): array
    {
        if (self::accept($tokens, $pos, '(')) {
            if (($tokens[$pos + 1][1] ?? null) === ',') {
                // (`elementID`, `rapidfireID`) IN ((1, 2), (3, 4))
                $pos--;
                $columns = self::identList($tokens, $pos);
                self::expectWord($tokens, $pos, 'IN');
                self::expect($tokens, $pos, '(');
                $tuples = array();
                do {
                    self::expect($tokens, $pos, '(');
                    $tuple = array();
                    do {
                        $tuple[] = self::literal($tokens, $pos);
                    } while (self::accept($tokens, $pos, ','));
                    self::expect($tokens, $pos, ')');
                    $tuples[] = $tuple;
                } while (self::accept($tokens, $pos, ','));
                self::expect($tokens, $pos, ')');

                return array('tuple', $columns, $tuples);
            }
            $inner = self::orExpr($tokens, $pos);
            self::expect($tokens, $pos, ')');

            return $inner;
        }

        $column = self::ident($tokens, $pos);
        if (self::acceptWord($tokens, $pos, 'IN')) {
            self::expect($tokens, $pos, '(');
            $values = array();
            do {
                $values[] = self::literal($tokens, $pos);
            } while (self::accept($tokens, $pos, ','));
            self::expect($tokens, $pos, ')');

            return array('in', $column, $values);
        }
        self::expect($tokens, $pos, '=');

        return array('in', $column, array(self::literal($tokens, $pos)));
    }

    /**
     * true, false, or null when the row does not hold a column the condition needs. A session variable
     * (@column_missing = 1) counts as true: that is the run that matches a fresh install.
     */
    private static function evaluate(array $node, array $row): ?bool
    {
        if ($node[0] === 'or' || $node[0] === 'and') {
            $unknown = false;
            foreach ($node[1] as $term) {
                $result = self::evaluate($term, $row);
                if ($result === ($node[0] === 'or')) {
                    return $result;
                }
                $unknown = $unknown || $result === null;
            }

            return $unknown ? null : $node[0] === 'and';
        }
        $columns = $node[0] === 'tuple' ? $node[1] : array($node[1]);
        $sets = $node[0] === 'tuple' ? $node[2] : array_map(function ($value) {
            return array($value);
        }, $node[2]);
        if ($columns[0][0] === '@') {
            return true;
        }
        $actual = array();
        foreach ($columns as $column) {
            if (!array_key_exists($column, $row)) {
                return null;
            }
            $actual[] = self::normalize($row[$column]);
        }
        foreach ($sets as $set) {
            if (array_map(array(self::class, 'normalize'), $set) === $actual) {
                return true;
            }
        }

        return false;
    }

    private static function key(string $table, array $row): string
    {
        $parts = array();
        foreach (self::KEYS[$table] as $column) {
            $parts[] = self::normalize($row[$column] ?? null);
        }

        return implode(',', $parts);
    }

    private static function normalize($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = (string) $value;

        return is_numeric($value) ? (string) (0 + $value) : $value;
    }

    /** @return array<string, array<string, ?string>> table => column => default of the CREATE TABLE */
    private static function columnDefaults(string $sql): array
    {
        $defaults = array();
        foreach (array_keys(self::KEYS) as $table) {
            if (!preg_match('/CREATE TABLE `%PREFIX%' . $table . '` \((.*?)\n\) ENGINE/s', $sql, $match)) {
                continue;
            }
            preg_match_all("/^\s*`(\w+)` [^\n]*?(?:DEFAULT (NULL|'[^']*'|-?[\d.]+))?,?$/m", $match[1], $columns, PREG_SET_ORDER);
            foreach ($columns as $column) {
                $default = $column[2] ?? '';
                $defaults[$table][$column[1]] = ($default === '' || $default === 'NULL') ? null : trim($default, "'");
            }
        }

        return $defaults;
    }

    /** @return list<array{0: string, 1: string}> [kind, text]: ident, num, str, null, word, punct */
    private static function tokens(string $sql): array
    {
        preg_match_all(
            "/`([^`]*)`|'((?:[^'\\\\]|\\\\.|'')*)'|(-?\d+(?:\.\d+)?)|(@?[A-Za-z_%][\w%]*)|(\S)/",
            $sql,
            $matches,
            PREG_SET_ORDER
        );
        $tokens = array();
        foreach ($matches as $match) {
            if (isset($match[1]) && $match[1] !== '') {
                $tokens[] = array('ident', $match[1]);
            } elseif (isset($match[2]) && $match[0][0] === "'") {
                $tokens[] = array('str', str_replace(array("''", "\\'", '\\\\'), array("'", "'", '\\'), $match[2]));
            } elseif (isset($match[3]) && $match[3] !== '') {
                $tokens[] = array('num', $match[3]);
            } elseif (isset($match[4]) && $match[4] !== '') {
                $word = $match[4];
                if (strtoupper($word) === 'NULL') {
                    $tokens[] = array('null', $word);
                } elseif (in_array(strtoupper($word), array('INSERT', 'INTO', 'VALUES', 'UPDATE', 'SET', 'WHERE', 'DELETE', 'FROM', 'AND', 'OR', 'IN'), true)) {
                    $tokens[] = array('word', $word);
                } else {
                    $tokens[] = array('ident', $word);
                }
            } else {
                $tokens[] = array('punct', $match[0]);
            }
        }

        return $tokens;
    }

    /** @return list<string> */
    private static function identList(array $tokens, int &$pos): array
    {
        self::expect($tokens, $pos, '(');
        $columns = array();
        do {
            $columns[] = self::ident($tokens, $pos);
        } while (self::accept($tokens, $pos, ','));
        self::expect($tokens, $pos, ')');

        return $columns;
    }

    private static function ident(array $tokens, int &$pos): string
    {
        if (($tokens[$pos][0] ?? null) !== 'ident') {
            throw new \RuntimeException('column expected near ' . self::near($tokens, $pos));
        }

        return $tokens[$pos++][1];
    }

    private static function literal(array $tokens, int &$pos): ?string
    {
        $token = $tokens[$pos] ?? array(null, null);
        if (!in_array($token[0], array('num', 'str', 'null'), true)) {
            // A column or an expression: the caller decides what it means.
            return null;
        }
        $pos++;

        return $token[0] === 'null' ? null : $token[1];
    }

    private static function accept(array $tokens, int &$pos, string $punct): bool
    {
        if (($tokens[$pos][1] ?? null) === $punct && $tokens[$pos][0] === 'punct') {
            $pos++;
            return true;
        }

        return false;
    }

    private static function acceptWord(array $tokens, int &$pos, string $word): bool
    {
        if (isset($tokens[$pos]) && $tokens[$pos][0] === 'word' && strtoupper($tokens[$pos][1]) === $word) {
            $pos++;
            return true;
        }

        return false;
    }

    private static function expect(array $tokens, int &$pos, string $punct): void
    {
        if (!self::accept($tokens, $pos, $punct)) {
            throw new \RuntimeException("'$punct' expected near " . self::near($tokens, $pos));
        }
    }

    private static function expectWord(array $tokens, int &$pos, string $word): void
    {
        if (!self::acceptWord($tokens, $pos, $word)) {
            throw new \RuntimeException("$word expected near " . self::near($tokens, $pos));
        }
    }

    private static function near(array $tokens, int $pos): string
    {
        return implode(' ', array_column(array_slice($tokens, max(0, $pos - 3), 8), 1));
    }
}
