<?php

namespace App\models;

use App\models\database\BulkQueries;
use App\models\database\Pivot;
use Minz\Database;

/**
 * Connect links to the lists containing them (collections, feeds and
 * journals).
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'links_to_collections')]
class LinkToList
{
    use BulkQueries;
    use Database\Recordable;
    use Pivot;

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    public string $link_id;

    #[Database\Column]
    public string $collection_id;

    #[Database\Column]
    public ?string $user_id;

    public function __construct(Link $link, LinkList $link_list, ?User $by)
    {
        $this->link_id = $link->id;
        $this->collection_id = $link_list->id;
        $this->user_id = $by?->id;
    }

    public static function pivotColumns(): array
    {
        return ['link_id', 'collection_id'];
    }

    /**
     * Make sure that the owners of the links are compatible with the owners
     * of the lists.
     *
     * The link of a team only goes in the lists of this team, and the lists
     * of a team only contain its links.
     *
     * @param Link[] $links
     * @param LinkList[] $link_lists
     *
     * @throws \DomainException
     *     If a link and a list have different owners while one of them
     *     belongs to a team.
     */
    public static function requireCompatibleOwners(array $links, array $link_lists): void
    {
        foreach ($links as $link) {
            foreach ($link_lists as $link_list) {
                if ($link_list->owner_id === $link->owner_id) {
                    continue;
                }

                if ($link->owner() instanceof TeamOwner || $link_list->owner() instanceof TeamOwner) {
                    throw new \DomainException(
                        "Link {$link->id} and list {$link_list->id} must have the same owner."
                    );
                }
            }
        }
    }
}
