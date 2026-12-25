<?php

declare(strict_types=1);

namespace VStelmakh\UrlHighlight\Matcher;

use VStelmakh\UrlHighlight\Url;

/**
 * Strips trailing unbalanced brackets, quotes, and punctuation from a URL match, dropping an empty query or fragment.
 *
 * When a URL is extracted from surrounding text, trailing characters from the enclosing context may be incorrectly
 * included in the match, e.g. "(see example.com/path)." matches "example.com/path).". This filter transforms
 * such a match to "example.com/path".
 *
 * @internal
 */
final readonly class PunctuationFilter
{
    private const array PAIRED = [
        ')' => '(',
        ']' => '[',
        '}' => '{',
        '>' => '<',
        '»' => '«',
        '”' => '“',
        '’' => '‘',
    ];

    private const array SYMMETRIC = [
        '"' => true,
        '\'' => true,
    ];

    private const array SINGLE = [
        '.' => true,
        ',' => true,
        '!' => true,
        '?' => true,
        ';' => true,
        ':' => true,
        '`' => true,
    ];

    public function filter(Url $url): Url
    {
        $component = $url->fragment ?? $url->query ?? $url->path;
        if ($component === null) {
            return $url;
        }

        $filtered = $this->filterTrailing($component);

        // A query or fragment left with nothing but its delimiter carries no value.
        $filtered = ($filtered === '?' || $filtered === '#') ? null : $filtered;

        if ($filtered === $component) {
            return $url;
        }

        $path = $url->path;
        $query = $url->query;
        $fragment = $url->fragment;

        if ($fragment !== null) {
            $fragment = $filtered;
        } elseif ($query !== null) {
            $query = $filtered;
        } else {
            $path = $filtered;
        }

        return new Url(
            full: substr($url->full, 0, -strlen($component)) . ($filtered ?? ''),
            scheme: $url->scheme,
            userinfo: $url->userinfo,
            host: $url->host,
            port: $url->port,
            path: $path,
            query: $query,
            fragment: $fragment,
        );
    }

    private function filterTrailing(string $value): string
    {
        $length = strlen($value);

        // Each char is counted once, then the count is decreased when the char is dropped. Counting again for every
        // dropped char makes the filtering quadratic.
        $counts = [];

        // The leading delimiter ("/", "?" or "#") belongs to the component, never to the surrounding text.
        while ($length > 1) {
            $last = $this->getLastChar($value, $length);
            $counts[$last] ??= substr_count($value, $last);

            $opening = self::PAIRED[$last] ?? null;
            if ($opening !== null) {
                $counts[$opening] ??= substr_count($value, $opening);
            }

            $hasToDrop = match (true) {
                $opening !== null => $counts[$opening] < $counts[$last],
                isset(self::SYMMETRIC[$last]) => $counts[$last] % 2 !== 0,
                default => isset(self::SINGLE[$last]),
            };

            if (!$hasToDrop) {
                break;
            }

            $counts[$last]--;
            $length -= strlen($last);
        }

        return substr($value, 0, $length);
    }

    private function getLastChar(string $value, int $length): string
    {
        // A UTF-8 char is up to 4 bytes. Reading only these avoids scanning the whole value for every char.
        $offset = max(0, $length - 4);
        $tail = substr($value, $offset, $length - $offset);
        return mb_substr($tail, -1);
    }
}
