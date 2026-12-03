<?php

namespace App\controllers\streams;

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
     * Invite a person by email to access the stream.
     *
     * @request_param string id
     * @request_param string email
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the stream doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the stream.
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $stream = models\Stream::requireFromRequest($request);

        auth\Access::require($user, 'update', $stream);

        $form = new forms\invitations\Invite(
            model: new models\Invitation($user, $stream),
        );
        $form->handleRequest($request);

        if (!$form->validate()) {
            models\streams\Preloader::for([$stream])->shares();

            return Response::badRequest('streams/shares/index.html.twig', [
                'stream' => $stream,
                'form' => new forms\streams\ShareStream(options: [
                    'stream' => $stream,
                ]),
                'invitation_form' => $form,
            ]);
        }

        $invitation = $form->model();
        $invitation->initToken();
        $invitation->save();

        $sent_email = new models\SentEmail($user, 'invitation');
        $sent_email->save();

        $mailer_job = new Mailer\Job();
        $mailer_job->performAsap(mailers\Invitations::class, 'sendInvitationEmail', $invitation->id);

        models\streams\Preloader::for([$stream])->shares();

        return Response::ok('streams/shares/index.html.twig', [
            'stream' => $stream,
            'form' => new forms\streams\ShareStream(options: [
                'stream' => $stream,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
            'invitation_success' => TwigExtension::translate('Invitation sent to %s.', [
                $invitation->email,
            ]),
        ]);
    }

    /**
     * Send again an invitation to access the stream, with a new token valid
     * for 7 days.
     *
     * @request_param string id
     * @request_param int invitation_id
     * @request_param string csrf_token
     *
     * @response 400
     *     If the CSRF token is invalid, if the user is not validated or if
     *     they reached the limit of invitations per day.
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the stream or the invitation doesn't exist, or if the invitation
     *     doesn't concern the stream.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the stream.
     */
    public function resend(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $stream = models\Stream::requireFromRequest($request);
        $invitation = $this->requireInvitation($request, $stream);

        auth\Access::require($user, 'update', $stream);

        $invitation->setUser($user);
        $form = new forms\invitations\ResendInvitation(model: $invitation);
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error(implode(' ', $form->errors()));
            models\streams\Preloader::for([$stream])->shares();

            return Response::badRequest('streams/shares/index.html.twig', [
                'stream' => $stream,
                'form' => new forms\streams\ShareStream(options: [
                    'stream' => $stream,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
            ]);
        }

        $invitation = $form->model();
        $invitation->renewToken();

        $sent_email = new models\SentEmail($user, 'invitation');
        $sent_email->save();

        $mailer_job = new Mailer\Job();
        $mailer_job->performAsap(mailers\Invitations::class, 'sendInvitationEmail', $invitation->id);

        models\streams\Preloader::for([$stream])->shares();

        return Response::ok('streams/shares/index.html.twig', [
            'stream' => $stream,
            'form' => new forms\streams\ShareStream(options: [
                'stream' => $stream,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
            'invitation_success' => TwigExtension::translate('Invitation sent again to %s.', [
                $invitation->email,
            ]),
        ]);
    }

    /**
     * Cancel an invitation to access the stream.
     *
     * @request_param string id
     * @request_param int invitation_id
     * @request_param string csrf_token
     *
     * @response 400
     *     If the CSRF token is invalid.
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the stream or the invitation doesn't exist, or if the invitation
     *     doesn't concern the stream.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the stream.
     */
    public function cancel(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $stream = models\Stream::requireFromRequest($request);
        $invitation = $this->requireInvitation($request, $stream);

        auth\Access::require($user, 'update', $stream);

        $form = new forms\invitations\CancelInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            models\streams\Preloader::for([$stream])->shares();

            return Response::badRequest('streams/shares/index.html.twig', [
                'stream' => $stream,
                'form' => new forms\streams\ShareStream(options: [
                    'stream' => $stream,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
            ]);
        }

        $invitation->remove();

        models\streams\Preloader::for([$stream])->shares();

        return Response::ok('streams/shares/index.html.twig', [
            'stream' => $stream,
            'form' => new forms\streams\ShareStream(options: [
                'stream' => $stream,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $stream)),
        ]);
    }

    /**
     * Return the invitation matching the invitation_id parameter of the
     * request, making sure that it concerns the given stream.
     *
     * @throws \Minz\Errors\MissingRecordError
     *     If the invitation doesn't exist or doesn't concern the stream.
     */
    private function requireInvitation(Request $request, models\Stream $stream): models\Invitation
    {
        $invitation = models\Invitation::requireFromRequest($request, parameter: 'invitation_id');

        if ($invitation->stream_id !== $stream->id) {
            throw new \Minz\Errors\MissingRecordError('The invitation doesn’t concern this stream.');
        }

        return $invitation;
    }
}
