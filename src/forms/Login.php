<?php

namespace App\forms;

use App\models;
use Minz\Form;
use Minz\Translatable;
use Minz\Validable;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Login extends BaseForm
{
    use traits\Redirectable;

    #[Form\Field(transform: '\Minz\Email::sanitize')]
    #[Validable\Email(message: new Translatable('The address email is invalid.'))]
    public string $email = '';

    #[Form\Field]
    public string $password = '';

    /**
     * @param array<string, mixed> $default_values
     */
    public function __construct(array $default_values = [])
    {
        if (\App\Configuration::isDemoEnabled()) {
            $default_values['email'] = models\User::DEMO_EMAIL;
            $default_values['password'] = models\User::DEMO_PASSWORD;
        }

        parent::__construct($default_values);
    }

    #[Validable\Check]
    public function checkCredentials(): void
    {
        if ($this->isInvalid('email')) {
            return;
        }

        try {
            $user = $this->user();
        } catch (\RuntimeException) {
            $this->addError(
                'email',
                'invalid_credentials',
                _('We can’t find any account with this email address.')
            );
            return;
        }

        if (models\FailedLogin::isLimitReached($user)) {
            $this->addError(
                '@base',
                'too_many_attempts',
                _('Too many failed login attempts. Try again in a few minutes or reset your password.')
            );
            return;
        }

        if (!$user->verifyPassword($this->password)) {
            $failed_login = new models\FailedLogin($user);
            $failed_login->save();

            $this->addError(
                'password',
                'invalid_credentials',
                _('The password is incorrect.')
            );
            return;
        }
    }

    public function user(): models\User
    {
        $user = models\User::findBy(['email' => $this->email]);

        if (!$user) {
            throw new \RuntimeException("Unknown user {$this->email}");
        }

        return $user;
    }
}
