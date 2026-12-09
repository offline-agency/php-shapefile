<?php

declare(strict_types=1);

namespace Shapefile\Tests\Support;

use Shapefile\Geometry\Geometry;
use Shapefile\Geometry\Linestring;
use Shapefile\Geometry\MultiLinestring;
use Shapefile\Geometry\MultiPoint;
use Shapefile\Geometry\MultiPolygon;
use Shapefile\Geometry\Point;
use Shapefile\Geometry\Polygon;

/**
 * Test-only geometry model, independent from the library and from GDAL.
 *
 * A canonical geometry is: ['family' => point|line|polygon, 'dims' => ''|'Z'|'M'|'ZM', 'parts' => list]
 *  - point:   parts = list of tuples            (single point => one tuple, empty => [])
 *  - line:    parts = list of lines (list of tuples)
 *  - polygon: parts = list of polygons (list of rings, each an OPEN ring normalised to
 *             counterclockwise orientation and rotated to start at its smallest vertex)
 *
 * Single and multi variants collapse into the same family on purpose: the Shapefile format
 * does not distinguish them (a PolyLine with one part is a LineString).
 *
 * Tolerance: |a - b| <= 1e-9 * max(1, |a|)  (see docs/DATA-CONTRACT.md).
 */
final class Geom
{
    public const TOLERANCE = 1e-9;

    /**
     * @return array{family: string, dims: string, parts: list<mixed>}
     */
    public static function fromIsoWkt(string $wkt): array
    {
        $wkt = trim($wkt);
        if ($wkt === '') {
            return ['family' => 'empty', 'dims' => '', 'parts' => []];
        }
        if (!preg_match('/^([A-Z]+)\s*(ZM|Z|M)?\s*(.*)$/s', strtoupper($wkt), $m)) {
            throw new \InvalidArgumentException("Bad WKT: {$wkt}");
        }
        [$type, $dims, $body] = [$m[1], $m[2], trim($m[3])];
        if ($body === 'EMPTY') {
            return ['family' => 'empty', 'dims' => '', 'parts' => []];
        }
        $tree = self::parseNested($body);
        $family = match ($type) {
            'POINT', 'MULTIPOINT' => 'point',
            'LINESTRING', 'MULTILINESTRING' => 'line',
            'POLYGON', 'MULTIPOLYGON' => 'polygon',
            default => throw new \InvalidArgumentException("Unsupported WKT type {$type}"),
        };
        $parts = match ($type) {
            'POINT' => [$tree],
            'MULTIPOINT' => is_float($tree[0] ?? null) ? [$tree] : $tree,
            'LINESTRING' => [$tree],
            'MULTILINESTRING' => $tree,
            'POLYGON' => [$tree],
            'MULTIPOLYGON' => $tree,
        };

        return self::canonical(['family' => $family, 'dims' => $dims, 'parts' => $parts]);
    }

    /**
     * @return array{family: string, dims: string, parts: list<mixed>}
     */
    public static function fromLibrary(Geometry $geometry): array
    {
        if ($geometry->isEmpty()) {
            return ['family' => 'empty', 'dims' => '', 'parts' => []];
        }
        $dims = ($geometry->isZ() ? 'Z' : '') . ($geometry->isM() ? 'M' : '');
        $tuple = static function (Point $p): array {
            $t = [$p->getX(), $p->getY()];
            if ($p->isZ()) {
                $t[] = $p->getZ();
            }
            if ($p->isM()) {
                $t[] = $p->getM() === false ? null : $p->getM();
            }

            return $t;
        };
        $line = static fn (MultiPoint $l): array => array_map($tuple, $l->getPoints());
        $poly = static fn (Polygon $p): array => array_map($line, $p->getRings());

        [$family, $parts] = match (true) {
            $geometry instanceof Point => ['point', [$tuple($geometry)]],
            $geometry instanceof Linestring => ['line', [$line($geometry)]],
            $geometry instanceof MultiPoint => ['point', array_map($tuple, $geometry->getPoints())],
            $geometry instanceof Polygon => ['polygon', [$poly($geometry)]],
            $geometry instanceof MultiLinestring => ['line', array_map($line, $geometry->getLinestrings())],
            $geometry instanceof MultiPolygon => ['polygon', array_map($poly, $geometry->getPolygons())],
            default => throw new \InvalidArgumentException($geometry::class),
        };

        return self::canonical(['family' => $family, 'dims' => $dims, 'parts' => $parts]);
    }

    /**
     * @param array{family: string, dims: string, parts: list<mixed>} $a
     * @param array{family: string, dims: string, parts: list<mixed>} $b
     */
    public static function diff(array $a, array $b): ?string
    {
        if ($a['family'] !== $b['family'] || $a['dims'] !== $b['dims']) {
            return "family/dims {$a['family']}/{$a['dims']} != {$b['family']}/{$b['dims']}";
        }

        return self::diffTree($a['parts'], $b['parts'], 'parts');
    }

