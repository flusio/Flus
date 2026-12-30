<?php

namespace App\models\notes;

use App\models\Note;
use App\models\User;

/**
 * Load in batch the data that a list of notes would otherwise load one by one.
 *
 * The loaded values are pushed in the memoizer cache of the notes, so that the
 * corresponding methods return them without querying the database again.
 *
 *     Preloader::for($notes)->authors();
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Preloader
{
    /**
     * @param Note[] $notes
     */
    private function __construct(
        private array $notes,
    ) {
    }

    /**
     * @param Note[] $notes
     */
    public static function for(array $notes): self
    {
        return new self($notes);
    }

    /**
     * Preload the authors of the notes.
     */
    public function authors(): self
    {
        $user_ids = array_column($this->notes, 'user_id');
        $user_ids = array_unique(array_filter($user_ids));

        if (!$user_ids) {
            return $this;
        }

        $users = User::listBy(['id' => array_values($user_ids)]);
        $users_by_ids = array_column($users, null, 'id');

        foreach ($this->notes as $note) {
            if (isset($users_by_ids[$note->user_id])) {
                $note->setUser($users_by_ids[$note->user_id]);
            }
        }

        return $this;
    }
}
