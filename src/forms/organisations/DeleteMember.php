<?php

namespace App\forms\organisations;

use App\forms\BaseForm;
use App\forms\traits;
use App\models;
use Minz\Form;
use Minz\Validable;

/**
 * Delete the membership of an organisation, i.e. remove a member or leave the
 * organisation.
 *
 * The user deleting the membership must be passed as the `user` option, and
 * the membership as the `membership` option.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class DeleteMember extends BaseForm
{
    use traits\DemoDisabler;

    #[Form\Field]
    public string $password = '';

    #[Form\Field]
    public bool $confirm = false;

    /**
     * Return whether the password of the user is required, i.e. when the
     * member is an admin.
     */
    public function isPasswordRequired(): bool
    {
        $membership = $this->optionAs('membership', models\TeamMembership::class);

        return $membership->isAdmin();
    }

    /**
     * Return whether a confirmation is required, i.e. when the organisation
     * depends on the member (they are its only admin or its only member).
     */
    public function isConfirmationRequired(): bool
    {
        $membership = $this->optionAs('membership', models\TeamMembership::class);

        $dependent_organisations = $membership->user()->dependentOrganisations();
        $dependent_organisations_ids = array_column($dependent_organisations, 'id');

        return in_array($membership->organisation()->id, $dependent_organisations_ids);
    }

    #[Validable\Check]
    public function checkPassword(): void
    {
        $user = $this->optionAs('user', models\User::class);

        if ($this->isPasswordRequired() && !$user->verifyPassword($this->password)) {
            $this->addError(
                'password',
                'incorrect_password',
                _('The password is incorrect.'),
            );
        }
    }

    #[Validable\Check]
    public function checkConfirmation(): void
    {
        if ($this->isConfirmationRequired() && !$this->confirm) {
            $this->addError(
                'confirm',
                'not_confirmed',
                _('You must confirm what will happen to the organisation.'),
            );
        }
    }
}
