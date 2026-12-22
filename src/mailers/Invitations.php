<?php

namespace App\mailers;

use App\models;
use App\utils;
use Minz\Mailer;
use Minz\Template\TwigExtension;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Invitations extends Mailer
{
    private string $logo_path;

    private string $logo_cid;

    public function __construct()
    {
        $this->logo_path = \App\Configuration::$app_path . '/public/static/logo.svg';
        $this->logo_cid = md5($this->logo_path);
    }

    /**
     * Send an invitation to access a collection or a stream, or to join an
     * organisation.
     */
    public function sendInvitationEmail(int $invitation_id): ?Mailer\Email
    {
        $invitation = models\Invitation::find($invitation_id);

        if (!$invitation) {
            \Minz\Log::warning("Can’t send invitation email {$invitation_id} (not found)");
            return null;
        }

        $inviter = $invitation->user();
        $recipient = models\User::findBy(['email' => $invitation->email]);

        if ($recipient) {
            utils\Locale::setCurrentLocale($recipient->locale);
        } else {
            utils\Locale::setCurrentLocale($inviter->locale);
        }

        $email = new Mailer\Email();

        $brand = \App\Configuration::$application['brand'];
        $email->setSubject(TwigExtension::translate('%s invites you on %s', [
            $inviter->username,
            $brand,
        ]));
        $email->setBody(
            'mailers/invitations/invitation_email.html.twig',
            'mailers/invitations/invitation_email.txt.twig',
            [
                'logo_cid' => $this->logo_cid,
                'inviter_username' => $inviter->username,
                'resource_type' => $invitation->resourceType(),
                'token' => $invitation->token,
                'expired_at' => $invitation->expiredAt(),
            ]
        );
        $email->addEmbeddedImage($this->logo_path, $this->logo_cid, type: 'image/svg+xml');

        $this->send($email, to: $invitation->email);

        return $email;
    }
}
