<?php

namespace App\models\users;

use App\models\Owner;
use App\models\TeamOwner;
use App\models\UserOwner;

/**
 * Make the users owners of contents.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait IsOwner
{
    /**
     * Return the owner of the user and create it if it doesn't exist yet.
     */
    public function owner(): UserOwner
    {
        return $this->memoize('owner', fn(): UserOwner => UserOwner::findOrCreateFor($this));
    }

    /**
     * Return the owners on behalf of which the user can act, indexed by their
     * ids: their personal owner and the owners of their teams.
     *
     * @return array<string, Owner>
     */
    public function owners(): array
    {
        return $this->memoize('owners', function (): array {
            $owners = [$this->owner(), ...TeamOwner::listByMember($this)];

            return array_column($owners, null, 'id');
        });
    }
}
