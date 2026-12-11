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
        return LinksAccess::canUpdate($user, $note->link());
    }

    public static function canDelete(?models\User $user, models\Note $note): bool
    {
        return LinksAccess::canUpdate($user, $note->link());
    }
}
