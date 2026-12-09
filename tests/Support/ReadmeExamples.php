<?php

declare(strict_types=1);

namespace Shapefile\Tests\Support;

/**
 * Finds the README code blocks bound to example files.
 *
 * A block is bound with an HTML comment on the line before its fence:
 *
 *     <!-- example-file: examples/read-records.php -->
 *     ```php
 *     ...
 *     ```
 */
final class ReadmeExamples
{
    /**
     * @return array<string, string> file path (relative to the repository) => block content
     */
    public static function blocks(string $readme): array
    {
        $markdown = (string) file_get_contents($readme);
        preg_match_all('/<!-- example-file: (\S+) -->\n```[a-z]+\n(.*?)```\n/s', $markdown, $matches, PREG_SET_ORDER);
        $blocks = [];
        foreach ($matches as [, $file, $content]) {
            $blocks[$file] = $content;
        }

        return $blocks;
    }
}
