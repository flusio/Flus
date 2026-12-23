<?php

namespace App\cli;

use App\models;
use Minz\Request;
use Minz\Response;

/**
 * Manipulate the organisations of the application from the CLI.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Organisations
{
    /**
     * Create an organisation and make a user its admin.
     *
     * @request_param string name
     * @request_param string admin
     *     The id of the user to make admin of the organisation.
     *
     * @response 400 if the name is invalid
     * @response 404 if the user doesn’t exist
     * @response 200
     */
    public function create(Request $request): Response
    {
        $name = $request->parameters->getString('name', '');
        $admin_id = $request->parameters->getString('admin', '');

        $organisation = new models\Organisation($name);

        if (!$organisation->validate()) {
            $errors = implode(' ', $organisation->errors());
            return Response::text(400, "Organisation creation failed: {$errors}");
        }

        $admin = models\User::find($admin_id);
        if (!$admin) {
            return Response::text(404, "User {$admin_id} doesn’t exist.");
        }

        $organisation->createWithAdmin($admin, 'support');

        return Response::text(200, implode(' ', [
            "Organisation {$organisation->id} ({$organisation->name}) has been created",
            "with user {$admin->id} ({$admin->email}) as admin.",
        ]));
    }
}
