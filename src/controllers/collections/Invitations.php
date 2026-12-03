<?php

namespace App\controllers\collections;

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
     * Invite a person by email to access the collection.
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
     *     If the collection doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the collection.
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $collection = models\Collection::requireFromRequest($request);

        auth\Access::require($user, 'update', $collection);

        $invitation = new models\Invitation($user, $collection);
        $form = new forms\invitations\Invite(model: $invitation);
        $form->handleRequest($request);

        if (!$form->validate()) {
            models\link_lists\Preloader::for([$collection])->shares();

            return Response::badRequest('collections/shares/index.html.twig', [
                'collection' => $collection,
                'form' => new forms\collections\ShareCollection(options: [
                    'collection' => $collection,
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

        models\link_lists\Preloader::for([$collection])->shares();

        return Response::ok('collections/shares/index.html.twig', [
            'collection' => $collection,
            'form' => new forms\collections\ShareCollection(options: [
                'collection' => $collection,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
            'invitation_success' => TwigExtension::translate('Invitation sent to %s.', [
                $invitation->email,
            ]),
        ]);
    }
}
