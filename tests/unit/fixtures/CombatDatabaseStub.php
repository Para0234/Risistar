<?php

/**
 * Database stand-in for the combat adapter tests, loaded only in their own processes. The battle reads one row per lost
 * unit type (nodebris) while it counts the debris, and the users row of each player once (class repair): the rows of
 * self::$users by id, no row for the others.
 */
class Database
{
    /** @var string[] */
    public static $queries = array();

    /** @var array users rows by player id */
    public static $users = array();

    public static function get()
    {
        static $database = null;
        if ($database === null) {
            $database = new self();
        }
        return $database;
    }

    public static $failures = array();
    public static $failReads = 0;

    public function getTransactionDepth()
    {
        return 0;
    }

    public function insert($sql, $params)
    {
        if (strpos($sql, '%%COMBAT_FAILURES%%') !== false) {
            self::$failures[] = $params;
        }
    }

    public function selectSingle($sql, $params = array(), $field = false)
    {
        if (self::$failReads > 0) {
            self::$failReads--;
            throw new RuntimeException('Injected read failure');
        }
        self::$queries[] = $sql;
        if (strpos($sql, '%%USERS%%') !== false) {
            return self::$users[$params[':userId']] ?? false;
        }
        return array('nodebris' => 0);
    }
}
