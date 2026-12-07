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
     * @response 302 /streams/:id/shares
     * @flash error
     *     If at least one of the parameters is invalid.
     * @response 302 /streams/:id/shares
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
            return Response::redirect('stream shares', ['id' => $stream->id]);
        }

        $stream->resetOpenInvitation();

        return Response::redirect('stream shares', ['id' => $stream->id]);
    }

    /**
     * Disable the open invitation of the stream.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 302 /streams/:id/shares
     * @flash error
     *     If at least one of the parameters is invalid.
     * @response 302 /streams/:id/shares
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
            return Response::redirect('stream shares', ['id' => $stream->id]);
        }

        $stream->disableOpenInvitation();

        return Response::redirect('stream shares', ['id' => $stream->id]);
    }
}
