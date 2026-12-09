<?php

declare(strict_types=1);

namespace Shapefile\Tests\Support;

/**
 * In-memory stream wrapper ("failing://name") whose writes can be made to fail, to exercise
 * the library's handling of short writes (disk full, broken pipe...).
 */
final class FailingStream
{
    public static bool $fail = false;

    /** @var array<string, string> */
    private static array $data = [];

    /** @var resource|null */
    public $context;

    private string $name = '';

    private int $position = 0;

    public static function register(): void
    {
        if (!in_array('failing', stream_get_wrappers(), true)) {
            stream_wrapper_register('failing', self::class);
        }
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $this->name = $path;
        self::$data[$path] = '';

        return true;
    }

    public function stream_read(int $count): string
    {
        $ret = substr(self::$data[$this->name], $this->position, $count);
        $this->position += strlen($ret);

        return $ret;
    }

    public function stream_write(string $data): int
    {
        if (self::$fail) {
            return 0;
        }
        $current = self::$data[$this->name];
        self::$data[$this->name] = substr(str_pad($current, $this->position, "\0"), 0, $this->position) . $data . substr($current, $this->position + strlen($data));
        $this->position += strlen($data);

        return strlen($data);
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$data[$this->name]);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        $this->position = match ($whence) {
            SEEK_CUR => $this->position + $offset,
            SEEK_END => strlen(self::$data[$this->name]) + $offset,
            default => $offset,
        };

        return true;
    }

    public function stream_truncate(int $size): bool
    {
        self::$data[$this->name] = substr(str_pad(self::$data[$this->name], $size, "\0"), 0, $size);

        return true;
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return ['size' => strlen(self::$data[$this->name])];
    }

    public function stream_flush(): bool
    {
        return true;
    }
}
