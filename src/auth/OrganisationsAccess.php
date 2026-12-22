<?php

namespace App\auth;

use App\models;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OrganisationsAccess
{
    public static function canView(?models\User $user, models\Organisation $organisation): bool
    {
        return $user && $organisation->hasMember($user);
    }

    public static function canUpdate(?models\User $user, models\Organisation $organisation): bool
    {
        return $user && $organisation->hasAdmin($user);
    }

    public static function canJoin(?models\User $user, models\Organisation $organisation): bool
    {
        return $user && !$organisation->hasMember($user);
    }

    public static function canDelete(?models\User $user, models\Organisation $organisation): bool
    {
        return $user && $organisation->hasAdmin($user);
    }
}
