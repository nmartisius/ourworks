<?php

namespace App\Services;

class AvatarService extends ImageService
{
    protected const FIELD = 'avatar';

    protected const DIRECTORY = 'avatars';

    protected const DISK_CONFIG = 'filesystems.avatar_disk';

    private const OUTPUT_SIZE = 512;

    /**
     * Crop to a centered square, scaled down to at most 512px.
     */
    protected function frame(int $width, int $height): array
    {
        $side = min($width, $height);
        $size = min($side, self::OUTPUT_SIZE);

        return [
            'x' => intdiv($width - $side, 2),
            'y' => intdiv($height - $side, 2),
            'width' => $side,
            'height' => $side,
            'outputWidth' => $size,
            'outputHeight' => $size,
        ];
    }
}
