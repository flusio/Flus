<?php

namespace App\models\users;

use App\models\Invitation;
use App\models\Organisation;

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
            'invitations_received',
            fn (): array => Invitation::listValidByEmail($this->email),
        );
    }

    /**
     * Return the number of valid invitations sent to the email of the user.
     */
    public function countReceivedInvitations(): int
    {
        return $this->memoize(
            'invitations_received_count',
            fn (): int => Invitation::countValidByEmail($this->email),
        );
    }

    /**
     * Give a read access to the invitation resource, or make the user a
     * member of the organisation, and delete the invitation.
     *
     * As the invitation proves that the user owns the email address, the
     * email of the user is validated if it was not.
     *
     * @throws \LogicException
     *     If the invitation has not been sent to the email of the user.
     */
    public function acceptInvitation(Invitation $invitation): void
    {
        if (!$invitation->isSentTo($this)) {
            throw new \LogicException("Invitation {$invitation->id} has not been sent to user {$this->id}.");
        }

        $resource = $invitation->resource();

        $has_access = $resource->hasMember($this);

        if (!$has_access && $resource instanceof Organisation) {
            $resource->addMember($this, 'member', $this, $invitation);
        } elseif (!$has_access) {
            $resource->shareWith($this);
        }

        if (!$this->isEmailValidated()) {
            $this->validateEmail();
            $this->save();
        }

        $invitation->remove();

        $this->unmemoizePrefixed('invitations_received');
    }

    /**
     * Refuse the given invitation.
     *
     * @throws \LogicException
     *     If the invitation has not been sent to the email of the user.
     */
    public function refuseInvitation(Invitation $invitation): void
    {
        if (!$invitation->isSentTo($this)) {
            throw new \LogicException("Invitation {$invitation->id} has not been sent to user {$this->id}.");
        }

        $invitation->refuse();

        $this->unmemoizePrefixed('invitations_received');
    }
}
