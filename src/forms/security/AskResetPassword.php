<?php

namespace App\forms\security;

use App\forms\BaseForm;
use App\models;
use App\utils;
use Minz\Form;
use Minz\Template\TwigExtension;
use Minz\Translatable;
use Minz\Validable;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class AskResetPassword extends BaseForm
{
    use utils\Memoizer;

    public const MAX_EMAILS_PER_HOUR = 5;

    #[Form\Field(transform: '\Minz\Email::sanitize')]
    #[Validable\Presence(
        message: new Translatable('The address email is required.'),
    )]
    #[Validable\Email(
        message: new Translatable('The address email is invalid.'),
    )]
    public string $email = '';

    public function user(): models\User
    {
        return $this->memoize('user', fn(): models\User => models\User::requireBy([
            'email' => $this->email,
        ]));
    }

    #[Validable\Check]
    public function checkUserExists(): void
    {
        try {
            $this->user();
        } catch (\Minz\Errors\MissingRecordError) {
            $this->addError(
                'email',
                'missing_user',
                _('We can’t find any account with this email address.'),
            );
        }
    }

    #[Validable\Check]
    public function checkMaxEmailsPerHour(): void
    {
        try {
            $user = $this->user();
        } catch (\Minz\Errors\MissingRecordError) {
            return;
        }

        $count_sent_emails = models\SentEmail::countByUserSince(
            $user,
            since: \Minz\Time::ago(1, 'hour'),
            type: 'reset_password',
        );

        if ($count_sent_emails >= self::MAX_EMAILS_PER_HOUR) {
            $this->addError(
                '@base',
                'user.max_reset_emails',
                TwigExtension::translate(
                    'You have reached the limit of %d reset emails per hour. Try again later.',
                    [self::MAX_EMAILS_PER_HOUR],
                ),
            );
        }
    }
}
