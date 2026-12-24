<?php

declare(strict_types=1);

namespace App\Services\Upload;

use App\Models\Ecommerce\MediaFolder\MediaFolder;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Moves pictures pasted into a text (src="data:image/...;base64,...") to the media library
 * and puts their address in the text instead, so pages and lists stay small.
 */
class PastedPictureUploader
{
    private const string FOLDER = 'Pasted pictures';

    private const string PASTED_PICTURE = '~(\ssrc\s*=\s*)(["\'])data:image/[a-z0-9.+-]++;base64,([a-z0-9+/=\s]++)\2~i';

    /** A text that was cut off inside its last picture. Browsers show nothing for such an unfinished tag. */
    private const string CUT_OFF_PICTURE = '~<img\s[^<>]*?src\s*=\s*["\']data:image/[a-z0-9.+-]++;base64,[a-z0-9+/=\s]*+$~iD';

    private const array EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_AVIF => 'avif',
    ];

    public function __construct(private readonly WebpConverter $webpConverter) {}

    public static function hasPastedPicture(?string $html): bool
    {
        return $html !== null && stripos($html, 'data:image/') !== false;
    }

    /**
     * A picture that cannot be read or uploaded stays in the text as it was.
     */
    public function replaceIn(string $html): string
    {
        if (! self::hasPastedPicture($html)) {
            return $html;
        }

        $html = preg_replace(self::CUT_OFF_PICTURE, '', $html) ?? $html;

        return preg_replace_callback(self::PASTED_PICTURE, function (array $match): string {
            $url = $this->upload((string) base64_decode($match[3], true));

            return $url === null ? $match[0] : $match[1].$match[2].e($url).$match[2];
        }, $html) ?? $html;
    }

    private function upload(string $picture): ?string
    {
        $info = @getimagesizefromstring($picture);
        $extension = $info === false ? null : self::EXTENSIONS[$info[2]] ?? null;

        if ($extension === null) {
            return null;
        }

        try {
            return $this->store($picture, $extension);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function store(string $picture, string $extension): string
    {
        $folder = MediaFolder::query()->firstOrCreate(['name' => self::FOLDER, 'parent_id' => null]);
        $name = 'pasted-'.md5($picture);

        // The same picture, saved again from an editor that was still open
        $existing = $folder->media()->where('name', $name)->whereNull('trashed_at')->first();

        if ($existing) {
            return $existing->getFullUrl();
        }

        $webp = $this->toWebp($picture, "{$name}.{$extension}");

        return $folder
            ->addMediaFromString($webp ?? $picture)
            ->usingName($name)
            ->usingFileName($name.'.'.($webp === null ? $extension : 'webp'))
            ->toMediaCollection('global_media')
            ->getFullUrl();
    }

    private function toWebp(string $picture, string $fileName): ?string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pasted-picture');

        try {
            file_put_contents($path, $picture);

            return $this->webpConverter->convert(new UploadedFile($path, $fileName, test: true));
        } finally {
            @unlink($path);
        }
    }
}
