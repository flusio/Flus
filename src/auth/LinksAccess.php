<?php

namespace App\auth;

use App\models;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class LinksAccess
{
    public static function canView(?models\User $user, models\Link $link): bool
    {
        if ($user && $user->isOwningLink($link)) {
            return true;
        }

        if ($link->isPublic()) {
            return true;
        }

        return $user && $link->sharedWith($user);
    }

    public static function canViewOrigin(?models\User $user, models\Link $link): bool
    {
        return ($user && $user->isOwningLink($link)) || $link->origin_is_public;
    }

    public static function canUpdate(?models\User $user, models\Link $link): bool
    {
        return $user && $user->isOwningLink($link);
    }

    public static function canDelete(?models\User $user, models\Link $link): bool
    {
        return $user && $user->isOwningLink($link);
    }

    public static function canShareOnMastodon(?models\User $user, models\Link $link): bool
    {
        return $user && $user->isMastodonEnabled() && self::canView($user, $link);
    }
}
