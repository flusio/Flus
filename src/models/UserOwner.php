<?php

namespace App\models;

use Minz\Database;

/**
 * The owner corresponding to a user.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class UserOwner extends Owner
{
    #[Database\Column]
    public string $user_id;

    public function __construct(User $user)
    {
        $this->id = \Minz\Random::timebased();
        $this->type = 'user';
        $this->setUser($user);
    }

    /**
     * Return the user corresponding to the owner.
     */
    public function user(): User
    {
        return $this->memoize('user', fn(): User => User::require($this->user_id));
    }

    public function name(): string
    {
        return $this->user()->username;
    }

    public function locale(): string
    {
        return $this->user()->locale;
    }

    /**
     * Set the user corresponding to the owner.
     */
    public function setUser(User $user): void
    {
        $this->user_id = $user->id;
        $this->memoizeValue('user', $user);
    }

    /**
     * Return the personal owners of the users the given collections are shared
     * with in write access, indexed by the ids of these collections.
     *
     * The collections shared with nobody are absent from the returned array.
     *
     * @param Collection[] $collections
     *
     * @return array<string, self[]>
     */
    public static function listWritersByCollections(array $collections): array
    {
        if (!$collections) {
            return [];
        }

        $collection_ids = array_column($collections, 'id');
        $ids_as_question_marks = array_fill(0, count($collection_ids), '?');
        $ids_as_question_marks = implode(', ', $ids_as_question_marks);

        $sql = <<<SQL
            SELECT o.*, cs.collection_id
            FROM collection_shares cs, owners o

            WHERE cs.collection_id IN ({$ids_as_question_marks})
            AND cs.type = 'write'
            AND o.user_id = cs.user_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($collection_ids);

        $owners_by_collection_ids = [];

        foreach ($statement->fetchAll() as $row) {
            $collection_id = strval($row['collection_id']);
            unset($row['collection_id']);

            $owners_by_collection_ids[$collection_id][] = self::fromDatabaseRow($row);
        }

        return $owners_by_collection_ids;
    }

    /**
     * Return the owner of the given user and create it if it doesn't exist yet.
     *
     * You should never call it directly: use the `User::owner()` method instead.
     */
    public static function findOrCreateFor(User $user): self
    {
        $owner = self::findOrInsert(['user_id' => $user->id], new self($user));
        $owner->setUser($user);

        return $owner;
    }
}
