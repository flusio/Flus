<?php

namespace App\controllers\organisations;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * Manage the open invitation of an organisation.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OpenInvitations extends BaseController
{
    /**
     * Enable the open invitation of the organisation, or replace it by a new
     * one.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 302 /organisations/:id/members
     * @flash error
     *     If at least one of the parameters is invalid.
     * @response 302 /organisations/:id/members
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user is not an admin of the organisation.
     */
    public function update(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'update', $organisation);

        $form = new forms\invitations\ResetOpenInvitation(options: [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::redirect('organisation members', ['id' => $organisation->id]);
        }

        $organisation->resetOpenInvitation($user);

        return Response::redirect('organisation members', ['id' => $organisation->id]);
    }

    /**
     * Disable the open invitation of the organisation.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 302 /organisations/:id/members
     * @flash error
     *     If at least one of the parameters is invalid.
     * @response 302 /organisations/:id/members
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user is not an admin of the organisation.
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'update', $organisation);

        $form = new forms\invitations\DisableOpenInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::redirect('organisation members', ['id' => $organisation->id]);
        }

        $organisation->disableOpenInvitation($user);

        return Response::redirect('organisation members', ['id' => $organisation->id]);
    }
}
