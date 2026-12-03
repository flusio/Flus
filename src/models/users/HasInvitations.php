<?php

namespace App\models\users;

use App\models\Invitation;

/**
 * Add methods to access the invitations sent to the email of the users.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait HasInvitations
{
    /**
     * Return the valid invitations sent to the email of the user.
     *
     * @return Invitation[]
     */
    public function receivedInvitations(): array
    {
        return $this->memoize(
            'received_invitations',
            fn (): array => Invitation::listValidByEmail($this->email),
        );
    }

    /**
     * Return the number of valid invitations sent to the email of the user.
     */
    public function countReceivedInvitations(): int
    {
        return $this->memoize(
            'count_received_invitations',
            fn (): int => Invitation::countValidByEmail($this->email),
        );
    }
}
