<?php

declare(strict_types=1);

use Shapefile\Geometry\MultiLinestring;
use Shapefile\Geometry\MultiPoint;
use Shapefile\Geometry\Point;
use Shapefile\Shapefile;
use Shapefile\ShapefileAutoloader;
use Shapefile\ShapefileException;
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;

it('registers a PSR-4 style autoloader for installations without Composer', function (): void {
    $before = count(spl_autoload_functions());
    ShapefileAutoloader::register();
    $functions = spl_autoload_functions();
    expect($functions)->toHaveCount($before + 1);
    $autoload = end($functions);

    // A class of the namespace, in a file the autoloader resolves (removed afterwards).
    $class = 'ProbeClass' . bin2hex(random_bytes(4));
    $file = dirname(__DIR__, 2) . "/src/Shapefile/{$class}.php";
    file_put_contents($file, "<?php namespace Shapefile; final class {$class} {}");
    try {
        $autoload('Other\\Namespace\\Foo');          // ignored: other namespace
        $autoload('Shapefile\\DoesNotExist' . $class); // ignored: no such file
        $autoload("Shapefile\\{$class}");
        expect(class_exists("Shapefile\\{$class}", false))->toBeTrue()
            ->and(class_exists('Other\\Namespace\\Foo', false))->toBeFalse();
    } finally {
        unlink($file);
        spl_autoload_unregister($autoload);
    }

    // The class is a static utility: its constructor is private.
    $constructor = (new ReflectionClass(ShapefileAutoloader::class))->getConstructor();
    expect($constructor?->isPrivate())->toBeTrue();
    $constructor?->invoke((new ReflectionClass(ShapefileAutoloader::class))->newInstanceWithoutConstructor());
});

it('keeps the protected helpers available to subclasses', function (): void {
    $writer = new ShapefileWriter("{$this->dir}/p.shp");
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->addNumericField('ID', 3, 0);
    $writer->writeRecord((new Point(1, 2))->setDataArray(['ID' => 1]));
    $writer = null;

    $reader = new class ("{$this->dir}/p.shp") extends ShapefileReader {
        public function probeReadData(int $length, string $file = Shapefile::FILE_SHP): string
        {
            $this->setFilePointer($file, 0);

            return $this->readData($file, $length);
        }

        public function probeBigEndian(): bool
        {
            return $this->isBigEndianMachine();
        }
    };
    expect($reader->probeReadData(0))->toBe('')
        ->and($reader->probeReadData(4))->toBe(pack('N', 9994)) // SHP file code
        ->and($reader->probeBigEndian())->toBe(pack('S', 1) === pack('n', 1));
    expect(expectShapefileError(Shapefile::ERR_FILE_MISSING, fn () => $reader->probeReadData(1, Shapefile::FILE_DBT))->getDetails())->toBe('DBT');

    $point = new class () extends Point {
        public function probeExtract(string $wkt): ?string
        {
            return $this->wktExtractData($this->wktSanitize($wkt));
        }
    };
    expect($point->probeExtract('POINT EMPTY'))->toBeNull()
        ->and($point->probeExtract('POINT (1 2)'))->toBe('1 2');
});

it('reports collection bounding boxes and base types', function (): void {
    expect((new MultiPoint())->getBoundingBox())->toBeNull()
        ->and((new MultiLinestring())->getSHPBasetype())->toBe(Shapefile::SHAPE_TYPE_POLYLINE);
});

it('resolves exception messages and keeps unknown error types readable', function (): void {
    $known = new ShapefileException(Shapefile::ERR_FILE_MISSING, 'SHX');
    $unknown = new ShapefileException('ERR_SOMETHING_ELSE');

    expect($known->getErrorType())->toBe(Shapefile::ERR_FILE_MISSING)
        ->and($known->getMessage())->toBe(Shapefile::ERR_FILE_MISSING_MESSAGE)
        ->and($known->getDetails())->toBe('SHX')
        ->and($unknown->getMessage())->toBe(Shapefile::ERR_UNDEFINED_MESSAGE)
        ->and($unknown->getDetails())->toBe('');
});
