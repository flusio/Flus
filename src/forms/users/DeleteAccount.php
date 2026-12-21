<?php

namespace App\forms\users;

use App\forms\BaseForm;
use App\forms\traits;
use App\models;
use Minz\Form;
use Minz\Validable;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class DeleteAccount extends BaseForm
{
    use traits\PasswordChecker;
    use traits\DemoDisabler;

    #[Form\Field]
    public bool $confirm_organisations = false;

    #[Validable\Check]
    public function checkOrganisationsAreConfirmed(): void
    {
        $user = $this->optionAs('user', models\User::class);

        if ($user->dependentOrganisations() && !$this->confirm_organisations) {
            $this->addError(
                'confirm_organisations',
                'not_confirmed',
                _('You must confirm what will happen to your organisations.'),
            );
        }
    }
}
