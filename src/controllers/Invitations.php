<?php

namespace App\controllers;

use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Invitations extends BaseController
{
    /**
     * Show an invitation to accept or refuse.
     *
     * @request_param string token
     *
     * @response 404
     */
    public function show(Request $request): Response
    {
        // The page will be implemented at the next step.
        return Response::notFound('errors/not_found.html.twig');
    }
}
