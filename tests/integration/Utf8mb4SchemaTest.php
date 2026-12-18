<?php

namespace Risistar\Tests\Integration;

/**
 * Emoji are four-byte characters. A utf8 column turns them into "?" or, in strict SQL mode (always on for the
 * admin connection), rejects the whole query.
 */
class Utf8mb4SchemaTest extends IntegrationTestCase
{
    public function testEveryTextColumnKeepsFourByteCharacters(): void
    {
        $this->requireDatabase();
        $columns = self::$db->nativeQuery("SELECT CONCAT(table_name, '.', column_name, ' ', character_set_name) AS col
            FROM information_schema.columns WHERE table_schema = DATABASE() AND character_set_name IS NOT NULL
            AND character_set_name NOT IN ('utf8mb4', 'ascii', 'binary') ORDER BY 1;");
        $this->assertSame([], array_column($columns, 'col'));
    }

    public function testTheAdminConnectionStoresAndReadsAnEmoji(): void
    {
        $this->requireDatabase();
        $db = new \Database_BC();
        $title = "Fête \u{1F680} de saison";
        $db->query("INSERT INTO " . NEWS . " (`user`, `date`, `title`, `text`) VALUES ('test', " . TIMESTAMP . ", '"
            . $db->sql_escape($title) . "', '" . $db->sql_escape($title) . "');");
        $id = (int) $db->insert_id;
        try {
            $this->assertSame([$title, $title], array_values(
                $db->getFirstRow("SELECT `title`, `text` FROM " . NEWS . " WHERE `id` = " . $id . ";")));
        } finally {
            $db->query("DELETE FROM " . NEWS . " WHERE `id` = " . $id . ";");
        }
    }
}
