<?php

namespace App\auth;

use App\models;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class TeamsAccess
{
    public static function canAddCollections(?models\User $user, models\Team $team): bool
    {
        return $user && $team->hasMember($user);
    }
}
