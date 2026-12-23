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
     * List the events of the administration log of an organisation, month by
     * month.
     *
     * @request_param string id
     * @request_param string month
     *     The month to display, as YYYY-MM. Default is the current month.
     *
     * @response 404
     *     If the month is invalid, in the future, or older than the retention
     *     period of the events.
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

        $current_month = \Minz\Time::now()->modify('first day of this month midnight');

        [$retention_number, $retention_unit] = models\OrganisationEvent::RETENTION;
        $oldest_month = \Minz\Time::ago($retention_number, $retention_unit);
        $oldest_month = $oldest_month->modify('first day of this month midnight');

        $month_parameter = $request->parameters->getString('month');

        if ($month_parameter === null) {
            $month = $current_month;
        } else {
            $month = \DateTimeImmutable::createFromFormat('!Y-m', $month_parameter);

            if (
                !$month ||
                $month->format('Y-m') !== $month_parameter ||
                $month < $oldest_month ||
                $month > $current_month
            ) {
                return Response::notFound('errors/not_found.html.twig');
            }
        }

        $events = models\OrganisationEvent::listByOrganisationAndMonth($organisation, $month);

        return Response::ok('organisations/events/index.html.twig', [
            'organisation' => $organisation,
            'events' => $events,
            'month' => $month,
            'previous_month' => $month > $oldest_month ? $month->modify('-1 month') : null,
            'next_month' => $month < $current_month ? $month->modify('+1 month') : null,
        ]);
    }
}
