<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;

/**
 * Re-encodes an uploaded image as a WebP, with GD. The browser has already cropped, resized (and for a logo fitted)
 * the picture and turned it upright, so the upload must be exactly the size it is kept at; this only checks that and
 * writes it again, which drops its metadata and anything else hidden in the file and keeps the quality the same for all.
 * The browser sends WebP, or PNG where it cannot make a WebP (Safari).
 */
class ImageProcessor
{
    /** Why reencode() failed, for the controller to pick a message */
    public const ERROR_UNREADABLE = 'unreadable';
    public const ERROR_WRONG_SIZE = 'wrong-size';
    public const ERROR_SAVE       = 'save';

    /**
     * A file that really came in with this request; the tests replace this to use files on disk
     * @param UploadedFile $file
     * @return bool
     */
    public function isGenuineUpload(UploadedFile $file): bool
    {
        return $file->isValid();
    }

    /**
     * The size of a PNG or WebP image
     * @param string $source
     * @return array{0: int, 1: int} [width, height]
     * @throws RuntimeException With ERROR_UNREADABLE
     */
    public function sizeOf(string $source): array
    {
        $image = $this->open($source);

        return [imagesx($image), imagesy($image)];
    }

    /**
     * Writes $source again as a WebP, when it is exactly $width x $height; transparency is kept
     * @param string $source  A PNG or WebP image
     * @param string $target  Where the WebP goes; overwritten
     * @param int    $width
     * @param int    $height
     * @param int    $quality 0-100
     * @return void
     * @throws RuntimeException With one of the ERROR_ codes as its message
     */
    public function reencode(string $source, string $target, int $width, int $height, int $quality): void
    {
        $image = $this->open($source);
        if (imagesx($image) !== $width || imagesy($image) !== $height) {
            throw new RuntimeException(self::ERROR_WRONG_SIZE);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        if (! @imagewebp($image, $target, $quality)) {
            throw new RuntimeException(self::ERROR_SAVE);
        }
    }

    /**
     * @param string $source
     * @return \GdImage
     * @throws RuntimeException
     */
    private function open(string $source): \GdImage
    {
        $type  = @getimagesize($source)[2] ?? null;
        $image = match ($type) {
            IMAGETYPE_PNG  => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => @imagecreatefromwebp($source),
            default        => false,
        };
        if ($image === false) {
            throw new RuntimeException(self::ERROR_UNREADABLE);
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image); // a palette PNG would lose its transparency in the WebP
        }

        return $image;
    }
}
