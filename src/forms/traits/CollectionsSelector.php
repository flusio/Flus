<?php

namespace App\forms\traits;

use App\auth;
use App\models;
use App\utils;
use Minz\Form;
use Minz\Validable;

/**
 * Add the selection of the collections of a link to a form.
 *
 * The form must be bound to the link. If the link belongs to a team, only the
 * collections of this team can be selected or created. Otherwise, they are the
 * collections that the user (given by the `user` option) can write in
 * personally.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait CollectionsSelector
{
    use utils\Memoizer;

    /** @var string[] */
    #[Form\Field(bind: false)]
    public array $collection_ids = [];

    /** @var string[] */
    #[Form\Field(bind: false, transform: '\App\utils\ArrayHelper::trim')]
    public array $new_collection_names = [];

    public int $collection_name_max_length = models\Collection::NAME_MAX_LENGTH;

    /**
     * Return the collections to display in the select field of the form.
     *
     * Collections are grouped by their groups if any. Non-grouped collections
     * can be found with the empty string key.
     *
     * @return array<string, models\Collection[]>
     */
    public function collectionsValues(): array
    {
        return $this->memoize('collections_values', function (): array {
            $owner = $this->model()->owner();

            if ($owner instanceof models\TeamOwner) {
                $collections = $owner->team()->collections();
                return ['' => utils\Sorter::localeSort($collections, 'name')];
            }

            $user = $this->optionAs('user', models\User::class);

            $collection_values = [];

            $groups = models\Group::listBy(['user_id' => $user->id]);
            $groups = utils\Sorter::localeSort($groups, 'name');

            $collections = $user->collections();
            $collections = utils\Sorter::localeSort($collections, 'name');
            $groups_to_collections = utils\Grouper::groupBy($collections, 'group_id');

            $shared_collections = $user->sharedCollections(options: [
                'access_type' => 'write',
            ]);
            $shared_collections = utils\Sorter::localeSort($shared_collections, 'name');

            // Add the collections with no groups first.
            $collection_values[''] = $groups_to_collections[''] ?? [];

            // Add the collections with groups then
            foreach ($groups as $group) {
                if (isset($groups_to_collections[$group->id])) {
                    $collection_values[$group->name] = $groups_to_collections[$group->id];
                }
            }

            // Finally, add the shared collections like it was a distinct group.
            if ($shared_collections) {
                $share_group_name = _('Shared with me');
                $collection_values[$share_group_name] = $shared_collections;
            }

            return $collection_values;
        });
    }

    /**
     * Find a collection by its id from the collections values.
     */
    public function findCollection(string $collection_id): ?models\Collection
    {
        $collection_values = $this->collectionsValues();

        foreach ($collection_values as $collections) {
            foreach ($collections as $collection) {
                if ($collection->id === $collection_id) {
                    return $collection;
                }
            }
        }

        return null;
    }

    /**
     * Return whether the given collection is selected or not.
     */
    public function isCollectionSelected(models\Collection $collection): bool
    {
        return in_array($collection->id, $this->collection_ids);
    }

    /**
     * Return the list of the selected collections from the collection_ids
     * attribute.
     *
     * @throw new \RuntimeException
     *     Raised if a selected collection_id doesn't match an existing collection.
     *
     * @return models\Collection[]
     */
    public function selectedCollections(): array
    {
        $selected_collections = [];

        foreach ($this->collection_ids as $collection_id) {
            $collection = $this->findCollection($collection_id);

            if (!$collection) {
                throw new \RuntimeException("Collection {$collection_id} does not exist.'");
            }

            $selected_collections[] = $collection;
        }

        return $selected_collections;
    }

    /**
     * Return the list of new collections (to create) from the
     * new_collection_names attribute.
     *
     * @return models\Collection[]
     */
    public function newCollections(): array
    {
        $user = $this->optionAs('user', models\User::class);
        $owner = $this->model()->owner();

        $collections = [];
        foreach ($this->new_collection_names as $name) {
            if ($owner instanceof models\TeamOwner) {
                $collection = $owner->team()->initCollection(by: $user);
            } else {
                $collection = $user->initCollection();
            }

            $collection->name = $name;

            $collections[] = $collection;
        }

        return $collections;
    }

    /**
     * Return the collections in which other people added the link, if the user
     * can write in them.
     *
     * The list is empty for a team, as its members share the same links.
     *
     * @return models\Collection[]
     */
    public function collectionsByOthers(): array
    {
        if ($this->model()->owner() instanceof models\TeamOwner) {
            return [];
        }

        $user = $this->optionAs('user', models\User::class);

        $collections_by_others = models\Collection::listWritableContainingNotOwnedLinkWithUrl(
            $user,
            $this->model()->url_hash,
        );

        return utils\Sorter::localeSort($collections_by_others, 'name');
    }

    /**
     * Check that the selected collections are part of the collections values.
     */
    #[Validable\Check]
    public function checkSelectedCollections(): void
    {
        try {
            $this->selectedCollections();
        } catch (\RuntimeException) {
            $this->addError(
                'collection_ids',
                'invalidCollection',
                _('One of the associated collection doesn’t exist.'),
            );
        }
    }

    /**
     * Check that the new collections are valid (basically, that the names are
     * filled and not too long).
     */
    #[Validable\Check]
    public function checkNewCollections(): void
    {
        foreach ($this->newCollections() as $collection) {
            if (!$collection->validate()) {
                $errors = $collection->errors();
                $error = implode(' ', $errors);
                $this->addError('new_collection_names', 'invalidNewCollection', $error);

                // Stop after getting one error as the others are probably
                // similar.
                break;
            }
        }
    }
}
