<?php

declare(strict_types=1);

namespace Shapefile\Tests\Support;

/**
 * Runs GDAL command-line tools for interoperability tests.
 *
 * - GDAL_DOCKER_CONTAINER set: tools run with `docker exec` in that already running container,
 *   which must bind-mount the repository at the same absolute path (fast: used in CI and locally,
 *   see tests/bin/gdal-container.sh).
 * - GDAL_DOCKER_IMAGE set: tools run in a fresh `docker run` of that image (slow, no setup).
 * - otherwise: native binaries on PATH.
 *
 * GDAL is a test-only dependency. A missing GDAL makes the interop tests FAIL (never skip).
 */
final class Gdal
{
    public static function image(): ?string
    {
        $image = getenv('GDAL_DOCKER_IMAGE');

        return is_string($image) && $image !== '' ? $image : null;
    }

    /**
     * @param list<string> $args
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    public static function run(string $tool, array $args): array
    {
        $repo = dirname(__DIR__, 2);
        $command = [$tool, ...$args];
        $container = getenv('GDAL_DOCKER_CONTAINER');
        $image = self::image();
        if (is_string($container) && $container !== '') {
            $command = [
                'docker', 'exec', '-i',
                '--user', posix_getuid() . ':' . posix_getgid(),
                '-w', $repo,
                '-e', 'PROJ_NETWORK=OFF',
                $container,
                ...$command,
            ];
        } elseif ($image !== null) {
            $command = [
                'docker', 'run', '--rm', '-i',
                '--user', posix_getuid() . ':' . posix_getgid(),
                '-v', "{$repo}:{$repo}",
                '-w', $repo,
                '-e', 'PROJ_NETWORK=OFF',
                $image,
                ...$command,
            ];
        }
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start ' . $tool);
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * Runs a tool and fails loudly if it does not exit with 0.
     *
     * @param list<string> $args
     */
    public static function mustRun(string $tool, array $args): string
    {
        $result = self::run($tool, $args);
        if ($result['exit'] !== 0) {
            throw new \RuntimeException(sprintf(
                "%s exited with %d\nargs: %s\nstderr: %s",
                $tool,
                $result['exit'],
                implode(' ', $args),
                $result['stderr'],
            ));
        }

        return $result['stdout'];
    }

    public static function version(): string
    {
        return trim(self::mustRun('gdalinfo', ['--version']));
    }

    /**
     * Converts a layer to CSV (ISO WKT geometry + attributes) and returns the parsed rows.
     * Deleted DBF rows are skipped by GDAL itself.
     *
     * @return list<array<string, string>>
     */
    public static function readAsCsv(string $shp): array
    {
        $out = dirname($shp) . '/gdal_csv_' . bin2hex(random_bytes(3)) . '.csv';
        self::mustRun('ogr2ogr', ['-f', 'CSV', $out, $shp, '-lco', 'GEOMETRY=AS_WKT', '-lco', 'LINEFORMAT=LF']);
        $rows = Csv::read($out);
        unlink($out);

        return $rows;
    }

    /**
     * ogrinfo -json summary of the (only) layer of a dataset.
     *
     * @return array<string, mixed>
     */
    public static function layerInfo(string $shp): array
    {
        $json = self::mustRun('ogrinfo', ['-json', '-ro', '-so', '-al', $shp]);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !isset($data['layers'][0]) || !is_array($data['layers'][0])) {
            throw new \RuntimeException('Unexpected ogrinfo output: ' . $json);
        }

        /** @var array<string, mixed> */
        return $data['layers'][0];
    }
}
