<?php

namespace App\controllers\collections;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * Manage the open invitation of a collection.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OpenInvitations extends BaseController
{
    /**
     * Enable the open invitation of the collection, or replace it by a new one.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 400
     *     If the CSRF token is invalid, or if the user is not validated.
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the collection doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the collection.
     */
    public function update(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $collection = models\Collection::requireFromRequest($request);

        auth\Access::require($user, 'update', $collection);

        $form = new forms\invitations\ResetOpenInvitation(options: [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            models\link_lists\Preloader::for([$collection])->shares();

            return Response::badRequest('collections/shares/index.html.twig', [
                'collection' => $collection,
                'form' => new forms\collections\ShareCollection(options: [
                    'collection' => $collection,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
            ]);
        }

        $collection->resetOpenInvitation();

        models\link_lists\Preloader::for([$collection])->shares();

        return Response::ok('collections/shares/index.html.twig', [
            'collection' => $collection,
            'form' => new forms\collections\ShareCollection(options: [
                'collection' => $collection,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
        ]);
    }

    /**
     * Disable the open invitation of the collection.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 400
     *     If the CSRF token is invalid.
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the collection doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the collection.
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $collection = models\Collection::requireFromRequest($request);

        auth\Access::require($user, 'update', $collection);

        $form = new forms\invitations\DisableOpenInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            models\link_lists\Preloader::for([$collection])->shares();

            return Response::badRequest('collections/shares/index.html.twig', [
                'collection' => $collection,
                'form' => new forms\collections\ShareCollection(options: [
                    'collection' => $collection,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
            ]);
        }

        $collection->disableOpenInvitation();

        models\link_lists\Preloader::for([$collection])->shares();

        return Response::ok('collections/shares/index.html.twig', [
            'collection' => $collection,
            'form' => new forms\collections\ShareCollection(options: [
                'collection' => $collection,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
        ]);
    }
}
