<?php

declare(strict_types=1);

use Shapefile\Geometry\Linestring;
use Shapefile\Geometry\Point;
use Shapefile\Shapefile;
use Shapefile\ShapefileReader;
use Shapefile\ShapefileWriter;
use Shapefile\Tests\Support\FailingStream;

/** Writes a small point layer (ID, NAME and an optional memo field). */
function writePoints(string $shp, int $count = 2, bool $memo = false, array $options = []): void
{
    $writer = new ShapefileWriter($shp, $options);
    $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
    $writer->setPRJ('LOCAL_CS["test"]');
    $writer->addNumericField('ID', 3, 0);
    $writer->addCharField('NAME', 5);
    if ($memo) {
        $writer->addMemoField('NOTE');
    }
    for ($i = 1; $i <= $count; ++$i) {
        $data = ['ID' => $i, 'NAME' => "n{$i}"] + ($memo ? ['NOTE' => "memo {$i}"] : []);
        $writer->writeRecord((new Point($i, $i))->setDataArray($data));
    }
}

/** Overwrites 4 bytes of a file with a little-endian int32. */
function patchInt32L(string $path, int $offset, int $value): void
{
    $h = fopen($path, 'r+b');
    fseek($h, $offset);
    fwrite($h, pack('V', $value));
    fclose($h);
}

function patchBytes(string $path, int $offset, string $bytes): void
{
    $h = fopen($path, 'r+b');
    fseek($h, $offset);
    fwrite($h, $bytes);
    fclose($h);
}

describe('missing sidecars', function (): void {
    it('requires SHP, SHX and DBF, each reported separately', function (string $missing): void {
        writePoints("{$this->dir}/p.shp");
        unlink("{$this->dir}/p.{$missing}");

        $e = expectShapefileError(Shapefile::ERR_FILE_EXISTS, fn () => new ShapefileReader("{$this->dir}/p.shp"));
        expect($e->getDetails())->toEndWith("p.{$missing}");
    })->with(['shp', 'shx', 'dbf']);

    it('requires the DBT when the DBF has a memo field, unless the field is ignored', function (): void {
        writePoints("{$this->dir}/p.shp", 1, true);
        unlink("{$this->dir}/p.dbt");

        expect(expectShapefileError(Shapefile::ERR_FILE_MISSING, fn () => new ShapefileReader("{$this->dir}/p.shp"))->getDetails())->toBe('DBT')
            ->and((new ShapefileReader("{$this->dir}/p.shp", [Shapefile::OPTION_DBF_IGNORED_FIELDS => ['NOTE']]))->fetchRecord()->getDataArray())->toBe(['ID' => '1', 'NAME' => 'n1']);
    });

    it('treats PRJ and CPG as optional', function (): void {
        writePoints("{$this->dir}/p.shp");
        expect((new ShapefileReader("{$this->dir}/p.shp"))->getPRJ())->toBe('LOCAL_CS["test"]');

        unlink("{$this->dir}/p.prj");
        $reader = new ShapefileReader("{$this->dir}/p.shp");
        expect($reader->getPRJ())->toBeNull()
            ->and($reader->getCharset())->toBe(Shapefile::DBF_DEFAULT_CHARSET)
            ->and($reader->getTotRecords())->toBe(2);
    });

    it('rejects incomplete or invalid file specifications', function (): void {
        writePoints("{$this->dir}/p.shp");
        $files = ['shp' => "{$this->dir}/p.shp", 'shx' => "{$this->dir}/p.shx", 'dbf' => "{$this->dir}/p.dbf"];

        expect((new ShapefileReader($files))->getTotRecords())->toBe(2)
            ->and((new ShapefileReader("{$this->dir}/p"))->getTotRecords())->toBe(2) // extension is optional
            ->and(expectShapefileError(Shapefile::ERR_FILE_MISSING, fn () => new ShapefileReader(['shp' => $files['shp'], 'dbf' => $files['dbf']]))->getDetails())->toBe('SHX')
            ->and(expectShapefileError(Shapefile::ERR_FILE_MISSING, fn () => new ShapefileReader(42))->getDetails())->toBe('SHP')
            ->and(expectShapefileError(Shapefile::ERR_FILE_INVALID_RESOURCE, fn () => new ShapefileReader(['shp' => 1] + $files))->getDetails())->toBe('SHP');
    });
});

