<?php

declare(strict_types=1);

namespace Shapefile\Tests\Support;

final class Csv
{
    /**
     * Reads a CSV file with a header row into a list of associative rows.
     *
     * @return list<array<string, string>>
     */
    public static function read(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open {$path}");
        }
        $header = fgetcsv($handle, null, ',', '"', '');
        if (!is_array($header)) {
            fclose($handle);

            return [];
        }
        $header = array_map(static fn ($h): string => (string) $h, $header);
        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_map(static fn ($v): string => (string) $v, $row));
        }
        fclose($handle);

        return $rows;
    }
}
