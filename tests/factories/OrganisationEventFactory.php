<?php

namespace tests\factories;

use App\models;
use Minz\Database;

/**
 * @extends Database\Factory<models\OrganisationEvent>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OrganisationEventFactory extends Database\Factory
{
    public static function model(): string
    {
        return models\OrganisationEvent::class;
    }

    public static function values(): array
    {
        $faker = \Faker\Factory::create();

        return [
            'created_at' => \Minz\Time::now(...),

            'type' => 'logo_changed',

            'organisation_id' => fn(): string => OrganisationFactory::create()->id,

            'organisation_name' => fn() => $faker->company,

            'actor_type' => 'user',

            'actor_user_id' => fn(): string => UserFactory::create()->id,

            'actor_label' => fn() => $faker->name,

            'actor_erase_at' => null,

            'target_type' => null,

            'target_user_id' => null,

            'target_label' => null,

            'target_erase_at' => null,
        ];
    }

    /**
     * Create an event of the given organisation, done by the given actor (a
     * user, "support" or "system") and optionally concerning a target (a
     * user, or the email of an invited person).
     *
     * The labels of the actor and of the target are their usernames, unless
     * they are given in $values.
     *
     * @param value-of<models\OrganisationEvent::VALID_TYPES> $type
     * @param models\User|'support'|'system' $actor
     * @param array<literal-string, array<mixed>|bool|\DateTimeImmutable|int|string|null> $values
     */
    public static function record(
        models\Organisation $organisation,
        string $type,
        models\User|string $actor,
        models\User|string|null $target = null,
        array $values = [],
    ): models\OrganisationEvent {
        $values['type'] = $type;
        $values['organisation_id'] = $organisation->id;
        $values['organisation_name'] ??= $organisation->name;

        if ($actor instanceof models\User) {
            $values['actor_type'] = 'user';
            $values['actor_user_id'] = $actor->id;
            if (!array_key_exists('actor_label', $values)) {
                $values['actor_label'] = $actor->username;
            }
        } else {
            $values['actor_type'] = $actor;
            $values['actor_user_id'] = null;
            $values['actor_label'] = null;
        }

        if ($target instanceof models\User) {
            $values['target_type'] = 'user';
            $values['target_user_id'] = $target->id;
            if (!array_key_exists('target_label', $values)) {
                $values['target_label'] = $target->username;
            }
        } elseif ($target !== null) {
            $values['target_type'] = 'email';
            $values['target_user_id'] = null;
            if (!array_key_exists('target_label', $values)) {
                $values['target_label'] = $target;
            }
        }

        return self::create($values);
    }
}
