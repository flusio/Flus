<?php

namespace App\forms\invitations;

use App\forms\BaseForm;
use App\models;
use Minz\Form;
use Minz\Template\TwigExtension;
use Minz\Validable;

/**
 * Invite a person by email to access a collection or a stream.
 *
 * @extends BaseForm<models\Invitation>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Invite extends BaseForm
{
    public const MAX_INVITATIONS_PER_DAY = 20;

    #[Form\Field(bind: 'setEmail')]
    public string $email = '';

    #[Validable\Check]
    public function checkInviterIsValidated(): void
    {
        $user = $this->model()->user();

        if (!$user->isEmailValidated()) {
            $this->addError(
                '@base',
                'user.not_validated',
                _('You must validate your account before inviting people.'),
            );
        }
    }

    #[Validable\Check]
    public function checkMaxInvitationsPerDay(): void
    {
        $user = $this->model()->user();

        $count_sent_invitations = models\SentEmail::countByUserSince(
            $user,
            since: \Minz\Time::ago(1, 'day'),
            type: 'invitation',
        );

        if ($count_sent_invitations >= self::MAX_INVITATIONS_PER_DAY) {
            $this->addError(
                '@base',
                'user.max_invitations',
                TwigExtension::translate(
                    'You have reached the limit of %d invitations per day. Try again tomorrow.',
                    [self::MAX_INVITATIONS_PER_DAY],
                ),
            );
        }
    }

    #[Validable\Check]
    public function checkRecipientIsValid(): void
    {
        $invitation = $this->model();

        if (!$invitation->validate()) {
            // The errors of the model are added to the form by checkModel().
            return;
        }

        $user = $invitation->user();

        if ($invitation->email === $user->email) {
            $this->addError(
                'email',
                'email.same_as_user',
                _('You can’t invite yourself.'),
            );
            return;
        }

        $resource = $invitation->resource();

        if (models\Invitation::existsValidByEmailAndResource($invitation->email, $resource)) {
            $this->addError(
                'email',
                'email.already_invited',
                _('An invitation is already pending for this address.'),
            );
            return;
        }

        $recipient = models\User::findBy(['email' => $invitation->email]);

        if ($recipient && $this->hasAccess($recipient, $resource)) {
            $this->addError(
                'email',
                'email.already_access',
                _('This person already has access.'),
            );
            return;
        }
    }

    /**
     * Return whether the given user already has access to the resource.
     */
    private function hasAccess(models\User $user, models\Collection|models\Stream $resource): bool
    {
        if ($resource instanceof models\Collection) {
            return $user->isOwningCollection($resource) || $resource->sharedWith($user);
        } else {
            return $user->isOwningStream($resource) || $resource->sharedWith($user);
        }
    }
}
