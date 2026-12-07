<?php

namespace App\models\invitations;

use Minz\Database;

/**
 * Add an open invitation to a resource: anyone following the link can get a
 * read access to the resource.
 *
 * The link has no expiration date. It can be reset (the previous link no
 * longer works) or disabled at any time.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait HasOpenInvitation
{
    #[Database\Column]
    public ?string $open_invitation_token = null;

    /**
     * Return whether the open invitation is enabled.
     */
    public function hasOpenInvitation(): bool
    {
        return $this->open_invitation_token !== null;
    }

    /**
     * Enable the open invitation with a new token, and save the resource.
     */
    public function resetOpenInvitation(): void
    {
        $this->open_invitation_token = \Minz\Random::hex(32);
        $this->save();
    }

    /**
     * Disable the open invitation, and save the resource.
     */
    public function disableOpenInvitation(): void
    {
        $this->open_invitation_token = null;
        $this->save();
    }
}
