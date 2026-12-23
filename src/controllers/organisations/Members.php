<?php

namespace App\controllers\organisations;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;
use Minz\Template\TwigExtension;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Members extends BaseController
{
    /**
     * List the members of an organisation.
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

        $form = new forms\invitations\Invite(
            model: new models\Invitation($user, $organisation),
        );

        return Response::ok('organisations/members/index.html.twig', [
            'organisation' => $organisation,
            'form' => $form,
        ]);
    }

    /**
     * Show the form to remove a member from an organisation, or to leave it
     * if the member is the current user.
     *
     * @request_param string id
     * @request_param string user_id
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation doesn't exist, or if the member is not one of
     *     its members.
     * @throws auth\AccessDeniedError
     *     If the user is not a member of the organisation, or if they try to
     *     remove another member without being an admin.
     */
    public function deletion(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $organisation = models\Organisation::requireFromRequest($request);
        auth\Access::require($user, 'view', $organisation);

        $membership = $this->requireMembership($request, $organisation);
        auth\Access::require($user, 'delete', $membership);

        $form = new forms\organisations\DeleteMember(options: [
            'user' => $user,
            'membership' => $membership,
        ]);

        return Response::ok('organisations/members/deletion.html.twig', [
            'organisation' => $organisation,
            'membership' => $membership,
            'form' => $form,
        ]);
    }

    /**
     * Remove a member from an organisation, or leave it if the member is the
     * current user.
     *
     * @request_param string id
     * @request_param string user_id
     * @request_param string password
     *     Required if the member is an admin.
     * @request_param bool confirm
     *     Required if the organisation depends on the member.
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 /organisations/:id/members
     * @flash notification.success
     *     On success, if the user removed another member.
     * @response 302 /
     * @flash notification.success
     *     On success, if the user left the organisation.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation doesn't exist, or if the member is not one of
     *     its members.
     * @throws auth\AccessDeniedError
     *     If the user is not a member of the organisation, or if they try to
     *     remove another member without being an admin.
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $organisation = models\Organisation::requireFromRequest($request);
        auth\Access::require($user, 'view', $organisation);

        $membership = $this->requireMembership($request, $organisation);
        auth\Access::require($user, 'delete', $membership);

        $form = new forms\organisations\DeleteMember(options: [
            'user' => $user,
            'membership' => $membership,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('organisations/members/deletion.html.twig', [
                'organisation' => $organisation,
                'membership' => $membership,
                'form' => $form,
            ]);
        }

        $member = $membership->user();
        $organisation->removeMember($member, $user);

        if ($member->id === $user->id) {
            utils\Notification::success(TwigExtension::translate(
                'You left the organisation “%s”.',
                [$organisation->name],
            ));

            return Response::redirect('home');
        } else {
            utils\Notification::success(TwigExtension::translate(
                '%s is no longer a member of the organisation.',
                [$member->username],
            ));

            return Response::redirect('organisation members', ['id' => $organisation->id]);
        }
    }

    /**
     * Return the membership of the user matching the user_id parameter of the
     * request in the given organisation.
     *
     * @throws \Minz\Errors\MissingRecordError
     *     If the user doesn't exist or is not a member of the organisation.
     */
    private function requireMembership(Request $request, models\Organisation $organisation): models\TeamMembership
    {
        $member = models\User::requireFromRequest($request, parameter: 'user_id');
        $membership = $organisation->defaultTeam()->membership($member);

        if (!$membership) {
            throw new \Minz\Errors\MissingRecordError('The user is not a member of this organisation.');
        }

        $membership->setUser($member);

        return $membership;
    }
}
