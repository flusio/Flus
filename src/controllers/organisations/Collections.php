<?php

namespace App\controllers\organisations;

use App\auth;
use App\controllers\BaseController;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Collections extends BaseController
{
    /**
     * List the collections of an organisation.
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

        $collections = $organisation->defaultTeam()->collections();
        $collections = utils\Sorter::localeSort($collections, 'name');

        models\link_lists\Preloader::for($collections)
            ->countLinksFor($user);

        return Response::ok('organisations/collections/index.html.twig', [
            'organisation' => $organisation,
            'collections' => $collections,
        ]);
    }
}
