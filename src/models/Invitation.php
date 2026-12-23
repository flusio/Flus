<?php

namespace App\models;

use App\utils;
use Minz\Database;
use Minz\Translatable;
use Minz\Validable;

/**
 * An invitation sent by email to access a collection, a stream, or to join
 * an organisation.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'invitations')]
class Invitation
{
    use Database\Recordable;
    use Database\Resource;
    use utils\Memoizer;
    use Validable;

    public const VALIDITY = [7, 'days'];

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    public string $token;

    #[Database\Column]
    #[Validable\Presence(
        message: new Translatable('The address email is required.'),
    )]
    #[Validable\Email(
        message: new Translatable('The address email is invalid.'),
    )]
    public string $email = '';

    #[Database\Column]
    public string $user_id;

    #[Database\Column]
    public ?string $collection_id = null;

    #[Database\Column]
    public ?string $stream_id = null;

    #[Database\Column]
    public ?string $organisation_id = null;

    public function __construct(User $user, Collection|Stream|Organisation $resource)
    {
        $this->setUser($user);
        $this->setResource($resource);
    }

    /**
     * Return the user who sent the invitation.
     */
    public function user(): User
    {
        return $this->memoize('user', fn (): User => User::require($this->user_id));
    }

    public function setUser(User $user): void
    {
        $this->user_id = $user->id;
        $this->memoizeValue('user', $user);
    }

    /**
     * Return the collection, the stream or the organisation the invitation
     * gives access to.
     */
    public function resource(): Collection|Stream|Organisation
    {
        return $this->memoize('resource', fn (): Collection|Stream|Organisation => (
            match ($this->resourceType()) {
                'collection' => Collection::require($this->collection_id ?? ''),
                'stream' => Stream::require($this->stream_id ?? ''),
                'organisation' => Organisation::require($this->organisation_id ?? ''),
            }
        ));
    }

    public function setResource(Collection|Stream|Organisation $resource): void
    {
        $resource_column = self::resourceColumn($resource);
        $this->$resource_column = $resource->id;
        $this->memoizeValue('resource', $resource);
    }

    /**
     * Return the type of the resource the invitation gives access to.
     *
     * @return 'collection'|'stream'|'organisation'
     */
    public function resourceType(): string
    {
        if ($this->collection_id !== null) {
            return 'collection';
        } elseif ($this->stream_id !== null) {
            return 'stream';
        } else {
            return 'organisation';
        }
    }

    /**
     * Return whether the invitation gives access to a resource of the given
     * type.
     *
     * @param 'collection'|'stream'|'organisation' $type
     */
    public function isResourceType(string $type): bool
    {
        return $this->resourceType() === $type;
    }

    public function setEmail(string $email): void
    {
        $this->email = \Minz\Email::sanitize($email);
    }

    /**
     * Generate a new token for the invitation.
     *
     * The token is saved, but the invitation is not.
     */
    public function initToken(): void
    {
        [$number, $unit] = self::VALIDITY;
        $token = new Token($number, $unit);
        $token->save();

        $this->token = $token->token;
        $this->memoizeValue('token', $token);
    }

    /**
     * Replace the token of the invitation by a new one, valid for the full
     * duration again, and save the invitation. The previous token is deleted
     * so that it can no longer be used.
     */
    public function renewToken(): void
    {
        $previous_token = $this->token;

        $this->initToken();
        $this->save();

        Token::delete($previous_token);
    }

    /**
     * Return the token of the invitation.
     */
    private function tokenModel(): Token
    {
        return $this->memoize('token', fn (): Token => Token::require($this->token));
    }

    /**
     * Return the date when the invitation expires.
     */
    public function expiredAt(): \DateTimeImmutable
    {
        return $this->tokenModel()->expired_at;
    }

    /**
     * Set the token of the invitation without querying the database.
     *
     * @see invitations\Preloader::tokens
     */
    public function preloadToken(Token $token): void
    {
        $this->memoizeValue('token', $token);
    }

    /**
     * Set the user who sent the invitation without querying the database.
     *
     * @see invitations\Preloader::users
     */
    public function preloadUser(User $user): void
    {
        $this->memoizeValue('user', $user);
    }

    /**
     * Set the resource of the invitation without querying the database.
     *
     * @see invitations\Preloader::resources
     */
    public function preloadResource(Collection|Stream|Organisation $resource): void
    {
        $this->memoizeValue('resource', $resource);
    }

    /**
     * Return whether the invitation has been sent to the email of the given
     * user.
     */
    public function isSentTo(User $user): bool
    {
        return $this->email === $user->email;
    }

    /**
     * Refuse the invitation: it can no longer be accepted, and its recipient
     * no longer sees it.
     *
     * The invitation is kept until it expires, so that its sender cannot tell
     * a refused invitation from an ignored one: a refusal would reveal that an
     * account exists with this email.
     */
    public function refuse(): void
    {
        $token = $this->tokenModel();
        $token->invalidated_at = \Minz\Time::now();
        $token->save();
    }

    /**
     * Delete the invitation, along with its token.
     */
    public function remove(): bool
    {
        // Deleting the token delete the invitation in cascade.
        return Token::delete($this->token);
    }

    /**
     * Return the invitation matching the given token.
     *
     * @throws InvalidInvitationError
     *     If the token is unknown, expired or invalidated.
     */
    public static function requireValidByToken(string $token): self
    {
        $sql = <<<SQL
            SELECT i.*
            FROM invitations i, tokens t

            WHERE i.token = t.token
            AND i.token = :token
            AND t.expired_at > :now
            AND t.invalidated_at IS NULL
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':token' => $token,
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ]);

        $result = $statement->fetch();

        if (!is_array($result)) {
            throw new InvalidInvitationError('The invitation is invalid.');
        }

        return self::fromDatabaseRow($result);
    }

    /**
     * Return the pending invitations of the given resource (i.e. those that
     * have not expired), sorted by email.
     *
     * The refused invitations are pending as well: their sender must not be
     * able to tell them from the others.
     *
     * @return self[]
     */
    public static function listPendingByResource(Collection|Stream|Organisation $resource): array
    {
        $resource_column = self::resourceColumn($resource);

        $sql = <<<SQL
            SELECT i.*
            FROM invitations i, tokens t

            WHERE i.token = t.token
            AND i.{$resource_column} = :resource_id
            AND t.expired_at > :now

            ORDER BY i.email
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':resource_id' => $resource->id,
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Return the valid invitations sent to the given email.
     *
     * @return self[]
     */
    public static function listValidByEmail(string $email): array
    {
        $sql = <<<SQL
            SELECT i.*
            FROM invitations i, tokens t

            WHERE i.token = t.token
            AND i.email = :email
            AND t.expired_at > :now
            AND t.invalidated_at IS NULL

            ORDER BY i.created_at DESC, i.id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':email' => $email,
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Return the number of valid invitations sent to the given email.
     */
    public static function countValidByEmail(string $email): int
    {
        $sql = <<<SQL
            SELECT COUNT(*)
            FROM invitations i, tokens t

            WHERE i.token = t.token
            AND i.email = :email
            AND t.expired_at > :now
            AND t.invalidated_at IS NULL
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':email' => $email,
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ]);

        return intval($statement->fetchColumn());
    }

    /**
     * Return whether a pending invitation (i.e. not expired, refused or not)
     * exists for the given email and resource.
     */
    public static function existsPendingByEmailAndResource(
        string $email,
        Collection|Stream|Organisation $resource,
    ): bool {
        $resource_column = self::resourceColumn($resource);

        $sql = <<<SQL
            SELECT EXISTS (
                SELECT 1
                FROM invitations i, tokens t

                WHERE i.token = t.token
                AND i.email = :email
                AND i.{$resource_column} = :resource_id
                AND t.expired_at > :now
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':email' => $email,
            ':resource_id' => $resource->id,
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ]);

        return (bool) $statement->fetchColumn();
    }

    /**
     * Delete the invitations sent by the given user to access the given
     * resource, along with their tokens.
     */
    public static function deleteByUserAndResource(User $user, Collection|Stream|Organisation $resource): bool
    {
        $resource_column = self::resourceColumn($resource);

        // Deleting the tokens deletes the invitations in cascade.
        $sql = <<<SQL
            DELETE FROM tokens
            WHERE token IN (
                SELECT i.token
                FROM invitations i
                WHERE i.user_id = :user_id
                AND i.{$resource_column} = :resource_id
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute([
            ':user_id' => $user->id,
            ':resource_id' => $resource->id,
        ]);
    }

    /**
     * Return the column of the invitations table referencing the given
     * resource.
     *
     * @return 'collection_id'|'stream_id'|'organisation_id'
     */
    private static function resourceColumn(Collection|Stream|Organisation $resource): string
    {
        if ($resource instanceof Collection) {
            return 'collection_id';
        } elseif ($resource instanceof Stream) {
            return 'stream_id';
        } else {
            return 'organisation_id';
        }
    }
}
