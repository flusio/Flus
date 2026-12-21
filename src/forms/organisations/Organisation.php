<?php

namespace App\forms\organisations;

use App\forms\BaseForm;
use App\models;
use Minz\Form;

/**
 * @extends BaseForm<models\Organisation>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Organisation extends BaseForm
{
    #[Form\Field(bind: 'setName')]
    public string $name = '';

    public int $organisation_name_max_length = models\Organisation::NAME_MAX_LENGTH;
}
