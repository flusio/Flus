<?php

namespace App\controllers;

use App\auth;
use App\forms;
use App\models;
use App\utils;
use Minz\Controller;
use Minz\Request;
use Minz\Response;
use Minz\Template\TwigExtension;

/**
 * Handle the invitations sent by email to access a collection, a stream, or
 * to join an organisation.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Invitations extends BaseController
{
    /**
     * List the valid invitations sent to the email of the current user.
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     */
    public function index(): Response
    {
        $user = auth\CurrentUser::require();

        $invitations = [];
        // The invitations are listed only if the email of the user is validated.
        // Otherwise, anyone could create an account with the email of someone
        // else, and see who invites them and to what.
        if ($user->isEmailValidated()) {
            $invitations = $user->receivedInvitations();

            models\invitations\Preloader::for($invitations)
                ->tokens()
                ->users()
                ->resources();
        }

        return Response::ok('invitations/index.html.twig', [
            'invitations' => $invitations,
        ]);
    }

    /**
     * Show an invitation to accept or refuse.
     *
     * If the user is not connected, the page invites them to log in or to
     * create an account, to come back to the invitation then.
     *
     * @request_param string token
     *
     * @response 200
     *     On success.
     *
     * @throws models\InvalidInvitationError
     *     If the token is invalid.
     */
    public function show(Request $request): Response
    {
        $token = $request->parameters->getString('token', '');
        $invitation = models\Invitation::requireValidByToken($token);

        return Response::ok('invitations/show.html.twig', [
            'invitation' => $invitation,
        ]);
    }

    /**
     * Accept an invitation.
     *
     * @request_param string token
     * @request_param string csrf_token
     *
     * @response 302 /invitations/:token
     * @flash error
     *     If the CSRF token is invalid.
     * @response 302 /collections/:id
     * @response 302 /streams/:id
     * @response 302 /organisations/:id
     * @flash notification.success
     *     On success.
     *
     * @throws models\InvalidInvitationError
     *     If the token is invalid.
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws auth\AccessDeniedError
     *     If the invitation has not been sent to the email of the user.
     */
    public function accept(Request $request): Response
    {
        $token = $request->parameters->getString('token', '');
        $invitation = models\Invitation::requireValidByToken($token);

        $user = auth\CurrentUser::require();

        auth\Access::require($user, 'accept', $invitation);

        $form = new forms\invitations\AcceptInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::redirect('invitation', ['token' => $invitation->token]);
        }

        $user->acceptInvitation($invitation);

        $resource = $invitation->resource();

        if ($resource instanceof models\Organisation) {
            utils\Notification::success(TwigExtension::translate(
                'You are now a member of “%s”.',
                [$resource->name],
            ));

            return Response::redirect('organisation', ['id' => $resource->id]);
        } elseif ($resource instanceof models\Collection) {
            utils\Notification::success(TwigExtension::translate(
                'You now have access to “%s”.',
                [$resource->name()],
            ));

            return Response::redirect('source', ['id' => $resource->id]);
        } else {
            utils\Notification::success(TwigExtension::translate(
                'You now have access to “%s”.',
                [$resource->name()],
            ));

            return Response::redirect('stream', ['id' => $resource->id]);
        }
    }

    /**
     * Refuse an invitation.
     *
     * @request_param string token
     * @request_param string redirect_to
     * @request_param string csrf_token
     *
     * @response 302 /invitations/:token
     * @flash error
     *     If the CSRF token is invalid.
     * @response 302 :redirect_to
     * @flash notification.success
     *     On success.
     *
     * @throws models\InvalidInvitationError
     *     If the token is invalid.
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws auth\AccessDeniedError
     *     If the invitation has not been sent to the email of the user.
     */
    public function refuse(Request $request): Response
    {
        $token = $request->parameters->getString('token', '');
        $invitation = models\Invitation::requireValidByToken($token);

        $user = auth\CurrentUser::require();

        auth\Access::require($user, 'refuse', $invitation);

        $form = new forms\invitations\RefuseInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::redirect('invitation', ['token' => $invitation->token]);
        }

        $user->refuseInvitation($invitation);

        utils\Notification::success(_('The invitation has been refused.'));

        return Response::found($form->redirect_to);
    }

    /**
     * Handle the InvalidInvitationError to show an "invalid invitation" page.
     */
    #[Controller\ErrorHandler(models\InvalidInvitationError::class)]
    public function showInvalidOnInvalidInvitationError(
        Request $request,
        models\InvalidInvitationError $error,
    ): Response {
        return Response::notFound('invitations/invalid.html.twig');
    }
}
