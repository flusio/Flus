<?php

namespace App\models\users;

use App\models\Organisation;
use App\models\Team;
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

    /**
     * Return the teams the user is a member of, sorted by the names of their
     * organisations.
     *
     * @see Team::listByMember
     *
     * @return Team[]
     */
    public function teams(): array
    {
        return $this->memoize('teams', function (): array {
            $teams = Team::listByMember($this);

            return utils\Sorter::localeSort($teams, fn(Team $team): string => $team->organisation()->name);
        });
    }

    /**
     * Return the organisations depending on the user (i.e. those of which
     * they are the only admin or the only member), sorted by name.
     *
     * @see Organisation::listDependingOn
     *
     * @return Organisation[]
     */
    public function dependentOrganisations(): array
    {
        return $this->memoize('dependent_organisations', function (): array {
            $organisations = Organisation::listDependingOn($this);

            return utils\Sorter::localeSort($organisations, 'name');
        });
    }

    /**
     * Remove the user from all their organisations, as an action of the
     * system due to the deletion of their account.
     */
    private function removeFromOrganisations(): void
    {
        foreach (Organisation::listByMember($this) as $organisation) {
            $organisation->removeMember($this, 'system');
        }

        $this->unmemoize('organisations');
        $this->unmemoize('teams');
        $this->unmemoize('dependent_organisations');
        $this->unmemoize('owners');
    }
}
