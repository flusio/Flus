<?php

namespace App\controllers\collections;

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

    /**
     * Send again an invitation to access the collection, with a new token valid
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
     *     If the collection or the invitation doesn't exist, or if the invitation
     *     doesn't concern the collection.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the collection.
     */
    public function resend(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $collection = models\Collection::requireFromRequest($request);
        $invitation = $this->requireInvitation($request, $collection);

        auth\Access::require($user, 'update', $collection);

        $invitation->setUser($user);
        $form = new forms\invitations\ResendInvitation(model: $invitation);
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error(implode(' ', $form->errors()));
            models\link_lists\Preloader::for([$collection])->shares();

            return Response::badRequest('collections/shares/index.html.twig', [
                'collection' => $collection,
                'form' => new forms\collections\ShareCollection(options: [
                    'collection' => $collection,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
            ]);
        }

        $invitation = $form->model();
        $invitation->renewToken();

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
            'invitation_success' => TwigExtension::translate('Invitation sent again to %s.', [
                $invitation->email,
            ]),
        ]);
    }

    /**
     * Cancel an invitation to access the collection.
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
     *     If the collection or the invitation doesn't exist, or if the invitation
     *     doesn't concern the collection.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the collection.
     */
    public function cancel(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $collection = models\Collection::requireFromRequest($request);
        $invitation = $this->requireInvitation($request, $collection);

        auth\Access::require($user, 'update', $collection);

        $form = new forms\invitations\CancelInvitation();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            models\link_lists\Preloader::for([$collection])->shares();

            return Response::badRequest('collections/shares/index.html.twig', [
                'collection' => $collection,
                'form' => new forms\collections\ShareCollection(options: [
                    'collection' => $collection,
                ]),
                'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
            ]);
        }

        $invitation->remove();

        models\link_lists\Preloader::for([$collection])->shares();

        return Response::ok('collections/shares/index.html.twig', [
            'collection' => $collection,
            'form' => new forms\collections\ShareCollection(options: [
                'collection' => $collection,
            ]),
            'invitation_form' => new forms\invitations\Invite(model: new models\Invitation($user, $collection)),
        ]);
    }

    /**
     * Return the invitation matching the invitation_id parameter of the
     * request, making sure that it concerns the given collection.
     *
     * @throws \Minz\Errors\MissingRecordError
     *     If the invitation doesn't exist or doesn't concern the collection.
     */
    private function requireInvitation(Request $request, models\Collection $collection): models\Invitation
    {
        $invitation = models\Invitation::requireFromRequest($request, parameter: 'invitation_id');

        if ($invitation->collection_id !== $collection->id) {
            throw new \Minz\Errors\MissingRecordError('The invitation doesn’t concern this collection.');
        }

        return $invitation;
    }
}
