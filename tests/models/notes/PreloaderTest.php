<?php

namespace App\models\notes;

use tests\factories\NoteFactory;
use tests\factories\UserFactory;

/**
 * The preloaded values are indistinguishable from the ones the per-note methods
 * would load by themselves. So, to prove that a value really comes from the
 * memoizer cache, these tests delete the data from the database after the
 * preloading. A method that would still query the database then fails.
 */
class PreloaderTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;

    public function testAuthorsPreloadsTheAuthorOfTheNotes(): void
    {
        $user = UserFactory::create();
        $note = NoteFactory::create([
            'user_id' => $user->id,
        ]);

        Preloader::for([$note])->authors();

        $user->remove();

        $this->assertSame($user->id, $note->user()?->id);
    }

    public function testAuthorsLeavesTheNotesWithoutAuthor(): void
    {
        $note = NoteFactory::create([
            'user_id' => null,
        ]);

        Preloader::for([$note])->authors();

        $this->assertNull($note->user());
    }
}
