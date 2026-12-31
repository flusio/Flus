<?php

namespace App\controllers\links;

use App\auth;
use App\controllers\BaseController;
use App\forms;
use App\models;
use App\utils;
use Minz\Database;
use Minz\Request;
use Minz\Response;

/**
 * Handle the requests related to the links collections.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Collections extends BaseController
{
    /**
     * Show the page to update the link collections
     *
     * @request_param string id
     * @request_param string owner_id
     *     The owner for which the link is stored. It is the current user by
     *     default, or if they cannot act on behalf of the given owner.
     * @request_param boolean mark_as_read
     * @request_param string source
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the link doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot view the link.
     */
    public function index(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $link = models\Link::requireFromRequest($request);

        auth\Access::require($user, 'view', $link);

        $owner_id = $request->parameters->getString('owner_id', '');
        $owner = $user->owners()[$owner_id] ?? $user->owner();

        // The page is about the link of the owner, which may differ from the
        // requested one. If the owner doesn't have it yet, the copy is only
        // used to render the page: it must not be saved.
        $owner_link = models\Link::findOrCopy($link, $owner, by: $user);

        $mark_as_read = $request->parameters->getBoolean('mark_as_read');
        $source = $request->parameters->getString('source', '');

        $form = new forms\links\EditLinkCollections(
            default_values: [
                'mark_as_read' => $mark_as_read,
                'source' => $source,
            ],
            model: $owner_link,
            options: [
                'user' => $user,
            ],
        );

        return Response::ok('links/collections/index.html.twig', [
            'original_link' => $link,
            'link' => $owner_link,
            'form' => $form,
        ]);
    }

    /**
     * Update the link collections list
     *
     * @request_param string id
     * @request_param string owner_id
     *     The owner for which the link is stored (default is the current user).
     * @request_param string[] collection_ids
     * @request_param string[] new_collection_names
     * @request_param boolean is_hidden
     * @request_param boolean mark_as_read
     * @request_param string content
     * @request_param string share_on_mastodon
     * @request_param string source
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 :from
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the link doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot view the link.
     */
    public function update(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $link = models\Link::requireFromRequest($request);

        auth\Access::require($user, 'view', $link);

        $from = utils\RequestHelper::from($request);

        $owner_id = $request->parameters->getString('owner_id', '');
        $owner = $user->owners()[$owner_id] ?? $user->owner();

        // Only the link of the owner is changed. The requested one is left
        // untouched if it belongs to someone else.
        $owner_link = models\Link::findOrCopy($link, $owner, by: $user);

        $form = new forms\links\EditLinkCollections(model: $owner_link, options: [
            'user' => $user,
        ]);
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('links/collections/index.html.twig', [
                'original_link' => $link,
                'link' => $owner_link,
                'form' => $form,
            ]);
        }

        $owner_link = $form->model();

        // If the owner already has the link, it keeps its origin.
        if (!$owner_link->isPersisted()) {
            $form->setLinkOrigin($owner_link);
        }

        $database = Database::get();
        $database->beginTransaction();

        try {
            $owner_link->save();

            $link_collections = $form->selectedCollections();
            foreach ($form->newCollections() as $collection) {
                $collection->save();
                $link_collections[] = $collection;
            }

            $owner_link->setCollections($link_collections, by: $user);

            $note = $form->note();
            if ($note) {
                $owner_link->addNote($note);
            }

            if ($form->mark_as_read) {
                $user->markAsRead($owner_link);
            }

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }

        return Response::found($from);
    }
}
