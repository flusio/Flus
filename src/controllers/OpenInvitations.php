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
 * Handle the open invitations, allowing anyone with the link to get a read
 * access to a collection or a stream, or to join an organisation.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class OpenInvitations extends BaseController
{
    /**
     * Show the resource of an open invitation, and allow to join it.
     *
     * @request_param string token
     *
     * @response 200
     *     On success.
     *
     * @throws models\InvalidInvitationError
     *     If the token doesn't match any enabled open invitation.
     */
    public function show(Request $request): Response
    {
        $resource = $this->requireResource($request);

        return Response::ok('open_invitations/show.html.twig', [
            'resource' => $resource,
            'resource_type' => $this->resourceType($resource),
            'form' => new forms\invitations\JoinWithOpenInvitation(),
        ]);
    }

    /**
     * Give a read access to the resource of the open invitation to the
     * current user, or make them a member of the organisation.
     *
     * @request_param string token
     * @request_param string csrf_token
     *
     * @response 400
     *     If the CSRF token is invalid, or if the user is not validated.
     * @response 302 /collections/:id
     * @response 302 /streams/:id
     * @response 302 /organisations/:id
     * @flash notification.success
     *     On success.
     *
     * @throws models\InvalidInvitationError
     *     If the token doesn't match any enabled open invitation.
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws auth\AccessDeniedError
     *     If the user already has access to the resource.
     */
    public function join(Request $request): Response
    {
        $resource = $this->requireResource($request);
        $user = auth\CurrentUser::require();

        auth\Access::require($user, 'join', $resource);

        $form = new forms\invitations\JoinWithOpenInvitation(options: [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('open_invitations/show.html.twig', [
                'resource' => $resource,
                'resource_type' => $this->resourceType($resource),
                'form' => $form,
            ]);
        }

        if ($resource instanceof models\Organisation) {
            $resource->addMember($user, 'member', $user);

            utils\Notification::success(TwigExtension::translate(
                'You are now a member of “%s”.',
                [$resource->name],
            ));

            return Response::redirect('organisation', ['id' => $resource->id]);
        } elseif ($resource instanceof models\Collection) {
            $resource->shareWith($user);

            utils\Notification::success(TwigExtension::translate(
                'You now have access to “%s”.',
                [$resource->name()],
            ));

            return Response::redirect('source', ['id' => $resource->id]);
        } else {
            $resource->shareWith($user);

            utils\Notification::success(TwigExtension::translate(
                'You now have access to “%s”.',
                [$resource->name()],
            ));

            return Response::redirect('stream', ['id' => $resource->id]);
        }
    }

    /**
     * Handle the InvalidInvitationError to show an "invalid link" page.
     */
    #[Controller\ErrorHandler(models\InvalidInvitationError::class)]
    public function showInvalidOnInvalidInvitationError(
        Request $request,
        models\InvalidInvitationError $error,
    ): Response {
        return Response::notFound('invitations/invalid.html.twig');
    }

    /**
     * Return the collection, the stream or the organisation matching the token
     * parameter of the request.
     *
     * @throws models\InvalidInvitationError
     *     If the token doesn't match any enabled open invitation.
     */
    private function requireResource(Request $request): models\Collection|models\Stream|models\Organisation
    {
        $token = $request->parameters->getString('token', '');

        if ($token === '') {
            throw new models\InvalidInvitationError('The open invitation is invalid.');
        }

        $collection = models\Collection::findBy(['open_invitation_token' => $token]);
        if ($collection) {
            return $collection;
        }

        $stream = models\Stream::findBy(['open_invitation_token' => $token]);
        if ($stream) {
            return $stream;
        }

        $organisation = models\Organisation::findBy(['open_invitation_token' => $token]);
        if ($organisation) {
            return $organisation;
        }

        throw new models\InvalidInvitationError('The open invitation is invalid.');
    }

    /**
     * @return 'collection'|'stream'|'organisation'
     */
    private function resourceType(models\Collection|models\Stream|models\Organisation $resource): string
    {
        if ($resource instanceof models\Collection) {
            return 'collection';
        } elseif ($resource instanceof models\Stream) {
            return 'stream';
        } else {
            return 'organisation';
        }
    }
}
