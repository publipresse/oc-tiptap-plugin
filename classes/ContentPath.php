<?php namespace Publipresse\Tiptap\Classes;

use ApplicationException;

/**
 * ContentPath resolves the theme content file that stores an editable zone.
 *
 * Zones are stored per site as `{site code}/{file}`, the same convention as
 * Publipresse.FrontEditor, so content written by either plugin is shared and
 * the `tiptap:copy` command can duplicate a whole site. Shared zones drop the
 * site prefix and are read by every site.
 */
class ContentPath
{
    /**
     * @var string DEFAULT_EXTENSION appended when the file name has no content extension
     */
    public const DEFAULT_EXTENSION = 'htm';

    /**
     * @var array<int, string> EXTENSIONS that October content files accept as markup
     */
    public const EXTENSIONS = ['htm', 'html'];

    /**
     * resolve returns the content path for a zone file.
     *
     * @throws ApplicationException when the file name is empty or unsafe
     */
    public static function resolve(string $file, bool $shared, ?string $siteCode): string
    {
        $file = trim(str_replace('\\', '/', $file), " /");

        if ($file === '') {
            throw new ApplicationException(__('publipresse.tiptap::lang.zone.file_required'));
        }

        if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            $file .= '.'.self::DEFAULT_EXTENSION;
        }

        if (!$shared && $siteCode) {
            $file = $siteCode.'/'.$file;
        }

        return self::validate($file);
    }

    /**
     * validate rejects paths that could escape the theme content directory.
     *
     * @throws ApplicationException
     */
    public static function validate(string $path): string
    {
        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || !preg_match('/^[\w\-.]+$/u', $segment)) {
                throw new ApplicationException(__('publipresse.tiptap::lang.zone.invalid_file', ['name' => $path]));
            }
        }

        return $path;
    }
}
