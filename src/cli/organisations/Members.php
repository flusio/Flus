<?php

namespace App\cli\organisations;

use App\models;
use Minz\Request;
use Minz\Response;

/**
 * Manipulate the members of the organisations from the CLI.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Members
{
    /**
     * Add a user to an organisation, or promote one of its members to admin.
     *
     * @request_param string organisation
     *     The id of the organisation.
     * @request_param string user
     *     The id of the user.
     * @request_param bool admin
     *     Whether the user must be an admin of the organisation (default is
     *     false).
     *
     * @response 404 if the organisation or the user doesn’t exist
     * @response 400 if the user is already a member and admin is false
     * @response 400 if the user is already an admin
     * @response 200
     */
    public function add(Request $request): Response
    {
        $organisation_id = $request->parameters->getString('organisation', '');
        $user_id = $request->parameters->getString('user', '');
        $as_admin = $request->parameters->getBoolean('admin');

        $organisation = models\Organisation::find($organisation_id);
        if (!$organisation) {
            return Response::text(404, "Organisation {$organisation_id} doesn’t exist.");
        }

        $user = models\User::find($user_id);
        if (!$user) {
            return Response::text(404, "User {$user_id} doesn’t exist.");
        }

        $user_label = "User {$user->id} ({$user->email})";
        $organisation_label = "organisation {$organisation->id} ({$organisation->name})";

        $membership = $organisation->defaultTeam()->membership($user);

        if (!$membership) {
            $role = $as_admin ? 'admin' : 'member';
            $organisation->addMember($user, $role, 'support');

            return Response::text(200, "{$user_label} has been added to {$organisation_label} as {$role}.");
        }

        if (!$as_admin) {
            return Response::text(400, "{$user_label} is already a member of {$organisation_label}.");
        }

        if ($membership->isAdmin()) {
            return Response::text(400, "{$user_label} is already an admin of {$organisation_label}.");
        }

        $organisation->appointAdmin($user, 'support');

        return Response::text(200, "{$user_label} has been promoted to admin of {$organisation_label}.");
    }
}
