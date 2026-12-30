<?php

namespace App\models\users;

use App\models\Collection;

/**
 * Add methods to access the collections owned by or shared to the users.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait HasCollections
{
    public function initCollection(): Collection
    {
        return new Collection($this->owner(), by: $this);
    }

    /**
     * Return the collections of the user.
     *
     * @see Collection::listByUser
     *
     * @param array{
     *     'private'?: bool,
     *     'with_visible_links'?: bool,
     * } $options
     *
     * @return Collection[]
     */
    public function collections(array $options = []): array
    {
        return Collection::listByUser($this, $options);
    }

    /**
     * Return the collections shared to the user.
     *
     * @see Collection::listSharedToUser
     *
     * @param array{
     *     'access_type'?: 'any'|'read'|'write',
     * } $options
     *
     * @return Collection[]
     */
    public function sharedCollections(array $options = []): array
    {
        return Collection::listSharedToUser($this, $options);
    }

    /**
     * Return whether the user owns the given collection.
     *
     * The owner type restricts the check to a type of owners: `user` only
     * accepts the collections owned by the personal owner of the user, while
     * `any` also accepts the collections owned by their teams.
     *
     * @param 'any'|'user' $owner_type
     */
    public function isOwningCollection(Collection $collection, string $owner_type = 'any'): bool
    {
        if ($owner_type === 'user') {
            return $collection->owner_id === $this->owner()->id;
        }

        return isset($this->owners()[$collection->owner_id]);
    }
}
