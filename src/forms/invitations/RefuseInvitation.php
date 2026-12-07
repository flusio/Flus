<?php

namespace App\forms\invitations;

use App\forms\BaseForm;
use App\forms\traits;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class RefuseInvitation extends BaseForm
{
    use traits\Redirectable;
}
