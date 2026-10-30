<?php

namespace App\Services;

class ChapterImageService extends ImageService
{
    public const MAX_KILOBYTES = 8192;

    public const MAX_DIMENSION = 3000;

    public const MIN_DIMENSION = 16;

    protected const FIELD = 'image';

    protected const DIRECTORY = 'chapter-images';

    protected const DISK_CONFIG = 'filesystems.chapter_image_disk';

    private const OUTPUT_MAX_WIDTH = 1600;

    private const OUTPUT_MAX_HEIGHT = 2400;

    /**
     * Keep the whole image and its aspect ratio, scaled to fit within 1600×2400.
     */
    protected function frame(int $width, int $height): array
    {
        $scale = min(1, self::OUTPUT_MAX_WIDTH / $width, self::OUTPUT_MAX_HEIGHT / $height);

        return [
            'x' => 0,
            'y' => 0,
            'width' => $width,
            'height' => $height,
            'outputWidth' => max(1, (int) round($width * $scale)),
            'outputHeight' => max(1, (int) round($height * $scale)),
        ];
    }

    /**
     * Whether a URL points at an image uploaded here, which is safe to embed:
     * loading it tells nobody else who is reading.
     */
    public function isHosted(string $url): bool
    {
        return str_starts_with($url, $this->url(self::DIRECTORY.'/')) && ! str_contains($url, '..');
    }
}
