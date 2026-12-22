<?php

namespace tests\factories;

use App\models;
use Minz\Database;

/**
 * Create an invitation to a collection by default. Prefer invite() to create
 * an invitation to a specific collection, stream or organisation.
 *
 * @extends Database\Factory<models\Invitation>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class InvitationFactory extends Database\Factory
{
    public static function model(): string
    {
        return models\Invitation::class;
    }

    public static function values(): array
    {
        $faker = \Faker\Factory::create();

        return [
            'created_at' => \Minz\Time::now(...),

            'token' => fn(): string => TokenFactory::create([
                'expired_at' => \Minz\Time::fromNow(7, 'days'),
            ])->token,

            'email' => fn(): string => \Minz\Email::sanitize($faker->email),

            'user_id' => fn() => UserFactory::create()->id,

            'collection_id' => fn() => CollectionFactory::create()->id,

            'stream_id' => null,

            'organisation_id' => null,
        ];
    }

    /**
     * Create an invitation sent by the given user to the given email, to
     * access the given resource.
     *
     * The invitation is valid, unless $expired is true.
     */
    public static function invite(
        models\User $inviter,
        string $email,
        models\Collection|models\Stream|models\Organisation $to,
        bool $expired = false,
    ): models\Invitation {
        $values = [
            'user_id' => $inviter->id,
            'email' => \Minz\Email::sanitize($email),
        ];

        if ($to instanceof models\Collection) {
            $values['collection_id'] = $to->id;
        } elseif ($to instanceof models\Stream) {
            $values['collection_id'] = null;
            $values['stream_id'] = $to->id;
        } else {
            $values['collection_id'] = null;
            $values['organisation_id'] = $to->id;
        }

        if ($expired) {
            $values['token'] = TokenFactory::create([
                'expired_at' => \Minz\Time::ago(1, 'day'),
            ])->token;
        }

        return self::create($values);
    }
}
