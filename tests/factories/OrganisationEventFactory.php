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
        ];
    }
}
