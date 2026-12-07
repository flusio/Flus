<?php

namespace App\forms\invitations;

use App\forms\BaseForm;
use App\models;
use Minz\Validable;

/**
 * Join a resource with its open invitation.
 *
 * The user joining the resource must be passed as the `user` option.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class JoinWithOpenInvitation extends BaseForm
{
    #[Validable\Check]
    public function checkUserIsValidated(): void
    {
        $user = $this->optionAs('user', models\User::class);

        if (!$user->isEmailValidated()) {
            $this->addError(
                '@base',
                'user.not_validated',
                _('You must validate your account before joining.'),
            );
        }
    }
}
