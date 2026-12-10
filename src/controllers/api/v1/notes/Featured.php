<?php

namespace App\controllers\api\v1\notes;

use App\auth;
use App\controllers\api\v1\BaseController;
use App\models;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Featured extends BaseController
{
    /**
     * @request_param string id
     *
     * @response 401
     *     If the request is not correctly authenticated.
     * @response 403
     *     If the user cannot update the link of the note.
     * @response 404
     *     If the note does not exist.
     * @response 200
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $note_id = $request->parameters->getString('id', '');
        $note = models\Note::find($note_id);

        if (!$note) {
            return Response::json(404, [
                'error' => 'The note does not exist.',
            ]);
        }

        $link = $note->link();

        if (!auth\LinksAccess::canUpdate($user, $link)) {
            return Response::json(403, [
                'error' => 'You cannot feature notes for the link.',
            ]);
        }

        $link->featureNote($note);

        return Response::json(200, []);
    }

    /**
     * @request_param string id
     *
     * @response 401
     *     If the request is not correctly authenticated.
     * @response 403
     *     If the user cannot update the link of the note.
     * @response 404
     *     If the note does not exist.
     * @response 200
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $note_id = $request->parameters->getString('id', '');
        $note = models\Note::find($note_id);

        if (!$note) {
            return Response::json(404, [
                'error' => 'The note does not exist.',
            ]);
        }

        $link = $note->link();

        if (!auth\LinksAccess::canUpdate($user, $link)) {
            return Response::json(403, [
                'error' => 'You cannot unfeature notes for the link.',
            ]);
        }

        $link->unfeatureNote();

        return Response::json(200, []);
    }
}
