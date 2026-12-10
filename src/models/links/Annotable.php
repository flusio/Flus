<?php

namespace App\models\links;

use App\models\Note;
use Minz\Database;

/**
 * Add the notes that a user can attach to a link.
 *
 * This trait requires utils\Memoizer and links\Taggable.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait Annotable
{
    /**
     * Return the notes attached to the current link
     *
     * @return Note[]
     */
    public function notes(): array
    {
        return $this->memoize('notes', fn(): array => Note::listByLink($this));
    }

    /**
     * Set the notes without querying the database.
     *
     * @param Note[] $notes
     *
     * @see Preloader
     */
    public function preloadNotes(array $notes): void
    {
        $this->memoizeValue('notes', $notes);
    }

    /**
     * Return the featured note of the link, if any.
     *
     * @see Note::listFeaturedByLinks
     */
    public function featuredNote(): ?Note
    {
        return $this->memoize('featured_note', function (): ?Note {
            $featured_notes = Note::listFeaturedByLinks([$this]);
            return $featured_notes[$this->id] ?? null;
        });
    }

    /**
     * Return whether the given note is the featured note of the link.
     */
    public function isNoteFeatured(Note $note): bool
    {
        return $this->featuredNote()?->id === $note->id;
    }

    /**
     * Set the featured note without querying the database.
     *
     * @see Preloader
     */
    public function preloadFeaturedNote(?Note $note): void
    {
        $this->memoizeValue('featured_note', $note);
    }

    /**
     * Attach a new note to the link.
     *
     * The first note of a link is featured by default.
     */
    public function addNote(Note $note): void
    {
        if ($this->numberNotes() === 0) {
            $note->featured_at = \Minz\Time::now();
        }

        $note->setLink($this);
        $note->save();

        $this->unmemoizeNotes();
        $this->refreshTags();
    }

    /**
     * Update the note of the link.
     */
    public function updateNote(Note $note): void
    {
        $note->save();

        $this->unmemoizeNotes();
        $this->refreshTags();
    }

    /**
     * Detach a note from the link.
     */
    public function removeNote(Note $note): void
    {
        $note->remove();

        $this->unmemoizeNotes();
        $this->refreshTags();
    }

    /**
     * Feature the given note of the link, and unfeature the other ones.
     */
    public function featureNote(Note $note): void
    {
        $now = \Minz\Time::now();

        $sql = <<<'SQL'
            UPDATE notes
            SET featured_at = CASE WHEN id = :note_id THEN :now::timestamptz ELSE NULL END
            WHERE link_id = :link_id
            AND (id = :note_id OR featured_at IS NOT NULL)
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':note_id' => $note->id,
            ':now' => $now->format(Database\Column::DATETIME_FORMAT),
            ':link_id' => $this->id,
        ]);

        $note->featured_at = $now;

        $this->unmemoizeNotes();
    }

    /**
     * Unfeature the note of the link.
     *
     * If many notes have been featured (because of concurrent requests), all of
     * them are unfeatured.
     */
    public function unfeatureNote(): void
    {
        $sql = <<<'SQL'
            UPDATE notes
            SET featured_at = NULL
            WHERE link_id = :link_id
            AND featured_at IS NOT NULL
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':link_id' => $this->id,
        ]);

        $this->unmemoizeNotes();
    }

    /**
     * Return the number of notes attached to the current link
     */
    public function numberNotes(): int
    {
        return $this->memoize('number_notes', fn(): int => Note::countBy([
            'link_id' => $this->id,
        ]));
    }

    /**
     * Set the number of notes without querying the database.
     *
     * @see Preloader
     */
    public function preloadNumberNotes(int $number): void
    {
        $this->memoizeValue('number_notes', $number);
    }

    /**
     * Forget the memoized notes of the link.
     *
     * It must be called after a note has been created, deleted, featured or
     * unfeatured, otherwise the link would keep returning the notes as they
     * were before.
     */
    private function unmemoizeNotes(): void
    {
        $this->unmemoize('notes');
        $this->unmemoize('number_notes');
        $this->unmemoize('featured_note');
    }
}
