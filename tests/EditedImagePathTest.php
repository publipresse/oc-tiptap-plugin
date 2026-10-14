<?php namespace Publipresse\Tiptap\Tests;

use PluginTestCase;
use Publipresse\Tiptap\Classes\EditedImagePath;

/**
 * EditedImagePathTest covers where an image retouched in the browser lands in
 * the media library.
 */
class EditedImagePathTest extends PluginTestCase
{
    /**
     * testCopyIsSavedNextToTheOriginal
     */
    public function testCopyIsSavedNextToTheOriginal()
    {
        $path = EditedImagePath::make('/team/Group Photo.JPG', 'jpg', false, '/', fn () => false);

        $this->assertMatchesRegularExpression('#^/team/group-photo-edit-\d{14}\.jpg$#', $path);
    }

    /**
     * testEditingACopyDoesNotChainSuffixes
     */
    public function testEditingACopyDoesNotChainSuffixes()
    {
        $path = EditedImagePath::make('/team/photo-edit-20260101120000.jpg', 'jpg', false, '/', fn () => false);

        $this->assertMatchesRegularExpression('#^/team/photo-edit-\d{14}\.jpg$#', $path);
    }

    /**
     * testTakenNamesGetANumber
     */
    public function testTakenNamesGetANumber()
    {
        $taken = [];
        $exists = function (string $path) use (&$taken) {
            if (count($taken) < 2) {
                $taken[] = $path;
                return true;
            }

            return false;
        };

        $path = EditedImagePath::make('/photo.png', 'png', false, '/', $exists);

        $this->assertMatchesRegularExpression('#^/photo-edit-\d{14}-3\.png$#', $path);
    }

    /**
     * testOverwriteReplacesTheOriginal
     */
    public function testOverwriteReplacesTheOriginal()
    {
        $this->assertSame('/team/photo.jpg', EditedImagePath::make('/team/photo.jpg', 'JPG', true, '/', fn () => true));
    }

    /**
     * testOverwriteFallsBackToCopyWhenTheFormatChanges
     */
    public function testOverwriteFallsBackToCopyWhenTheFormatChanges()
    {
        $path = EditedImagePath::make('/team/photo.png', 'jpg', true, '/', fn () => false);

        $this->assertMatchesRegularExpression('#^/team/photo-edit-\d{14}\.jpg$#', $path);
    }

    /**
     * testImagesOutsideTheLibraryGoToTheDefaultFolder
     */
    public function testImagesOutsideTheLibraryGoToTheDefaultFolder()
    {
        $path = EditedImagePath::make(null, 'webp', false, '/pages', fn () => false);

        $this->assertMatchesRegularExpression('#^/pages/image-edit-\d{14}\.webp$#', $path);
    }
}
