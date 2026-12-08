<?php namespace Publipresse\Tiptap\Classes;

use Log;
use Imagick;
use Throwable;
use RuntimeException;
use Intervention\Image\ImageManager;
use Publipresse\Tiptap\Models\EditorSetting;

/**
 * ImageOptimizer prepares the images uploaded from the editor: they are
 * converted to WebP and reduced to the smallest size still covering their
 * zone. Proportions are kept, so the image can be cropped afterwards without
 * losing definition: a 5000×3000 photo uploaded in a 1600×900 zone becomes
 * 1600×960.
 */
class ImageOptimizer
{
    /**
     * @var array<int, string> CONVERTIBLE extensions. GIF (animations), SVG and AVIF are stored as uploaded.
     */
    public const CONVERTIBLE = ['jpg', 'jpeg', 'png', 'bmp', 'webp'];

    /**
     * @var int GD_MEMORY_CAP the memory limit is never raised above, in bytes
     */
    protected const GD_MEMORY_CAP = 1024 * 1024 * 1024;

    /**
     * @param int $quality WebP quality, from 1 to 100
     * @param int $fallbackWidth width of images uploaded in a zone setting no size, 0 keeps their size
     */
    public function __construct(public int $quality = 85, public int $fallbackWidth = 2000)
    {
    }

    /**
     * fromSettings returns the optimizer configured in the settings, or null
     * when uploaded images are stored as they are.
     */
    public static function fromSettings(): ?static
    {
        if (!EditorSetting::get('optimize_images', true)) {
            return null;
        }

        $quality = (int) EditorSetting::get('image_quality', 85);

        return new static(
            $quality >= 1 && $quality <= 100 ? $quality : 85,
            max(0, (int) EditorSetting::get('image_max_width', 2000))
        );
    }

    /**
     * optimize encodes an uploaded image for the media library. Returns null
     * when the original should be stored as it is: type not converted, image
     * already optimized, or an image the server cannot process.
     *
     * @param string $file local path of the uploaded image
     * @param string $extension extension of the uploaded image
     * @param int|null $width width of the zone, null when not constrained
     * @param int|null $height height of the zone, null when not constrained
     * @param bool $keepFormat only resize, when the upload replaces a file other content may link to
     * @return array{contents: string, extension: string, width: int, height: int}|null
     */
    public function optimize(string $file, string $extension, ?int $width, ?int $height, bool $keepFormat = false): ?array
    {
        $extension = strtolower($extension);

        if (!in_array($extension, self::CONVERTIBLE, true)) {
            return null;
        }

        $format = $keepFormat ? $extension : 'webp';

        try {
            $image = $this->manager($file)->read($file);
            [$maxWidth, $maxHeight] = $this->limits($width, $height);
            [$targetWidth, $targetHeight] = self::targetSize($image->width(), $image->height(), $maxWidth, $maxHeight);

            $isResized = $targetWidth !== $image->width() || $targetHeight !== $image->height();

            if (!$isResized && $format === $extension) {
                return null;
            }

            if ($isResized) {
                $image->resize($targetWidth, $targetHeight);
            }

            return [
                'contents' => (string) $image->encodeByExtension($format, quality: $this->quality),
                'extension' => $format,
                'width' => $targetWidth,
                'height' => $targetHeight,
            ];
        }
        catch (Throwable $e) {
            Log::warning('Tiptap could not optimize an uploaded image, it is stored as uploaded: '.$e->getMessage());

            return null;
        }
    }

    /**
     * limits returns the size an image must cover: the size of its zone, or
     * the fallback width when the zone sets none.
     *
     * @return array{0: int|null, 1: int|null}
     */
    public function limits(?int $width, ?int $height): array
    {
        if ($width || $height) {
            return [$width, $height];
        }

        return [$this->fallbackWidth ?: null, null];
    }

    /**
     * targetSize returns the smallest size covering the given width and
     * height while keeping the proportions of the image. Images are never
     * enlarged.
     *
     * @return array{0: int, 1: int}
     */
    public static function targetSize(int $width, int $height, ?int $maxWidth, ?int $maxHeight): array
    {
        $scales = array_filter([
            $maxWidth ? $maxWidth / $width : null,
            $maxHeight ? $maxHeight / $height : null,
        ]);

        $scale = $scales ? max($scales) : 1;

        if ($scale >= 1) {
            return [$width, $height];
        }

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    /**
     * convertedPath returns the media path of an image stored in another
     * format, numbered when the name is taken: photo.jpg becomes photo.webp.
     *
     * @param callable(string): bool $exists tells if a media path is taken
     */
    public static function convertedPath(string $path, string $extension, callable $exists): string
    {
        $folder = rtrim(str_replace('\\', '/', dirname($path)), '/');
        $base = $folder.'/'.pathinfo($path, PATHINFO_FILENAME);
        $candidate = $base.'.'.$extension;

        for ($index = 2; $candidate !== $path && $exists($candidate); $index++) {
            $candidate = $base.'-'.$index.'.'.$extension;
        }

        return $candidate;
    }

    /**
     * manager returns the image manager. Imagick is preferred: its memory is
     * not counted in PHP's limit, and a 50 megapixel photo takes 200 MB once
     * decoded. Metadata is stripped, removing the location of phone photos.
     */
    protected function manager(string $file): ImageManager
    {
        if (extension_loaded('imagick') && Imagick::queryFormats('WEBP')) {
            return ImageManager::imagick(strip: true);
        }

        $this->reserveMemory($file);

        return ImageManager::gd(strip: true);
    }

    /**
     * reserveMemory raises the memory limit so GD can decode the image, and
     * rotate it when needed, instead of stopping the request with a fatal error.
     *
     * @throws RuntimeException when the image is too large
     */
    protected function reserveMemory(string $file): void
    {
        $size = @getimagesize($file);
        $limit = self::bytes((string) ini_get('memory_limit'));

        if (!$size || $limit <= 0) {
            return;
        }

        $needed = memory_get_usage() + $size[0] * $size[1] * 10;

        if ($needed <= $limit) {
            return;
        }

        if ($needed > self::GD_MEMORY_CAP || @ini_set('memory_limit', (string) $needed) === false) {
            throw new RuntimeException(sprintf('Not enough memory to decode a %d×%d image.', $size[0], $size[1]));
        }
    }

    /**
     * bytes converts a php.ini size (128M, 1G) to bytes, -1 meaning unlimited.
     */
    protected static function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
