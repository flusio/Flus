<?php

namespace App\controllers\organisations;

use App\auth;
use App\controllers\BaseController;
use App\models;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Events extends BaseController
{
    /**
     * List the events of the administration log of an organisation.
     *
     * @request_param string id
     * @request_param string before
     *     Only list the days before this one, as YYYY-MM-DD. Default is to
     *     list the most recent days.
     *
     * @response 404
     *     If the before date is invalid or in the future.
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
    public function index(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'update', $organisation);

        $before = $request->parameters->getDatetime('before', format: '!Y-m-d');
        $is_before_invalid = $request->parameters->has('before') && !$before;

        if ($is_before_invalid || $before > \Minz\Time::now()) {
            return Response::notFound('errors/not_found.html.twig');
        }

        [$events_by_days, $next_before] = models\OrganisationEvent::listDaysByOrganisation(
            $organisation,
            $before,
        );

        return Response::ok('organisations/events/index.html.twig', [
            'organisation' => $organisation,
            'events_by_days' => $events_by_days,
            'before' => $before,
            'next_before' => $next_before,
        ]);
    }
}
