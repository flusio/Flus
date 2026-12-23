<?php

namespace App\controllers\organisations;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\mailers;
use App\models;
use App\utils;
use Minz\Mailer;
use Minz\Request;
use Minz\Response;
use Minz\Template\TwigExtension;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Invitations extends BaseController
{
    /**
     * Invite a person by email to join the organisation.
     *
     * @request_param string id
     * @request_param string email
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 /organisations/:id/members
     * @flash success
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user is not an admin of the organisation.
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);

        auth\Access::require($user, 'update', $organisation);

        $form = new forms\invitations\Invite(
            model: new models\Invitation($user, $organisation),
        );
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('organisations/members/index.html.twig', [
                'organisation' => $organisation,
                'form' => $form,
            ]);
        }

        $invitation = $form->model();
        $organisation->sendInvitation($invitation, $user);

        $sent_email = new models\SentEmail($user, 'invitation');
        $sent_email->save();

        $mailer_job = new Mailer\Job();
        $mailer_job->performAsap(mailers\Invitations::class, 'sendInvitationEmail', $invitation->id);

        utils\Notification::success(TwigExtension::translate('Invitation sent to %s.', [
            $invitation->email,
        ]));

        return Response::redirect('organisation members', ['id' => $organisation->id]);
    }

    /**
     * Send again an invitation to join the organisation, with a new token valid
     * for 7 days.
     *
     * @request_param string id
     * @request_param int invitation_id
     * @request_param string csrf_token
     *
     * @response 302 /organisations/:id/members
     * @flash error
     *     If at least one of the parameters is invalid.
     * @response 302 /organisations/:id/members
     * @flash success
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation or the invitation doesn't exist, or if the
     *     invitation doesn't concern the organisation.
     * @throws auth\AccessDeniedError
     *     If the user is not an admin of the organisation.
     */
    public function resend(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);
        $invitation = $this->requireInvitation($request, $organisation);

        auth\Access::require($user, 'update', $organisation);

        $invitation->setUser($user);
        $form = new forms\invitations\ResendInvitation(model: $invitation);
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error(implode(' ', $form->errors()));
            return Response::redirect('organisation members', ['id' => $organisation->id]);
        }

        $invitation = $form->model();
        $organisation->resendInvitation($invitation, $user);

        $sent_email = new models\SentEmail($user, 'invitation');
        $sent_email->save();

        $mailer_job = new Mailer\Job();
        $mailer_job->performAsap(mailers\Invitations::class, 'sendInvitationEmail', $invitation->id);

        utils\Notification::success(TwigExtension::translate('Invitation sent again to %s.', [
            $invitation->email,
        ]));

        return Response::redirect('organisation members', ['id' => $organisation->id]);
    }

    /**
     * Cancel an invitation to join the organisation.
     *
     * @request_param string id
     * @request_param int invitation_id
     * @request_param string csrf_token
     *
     * @response 302 /organisations/:id/members
     * @flash error
     *     If at least one of the parameters is invalid.
     * @response 302 /organisations/:id/members
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the organisation or the invitation doesn't exist, or if the
     *     invitation doesn't concern the organisation.
     * @throws auth\AccessDeniedError
     *     If the user is not an admin of the organisation.
     */
    public function cancel(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $organisation = models\Organisation::requireFromRequest($request);
        $invitation = $this->requireInvitation($request, $organisation);

        auth\Access::require($user, 'update', $organisation);

        $form = new forms\invitations\CancelInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::redirect('organisation members', ['id' => $organisation->id]);
        }

        $organisation->cancelInvitation($invitation, $user);

        return Response::redirect('organisation members', ['id' => $organisation->id]);
    }

    /**
     * Return the invitation matching the invitation_id parameter of the
     * request, making sure that it concerns the given organisation.
     *
     * @throws \Minz\Errors\MissingRecordError
     *     If the invitation doesn't exist or doesn't concern the organisation.
     */
    private function requireInvitation(Request $request, models\Organisation $organisation): models\Invitation
    {
        $invitation = models\Invitation::requireFromRequest($request, parameter: 'invitation_id');

        if ($invitation->organisation_id !== $organisation->id) {
            throw new \Minz\Errors\MissingRecordError('The invitation doesn’t concern this organisation.');
        }

        return $invitation;
    }
}
