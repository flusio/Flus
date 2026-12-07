<?php

namespace App\auth;

use App\models;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class InvitationsAccess
{
    public static function canAccept(?models\User $user, models\Invitation $invitation): bool
    {
        return $user && $invitation->isSentTo($user);
    }

    public static function canRefuse(?models\User $user, models\Invitation $invitation): bool
    {
        return $user && $invitation->isSentTo($user);
    }
}
