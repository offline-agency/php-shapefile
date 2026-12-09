<?php

declare(strict_types=1);

namespace Shapefile\Tests\Support;

/**
 * Per-test scratch directory inside the repository (tests/.tmp), so that the
 * same absolute path can be bind-mounted into the GDAL container.
 */
final class Workspace
{
    public static function root(): string
    {
        return dirname(__DIR__) . '/.tmp';
    }

    public static function create(string $label = 'ws'): string
    {
        $token = getenv('TEST_TOKEN');
        $dir = self::root() . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $label)
            . '_' . (is_string($token) ? $token : '0') . '_' . bin2hex(random_bytes(4));
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create workspace {$dir}");
        }

        return $dir;
    }

    public static function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /**
     * Copies every sidecar of a fixture layer into $dir and returns the new .shp path.
     *
     * @param list<string>|null $only Extensions to copy (default: all present).
     */
    public static function copyLayer(string $shp, string $dir, ?array $only = null): string
    {
        $base = substr($shp, 0, -4);
        $name = basename($base);
        foreach (['shp', 'shx', 'dbf', 'dbt', 'prj', 'cpg'] as $ext) {
            if ($only !== null && !in_array($ext, $only, true)) {
                continue;
            }
            if (is_file("{$base}.{$ext}")) {
                copy("{$base}.{$ext}", "{$dir}/{$name}.{$ext}");
            }
        }

        return "{$dir}/{$name}.shp";
    }
}
