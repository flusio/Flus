<?php

namespace App\controllers;

use App\auth;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Organisations extends BaseController
{
    /**
     * Show the dashboard of an organisation.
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
    public function show(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'view', $organisation);

        return Response::ok('organisations/show.html.twig', [
            'organisation' => $organisation,
            'activity_entries' => models\ActivityEntry::listByTeam($organisation->defaultTeam(), limit: 10),
            'today' => \Minz\Time::now()->format('Y-m-d'),
        ]);
    }

    /**
     * Show the form to edit the settings of an organisation.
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
     *     If the user is not an admin of the organisation.
     */
    public function edit(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'update', $organisation);

        $form = new forms\organisations\Organisation(model: $organisation);

        return Response::ok('organisations/edit.html.twig', [
            'organisation' => $organisation,
            'form' => $form,
        ]);
    }

    /**
     * Update the settings of an organisation.
     *
     * @request_param string id
     * @request_param string name
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 :from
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

        $form = new forms\organisations\Organisation(model: $organisation);
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('organisations/edit.html.twig', [
                'organisation' => $organisation,
                'form' => $form,
            ]);
        }

        $organisation = $form->model();
        $organisation->saveName($user);

        return Response::found(utils\RequestHelper::from($request));
    }

    /**
     * Show the form to delete an organisation.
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
     *     If the user is not an admin of the organisation.
     */
    public function deletion(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'delete', $organisation);

        return Response::ok('organisations/deletion.html.twig', [
            'organisation' => $organisation,
            'form' => new forms\organisations\DeleteOrganisation(),
        ]);
    }

    /**
     * Delete an organisation and all its data.
     *
     * @request_param string id
     * @request_param string password
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 /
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

        auth\Access::require($user, 'delete', $organisation);

        $form = new forms\organisations\DeleteOrganisation(options: [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('organisations/deletion.html.twig', [
                'organisation' => $organisation,
                'form' => $form,
            ]);
        }

        $organisation->remove($user);

        utils\Notification::success(_('The organisation and its data are now deleted.'));

        return Response::redirect('home');
    }
}
