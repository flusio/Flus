<?php

namespace App\forms\invitations;

use App\forms\BaseForm;
use App\forms\traits;
use App\models;

/**
 * Send again an invitation, with a new token.
 *
 * @extends BaseForm<models\Invitation>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class ResendInvitation extends BaseForm
{
    use traits\InvitationSender;
}
