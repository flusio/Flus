<?php

namespace App\controllers\notes;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Featured extends BaseController
{
    /**
     * Feature a note in the lists of links (and unfeature the other note of
     * the link if any).
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 302 :from
     * @flash error
     *     If the CSRF token is invalid.
     * @response 302 :from
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the note doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the link of the note.
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $note = models\Note::requireFromRequest($request);
        $link = $note->link();

        auth\Access::require($user, 'update', $link);

        $from = utils\RequestHelper::from($request);

        $form = new forms\notes\FeatureNote();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::found($from);
        }

        $link->featureNote($note);

        return Response::found($from);
    }

    /**
     * Unfeature the note.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 302 :from
     * @flash error
     *     If the CSRF token is invalid.
     * @response 302 :from
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the note doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the link of the note.
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $note = models\Note::requireFromRequest($request);
        $link = $note->link();

        auth\Access::require($user, 'update', $link);

        $from = utils\RequestHelper::from($request);

        $form = new forms\notes\UnfeatureNote();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::found($from);
        }

        $link->unfeatureNote();

        return Response::found($from);
    }
}
