<?php namespace Publipresse\Tiptap\Classes;

use Str;
use Media\Classes\MediaLibrary;

/**
 * EditedImagePath chooses where an image edited in the browser is saved in
 * the media library: next to the original as a dated copy, or over it.
 */
class EditedImagePath
{
    /**
     * make returns the media library path of an edited image.
     *
     * @param string|null $source media path of the original image, null for images outside the library
     * @param string $extension extension of the edited image
     * @param bool $overwrite replace the original when its extension matches
     * @param string $fallbackFolder folder used for images outside the library
     * @param callable(string): bool|null $exists tells if a media path is taken, defaults to the media library
     */
    public static function make(?string $source, string $extension, bool $overwrite, string $fallbackFolder = '/', ?callable $exists = null): string
    {
        $exists ??= fn (string $path): bool => MediaLibrary::instance()->exists($path);
        $extension = strtolower($extension);

        if ($source && $overwrite && strtolower(pathinfo($source, PATHINFO_EXTENSION)) === $extension) {
            return $source;
        }

        $folder = $source ? dirname($source) : MediaLibrary::validatePath($fallbackFolder ?: '/');
        $folder = rtrim(str_replace('\\', '/', $folder), '/');

        $name = $source ? pathinfo($source, PATHINFO_FILENAME) : 'image';
        $name = preg_replace('/-edit-\d{14}(-\d+)?$/', '', $name);
        $name = Str::slug($name) ?: 'image';

        $base = $folder.'/'.$name.'-edit-'.date('YmdHis');
        $path = $base.'.'.$extension;

        for ($index = 2; $exists($path); $index++) {
            $path = $base.'-'.$index.'.'.$extension;
        }

        return $path;
    }
}
