<?php

namespace App\models\invitations;

use App\models\Collection;
use App\models\Invitation;
use App\models\Stream;
use App\models\Token;
use App\models\User;

/**
 * Load in batch the data that a list of invitations would otherwise load one
 * by one.
 *
 * The loaded values are pushed in the memoizer cache of the invitations, so
 * that the corresponding methods return them without querying the database
 * again. A list of invitations can then be rendered with a constant number of
 * queries.
 *
 *     Preloader::for($invitations)
 *         ->tokens()
 *         ->users()
 *         ->resources();
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Preloader
{
    /**
     * @param Invitation[] $invitations
     */
    private function __construct(
        private array $invitations,
    ) {
    }

    /**
     * @param Invitation[] $invitations
     */
    public static function for(array $invitations): self
    {
        return new self($invitations);
    }

    /**
     * Preload the tokens of the invitations.
     */
    public function tokens(): self
    {
        if (!$this->invitations) {
            return $this;
        }

        $tokens = Token::listBy([
            'token' => array_column($this->invitations, 'token'),
        ]);
        $tokens_by_values = array_column($tokens, null, 'token');

        foreach ($this->invitations as $invitation) {
            $invitation->preloadToken($tokens_by_values[$invitation->token]);
        }

        return $this;
    }

    /**
     * Preload the users who sent the invitations.
     */
    public function users(): self
    {
        if (!$this->invitations) {
            return $this;
        }

        $user_ids = array_column($this->invitations, 'user_id');
        $user_ids = array_values(array_unique($user_ids));

        $users = User::listBy(['id' => $user_ids]);
        $users_by_ids = array_column($users, null, 'id');

        foreach ($this->invitations as $invitation) {
            $invitation->preloadUser($users_by_ids[$invitation->user_id]);
        }

        return $this;
    }

    /**
     * Preload the collections and the streams the invitations give access to.
     */
    public function resources(): self
    {
        $collection_ids = array_filter(array_column($this->invitations, 'collection_id'));
        $collection_ids = array_values(array_unique($collection_ids));
        $collections_by_ids = [];

        if ($collection_ids) {
            $collections = Collection::listBy(['id' => $collection_ids]);
            $collections_by_ids = array_column($collections, null, 'id');
        }

        $stream_ids = array_filter(array_column($this->invitations, 'stream_id'));
        $stream_ids = array_values(array_unique($stream_ids));
        $streams_by_ids = [];

        if ($stream_ids) {
            $streams = Stream::listBy(['id' => $stream_ids]);
            $streams_by_ids = array_column($streams, null, 'id');
        }

        foreach ($this->invitations as $invitation) {
            if ($invitation->collection_id) {
                $invitation->preloadResource($collections_by_ids[$invitation->collection_id]);
            } elseif ($invitation->stream_id) {
                $invitation->preloadResource($streams_by_ids[$invitation->stream_id]);
            }
        }

        return $this;
    }
}
