<?php

namespace Risistar\Tests\Integration;

use ShowNotesPage;
use Universe;

/**
 * Integration tests for note ownership on the notes page.
 */
class NotesOwnershipTest extends GamePageTestCase
{
    private array $users = [];
    private int $noteId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowNotesPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = $this->players(2);
        self::$db->insert('INSERT INTO %%NOTES%% SET owner = :owner, universe = :universe, time = :time, priority = 1, title = :title, text = :text;',
            [':owner' => $this->users[0]['id'], ':universe' => Universe::current(), ':time' => TIMESTAMP, ':title' => 'Private title', ':text' => 'Private text']);
        $this->noteId = self::$db->lastInsertId();
        $GLOBALS['_REQUEST'] = ['id' => $this->noteId, 'title' => 'Changed', 'text' => 'Changed', 'priority' => 2];
    }

    public function testOtherPlayerCannotEditTheNote(): void
    {
        $before = $this->note();
        $this->setUser($this->users[1]);

        $this->callPage($this->page(ShowNotesPage::class), 'insert');

        $this->assertSame($before, $this->note());

        // The owner can.
        $this->setUser($this->users[0]);
        $this->callPage($this->page(ShowNotesPage::class), 'insert');
        $note = $this->note();
        $this->assertSame('Changed', $note['title']);
        $this->assertSame('Changed', $note['text']);
        $this->assertSame(2, (int) $note['priority']);
    }

    public function testOwnerCanCreateANote(): void
    {
        $GLOBALS['_REQUEST'] = ['title' => 'Note 😀 suite', 'text' => 'Début 😀 suite'];

        $this->callPage($this->page(ShowNotesPage::class), 'insert');

        $note = self::$db->selectSingle('SELECT * FROM %%NOTES%% WHERE id = :id;', [':id' => self::$db->lastInsertId()]);
        $this->assertSame((int) $this->users[0]['id'], (int) $note['owner']);
        $this->assertSame('Note 😀 suite', $note['title']);
        $this->assertSame('Début 😀 suite', $note['text']);
    }

    public function testALinkChangesNothing(): void
    {
        $before = $this->note();
        $GLOBALS['_REQUEST']['delmes'] = [$this->noteId => 'on'];
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->callPage($this->page(ShowNotesPage::class), 'insert');
        $this->callPage($this->page(ShowNotesPage::class), 'delete');

        $this->assertSame($before, $this->note());

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->callPage($this->page(ShowNotesPage::class), 'delete');
        $this->assertEmpty($this->note());
    }

    private function note()
    {
        return self::$db->selectSingle('SELECT * FROM %%NOTES%% WHERE id = :id;', [':id' => $this->noteId]);
    }
}
