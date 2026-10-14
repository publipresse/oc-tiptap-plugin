<?php namespace Publipresse\Tiptap\Classes;

use System\Classes\ResizeImages;

/**
 * ImageResizer turns an original image into the resized source and the
 * width/height attributes rendered for it, so the browser reserves the right
 * space before the image loads.
 */
class ImageResizer
{
    /**
     * resize returns the source and intrinsic size of an image rendered at the
     * requested size. Remote, missing and vector images keep their source.
     *
     * @param array{mode?: string, quality?: int, extension?: string} $options
     * @return array{src: string, width: int|null, height: int|null}
     */
    public static function resize(string $src, ?int $width, ?int $height, array $options = []): array
    {
        $src = MediaUrl::normalize($src);
        $file = MediaUrl::localFile($src);
        $mode = $options['mode'] ?? 'auto';

        [$originalWidth, $originalHeight] = self::originalSize($file);
        [$targetWidth, $targetHeight] = self::targetSize($width, $height, $originalWidth, $originalHeight, $mode);

        $isResizable = $file && ($width || $height) && !preg_match('/\.svgz?$/i', $file);

        return [
            // The resizer probes strings with file_exists(), give it the absolute
            // path: a site-relative URL is read as a path from the server root,
            // which open_basedir forbids
            'src' => $isResizable ? ResizeImages::resize($file, $width, $height, $options) : $src,
            'width' => $targetWidth,
            'height' => $targetHeight,
        ];
    }

    /**
     * targetSize computes the size of the resized image for a resizer mode.
     *
     * @return array{0: int|null, 1: int|null}
     */
    public static function targetSize(?int $width, ?int $height, ?int $originalWidth, ?int $originalHeight, string $mode): array
    {
        if (!$originalWidth || !$originalHeight) {
            return [$width, $height];
        }

        if (!$width && !$height) {
            return [$originalWidth, $originalHeight];
        }

        $ratio = $originalWidth / $originalHeight;

        if ($width && $height && in_array($mode, ['crop', 'exact', 'cover'], true)) {
            return [$width, $height];
        }

        if ($width && !$height) {
            return [$width, (int) round($width / $ratio)];
        }

        if ($height && !$width) {
            return [(int) round($height * $ratio), $height];
        }

        return match ($mode) {
            'portrait' => [(int) round($height * $ratio), $height],
            'landscape' => [$width, (int) round($width / $ratio)],
            default => min($width / $originalWidth, $height / $originalHeight) === $width / $originalWidth
                ? [$width, (int) round($width / $ratio)]
                : [(int) round($height * $ratio), $height],
        };
    }

    /**
     * originalSize reads the size of a local image file.
     *
     * @return array{0: int|null, 1: int|null}
     */
    protected static function originalSize(?string $file): array
    {
        $size = $file ? @getimagesize($file) : false;

        return $size ? [(int) $size[0], (int) $size[1]] : [null, null];
    }
}
