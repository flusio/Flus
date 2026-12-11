<?php

namespace App\models\streams;

use App\models\User;
use Minz\Database;

/**
 * Add the relation between a stream and the user who created it.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait CreatedByUser
{
    #[Database\Column]
    public ?string $user_id = null;

    /**
     * Return the user who created the stream, if their account still exists.
     */
    public function user(): ?User
    {
        return $this->memoize('user', function (): ?User {
            if ($this->user_id === null) {
                return null;
            }

            return User::require($this->user_id);
        });
    }

    /**
     * Set the user who created the stream.
     */
    public function setUser(User $user): void
    {
        $this->user_id = $user->id;
        $this->memoizeValue('user', $user);
    }

    /**
     * List the streams owned by the given user.
     *
     * By default, the private streams are listed as well: pass the is_private
     * option to false to only list the public ones.
     *
     * @param array{
     *     'is_private'?: bool,
     * } $options
     *
     * @return self[]
     */
    public static function listByUser(User $user, array $options = []): array
    {
        $is_private = $options['is_private'] ?? true;

        $criteria = ['owner_id' => $user->owner()->id];

        if (!$is_private) {
            $criteria['is_public'] = true;
        }

        return self::listBy($criteria);
    }
}
