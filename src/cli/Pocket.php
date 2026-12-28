<?php

namespace App\cli;

use App\models;
use App\utils;
use Minz\Request;
use Minz\Response;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Pocket
{
    /**
     * @request_param string user
     * @request_param string file
     * @request_param bool import-read-later
     */
    public function import(Request $request): Response
    {
        $user_id = $request->parameters->getString('user', '');
        $filename = $request->parameters->getString('file', '');
        $import_read_later = $request->parameters->getBoolean('import-read-later');

        $user = models\User::find($user_id);

        if (!$user) {
            return Response::text(400, 'User does not exist.');
        }

        utils\Locale::setCurrentLocale($user->locale);

        $file = fopen(getcwd() . '/' . $filename, 'r');

        if (!$file) {
            return Response::text(400, 'Cannot open the file.');
        }

        $items = [];

        while (($row = fgetcsv($file, escape: '')) !== false) {
            if ($row[0] === 'title') {
                continue;
            }

            $items[] = [
                'title' => $row[0] ?? '',
                'url' => $row[1] ?? '',
                'time_added' => $row[2] ?? '',
                'tags' => $row[3] ?? '',
                'status' => $row[4] ?? '',
            ];
        }

        fclose($file);

        $this->importPocketItems($user, $items, $import_read_later);

        return Response::text(200, 'Importation finished.');
    }

    /**
     * @param array<array{
     *     title: string,
     *     url: string,
     *     time_added: string,
     *     tags: string,
     *     status: string,
     * }> $items
     */
    public function importPocketItems(models\User $user, array $items, bool $import_read_later): void
    {
        $pocket_collection = models\Collection::findOrCreateBy([
            'name' => _('Pocket links'),
            'owner_id' => $user->owner()->id,
        ], [
            'id' => \Minz\Random::timebased(),
            'user_id' => $user->id,
            'description' => _('All your links imported from Pocket.'),
        ]);

        // This will be used to check if URL has already been added by the user
        $urls = array_column($items, 'url');
        $urls = array_map(\SpiderBits\Url::sanitize(...), $urls);
        $links_by_url_hashes = models\Link::listByUserAndUrls($user, $urls);

        // This will store the items that we effectively need to create. We
        // don't create links, collections and their relation on the fly because
        // it would be too intensive. We rather prefer to insert them all at
        // once (see calls to `bulkInsert` below).
        $links_to_create = [];
        $links_to_lists_to_create = [];
        $urls_to_url_statuses_to_create = [];
        $notes = [];
        $links_with_notes = [];

        foreach ($items as $item) {
            $url = \SpiderBits\Url::sanitize($item['url']);

            if (!\SpiderBits\Url::isValid($url)) {
                continue;
            }

            $tags = explode('|', $item['tags']);
            $tags = array_map(function (string $tag): string {
                $tag = trim($tag);
                return str_replace(' ', '_', $tag);
            }, $tags);
            $tags = array_filter($tags);

            $url_hash = utils\Belt::hashUrl($url);

            if (isset($links_by_url_hashes[$url_hash])) {
                $link = $links_by_url_hashes[$url_hash];
            } else {
                // The user didn't added this link yet, so we'll need to create
                // it. First, initiate a new model
                $link = new models\Link($url, $user->owner(), by: $user);

                if ($item['title']) {
                    $link->title = $item['title'];
                }

                $link->setTags($tags);

                // In normal cases, created_at is set on save() call. Since we
                // add links via the bulkInsert call, we have to set created_at
                // first, or it would fail because of the not-null constraint.
                $link->created_at = \Minz\Time::now();

                $links_to_create[] = $link;

                $links_by_url_hashes[$link->url_hash] = $link;
            }

            $timestamp = intval($item['time_added']);

            $published_at = null;
            if ($timestamp > 0) {
                $published_at = \DateTimeImmutable::createFromFormat('U', (string) $timestamp);
            }

            if (!$published_at) {
                $published_at = \Minz\Time::now();
            }

            $link_to_list = new models\LinkToList($link, $pocket_collection, by: $user);
            $link_to_list->created_at = $published_at;
            $links_to_lists_to_create[$link->id] = $link_to_list;

            if ($item['status'] === 'unread' && $import_read_later) {
                if (isset($urls_to_url_statuses_to_create[$url])) {
                    $url_status = $urls_to_url_statuses_to_create[$url];
                } else {
                    $url_status = new models\UrlStatus($user, $link);
                    $url_status->created_at = $published_at;
                }

                $url_status->read_later_at = $published_at;
                $urls_to_url_statuses_to_create[$url] = $url_status;
            }

            // We create a note containing the list of tags if any.
            if (count($tags) > 0) {
                $formatted_tags = array_map(fn(string $tag): string => "#{$tag}", $tags);

                $content = implode(' ', $formatted_tags);

                $note = new models\Note($user, $content);
                $note->setLink($link);
                $note->created_at = $published_at;

                // The first note of a link is featured by default.
                if (!isset($links_with_notes[$link->id]) && $link->numberNotes() === 0) {
                    $note->featured_at = $published_at;
                }
                $links_with_notes[$link->id] = true;

                $notes[] = $note;
            }
        }

        // Finally, let the big import (in DB) begin!
        models\Link::bulkInsert($links_to_create);
        models\LinkToList::bulkInsert($links_to_lists_to_create);
        models\UrlStatus::bulkInsert($urls_to_url_statuses_to_create);
        models\Note::bulkInsert($notes);

        // Delete the collections if they are empty at the end of the
        // importation.
        $count_pocket_links = models\Link::countByList($pocket_collection);
        if ($count_pocket_links === 0) {
            $pocket_collection->remove();
        } else {
            $pocket_collection->syncPublicationFrequencyPerYear();
            $pocket_collection->save();
        }
    }
}
