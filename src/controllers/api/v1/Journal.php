<?php

namespace App\controllers\api\v1;

use App\auth;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Journal extends BaseController
{
    /**
     * @response 401
     *     If the request is not correctly authenticated.
     * @response 200
     */
    public function show(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $journal = $user->journal();
        $links = $journal->links();

        models\links\Preloader::for($links)
            ->collectionsFor($user)
            ->originsFor($user)
            ->urlStatusesFor($user)
            ->numberNotes();

        return Response::json(200, array_map(
            fn(models\Link $link): array => $link->toJson(context_user: $user),
            $links
        ));
    }

    /**
     * @response 401
     *     If the request is not correctly authenticated.
     * @response 200
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $journal = $user->journal();
        $count = $journal->fill(max: 50);

        return Response::json(200, [
            'count' => $count,
        ]);
    }
}
