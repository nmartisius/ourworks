<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores user-uploaded images, re-encoded as WebP under random names.
 */
abstract class ImageService
{
    public const MAX_KILOBYTES = 2048;

    public const MAX_DIMENSION = 2048;

    public const MIN_DIMENSION = 64;

    /** The request field the image is uploaded in, for error messages. */
    protected const FIELD = 'image';

    /** The directory on the disk that images are stored in. */
    protected const DIRECTORY = 'images';

    /** The config key naming the filesystem disk to store images on. */
    protected const DISK_CONFIG = 'filesystems.default';

    /**
     * The part of the source image to keep and the size to draw it at.
     *
     * @return array{x: int, y: int, width: int, height: int, outputWidth: int, outputHeight: int}
     */
    abstract protected function frame(int $width, int $height): array;

    /**
     * Validation rules for an uploaded image.
     *
     * Dimensions are read from the image header before decoding, which keeps
     * oversized "decompression bomb" images from exhausting memory.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return [
            'required',
            'file',
            'mimes:jpg,jpeg,png,webp',
            'max:'.static::MAX_KILOBYTES,
            sprintf(
                'dimensions:min_width=%d,min_height=%d,max_width=%d,max_height=%d',
                static::MIN_DIMENSION, static::MIN_DIMENSION, static::MAX_DIMENSION, static::MAX_DIMENSION,
            ),
        ];
    }

    /**
     * Re-encode the upload as WebP and store it under a random name.
     *
     * Redrawing the pixels onto a fresh canvas discards metadata (EXIF, GPS)
     * and any non-image payload smuggled inside the original file.
     */
    public function store(UploadedFile $file): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            throw ValidationException::withMessages([static::FIELD => 'The '.static::FIELD.' could not be processed as an image.']);
        }

        $frame = $this->frame(imagesx($source), imagesy($source));

        $canvas = imagecreatetruecolor($frame['outputWidth'], $frame['outputHeight']);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        imagecopyresampled(
            $canvas, $source,
            0, 0, $frame['x'], $frame['y'],
            $frame['outputWidth'], $frame['outputHeight'], $frame['width'], $frame['height'],
        );

        ob_start();
        imagewebp($canvas, null, 85);
        $contents = (string) ob_get_clean();

        $path = static::DIRECTORY.'/'.Str::uuid().'.webp';
        $this->disk()->put($path, $contents, ['visibility' => 'public']);

        return $path;
    }

    /**
     * The width and height of a stored image.
     *
     * @return array{0: int, 1: int}
     */
    public function dimensions(string $path): array
    {
        [$width, $height] = getimagesizefromstring((string) $this->disk()->get($path));

        return [$width, $height];
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            $this->disk()->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        return $path === null ? null : $this->disk()->url($path);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config(static::DISK_CONFIG));
    }
}
