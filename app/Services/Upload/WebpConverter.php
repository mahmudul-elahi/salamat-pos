<?php

namespace App\Services\Upload;

use Illuminate\Http\UploadedFile;
use Illuminate\Image\ImageException;
use Illuminate\Support\Facades\Image;

/**
 * Turns uploaded JPG and PNG pictures into smaller WebP ones.
 */
class WebpConverter
{
    /** Wide enough for full-width banners on most desktop screens. */
    private const int MAX_WIDTH = 2560;

    private const int QUALITY = 90;

    /** Larger pictures need more memory than one upload request should use. */
    private const int MAX_PIXELS = 24_000_000;

    private const string MEMORY_LIMIT = '512M';

    /**
     * The picture as WebP, or null when the original should be kept: it is another
     * kind of file, it is too large to convert safely, or WebP would not be smaller.
     */
    public function convert(UploadedFile $file): ?string
    {
        if (! $this->isConvertible($file->getRealPath())) {
            return null;
        }

        $previousMemoryLimit = $this->raiseMemoryLimit();

        try {
            $webp = Image::fromUpload($file)
                ->orient()
                ->scale(width: self::MAX_WIDTH)
                ->toWebp()
                ->quality(self::QUALITY)
                ->toBytes();
        } catch (ImageException $exception) {
            report($exception);

            return null;
        } finally {
            ini_set('memory_limit', $previousMemoryLimit);
        }

        return $webp !== '' && strlen($webp) < $file->getSize() ? $webp : null;
    }

    private function isConvertible(string $path): bool
    {
        $info = @getimagesize($path);

        if ($info === false || $info[0] * $info[1] > self::MAX_PIXELS) {
            return false;
        }

        return match ($info[2]) {
            // Print (CMYK) pictures come out with the wrong colours.
            IMAGETYPE_JPEG => ($info['channels'] ?? 3) !== 4,
            IMAGETYPE_PNG => ! $this->isAnimatedPng($path),
            default => false,
        };
    }

    /**
     * An animated PNG announces its frames in an "acTL" chunk before the picture data.
     */
    private function isAnimatedPng(string $path): bool
    {
        $header = strstr((string) file_get_contents($path), 'IDAT', true);

        return $header !== false && str_contains($header, 'acTL');
    }

    /**
     * @return string the limit to put back afterwards
     */
    private function raiseMemoryLimit(): string
    {
        $currentLimit = (string) ini_get('memory_limit');

        if ($currentLimit !== '-1' && ini_parse_quantity($currentLimit) < ini_parse_quantity(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }

        return $currentLimit;
    }
}
