<?php

namespace SpiderBits;

/**
 * The DOM extractor, pure juice.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class DomExtractor
{
    /**
     * Return the title of the DOM document.
     */
    public static function title(Dom $dom): string
    {
        $xpath_queries = [
            // Look for OpenGraph title first
            '/html/head/meta[@property = "og:title"][1]/attribute::content',
            // Then Twitter meta tag
            '/html/head/meta[@name = "twitter:title"][1]/attribute::content',
            // Still nothing? Look for a <title> tag
            '/html/head/title[1]',

            // Err, still nothing! Let's try to be more tolerant (e.g. Youtube
            // puts the meta and title tags in the body :/)
            '//meta[@property = "og:title"][1]/attribute::content',
            '//meta[@name = "twitter:title"][1]/attribute::content',
            // For titles, we must be sure to not consider svg title tags!
            '//title[not(ancestor::svg)][1]',
        ];

        foreach ($xpath_queries as $query) {
            $title = $dom->select($query);
            if ($title) {
                return $title->text();
            }
        }

        // It's hopeless...
        return '';
    }

    /**
     * Return the description of the DOM document.
     */
    public static function description(Dom $dom): string
    {
        $xpath_queries = [
            // Look for OpenGraph first
            '/html/head/meta[@property = "og:description"][1]/attribute::content',
            // Then Twitter meta tag
            '/html/head/meta[@name = "twitter:description"][1]/attribute::content',
            // Still nothing? Look for a description meta tag
            '/html/head/meta[@name = "description"][1]/attribute::content',

            // Err, still nothing! Let's try to be more tolerant (e.g. Youtube
            // puts the meta tags in the body :/)
            '//meta[@property = "og:description"][1]/attribute::content',
            '//meta[@name = "twitter:description"][1]/attribute::content',
            '//meta[@name = "description"][1]/attribute::content',
        ];

        foreach ($xpath_queries as $query) {
            $description = $dom->select($query);
            if ($description) {
                return $description->text();
            }
        }

        // It's hopeless...
        return '';
    }

    /**
     * Return the illustration URL of the DOM document.
     */
    public static function illustration(Dom $dom): string
    {
        $xpath_queries = [
            // Look for OpenGraph first
            '/html/head/meta[@property = "og:image"][1]/attribute::content',
            // Then Twitter meta tag
            '/html/head/meta[@name = "twitter:image"][1]/attribute::content',
            // Err, still nothing! Let's try to be more tolerant (e.g. Youtube
            // puts the meta tags in the body :/)
            '//meta[@property = "og:image"][1]/attribute::content',
            '//meta[@name = "twitter:image"][1]/attribute::content',
        ];

        foreach ($xpath_queries as $query) {
            $illustration = $dom->select($query);
            if ($illustration) {
                return $illustration->text();
            }
        }

        // It's hopeless...
        return '';
    }

    /**
     * Return the main content of the DOM document.
     */
    public static function content(Dom $dom): string
    {
        $body = $dom->select('//body');
        if (!$body) {
            return '';
        }

        $main_node = $body->select('//main');
        if (!$main_node) {
            $main_node = $body->select('//*[@id = "main"]');
        }

        if (!$main_node) {
            $main_node = $body;
        }

        $main_node->remove('//script');

        return $main_node->text();
    }

    /**
     * Return an excerpt of the body of the DOM document as HTML, and whether
     * it has been truncated or not.
     *
     * The excerpt contains the nodes of the body until the length of their text
     * reaches $max_length. The overflowing text is cut on a word boundary and
     * ends with $ellipsis.
     *
     * The headings are replaced by paragraphs in bold, so the excerpt doesn't
     * break the hierarchy of the headings of the page that embeds it.
     *
     * Note that the DOM is not sanitized.
     *
     * @return array{html: string, truncated: bool}
     */
    public static function excerpt(Dom $dom, int $max_length, string $ellipsis = '…'): array
    {
        $excerpt_document = new \DOMDocument('1.0', 'UTF-8');

        $remaining_length = $max_length;

        $body = $dom->select('/html/body')?->list()[0] ?? null;
        if ($body) {
            foreach ($body->childNodes as $node) {
                $remaining_length = self::copyNodeForExcerpt(
                    $excerpt_document,
                    $excerpt_document,
                    $node,
                    $ellipsis,
                    $remaining_length,
                );

                if ($remaining_length < 0) {
                    break;
                }
            }
        }

        // The nodes are serialized one by one: depending on the version of
        // libxml, serializing the whole document converts the non-ASCII chars
        // to HTML entities (e.g. "…" to "&hellip;").
        $html = '';
        foreach ($excerpt_document->childNodes as $excerpt_node) {
            $html .= $excerpt_document->saveHTML($excerpt_node);
        }

        return [
            'html' => trim($html),
            'truncated' => $remaining_length < 0,
        ];
    }

    /**
     * Copy the node and its children under the excerpt parent node, within
     * the limit of the remaining length.
     *
     * Return the length that remains after the copy. It is negative if the
     * node has been truncated.
     *
     * @see self::excerpt
     */
    private static function copyNodeForExcerpt(
        \DOMDocument $excerpt_document,
        \DOMNode $excerpt_parent_node,
        \DOMNode $node,
        string $ellipsis,
        int $remaining_length,
    ): int {
        if ($node instanceof \DOMText) {
            // The length is counted with collapsed whitespaces, as they are
            // rendered by browsers.
            $raw_text = $node->textContent;
            $text = preg_replace('/\s+/u', ' ', $raw_text) ?? '';

            if (trim($text) === '') {
                // The whitespaces between the elements are kept, but they
                // don't count in the length of the excerpt.
                $text_node = $excerpt_document->createTextNode($raw_text);
                $excerpt_parent_node->appendChild($text_node);

                return $remaining_length;
            }

            $text_length = mb_strlen($text);

            if ($text_length <= $remaining_length) {
                $text_node = $excerpt_document->createTextNode($raw_text);
                $excerpt_parent_node->appendChild($text_node);

                return $remaining_length - $text_length;
            }

            // The text overflows: it is cut on the last word boundary that
            // fits in the remaining length. The char following the cut is
            // included so a word ending exactly at the limit is kept. A text
            // without word boundary (e.g. a long URL) is cut at the remaining
            // length.
            $cut_text = mb_substr($text, 0, $remaining_length + 1);
            $last_space_position = mb_strrpos($cut_text, ' ');

            if ($last_space_position === false) {
                $cut_text = mb_substr($text, 0, $remaining_length);
            } else {
                $cut_text = mb_substr($cut_text, 0, $last_space_position);
            }

            $text_node = $excerpt_document->createTextNode($cut_text . $ellipsis);
            $excerpt_parent_node->appendChild($text_node);

            return $remaining_length - $text_length;
        }

        if (!($node instanceof \DOMElement)) {
            return $remaining_length;
        }

        $tag_name = strtolower($node->tagName);

        if (in_array($tag_name, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])) {
            // The headings are replaced by paragraphs in bold so they don't
            // break the hierarchy of headings.
            $excerpt_node = $excerpt_document->createElement('p');
            $excerpt_children_parent_node = $excerpt_document->createElement('strong');
            $excerpt_node->appendChild($excerpt_children_parent_node);
        } else {
            $excerpt_node = $excerpt_document->createElement($tag_name);
            $excerpt_children_parent_node = $excerpt_node;
        }

        foreach ($node->attributes as $attribute) {
            $excerpt_node->setAttribute($attribute->name, $attribute->value);
        }

        $excerpt_parent_node->appendChild($excerpt_node);

        foreach ($node->childNodes as $child_node) {
            $remaining_length = self::copyNodeForExcerpt(
                $excerpt_document,
                $excerpt_children_parent_node,
                $child_node,
                $ellipsis,
                $remaining_length,
            );

            if ($remaining_length < 0) {
                break;
            }
        }

        return $remaining_length;
    }

    /**
     * Return the duration in minutes of the element in the DOM.
     *
     * If the DOM declares an element with itemprop="duration", return the
     * corresponding duration. Otherwise, estimate the duration from the
     * content itself by counting the number of words in the content and divide
     * by an average reading speed (i.e. 200 words per minute).
     */
    public static function duration(Dom $dom): int
    {
        // Search for a node having the attribute itemprop="duration
        // @see https://schema.org/docs/gs.html
        $duration_node = $dom->select('//*[@itemprop = "duration"]/attribute::content');

        if ($duration_node) {
            $duration_text = $duration_node->text();
        } else {
            $duration_text = self::extractDurationFromJsonLd($dom);
        }

        if ($duration_text) {
            try {
                $interval = new \DateInterval($duration_text);
                // Convert the interval to minutes
                $duration = $interval->y * 12 * 30 * 24 * 60;
                $duration += $interval->m * 30 * 24 * 60;
                $duration += $interval->d * 24 * 60;
                $duration += $interval->h * 60;
                $duration += $interval->i;
                $duration += intval($interval->s / 60);
                if ($interval->s % 60 >= 30) {
                    $duration += 1;
                }
                return $duration;
            } catch (\Exception) {
                // Do nothing and fallback to the other mode
            }
        }

        // If we didn't detect a duration indication (or if the duration
        // content can't be parsed), roughly estimate the duration from the DOM
        // content.
        $content = self::content($dom);
        $words = array_filter(explode(' ', $content));
        $average_reading_speed = 200;
        return intval(count($words) / $average_reading_speed);
    }

    /**
     * Return the autodiscovered feeds URLs (RSS and Atom).
     *
     * @return string[]
     */
    public static function feeds(Dom $dom): array
    {
        $xpath_query = '//link[@type = "application/rss+xml" or @type = "application/atom+xml"]';

        $nodes = $dom->select($xpath_query);
        if (!$nodes) {
            return [];
        }

        $nodes = $nodes->list();
        $feeds = [];

        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $feeds[] = $node->getAttribute('href');
            }
        }

        return $feeds;
    }

    private static function extractDurationFromJsonLd(Dom $dom): string
    {
        $json_ld_nodes = $dom->select('//script[@type = "application/ld+json"]');

        if (!$json_ld_nodes) {
            return '';
        }

        foreach ($json_ld_nodes->list() as $json_ld_node) {
            $json = json_decode(trim($json_ld_node->textContent), associative: true);

            if (!is_array($json)) {
                continue;
            }

            $json_ld = new JsonLd($json);
            $duration_text = $json_ld->duration();

            if ($duration_text) {
                return $duration_text;
            }
        }

        return '';
    }
}
