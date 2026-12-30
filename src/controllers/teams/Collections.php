<?php

namespace App\controllers\teams;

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
class Collections extends BaseController
{
    /**
     * Show the page to create a collection in a team.
     *
     * @request_param string id
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the team doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user is not a member of the team.
     */
    public function new(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $team = models\Team::requireFromRequest($request);

        auth\Access::require($user, 'addCollections', $team);

        $form = new forms\collections\Collection();

        return Response::ok('teams/collections/new.html.twig', [
            'team' => $team,
            'form' => $form,
        ]);
    }

    /**
     * Create a collection in a team.
     *
     * @request_param string id
     * @request_param string name
     * @request_param string description
     * @request_param string[] topic_ids
     * @request_param boolean is_public
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 /collections/:id
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the team doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user is not a member of the team.
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $team = models\Team::requireFromRequest($request);

        auth\Access::require($user, 'addCollections', $team);

        $collection = $team->initCollection(by: $user);
        $form = new forms\collections\Collection(model: $collection);

        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('teams/collections/new.html.twig', [
                'team' => $team,
                'form' => $form,
            ]);
        }

        $collection = $form->model();
        $collection->save();

        $collection->setTopics($form->selectedTopics());

        return Response::redirect('source', ['id' => $collection->id]);
    }
}
