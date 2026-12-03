<?php

namespace App\forms\traits;

use App\models;
use Minz\Template\TwigExtension;
use Minz\Validable;

/**
 * Check that the user sending an invitation (i.e. the user of the Invitation
 * model bound to the form) is allowed to send an email.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait InvitationSender
{
    public const MAX_INVITATIONS_PER_DAY = 20;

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
}
