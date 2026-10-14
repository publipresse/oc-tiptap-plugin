<?php namespace Publipresse\Tiptap\Classes;

use Url;
use Throwable;
use Media\Classes\MediaLibrary;

/**
 * MediaUrl converts between media library paths and the URLs stored in content.
 *
 * Content stores site-relative URLs (/storage/app/media/...) so a site can be
 * moved between domains without rewriting its content files.
 */
class MediaUrl
{
    /**
     * @var string LEGACY_TWIG matches the `{{ 'path'|media|resize(...) }}` sources written by Publipresse.FrontEditor
     */
    protected const LEGACY_TWIG = '/^\s*\{\{\s*([\'"])(.+?)\1\s*\|\s*media\b.*\}\}\s*$/s';

    /**
     * normalize returns a usable URL for an image or video source found in content.
     */
    public static function normalize(?string $src): string
    {
        $src = trim((string) $src);

        if (preg_match(self::LEGACY_TWIG, $src, $match)) {
            $src = MediaLibrary::url('/'.ltrim($match[2], '/'));
        }

        return self::relative($src);
    }

    /**
     * fromPath returns the stored URL of a media library path.
     */
    public static function fromPath(string $path): string
    {
        return self::relative(MediaLibrary::url(MediaLibrary::validatePath($path)));
    }

    /**
     * relative strips the scheme and host of URLs pointing to this application.
     */
    public static function relative(string $url): string
    {
        $base = rtrim(Url::to('/'), '/');

        if ($base !== '' && str_starts_with($url, $base.'/')) {
            return substr($url, strlen($base));
        }

        return $url;
    }

    /**
     * toPath returns the media library path of a media URL, or null when the
     * URL does not belong to the media library.
     */
    public static function toPath(?string $url): ?string
    {
        $url = self::normalize($url);
        $prefix = self::relative(rtrim(MediaLibrary::url('/'), '/'));

        if ($url === '' || !str_starts_with($url, $prefix.'/')) {
            return null;
        }

        $path = rawurldecode(strtok(substr($url, strlen($prefix)), '?#'));

        try {
            return MediaLibrary::validatePath($path);
        }
        catch (Throwable $e) {
            return null;
        }
    }

    /**
     * localFile returns the absolute path of a site-relative URL served from
     * the application directory, or null for remote or missing files.
     */
    public static function localFile(string $url): ?string
    {
        $url = self::relative($url);

        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        $relativePath = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $basePath = realpath(base_path());
        $file = realpath($basePath.$relativePath);

        if (!$file || !str_starts_with($file, $basePath.DIRECTORY_SEPARATOR) || !is_file($file)) {
            return null;
        }

        return $file;
    }
}