describe('truncated and corrupted files', function (): void {
    it('reports a truncated SHP header, SHX header, DBF record area and DBT block', function (string $file, int $size, string $error): void {
        writePoints("{$this->dir}/p.shp", 2, true);
        truncateFile("{$this->dir}/p.{$file}", $size);

        expectShapefileError($error, function (): void {
            foreach (new ShapefileReader("{$this->dir}/p.shp") as $geometry) {
                $geometry->getDataArray();
            }
        });
    })->with([
        'SHP header' => ['shp', 50, Shapefile::ERR_FILE_READING],
        'SHX header' => ['shx', 50, Shapefile::ERR_FILE_READING],
        'DBF record area' => ['dbf', 140, Shapefile::ERR_DBF_EOF_REACHED],
        'DBT block' => ['dbt', 600, Shapefile::ERR_DBT_EOF_REACHED],
    ]);

    it('rejects a DBF whose record count differs from the SHX', function (): void {
        writePoints("{$this->dir}/p.shp");
        patchInt32L("{$this->dir}/p.dbf", 4, 3);

        expectShapefileError(Shapefile::ERR_DBF_MISMATCHED_FILE, fn () => new ShapefileReader("{$this->dir}/p.shp"));
    });

    it('rejects a DBF without the header terminator', function (): void {
        writePoints("{$this->dir}/p.shp");
        $header = unpack('v', substr((string) file_get_contents("{$this->dir}/p.dbf"), 8, 2))[1];
        patchBytes("{$this->dir}/p.dbf", $header - 1, 'X');

        expectShapefileError(Shapefile::ERR_DBF_FILE_NOT_VALID, fn () => new ShapefileReader("{$this->dir}/p.shp"));
    });

    it('rejects an unknown DBF field type', function (): void {
        writePoints("{$this->dir}/p.shp");
        patchBytes("{$this->dir}/p.dbf", 32 + 11, 'X');

        expect(expectShapefileError(Shapefile::ERR_DBF_FIELD_TYPE_NOT_VALID, fn () => new ShapefileReader("{$this->dir}/p.shp"))->getDetails())->toBe('X');
    });

    it('rejects a record whose shape type differs from the file shape type', function (): void {
        writePoints("{$this->dir}/p.shp");
        patchInt32L("{$this->dir}/p.shp", 100 + 8, Shapefile::SHAPE_TYPE_POINTM);

        expect(expectShapefileError(Shapefile::ERR_SHP_WRONG_RECORD_TYPE, fn () => (new ShapefileReader("{$this->dir}/p.shp"))->fetchRecord())->getDetails())->toBe('21');
    });

    it('rejects an unsupported shape type in the header and null records of a Null Shape file', function (): void {
        writePoints("{$this->dir}/p.shp", 1);
        patchInt32L("{$this->dir}/p.shp", 32, 2);
        expect(expectShapefileError(Shapefile::ERR_SHP_TYPE_NOT_SUPPORTED, fn () => new ShapefileReader("{$this->dir}/p.shp"))->getDetails())->toBe('2');

        // A "Null Shape" file (type 0) whose records are null shapes: no geometry class can represent it.
        $writer = new ShapefileWriter("{$this->dir}/n.shp");
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('ID', 3, 0);
        $writer->writeRecord((new Point())->setDataArray(['ID' => 1]));
        $writer = null;
        patchInt32L("{$this->dir}/n.shp", 32, Shapefile::SHAPE_TYPE_NULL);
        expect(expectShapefileError(Shapefile::ERR_SHP_TYPE_NOT_SUPPORTED, fn () => (new ShapefileReader("{$this->dir}/n.shp"))->fetchRecord())->getDetails())->toBe('0');
    });

    it('rejects counterclockwise outer rings unless orientation autosense is on', function (): void {
        // Write a closed counterclockwise ring as a PolyLine, then relabel the file as Polygon.
        $writer = new ShapefileWriter("{$this->dir}/r.shp");
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POLYLINE);
        $writer->addNumericField('ID', 3, 0);
        $writer->writeRecord((new Linestring())->initFromWKT('LINESTRING(0 0, 1 0, 1 1, 0 0)')->setDataArray(['ID' => 1]));
        $writer = null;
        patchInt32L("{$this->dir}/r.shp", 32, Shapefile::SHAPE_TYPE_POLYGON);
        patchInt32L("{$this->dir}/r.shx", 32, Shapefile::SHAPE_TYPE_POLYGON);
        patchInt32L("{$this->dir}/r.shp", 100 + 8, Shapefile::SHAPE_TYPE_POLYGON);

        expectShapefileError(Shapefile::ERR_GEOM_POLYGON_WRONG_ORIENTATION, fn () => (new ShapefileReader("{$this->dir}/r.shp", [Shapefile::OPTION_POLYGON_ORIENTATION_READING_AUTOSENSE => false]))->fetchRecord());
        expect((new ShapefileReader("{$this->dir}/r.shp"))->fetchRecord()->getWKT())->toBe('POLYGON((0 0, 1 0, 1 1, 0 0))');
    });

    it('reports an invalid declared charset', function (): void {
        writePoints("{$this->dir}/p.shp", 1);
        file_put_contents("{$this->dir}/p.cpg", 'NOT-A-CHARSET');
        $reader = new ShapefileReader("{$this->dir}/p.shp");

        expect($reader->getCharset())->toBe('NOT-A-CHARSET')
            ->and(expectShapefileError(Shapefile::ERR_DBF_CHARSET_CONVERSION, fn () => $reader->fetchRecord())->getDetails())->toBe('NOT-A-CHARSET');
    });
});

