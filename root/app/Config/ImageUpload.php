<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Settings for the image upload endpoints (/staff/image-upload, /client/image-upload) and the image/{used-for}/{name}.webp
 * route that serves the files back. Every upload names one of the $usedFor keys, which decides who may upload it,
 * its size, the table column that keeps its URL and who may see it.
 */
class ImageUpload extends BaseConfig
{
    /** Anyone may see the image, signed in or not */
    public const ACCESS_PUBLIC = 'public';

    /** Only a signed-in account (staff or client) may see the image: Authorization: Bearer <jwt> */
    public const ACCESS_SIGNED_IN = 'signed-in';

    /** Files are kept at {$uploadPath}{used-for}/{image-name}.webp */
    public string $uploadPath = WRITEPATH . 'uploads/';

    /**
     * Detected (not claimed) MIME types accepted; everything is saved as WebP. The browser crops and encodes the image
     * itself: WebP where it can, PNG where it cannot (Safari)
     */
    public array $allowedMimeTypes = ['image/webp', 'image/png'];

    /** Largest upload accepted, in bytes; room for an exact-size PNG of the largest used-for */
    public int $maxFileSize = 10 * 1024 * 1024;

    /** WebP quality, 0-100, for the re-encoding here and the browser's own */
    public int $quality = 85;

    /**
     * For the browser's cropper: the share of the saved size the cropped part of the original must have on each side.
     * At least this, it is enlarged to the saved size with a warning that it may look blurry; under it, refused
     */
    public float $minSourceRatio = 0.8;

    /**
     * used-for => [
     *     'uploaders'   => account types allowed to upload it (S staff, C client),
     *     'width'       => the saved width in px; the upload must be exactly this wide,
     *     'height'      => the saved height in px; the upload must be exactly this high,
     *     'target'      => 'table.column' that keeps base_url('image/{used-for}/{image-name}.webp'), the request's id
     *                      being the table's id,
     *     'ownerColumn' => column of the target table holding the auth_master.id of the account the row belongs to,
     *     'ownRowOnly'  => account types that may only update a row they own; the others may update any row,
     *     'access'      => ACCESS_PUBLIC or ACCESS_SIGNED_IN, for the image/... route,
     * ]
     * A used-for key becomes a folder name and part of a URL: lowercase letters, digits and hyphens only.
     * @var array<string, array{uploaders: list<string>, width: int, height: int, target: string, ownerColumn: string, ownRowOnly: list<string>, access: string}>
     */
    public array $usedFor = [
        'profile-picture' => [
            'uploaders'   => ['S', 'C'],
            'width'       => 512,
            'height'      => 512,
            'target'      => 'auth_master.avatar_path',
            'ownerColumn' => 'id',
            'ownRowOnly'  => ['C'], // a client changes their own picture only; staff may change anyone's
            'access'      => self::ACCESS_PUBLIC, // shown with a plain <img src>, which cannot send a Bearer token
        ],
        // uploaded and deleted by App\Controllers\ArtifactImages, each as a row of its own named after its public_id;
        // no uploaders, so the generic image-upload and image-delete refuse it, as they cannot check the business
        'artifact-image' => [
            'uploaders'   => [],
            'width'       => 1000,
            'height'      => 1000,
            'target'      => 'artifact_image.image_path',
            'ownerColumn' => 'id',
            'ownRowOnly'  => [],
            'access'      => self::ACCESS_PUBLIC, // the shop shows them to anyone
        ],
        // a business's logo on its web pages, uploaded and deleted by App\Controllers\Websites; the upload is one of
        // the sizes of $logoShapes, which decides its shape; width and height here are the larger, wide one. No uploaders, so
        // the generic image-upload and image-delete refuse it, as they cannot check the business
        'business-logo' => [
            'uploaders'   => [],
            'width'       => 2000,
            'height'      => 1000,
            'target'      => 'business_website.logo_path',
            'ownerColumn' => 'id',
            'ownRowOnly'  => [],
            'access'      => self::ACCESS_PUBLIC, // on the business's public pages
        ],
        // the pictures of the sections of a business's own web pages, uploaded and deleted by
        // App\Controllers\Webpages, each as a row of its own named after its public_id. The size is the image slot's
        // of the section's design (Config\WebpageDesigns); width and height here are only the largest there is.
        // No uploaders, so the generic image-upload and image-delete refuse it, as they cannot check the business
        'webpage-image' => [
            'uploaders'   => [],
            'width'       => 2000,
            'height'      => 1000,
            'target'      => 'webpage_image.image_path',
            'ownerColumn' => 'id',
            'ownRowOnly'  => [],
            'access'      => self::ACCESS_PUBLIC, // on the business's public pages
        ],
        // the popup image of a business's promotion on its mart pages, one per language, uploaded and deleted by
        // App\Controllers\Promotions under a new random name each time. No uploaders, so the generic image-upload and
        // image-delete refuse it, as they cannot check the business
        'promotion-image' => [
            'uploaders'   => [],
            'width'       => 700,
            'height'      => 500,
            'target'      => 'business_promotion_translation.image_path',
            'ownerColumn' => 'id',
            'ownRowOnly'  => [],
            'access'      => self::ACCESS_PUBLIC, // on the business's public pages
        ],
    ];

    /**
     * The sizes of a business-logo, by business_website.logo_shape. The browser makes a logo square when its width is
     * less than $logoWideRatio times its height (portrait ones too), else wide, and fits it into that size whole, the
     * rest left transparent; the upload must be exactly one of these
     * @var array<string, array{width: int, height: int}>
     */
    public array $logoShapes = [
        'S' => ['width' => 1000, 'height' => 1000],
        'W' => ['width' => 2000, 'height' => 1000],
    ];

    /** For the browser: width over height from which a logo is wide: √2, halfway between 1:1 and 2:1 on a log scale */
    public float $logoWideRatio = M_SQRT2;

    /** For the browser: the shortest side an original logo may have, so it is not blown up from a thumbnail */
    public int $logoMinSide = 200;
}
