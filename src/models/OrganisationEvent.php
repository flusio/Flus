<?php

namespace App\models;

use App\utils;
use Minz\Database;

/**
 * An entry of the administration log of an organisation.
 *
 * An event has no foreign key to its organisation and keeps a copy of what
 * it needs to be read on its own, as it outlives the organisation.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'organisation_events')]
class OrganisationEvent
{
    use Database\Recordable;
    use utils\Memoizer;

    public const VALID_TYPES = ['name_changed', 'logo_changed'];

    public const VALID_ACTOR_TYPES = ['user'];

    public const RETENTION = [1, 'year'];

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    /** @var value-of<self::VALID_TYPES> */
    #[Database\Column]
    public string $type;

    #[Database\Column]
    public string $organisation_id;

    /**
     * The name of the organisation when the event was recorded.
     */
    #[Database\Column]
    public string $organisation_name;

    /** @var value-of<self::VALID_ACTOR_TYPES> */
    #[Database\Column]
    public string $actor_type;

    #[Database\Column]
    public ?string $actor_user_id = null;

    /**
     * A copy of the username of the actor, displayed once their account is
     * deleted.
     */
    #[Database\Column]
    public ?string $actor_label = null;

    #[Database\Column]
    public ?\DateTimeImmutable $actor_erase_at = null;

    #[Database\Column]
    public ?string $target_type = null;

    #[Database\Column]
    public ?string $target_user_id = null;

    #[Database\Column]
    public ?string $target_label = null;

    #[Database\Column]
    public ?\DateTimeImmutable $target_erase_at = null;

    #[Database\Column]
    public ?int $invitation_id = null;

    /**
     * The data specific to the type of the event. It must not contain
     * personal data (name, email, user id) as it is never erased.
     *
     * @var array<string, mixed>
     */
    #[Database\Column]
    public array $metadata = [];

    /**
     * @param value-of<self::VALID_TYPES> $type
     */
    public function __construct(Organisation $organisation, string $type, User $actor)
    {
        $this->type = $type;
        $this->setOrganisation($organisation);
        $this->setActor($actor);
    }

    public function setOrganisation(Organisation $organisation): void
    {
        $this->organisation_id = $organisation->id;
        $this->organisation_name = $organisation->name;
    }

    /**
     * Return the user who did the action, or null if their account doesn't
     * exist anymore.
     */
    public function actor(): ?User
    {
        return $this->memoize('actor', function (): ?User {
            if ($this->actor_user_id === null) {
                return null;
            }

            return User::find($this->actor_user_id);
        });
    }

    public function setActor(User $actor): void
    {
        $this->actor_type = 'user';
        $this->actor_user_id = $actor->id;
        $this->actor_label = $actor->username;
        $this->memoizeValue('actor', $actor);
    }

    /**
     * Return the events of the given organisation recorded during the month
     * starting at the given date, with their actors, from the oldest to the
     * most recent.
     *
     * @return self[]
     */
    public static function listByOrganisationAndMonth(Organisation $organisation, \DateTimeImmutable $month): array
    {
        $sql = <<<SQL
            SELECT *
            FROM organisation_events

            WHERE organisation_id = :organisation_id
            AND created_at >= :since
            AND created_at < :until

            ORDER BY created_at, id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':organisation_id' => $organisation->id,
            ':since' => $month->format(Database\Column::DATETIME_FORMAT),
            ':until' => $month->modify('+1 month')->format(Database\Column::DATETIME_FORMAT),
        ]);

        $events = self::fromDatabaseRows($statement->fetchAll());

        $actors_ids = array_filter(array_column($events, 'actor_user_id'));
        $actors_by_ids = [];

        if ($actors_ids) {
            $actors = User::listBy([
                'id' => $actors_ids,
            ]);
            $actors_by_ids = array_column($actors, null, 'id');
        }

        foreach ($events as $event) {
            $actor = $actors_by_ids[$event->actor_user_id ?? ''] ?? null;
            $event->memoizeValue('actor', $actor);
        }

        return $events;
    }
}