describe('writer file modes', function (): void {
    it('preserves existing files by default, overwrites or appends on request', function (): void {
        writePoints("{$this->dir}/p.shp", 2, true);

        expectShapefileError(Shapefile::ERR_FILE_EXISTS, fn () => new ShapefileWriter("{$this->dir}/p.shp"));

        // Append: same structure, PRJ, charset and bounding box are taken from the existing files.
        $writer = new ShapefileWriter("{$this->dir}/p.shp", [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_APPEND]);
        expect($writer->getTotRecords())->toBe(2)
            ->and($writer->getFieldsNames())->toBe(['ID', 'NAME', 'NOTE'])
            ->and($writer->getShapeType())->toBe(Shapefile::SHAPE_TYPE_POINT)
            ->and($writer->getPRJ())->toBe('LOCAL_CS["test"]');
        $writer->writeRecord((new Point(9, 9))->setDataArray(['ID' => 3, 'NAME' => 'n3', 'NOTE' => 'memo 3']));
        $writer = null;

        $reader = new ShapefileReader("{$this->dir}/p.shp");
        $notes = [];
        foreach ($reader as $g) {
            $notes[] = $g->getData('NOTE');
        }
        expect($notes)->toBe(['memo 1', 'memo 2', 'memo 3'])
            ->and($reader->getBoundingBox())->toBe(['xmin' => 1.0, 'xmax' => 9.0, 'ymin' => 1.0, 'ymax' => 9.0]);

        // Overwrite
        writePoints("{$this->dir}/p.shp", 1, false, [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_OVERWRITE]);
        expect((new ShapefileReader("{$this->dir}/p.shp"))->getTotRecords())->toBe(1);
    });

    it('appends to an existing empty layer and to a DBF written without the EOF marker', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/e.shp");
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('ID', 3, 0);
        $writer = null;

        $writer = new ShapefileWriter("{$this->dir}/e.shp", [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_APPEND]);
        $writer->writeRecord((new Point(1, 1))->setDataArray(['ID' => 1]));
        $writer = null;
        truncateFile("{$this->dir}/e.dbf", filesize("{$this->dir}/e.dbf") - 1); // drop the 0x1A marker, as some GIS do

        $writer = new ShapefileWriter("{$this->dir}/e.shp", [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_APPEND]);
        $writer->writeRecord((new Point(2, 2))->setDataArray(['ID' => 2]));
        $writer = null;

        $ids = [];
        foreach (new ShapefileReader("{$this->dir}/e.shp") as $g) {
            $ids[] = $g->getData('ID');
        }
        expect($ids)->toBe(['1', '2']);
    });

    it('reports files that cannot be opened for writing', function (): void {
        // A native temporary directory: permission bits are not enforced on some bind mounts.
        $dir = sys_get_temp_dir() . '/php-shapefile-ro-' . bin2hex(random_bytes(4));
        mkdir($dir);
        writePoints("{$dir}/ro.shp", 1);
        chmod("{$dir}/ro.shp", 0444);
        try {
            if (posix_getuid() === 0) {
                throw new RuntimeException('This test needs a non-root user: root ignores file permissions.');
            }
            $details = expectShapefileError(Shapefile::ERR_FILE_OPEN, fn () => new ShapefileWriter("{$dir}/ro.shp", [Shapefile::OPTION_EXISTING_FILES_MODE => Shapefile::MODE_OVERWRITE]))->getDetails();
            expect($details)->toEndWith('ro.shp');
        } finally {
            chmod("{$dir}/ro.shp", 0644);
            array_map('unlink', glob("{$dir}/*") ?: []);
            rmdir($dir);
        }
        expectShapefileError(Shapefile::ERR_FILE_EXISTS, fn () => new ShapefileWriter("{$this->dir}/missing-dir/x.shp"));
    });

    it('removes empty sidecars and keeps them on request', function (): void {
        writePoints("{$this->dir}/a.shp", 1);
        writePoints("{$this->dir}/b.shp", 1, false, [Shapefile::OPTION_DELETE_EMPTY_FILES => false]);

        expect(file_exists("{$this->dir}/a.dbt"))->toBeFalse()
            ->and(file_exists("{$this->dir}/a.cpg"))->toBeFalse()
            ->and(filesize("{$this->dir}/b.dbt"))->toBe(0)
            ->and(filesize("{$this->dir}/b.cpg"))->toBe(0);
    });

    it('writes a .cpg for the default charset on request', function (): void {
        writePoints("{$this->dir}/c.shp", 1, false, [Shapefile::OPTION_CPG_ENABLE_FOR_DEFAULT_CHARSET => true]);

        expect(file_get_contents("{$this->dir}/c.cpg"))->toBe('ISO-8859-1');
    });

    it('flushes buffered records on demand and every OPTION_BUFFERED_RECORDS records', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/b.shp", [Shapefile::OPTION_BUFFERED_RECORDS => 2]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('ID', 3, 0);
        $writer->writeRecord((new Point(1, 1))->setDataArray(['ID' => 1]));
        clearstatcache();
        expect(filesize("{$this->dir}/b.shp"))->toBe(0);
        $writer->writeRecord((new Point(2, 2))->setDataArray(['ID' => 2]));
        clearstatcache();
        expect(filesize("{$this->dir}/b.shp"))->toBe(100 + 2 * 28);
        $writer->writeRecord((new Point(3, 3))->setDataArray(['ID' => 3]));
        $writer->flushBuffer();
        clearstatcache();
        expect(filesize("{$this->dir}/b.shp"))->toBe(100 + 3 * 28);
    });
});

