<?php

namespace App\controllers;

use App\auth;
use App\forms;
use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Sources extends BaseController
{
    /**
     * List the sources followed by the current user.
     *
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the user is not connected.
     */
    public function index(Request $request): Response
    {
        $user = auth\CurrentUser::require();

        $sources = $user->followedSources();

        models\link_lists\Preloader::for($sources)
            ->publishers()
            ->countStreamsFor($user);

        $importation_form = new forms\importations\OpmlImportation(options: [
            'user' => $user,
        ]);

        return Response::ok('sources/index.html.twig', [
            'sources' => $sources,
            'importation_form' => $importation_form,
        ]);
    }

    /**
     * Show the page of a source.
     *
     * @request_param string id
     * @request_param integer page
     *
     * @response 404
     *     If the requested page is out of bound.
     * @response 200
     *     On success.
     *
     * @throws auth\MissingCurrentUserError
     *     If the source requires the users to be logged in while they are not.
     * @throws \Minz\Errors\MissingRecordError
     *     If the source doesn't exist.
     * @throws auth\AccessDeniedError
     *     If the user cannot view the source.
     * @throws utils\PaginationOutOfBoundsError
     *     If the requested page is out of the pagination bounds.
     */
    public function show(Request $request): Response
    {
        $user = auth\CurrentUser::get();
        $source = models\Source::requireFromRequest($request);

        if ($user) {
            auth\Access::require($user, 'view', $source);
        } elseif (!auth\Access::can($user, 'view', $source)) {
            auth\CurrentUser::require();
        }

        $can_update = auth\Access::can($user, 'update', $source);
        $can_view_hidden_links = auth\Access::can($user, 'viewHiddenLinks', $source);

        $number_links = models\Link::countByList($source, [
            'hidden' => $can_view_hidden_links,
        ]);
        $number_per_page = $can_update ? 29 : 30; // the button to add a link counts for 1!
        $pagination_page = $request->parameters->getInteger('page', 1);
        $pagination = new utils\Pagination($number_links, $number_per_page, $pagination_page);

        $topics = $source->topics();
        $topics = utils\Sorter::localeSort($topics, 'label');

        $links = $source->links([
            'hidden' => $can_view_hidden_links,
            'offset' => $pagination->currentOffset(),
            'limit' => $pagination->numberPerPage(),
        ]);

        models\link_lists\Preloader::for([$source])
            ->publishers();

        models\links\Preloader::for($links)
            ->owners()
            ->visibilityFor($user)
            ->originsFor($user)
            ->urlStatusesFor($user)
            ->numberCollectionsFor($user)
            ->numberNotes()
            ->featuredNotes();

        // The members of an organisation browse its collections in its context.
        $organisation = null;
        $owner = $source->owner();
        if ($user && $owner instanceof models\TeamOwner && $owner->team()->hasMember($user)) {
            $organisation = $owner->team()->organisation();
        }

        return Response::ok('sources/show.html.twig', [
            'source' => $source,
            'topics' => $topics,
            'links' => $links,
            'pagination' => $pagination,
            'organisation' => $organisation,
        ]);
    }
}
