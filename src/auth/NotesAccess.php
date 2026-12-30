<?php

namespace App\auth;

use App\models;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class NotesAccess
{
    public static function canUpdate(?models\User $user, models\Note $note): bool
    {
        if (!$user) {
            return false;
        }

        $link = $note->link();

        if (!LinksAccess::canUpdate($user, $link)) {
            return false;
        }

        $link_owner = $link->owner();

        if ($link_owner instanceof models\UserOwner) {
            return true;
        } elseif ($link_owner instanceof models\TeamOwner) {
            // The members of a team doesn't share their notes: a note is changed
            // by its author only, or by an admin.
            $is_author = $note->user_id === $user->id;
            return $is_author || $link_owner->team()->organisation()->hasAdmin($user);
        } else {
            return false;
        }
    }

    public static function canDelete(?models\User $user, models\Note $note): bool
    {
        return self::canUpdate($user, $note);
    }
}