describe('stream resources', function (): void {
    it('reads and writes through caller-provided stream handles', function (): void {
        $handles = fn (string $mode): array => [
            'shp' => fopen("{$this->dir}/s.shp", $mode),
            'shx' => fopen("{$this->dir}/s.shx", $mode),
            'dbf' => fopen("{$this->dir}/s.dbf", $mode),
        ];
        $writer = new ShapefileWriter($handles('w+b'));
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('ID', 3, 0);
        $writer->writeRecord((new Point(1, 2))->setDataArray(['ID' => 7]));
        $writer = null;

        $reader = new ShapefileReader($handles('rb'));
        expect($reader->fetchRecord()->getData('ID'))->toBe('7');

        $details = expectShapefileError(Shapefile::ERR_FILE_INVALID_RESOURCE, fn () => new ShapefileReader(['shp' => fopen("{$this->dir}/s.shp", 'r')] + $handles('rb')))->getDetails();
        expect($details)->toBe('SHP');
        expectShapefileError(Shapefile::ERR_FILE_INVALID_RESOURCE, fn () => new ShapefileWriter($handles('rb')));
    });

    it('reports a write failure as ERR_FILE_WRITING', function (): void {
        FailingStream::register();
        $handles = fn (): array => [
            'shp' => fopen('failing://shp', 'w+b'),
            'shx' => fopen('failing://shx', 'w+b'),
            'dbf' => fopen('failing://dbf', 'w+b'),
        ];
        $writer = new ShapefileWriter($handles());
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addNumericField('ID', 3, 0);
        $writer->writeRecord((new Point(1, 2))->setDataArray(['ID' => 7]));

        FailingStream::$fail = true;
        try {
            expect(expectShapefileError(Shapefile::ERR_FILE_WRITING, fn () => $writer->flushBuffer())->getDetails())->toBe('SHP');
        } finally {
            FailingStream::$fail = false;
        }
    });
});

