<?php

namespace App\models;

use App\models\database\FindOrInsert;
use App\utils;
use Minz\Database;

/**
 * The owner of contents. An owner is either a user, a team, or the system.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'owners')]
#[Database\Inheritance(column: 'type', classes: [
    'system' => SystemOwner::class,
    'team' => TeamOwner::class,
    'user' => UserOwner::class,
])]
abstract class Owner
{
    use Database\Recordable;
    use FindOrInsert;
    use utils\Memoizer;

    #[Database\Column]
    public string $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    public string $type;

    /**
     * Return the name under which the owner publishes its contents.
     */
    abstract public function name(): string;

    /**
     * Return the locale in which the contents of the owner are published.
     */
    abstract public function locale(): string;
}
