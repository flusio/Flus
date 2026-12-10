<?php

namespace App\models;

class NoteTest extends \PHPUnit\Framework\TestCase
{
    public function testExcerptAsHtmlRendersTheMarkdownSafely(): void
    {
        $note = new Note(new User(), 'Read **the study** <script>alert("now")</script>');

        $excerpt = $note->excerptAsHtml();

        $this->assertSame(
            '<p>Read <strong>the study</strong> &lt;script&gt;alert("now")&lt;/script&gt;</p>',
            $excerpt,
        );
        $this->assertFalse($note->isExcerptTruncated());
    }

    public function testExcerptAsHtmlTruncatesTheContent(): void
    {
        $note = new Note(new User(), 'The section 4 sums up the whole debate');

        $excerpt = $note->excerptAsHtml(max_length: 20);

        $this->assertSame('<p>The section 4 sums…</p>', $excerpt);
        $this->assertTrue($note->isExcerptTruncated(max_length: 20));
    }

    public function testExcerptAsHtmlRemovesTheLastLineIfItContainsOnlyTags(): void
    {
        $note = new Note(new User(), "Read for the literature review.\n#thesis #reading");

        $excerpt = $note->excerptAsHtml();

        $this->assertSame('<p>Read for the literature review.</p>', $excerpt);
        $this->assertFalse($note->isExcerptTruncated());
    }

    public function testExcerptAsHtmlRemovesTheLastLineOfTagsFollowedByANewLine(): void
    {
        $note = new Note(new User(), "Read for the literature review.\n#thesis #reading\n");

        $excerpt = $note->excerptAsHtml();

        $this->assertSame('<p>Read for the literature review.</p>', $excerpt);
    }

    public function testExcerptAsHtmlReturnsAnEmptyStringIfTheContentHasNoText(): void
    {
        $note = new Note(new User(), '![A chart](https://example.org/chart.png)');

        $excerpt = $note->excerptAsHtml();

        $this->assertSame('', $excerpt);
        $this->assertFalse($note->isExcerptTruncated());
    }
}
