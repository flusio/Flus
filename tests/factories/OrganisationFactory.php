<?php

namespace tests\factories;

use App\models;
use Minz\Database;

/**
 * @extends Database\Factory<models\Organisation>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OrganisationFactory extends Database\Factory
{
    public static function model(): string
    {
        return models\Organisation::class;
    }

    public static function values(): array
    {
        $faker = \Faker\Factory::create();

        return [
            'id' => fn(): string => \Minz\Random::timebased(),

            'created_at' => fn(): \DateTimeImmutable => \DateTimeImmutable::createFromInterface($faker->dateTime),

            'name' => fn() => $faker->company,
        ];
    }

    /**
     * Create the default team, as an organisation cannot exist without it.
     */
    protected static function afterCreate(object $organisation): void
    {
        $default_team = new models\Team($organisation);
        $default_team->save();
    }
}
