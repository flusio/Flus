<?php

namespace App\models;

use App\models\database\BulkQueries;
use App\utils;
use Minz\Database;
use Minz\Translatable;
use Minz\Validable;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'notes')]
class Note
{
    use BulkQueries;
    use Database\Recordable;
    use Database\Resource;
    use utils\Memoizer;
    use Validable;

    #[Database\Column]
    public string $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    public ?\DateTimeImmutable $featured_at = null;

    #[Database\Column]
    #[Validable\Presence(
        message: new Translatable('The content is required.'),
    )]
    public string $content;

    #[Database\Column]
    public string $link_id;

    #[Database\Column]
    public ?string $user_id = null;

    #[Database\Column(computed: true)]
    public string $search_index;

    public function __construct(User $user, string $content = '')
    {
        $this->id = \Minz\Random::hex(32);
        $this->setContent($content);
        $this->setUser($user);
    }

    /**
     * Return the author of the note, if their account still exists.
     */
    public function user(): ?User
    {
        return $this->memoize('user', function (): ?User {
            if ($this->user_id === null) {
                return null;
            }

            return User::require($this->user_id);
        });
    }

    /**
     * Set the author of the note.
     */
    public function setUser(User $user): void
    {
        $this->user_id = $user->id;
        $this->memoizeValue('user', $user);
    }

    /**
     * Return the link of the note
     */
    public function link(): Link
    {
        return $this->memoize('link', fn(): Link => Link::require($this->link_id));
    }

    /**
     * Set the link of the note.
     */
    public function setLink(Link $link): void
    {
        $this->link_id = $link->id;
        $this->memoizeValue('link', $link);
    }

    /**
     * Return the list of tags in the message.
     *
     * @return string[]
     */
    public function tags(): array
    {
        return utils\Tag::extract($this->content);
    }

    /**
     * Return a tag URI that can be used as Atom id
     *
     * @see https://www.rfc-editor.org/rfc/rfc4151.txt
     */
    public function tagUri(): string
    {
        $host = \App\Configuration::$url_options['host'];
        $date = $this->created_at->format('Y-m-d');
        return "tag:{$host},{$date}:notes/{$this->id}";
    }

    /**
     * Return the content as HTML (from Markdown).
     */
    public function contentAsHtml(): string
    {
        // The tags point to the links of the author of the note. They are
        // left as plain text in a team, as its links are not listed by member.
        $is_team_note = $this->link()->owner() instanceof TeamOwner;
        $context_user = $is_team_note ? null : $this->user();

        return $this->memoize(
            ['content_as_html', $context_user],
            function () use ($context_user): string {
                $markdown = new utils\MiniMarkdown($context_user);
                return $markdown->text($this->content);
            },
        );
    }

    /**
     * Return whether the author of the note is no longer in the team owning
     * the link.
     */
    public function isWrittenByFormerTeamMember(): bool
    {
        $link_owner = $this->link()->owner();

        if (!($link_owner instanceof TeamOwner)) {
            return false;
        }

        $user = $this->user();
        return !$user || !$link_owner->team()->hasMember($user);
    }

    /**
     * Return the excerpt of the content as HTML.
     *
     * @see self::excerpt
     */
    public function excerptAsHtml(int $max_length = 500): string
    {
        return $this->excerpt($max_length)['html'];
    }

    /**
     * Return the excerpt of the content as plain text, on a single line.
     *
     * @see self::excerpt
     */
    public function excerptAsText(int $max_length = 500): string
    {
        $html = $this->excerpt($max_length, ellipsis: ' […]')['html'];

        if ($html === '') {
            return '';
        }

        $text = \SpiderBits\Dom::fromText($html)->text();
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * Return whether the excerpt of the content is truncated or not.
     *
     * @see self::excerpt
     */
    public function isExcerptTruncated(int $max_length = 500): bool
    {
        return $this->excerpt($max_length)['truncated'];
    }

    /**
     * Return the content as HTML, truncated to the given length, and whether it
     * has been truncated.
     *
     * The last line is removed if it contains only tags, as the tags of the link
     * are displayed next to the excerpt. The tags of the content are rendered as
     * plain text, so the author of the note doesn't need to be loaded.
     *
     * @see \SpiderBits\DomExtractor::excerpt
     *
     * @return array{html: string, truncated: bool}
     */
    private function excerpt(int $max_length, string $ellipsis = '…'): array
    {
        return $this->memoize(['excerpt', $max_length, $ellipsis], function () use ($max_length, $ellipsis): array {
            $lines = preg_split('/\R/u', trim($this->content)) ?: [];
            $last_line = (string) end($lines);
            $last_line_without_tags = preg_replace(utils\Tag::TAG_REGEX, '', $last_line) ?? $last_line;
            if (trim($last_line_without_tags) === '') {
                array_pop($lines);
            }
            $content = implode("\n", $lines);

            $markdown = new utils\MiniMarkdown(context_user: null);
            $html = $markdown->text($content);

            if ($html === '') {
                return ['html' => '', 'truncated' => false];
            }

            $dom = \SpiderBits\Dom::fromText($html);

            // A content without text (e.g. a single image) has no excerpt.
            $text = $dom->select('/html/body')?->text() ?? '';
            if (trim($text) === '') {
                return ['html' => '', 'truncated' => false];
            }

            return \SpiderBits\DomExtractor::excerpt($dom, $max_length, $ellipsis);
        });
    }

    /**
     * Set the content of the note (in Markdown).
     */
    public function setContent(string $content): void
    {
        $this->content = trim($content);
        $this->unmemoizePrefixed('content_as_html');
        $this->unmemoizePrefixed('excerpt');
    }

    /**
     * Return the link notes, orderer by creation date
     *
     * @return self[]
     */
    public static function listByLink(Link $link): array
    {
        $notes_by_link_ids = self::listByLinks([$link]);
        return $notes_by_link_ids[$link->id] ?? [];
    }

    /**
     * Return the notes attached to the given links, indexed by the ids of
     * these links and ordered by creation date.
     *
     * The links without any note are absent from the returned array.
     *
     * @param Link[] $links
     *
     * @return array<string, self[]>
     */
    public static function listByLinks(array $links): array
    {
        if (!$links) {
            return [];
        }

        $link_ids = array_column($links, 'id');
        $ids_as_question_marks = array_fill(0, count($link_ids), '?');
        $ids_as_question_marks = implode(', ', $ids_as_question_marks);

        $sql = <<<SQL
            SELECT * FROM notes

            WHERE link_id IN ({$ids_as_question_marks})

            ORDER BY created_at
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($link_ids);

        $notes = self::fromDatabaseRows($statement->fetchAll());

        $links_by_ids = array_column($links, null, 'id');
        $notes_by_link_ids = [];

        foreach ($notes as $note) {
            $note->setLink($links_by_ids[$note->link_id]);
            $notes_by_link_ids[$note->link_id][] = $note;
        }

        return $notes_by_link_ids;
    }

    /**
     * Return the featured notes of the given links, indexed by the ids of
     * these links.
     *
     * The links without featured note are absent from the returned array.
     *
     * @param Link[] $links
     *
     * @return array<string, self>
     */
    public static function listFeaturedByLinks(array $links): array
    {
        if (!$links) {
            return [];
        }

        $link_ids = array_column($links, 'id');
        $ids_as_question_marks = array_fill(0, count($link_ids), '?');
        $ids_as_question_marks = implode(', ', $ids_as_question_marks);

        $sql = <<<SQL
            SELECT DISTINCT ON (link_id) * FROM notes

            WHERE link_id IN ({$ids_as_question_marks})
            AND featured_at IS NOT NULL

            ORDER BY link_id, featured_at DESC, id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($link_ids);

        $notes = self::fromDatabaseRows($statement->fetchAll());

        return array_column($notes, null, 'link_id');
    }

    /**
     * Return the numbers of notes attached to the given links, indexed by the
     * ids of these links.
     *
     * The links without any note are absent from the returned array.
     *
     * @param Link[] $links
     *
     * @return array<string, int>
     */
    public static function countByLinks(array $links): array
    {
        if (!$links) {
            return [];
        }

        $link_ids = array_column($links, 'id');
        $ids_as_question_marks = array_fill(0, count($link_ids), '?');
        $ids_as_question_marks = implode(', ', $ids_as_question_marks);

        $sql = <<<SQL
            SELECT link_id, COUNT(*) AS count
            FROM notes

            WHERE link_id IN ({$ids_as_question_marks})

            GROUP BY link_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($link_ids);

        $counts = [];

        foreach ($statement->fetchAll() as $row) {
            $counts[$row['link_id']] = intval($row['count']);
        }

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    public function toJson(): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at->format(\DateTime::ATOM),
            'featured_at' => $this->featured_at?->format(\DateTime::ATOM),
            'content' => $this->content,
            'html_content' => $this->contentAsHtml(),
            'tags' => $this->tags(),
        ];
    }
}