    private static function diffTree(mixed $a, mixed $b, string $path): ?string
    {
        if (is_array($a) && is_array($b)) {
            if (count($a) !== count($b)) {
                return "{$path}: count " . count($a) . ' != ' . count($b);
            }
            foreach (array_keys($a) as $k) {
                $d = self::diffTree($a[$k], $b[$k] ?? null, "{$path}[{$k}]");
                if ($d !== null) {
                    return $d;
                }
            }

            return null;
        }
        if ($a === null || $b === null) {
            return $a === $b ? null : "{$path}: " . var_export($a, true) . ' != ' . var_export($b, true);
        }
        if (!is_numeric($a) || !is_numeric($b)) {
            return "{$path}: non numeric";
        }
        $fa = (float) $a;
        $fb = (float) $b;

        return abs($fa - $fb) <= self::TOLERANCE * max(1.0, abs($fa)) ? null : "{$path}: {$fa} != {$fb}";
    }

    /**
     * @param array{family: string, dims: string, parts: list<mixed>} $g
     *
     * @return array{family: string, dims: string, parts: list<mixed>}
     */
    private static function canonical(array $g): array
    {
        $num = static fn (mixed $v): ?float => $v === null ? null : (float) $v;
        $tuple = static fn (mixed $t): array => array_map($num, is_array($t) ? array_values($t) : [$t]);
        $line = static fn (mixed $l): array => array_map($tuple, is_array($l) ? array_values($l) : []);

        $g['parts'] = match ($g['family']) {
            'point' => array_map($tuple, $g['parts']),
            'line' => array_map($line, $g['parts']),
            'polygon' => array_map(
                static fn (mixed $poly): array => array_map(
                    static fn (mixed $ring): array => self::normaliseRing($line($ring)),
                    is_array($poly) ? array_values($poly) : [],
                ),
                $g['parts'],
            ),
            default => $g['parts'],
        };
        if ($g['family'] === 'polygon') {
            // Polygon order inside a multipolygon is not significant.
            usort($g['parts'], static fn (array $p, array $q): int => $p[0][0] <=> $q[0][0]);
        }

        return $g;
    }

    /**
     * @param list<list<float|null>> $ring
     *
     * @return list<list<float|null>>
     */
    private static function normaliseRing(array $ring): array
    {
        if (count($ring) > 1 && $ring[0] == $ring[count($ring) - 1]) {
            array_pop($ring);
        }
        $area = 0.0;
        $n = count($ring);
        for ($i = 0; $i < $n; ++$i) {
            $j = ($i + 1) % $n;
            $area += (float) $ring[$i][0] * (float) $ring[$j][1] - (float) $ring[$j][0] * (float) $ring[$i][1];
        }
        if ($area < 0) {
            $ring = array_reverse($ring);
        }
        $min = 0;
        foreach ($ring as $i => $v) {
            if ([$v[0], $v[1]] < [$ring[$min][0], $ring[$min][1]]) {
                $min = $i;
            }
        }

        return array_values([...array_slice($ring, $min), ...array_slice($ring, 0, $min)]);
    }

    /**
     * Tokenises "((1 2, 3 4), (5 6))" into nested arrays of float tuples.
     *
     * @return list<mixed>
     */
    private static function parseNested(string $body): array
    {
        $pos = 0;
        $result = self::parseGroup($body, $pos);

        return is_array($result) ? $result : [];
    }

    private static function parseGroup(string $s, int &$pos): mixed
    {
        $len = strlen($s);
        while ($pos < $len && ctype_space($s[$pos])) {
            ++$pos;
        }
        if ($s[$pos] !== '(') {
            // A coordinate tuple: numbers until ',' or ')'.
            $start = $pos;
            while ($pos < $len && $s[$pos] !== ',' && $s[$pos] !== ')') {
                ++$pos;
            }

            return array_map('floatval', preg_split('/\s+/', trim(substr($s, $start, $pos - $start))) ?: []);
        }
        ++$pos;
        $items = [];
        while (true) {
            $items[] = self::parseGroup($s, $pos);
            while ($pos < $len && ctype_space($s[$pos])) {
                ++$pos;
            }
            if ($s[$pos] === ',') {
                ++$pos;

                continue;
            }
            ++$pos; // ')'

            break;
        }
        // "(1 2)" => a single tuple for POINT bodies.
        if (count($items) === 1 && is_array($items[0]) && isset($items[0][0]) && is_float($items[0][0])) {
            return $items[0];
        }

        return $items;
    }
}
