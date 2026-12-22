<?php

namespace App\controllers\organisations;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Members extends BaseController
{
    /**
     * List the members of an organisation.
     *
     * @request_param string id
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user is not a member of the organisation.
     */
    public function index(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'view', $organisation);

        $form = new forms\invitations\Invite(
            model: new models\Invitation($user, $organisation),
        );

        return Response::ok('organisations/members/index.html.twig', [
            'organisation' => $organisation,
            'form' => $form,
        ]);
    }
}
