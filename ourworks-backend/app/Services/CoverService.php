<?php

namespace App\Services;

class CoverService extends ImageService
{
    public const MAX_KILOBYTES = 4096;

    public const MAX_DIMENSION = 3000;

    public const MIN_DIMENSION = 200;

    protected const FIELD = 'cover';

    protected const DIRECTORY = 'covers';

    protected const DISK_CONFIG = 'filesystems.cover_disk';

    /** Covers are 2:3 portrait, the usual book cover shape, at most 800×1200. */
    private const OUTPUT_MAX_WIDTH = 800;

    /**
     * Crop the largest centered 2:3 region, scaled down to at most 800×1200.
     */
    protected function frame(int $width, int $height): array
    {
        $unit = min(intdiv($width, 2), intdiv($height, 3));
        $cropWidth = $unit * 2;
        $cropHeight = $unit * 3;
        $outputWidth = min($cropWidth, self::OUTPUT_MAX_WIDTH);

        return [
            'x' => intdiv($width - $cropWidth, 2),
            'y' => intdiv($height - $cropHeight, 2),
            'width' => $cropWidth,
            'height' => $cropHeight,
            'outputWidth' => $outputWidth,
            'outputHeight' => intdiv($outputWidth * 3, 2),
        ];
    }
}
