<?php

namespace App\auth;

use App\models;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class TeamMembershipsAccess
{
    /**
     * A member can leave the organisation by themself, and an admin can remove
     * any member.
     */
    public static function canDelete(?models\User $user, models\TeamMembership $membership): bool
    {
        if (!$user) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return true;
        }

        return $membership->organisation()->hasAdmin($user);
    }
}
