<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Digital product files on the private "digital" disk. Stored under random
 * names (the original name is kept in the database and used for the download),
 * and only ever sent to a buyer as an attachment, so nothing uploaded here can
 * run on the server or in the shop's pages.
 */
class DigitalFiles
{
    public const DISK = 'digital';

    /** Server-side script and config files: never accepted, even privately. */
    public const BLOCKED = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'asp', 'aspx', 'jsp', 'htaccess', 'htpasswd', 'ini', 'env', 'user.ini'];

    /** Largest upload the owner can actually send, in KB (config and PHP limits). */
    public static function maxUploadKb(): int
    {
        $limits = array_filter([
            (int) config('catalog.max_digital_file_mb', 512) * 1024,
            self::iniKb(ini_get('upload_max_filesize')),
            self::iniKb(ini_get('post_max_size')),
        ]);

        return $limits ? min($limits) : 2048;
    }

    protected static function iniKb(string|false $value): int
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }
        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024,
            'm' => $number * 1024,
            'k' => $number,
            default => $number / 1024,
        };
    }

    public static function allowed(UploadedFile $file): bool
    {
        $name = strtolower($file->getClientOriginalName());
        $ext = strtolower($file->getClientOriginalExtension());

        return $ext !== '' && ! in_array($ext, self::BLOCKED, true) && ! str_starts_with($name, '.');
    }

    /**
     * @return array{path: string, original_name: string, mime: ?string, size: int}
     */
    public function store(UploadedFile $file): array
    {
        if (! $file->isValid() || ! self::allowed($file)) {
            throw new RuntimeException('This type of file can’t be uploaded.');
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs(now()->format('Y/m'), Str::random(40).'.'.$ext, self::DISK);
        if (! $path) {
            throw new RuntimeException('The file couldn’t be saved. Check that the storage folder is writable.');
        }

        return [
            'path' => $path,
            // Tidy, safe download name: no folders, no control characters.
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', '', basename($file->getClientOriginalName())) ?: 'download.'.$ext, 200, ''),
            'mime' => Str::limit((string) $file->getClientMimeType(), 120, '') ?: null,
            'size' => (int) $file->getSize(),
        ];
    }

    public function exists(?string $path): bool
    {
        return $path !== null && $path !== '' && Storage::disk(self::DISK)->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** Sends the file as a download (never shown inline, whatever its type). */
    public function download(string $path, string $name): StreamedResponse
    {
        return Storage::disk(self::DISK)->download($path, $name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
