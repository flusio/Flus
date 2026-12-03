<?php

namespace App\controllers\streams;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\mailers;
use App\models;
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
}
