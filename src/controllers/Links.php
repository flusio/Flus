<?php

namespace App\controllers;

use App\auth;
use App\forms;
use App\models;
use App\search_engine;
use App\services;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * Handle the requests related to the links.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Links extends BaseController
{
    /**
     * Display the links page of the current user (it shows the owned
     * collections in fact).
     *
     * @request_param string q
     * @request_param integer page
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws utils\PaginationOutOfBoundsError
     *     If the requested page is out of the pagination bounds.
     */
    public function index(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $query = $request->parameters->getString('q');
        $pagination_page = $request->parameters->getInteger('page', 1);

        if ($query) {
            $number_per_page = 30;

            $search_query = null;
            $search_error = null;

            try {
                $search_query = search_engine\LinksSearcher::buildQuery($query, context: 'links');
            } catch (search_engine\SyntaxError $e) {
                $search_error = $e->translatedMessage();
            }

            // An empty query would list all the links: it is treated as a
            // search without results.
            if ($search_query && !$search_query->isEmpty()) {
                $number_links = search_engine\LinksSearcher::countLinks($user, $search_query);
                $pagination = new utils\Pagination($number_links, $number_per_page, $pagination_page);
                $links = search_engine\LinksSearcher::getLinks(
                    $user,
                    $search_query,
                    pagination: [
                        'offset' => $pagination->currentOffset(),
                        'limit' => $pagination->numberPerPage(),
                    ]
                );
            } else {
                $pagination = new utils\Pagination(0, $number_per_page, $pagination_page);
                $links = [];
            }

            models\links\Preloader::for($links)
                ->owners()
                ->originsFor($user)
                ->urlStatusesFor($user)
                ->numberCollectionsFor($user)
                ->numberNotes()
                ->featuredNotes();

            return Response::ok('links/search.html.twig', [
                'links' => $links,
                'query' => $query,
                'search_error' => $search_error,
                'pagination' => $pagination,
            ]);
        } else {
            $groups = models\Group::listBy(['user_id' => $user->id]);
            $groups = utils\Sorter::localeSort($groups, 'name');

            $collections = $user->collections();
            $collections = utils\Sorter::localeSort($collections, 'name');

            $groups_to_collections = utils\Grouper::groupBy($collections, 'group_id');

            $shared_collections = $user->sharedCollections([
                'access_type' => 'write',
            ]);
            $shared_collections = utils\Sorter::localeSort($shared_collections, 'name');

            models\link_lists\Preloader::for($collections)
                ->countLinksFor($user);

            models\link_lists\Preloader::for($shared_collections)
                ->publishers()
                ->countLinksFor($user);

            return Response::ok('links/index.html.twig', [
                'groups' => $groups,
                'groups_to_collections' => $groups_to_collections,
                'shared_collections' => $shared_collections,
                'query' => $query,
            ]);
        }
    }

    /**
     * Show a link page.
     *
     * @request_param string id
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the link requires the users to be logged in while they are not.
     * @throws \Minz\Errors\MissingRecordError
     *     If the link doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the authenticated user cannot view the link.
     */
    public function show(Request $request): Response
    {
        $user = auth\CurrentUser::get();
        $link = models\Link::requireFromRequest($request);

        if ($user) {
            auth\Access::require($user, 'view', $link);
        } elseif (!auth\Access::can($user, 'view', $link)) {
            auth\CurrentUser::require();
        }

        $notes = $link->notes();
        models\notes\Preloader::for($notes)->authors();

        $form = new forms\notes\NewNote();

        return Response::ok('links/show.html.twig', [
            'link' => $link,
            'form' => $form,
        ]);
    }

    /**
     * Show the page to add a link.
     *
     * @request_param string url
     *     An optional URL to prefill the URL input.
     * @request_param string collection_id
     *     An optional collection to select by default.
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     */
    public function new(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $default_url = $request->parameters->getString('url', '');
        $default_collection_id = $request->parameters->getString('collection_id');

        $default_collection_ids = [];
        if ($default_collection_id) {
            $default_collection_ids[] = $default_collection_id;
        }

        $link = new models\Link($default_url, $user->owner(), by: $user);
        $form = new forms\links\NewLink([
            'collection_ids' => $default_collection_ids,
        ], $link, [
            'user' => $user,
        ]);

        return Response::ok('links/new.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * Create a link for the current user.
     *
     * @request_param string url
     * @request_param string[] collection_ids
     * @request_param string[] new_collection_names
     * @request_param boolean read_later
     * @request_param boolean is_hidden
     * @request_param string csrf_token
     *
     * @response 400
     *     If at least one of the parameters is invalid.
     * @response 302 /links/:id
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     */
    public function create(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $url = $request->parameters->getString('url', '');

        $link = $user->findOrBuildLink($url);
        $form = new forms\links\NewLink(model: $link, options: [
            'user' => $user,
        ]);

        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('links/new.html.twig', [
                'form' => $form,
            ]);
        }

        $link = $form->model();

        if (!$link->isPersisted()) {
            $link_fetcher_service = new services\LinkFetcher([
                'http_timeout' => 10,
                'ignore_rate_limit' => true,
            ]);
            $link_fetcher_service->fetch($link);
            $link->save();
        }

        $link_collections = $form->selectedCollections();
        foreach ($form->newCollections() as $collection) {
            $collection->save();
            $link_collections[] = $collection;
        }

        $link->addCollections($link_collections, by: $user);

        if ($form->read_later) {
            $user->markAsReadLater($link);
        }

        return Response::redirect('link', [
            'id' => $link->id,
        ]);
    }

    /**
     * Show the update link page.
     *
     * @request_param string id
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the link doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot update the link.
     */
    public function edit(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $link = models\Link::requireFromRequest($request);

        auth\Access::require($user, 'update', $link);

        $form = new forms\links\EditLink(model: $link);

        return Response::ok('links/edit.html.twig', [
            'link' => $link,
            'form' => $form,
        ]);
    }

    /**
     * Update a link.
     *
     * @request_param string id
     * @request_param string title
     * @request_param integer reading_time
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
     *     If the user cannot update the link.
     */
    public function update(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $link = models\Link::requireFromRequest($request);

        auth\Access::require($user, 'update', $link);

        $form = new forms\links\EditLink(model: $link);
        $form->handleRequest($request);

        if (!$form->validate()) {
            return Response::badRequest('links/edit.html.twig', [
                'link' => $link,
                'form' => $form,
            ]);
        }

        $link = $form->model();
        $link->save();

        return Response::found(utils\RequestHelper::from($request));
    }

    /**
     * Delete a link.
     *
     * @request_param string id
     * @request_param string csrf_token
     *
     * @response 302 :from
     * @flash notification.error
     *     If the CSRF token is invalid.
     * @response 302 /links
     * @flash notification.success
     *     On success, if the link was deleted from its own page.
     * @response 302 :from
     * @flash notification.success
     *     On success, otherwise.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     * @throws \Minz\Errors\MissingRecordError
     *     If the link doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot delete the link.
     */
    public function delete(Request $request): Response
    {
        $user = auth\CurrentUser::require();
        $link = models\Link::requireFromRequest($request);

        auth\Access::require($user, 'delete', $link);

        $from = utils\RequestHelper::from($request);

        $form = new forms\links\DeleteLink();
        $form->handleRequest($request);

        if (!$form->validate()) {
            utils\Notification::error($form->error('@base'));
            return Response::found($from);
        }

        if ($user->isOwningLink($link, 'user')) {
            $user->unmark($link);
        }

        $link->remove();

        utils\Notification::success(\Minz\Template\TwigExtension::translate(
            'The link “%s” has been deleted.',
            [$link->title],
        ));

        [$origin_type, $origin_id] = utils\OriginHelper::parseFromPath($from);
        if ($origin_type === 'link' && $origin_id === $link->id) {
            // Redirect to the links page if the link was deleted from its own
            // page as it no longer exists.
            $owner = $link->owner();
            if ($owner instanceof models\TeamOwner) {
                return Response::redirect('organisation collections', [
                    'id' => $owner->team()->organisation_id,
                ]);
            } else {
                return Response::redirect('links');
            }
        }

        return Response::found($from);
    }
}
