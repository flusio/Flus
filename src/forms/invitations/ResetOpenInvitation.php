<?php

namespace App\forms\invitations;

use App\forms\BaseForm;
use App\models;
use Minz\Validable;

/**
 * Enable the open invitation of a resource, or replace it by a new one.
 *
 * The user managing the link must be passed as the `user` option.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class ResetOpenInvitation extends BaseForm
{
    #[Validable\Check]
    public function checkUserIsValidated(): void
    {
        $user = $this->optionAs('user', models\User::class);

        if (!$user->isEmailValidated()) {
            $this->addError(
                '@base',
                'user.not_validated',
                _('You must validate your account before inviting people.'),
            );
        }
    }
}
