<?php

namespace App\models;

/**
 * Raised when an invitation is required by its token, but the token is
 * unknown, expired or already used.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class InvalidInvitationError extends \RuntimeException
{
}
