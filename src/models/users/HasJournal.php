<?php

namespace App\models\users;

use App\models\Journal;

/**
 * Add methods to access the journal of the users.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait HasJournal
{
    /**
     * Return the journal of the user (it is created if it doesn't exist yet).
     */
    public function journal(): Journal
    {
        return Journal::findOrCreateFor($this);
    }

    /**
     * Return whether the user owns the given journal.
     */
    public function isOwningJournal(Journal $journal): bool
    {
        return $journal->owner_id === $this->owner()->id;
    }
}
