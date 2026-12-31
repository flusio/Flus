<?php

namespace App\forms\links;

use App\forms\BaseForm;
use App\forms\traits;
use App\models;
use Minz\Form;
use Minz\Validable;

/**
 * Store a link in the collections of its owner.
 *
 * @phpstan-import-type Parameters from \Minz\ParameterBag
 *
 * @extends BaseForm<models\Link>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class EditLinkCollections extends BaseForm
{
    use traits\CollectionsSelector;
    use traits\LinkSource;

    #[Form\Field(bind: false)]
    public string $owner_id = '';

    #[Form\Field]
    public bool $is_hidden = false;

    #[Form\Field(bind: false)]
    public bool $mark_as_read = false;

    #[Form\Field(bind: false, transform: 'trim')]
    public string $content = '';

    /**
     * @param array<string, mixed> $default_values
     * @param Parameters $options
     */
    public function __construct(
        array $default_values = [],
        ?models\Link $model = null,
        array $options = [],
    ) {
        parent::__construct($default_values, $model, $options);

        if ($model && !isset($default_values['collection_ids'])) {
            $user = $this->optionAs('user', models\User::class);
            $this->collection_ids = array_column($model->collectionsFor($user), 'id');
        }
    }

    /**
     * Return the owners for which the user can store the link, with the number
     * of collections in which it already is: the user first, then their teams.
     *
     * @return array<array{
     *     owner: models\Owner,
     *     number_collections: int,
     * }>
     */
    public function contexts(): array
    {
        return $this->memoize('contexts', function (): array {
            $user = $this->optionAs('user', models\User::class);

            $owners = [$user->owner()];
            foreach ($user->teams() as $team) {
                $owners[] = $team->owner();
            }

            $link = $this->model();
            $numbers_by_url_hashes = models\Link::countCollectionsByOwners([$link], $owners);
            $numbers_by_owner_ids = $numbers_by_url_hashes[$link->url_hash] ?? [];

            return array_map(fn(models\Owner $owner): array => [
                'owner' => $owner,
                'number_collections' => $numbers_by_owner_ids[$owner->id] ?? 0,
            ], $owners);
        });
    }

    public function note(): ?models\Note
    {
        if (!$this->content) {
            return null;
        }

        $user = $this->optionAs('user', models\User::class);
        return new models\Note($user, $this->content);
    }

    /**
     * Check that the submitted owner is the one for which the link is stored.
     */
    #[Validable\Check]
    public function checkOwner(): void
    {
        if ($this->owner_id !== $this->model()->owner_id) {
            $this->addError(
                '@base',
                'invalidOwner',
                _('This organisation doesn’t exist or you’re not a member of it.'),
            );
        }
    }
}