describe('writer structure checks', function (): void {
    it('requires a DBT handle for memo fields', function (): void {
        $writer = new ShapefileWriter([
            'shp' => fopen("{$this->dir}/m.shp", 'w+b'),
            'shx' => fopen("{$this->dir}/m.shx", 'w+b'),
            'dbf' => fopen("{$this->dir}/m.dbf", 'w+b'),
        ]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addMemoField('NOTE');

        expect(expectShapefileError(Shapefile::ERR_FILE_MISSING, fn () => $writer->writeRecord((new Point(1, 2))->setDataArray(['NOTE' => 'x'])))->getDetails())->toBe('DBT');
    });

    it('encodes logical strings by their first character', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/l.shp");
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        $writer->addLogicalField('FLAG');
        foreach (['Yes', ' t', 'No', 'F', '0', '1', 'x', 1.5, 0.0] as $value) {
            $writer->writeRecord((new Point(1, 2))->setDataArray(['FLAG' => $value]));
        }
        $writer = null;

        $flags = [];
        foreach (new ShapefileReader("{$this->dir}/l.shp") as $g) {
            $flags[] = $g->getData('FLAG');
        }
        expect($flags)->toBe([true, true, false, false, false, true, null, true, false]);
    });

    it('drops the M range of custom bounding boxes when M is suppressed', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/m.shp", [Shapefile::OPTION_SUPPRESS_M => true]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINTM);
        $writer->setCustomBoundingBox(['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1, 'mmin' => 3, 'mmax' => 4]);

        expect($writer->getBoundingBox())->toBe(['xmin' => 0.0, 'xmax' => 1.0, 'ymin' => 0.0, 'ymax' => 1.0]);
    });

    it('validates shape types, geometry compatibility and initialization order', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/w.shp");
        expectShapefileError(Shapefile::ERR_SHP_TYPE_NOT_SET, fn () => $writer->writeRecord(new Point(1, 2)));
        expect(expectShapefileError(Shapefile::ERR_SHP_TYPE_NOT_SUPPORTED, fn () => $writer->setShapeType(2))->getDetails())->toBe('2');
        expect(expectShapefileError(Shapefile::ERR_SHP_TYPE_NOT_SUPPORTED, fn () => $writer->setShapeType('1'))->getDetails())->toBe('1');
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINTZ);
        expectShapefileError(Shapefile::ERR_SHP_TYPE_ALREADY_SET, fn () => $writer->setShapeType(Shapefile::SHAPE_TYPE_POINT));
        expect($writer->getShapeType(Shapefile::FORMAT_STR))->toBe('PointZ')
            ->and($writer->isZ())->toBeTrue()
            ->and($writer->isM())->toBeTrue();

        $writer->addNumericField('ID', 3, 0);
        expect(expectShapefileError(Shapefile::ERR_SHP_GEOMETRY_TYPE_NOT_COMPATIBLE, fn () => $writer->writeRecord((new Point(1, 2))->setDataArray(['ID' => 1])))->getDetails())->toBe('11 - PointZ');
        $writer->writeRecord((new Point(1, 2, 3, 4))->setDataArray(['ID' => 1]));
        expectShapefileError(Shapefile::ERR_SHP_FILE_ALREADY_INITIALIZED, fn () => $writer->addCharField('LATE', 3));
        // PRJ and charset may still change: their sidecars are written when the writer is closed (upstream behaviour).
        $writer->setPRJ('LOCAL_CS["late"]');
        $writer = null;
        expect(file_get_contents("{$this->dir}/w.prj"))->toBe('LOCAL_CS["late"]');
    });

    it('validates field definitions', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/w.shp");
        expect(expectShapefileError(Shapefile::ERR_DBF_FIELD_SIZE_NOT_VALID, fn () => $writer->addCharField('A', 0))->getDetails())->toBe('0');
        expectShapefileError(Shapefile::ERR_DBF_FIELD_SIZE_NOT_VALID, fn () => $writer->addCharField('A', 255));
        expect(expectShapefileError(Shapefile::ERR_DBF_FIELD_DECIMALS_NOT_VALID, fn () => $writer->addNumericField('A', 5, 4))->getDetails())->toBe('N - 4');
        expectShapefileError(Shapefile::ERR_DBF_FIELD_DECIMALS_NOT_VALID, fn () => $writer->addFloatField('A', 5, 0));
        expect($writer->addCharField('', 3))->toBe(''); // accepted as is (upstream behaviour)

        $wide = new ShapefileWriter("{$this->dir}/wide.shp", [Shapefile::OPTION_DBF_ALLOW_FIELD_SIZE_255 => true]);
        expect($wide->addCharField('A', 255))->toBe('A');
    });

    it('sanitizes, truncates and de-duplicates field names', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/w.shp");
        expect($writer->addCharField('città', 3))->toBe('CITT__') // each byte of "à" becomes "_"
            ->and($writer->addCharField('long field name!', 3))->toBe('LONG_FIELD')
            ->and($writer->addCharField('LONG_FIELD', 3))->toBe('LONG_FIE_1')
            ->and($writer->addCharField('long_field', 3))->toBe('LONG_FIE_2');
        for ($n = 3; $n <= 99; ++$n) {
            $writer->addCharField('LONG_FIELD', 1);
        }
        expect($writer->getFieldsNames())->toContain('LONG_FIE99');
        expect(expectShapefileError(Shapefile::ERR_DBF_FIELD_NAME_NOT_VALID, fn () => $writer->addCharField('LONG_FIELD', 1))->getDetails())->toBe('LONG_FIELD');

        for ($n = count($writer->getFields()); $n < Shapefile::DBF_MAX_FIELD_COUNT; ++$n) {
            $writer->addLogicalField("F{$n}");
        }
        expect(expectShapefileError(Shapefile::ERR_DBF_MAX_FIELD_COUNT_REACHED, fn () => $writer->addLogicalField('ONE_MORE'))->getDetails())->toBe('255');
        expect(expectShapefileError(Shapefile::ERR_INPUT_FIELD_NOT_FOUND, fn () => $writer->getField('NOPE'))->getDetails())->toBe('NOPE');
    });

    it('accepts custom bounding boxes for the file', function (): void {
        $writer = new ShapefileWriter("{$this->dir}/w.shp", [Shapefile::OPTION_SUPPRESS_Z => true]);
        $writer->setShapeType(Shapefile::SHAPE_TYPE_POINTZ);
        $writer->addNumericField('ID', 3, 0);
        $writer->setCustomBoundingBox(['xmin' => 0, 'xmax' => 10, 'ymin' => 0, 'ymax' => 10, 'zmin' => 1, 'zmax' => 2, 'mmin' => false, 'mmax' => 5]);
        expect($writer->getBoundingBox())->toBe(['xmin' => 0.0, 'xmax' => 10.0, 'ymin' => 0.0, 'ymax' => 10.0, 'mmin' => false, 'mmax' => 5.0]);

        expectShapefileError(Shapefile::ERR_SHP_MISMATCHED_BBOX, fn () => $writer->setCustomBoundingBox(['xmin' => 0, 'xmax' => 1, 'ymin' => 0]));
        expectShapefileError(Shapefile::ERR_SHP_MISMATCHED_BBOX, fn () => $writer->setCustomBoundingBox(['xmin' => 'a', 'xmax' => 1, 'ymin' => 0, 'ymax' => 1, 'mmin' => 0, 'mmax' => 0]));

        $writer->resetCustomBoundingBox();
        $writer->writeRecord((new Point(1, 2, 3, 4))->setDataArray(['ID' => 1]));
        expect($writer->getBoundingBox())->toBe(['xmin' => 1.0, 'xmax' => 1.0, 'ymin' => 2.0, 'ymax' => 2.0, 'mmin' => 4.0, 'mmax' => 4.0]);
        $writer = null;

        $read = (new ShapefileReader("{$this->dir}/w.shp"))->fetchRecord();
        expect($read->getArray())->toBe(['x' => 1.0, 'y' => 2.0, 'z' => 0.0, 'm' => 4.0]);

        $plain = new ShapefileWriter("{$this->dir}/p.shp");
        $plain->setShapeType(Shapefile::SHAPE_TYPE_POINT);
        expectShapefileError(Shapefile::ERR_SHP_MISMATCHED_BBOX, fn () => $plain->setCustomBoundingBox(['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1, 'zmin' => 0, 'zmax' => 1]));
        expectShapefileError(Shapefile::ERR_SHP_MISMATCHED_BBOX, fn () => $plain->setCustomBoundingBox(['xmin' => 0, 'xmax' => 1, 'ymin' => 0, 'ymax' => 1, 'mmin' => 0, 'mmax' => 1]));
    });
});
