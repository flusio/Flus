<?php

namespace App\models\users;

use App\models\Organisation;
use App\utils;

/**
 * Add methods to access the organisations of the users.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait HasOrganisations
{
    /**
     * Return the organisations the user is a member of, sorted by name.
     *
     * @see Organisation::listByMember
     *
     * @return Organisation[]
     */
    public function organisations(): array
    {
        return $this->memoize('organisations', function (): array {
            $organisations = Organisation::listByMember($this);

            return utils\Sorter::localeSort($organisations, 'name');
        });
    }
}
