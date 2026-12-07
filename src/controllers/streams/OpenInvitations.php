<?php

namespace App\controllers\streams;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * Manage the open invitation of a stream.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OpenInvitations extends BaseController
{
    /**
     * Enable the open invitation of the stream, or replace it by a new one.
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
     *     If the stream doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the stream.
     */
    public function update(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $stream = models\Stream::requireFromRequest($request);

        auth\Access::require($user, 'update', $stream);

        $form = new forms\invitations\ResetOpenInvitation(options: [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            models\streams\Preloader::for([$stream])->shares();

            return Response::badRequest('streams/shares/index.html.twig', [
                'stream' => $stream,
                'form' => new forms\streams\ShareStream(options: [
                    'stream' => $stream,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
            ]);
        }

        $stream->resetOpenInvitation();

        models\streams\Preloader::for([$stream])->shares();

        return Response::ok('streams/shares/index.html.twig', [
            'stream' => $stream,
            'form' => new forms\streams\ShareStream(options: [
                'stream' => $stream,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
        ]);
    }

    /**
     * Disable the open invitation of the stream.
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
     *     If the stream doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the stream.
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $stream = models\Stream::requireFromRequest($request);

        auth\Access::require($user, 'update', $stream);

        $form = new forms\invitations\DisableOpenInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            models\streams\Preloader::for([$stream])->shares();

            return Response::badRequest('streams/shares/index.html.twig', [
                'stream' => $stream,
                'form' => new forms\streams\ShareStream(options: [
                    'stream' => $stream,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
            ]);
        }

        $stream->disableOpenInvitation();

        models\streams\Preloader::for([$stream])->shares();

        return Response::ok('streams/shares/index.html.twig', [
            'stream' => $stream,
            'form' => new forms\streams\ShareStream(options: [
                'stream' => $stream,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
        ]);
    }
}
