<?php namespace Publipresse\Tiptap\Tests;

use File;
use PluginTestCase;
use Publipresse\Tiptap\Classes\ImageOptimizer;
use Publipresse\Tiptap\Models\EditorSetting;

/**
 * ImageOptimizerTest covers the conversion to WebP and the reduction of the
 * images uploaded from the editor.
 */
class ImageOptimizerTest extends PluginTestCase
{
    /**
     * @var string folder holding the images written by a test
     */
    protected string $folder;

    /**
     * setUp creates the image folder.
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->folder = temp_path('tiptap-tests/images-'.uniqid());
        File::ensureDirectoryExists($this->folder);
    }

    /**
     * tearDown removes the image folder and forgets the settings, cached statically.
     */
    public function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        EditorSetting::clearInternalCache();

        parent::tearDown();
    }

    //
    // Sizes
    //

    /**
     * testTargetSizeCoversTheZoneKeepingProportions
     */
    public function testTargetSizeCoversTheZoneKeepingProportions()
    {
        $this->assertSame([1600, 960], ImageOptimizer::targetSize(5000, 3000, 1600, 900));
        $this->assertSame([1600, 1200], ImageOptimizer::targetSize(4032, 3024, 1600, 900));
        $this->assertSame([900, 1600], ImageOptimizer::targetSize(3000, 5333, 900, 900));
    }

    /**
     * testTargetSizeWithOneDimension
     */
    public function testTargetSizeWithOneDimension()
    {
        $this->assertSame([2000, 1500], ImageOptimizer::targetSize(4000, 3000, 2000, null));
        $this->assertSame([400, 300], ImageOptimizer::targetSize(4000, 3000, null, 300));
    }

    /**
     * testTargetSizeNeverEnlarges
     */
    public function testTargetSizeNeverEnlarges()
    {
        $this->assertSame([800, 600], ImageOptimizer::targetSize(800, 600, 1600, 900));
        $this->assertSame([1600, 600], ImageOptimizer::targetSize(1600, 600, 1600, 900));
        $this->assertSame([800, 600], ImageOptimizer::targetSize(800, 600, null, null));
    }

    /**
     * testLimitsFallBackToTheMaximumWidth when the zone sets no size.
     */
    public function testLimitsFallBackToTheMaximumWidth()
    {
        $optimizer = new ImageOptimizer(85, 2000);

        $this->assertSame([2000, null], $optimizer->limits(null, null));
        $this->assertSame([null, 500], $optimizer->limits(null, 500));
        $this->assertSame([null, null], (new ImageOptimizer(85, 0))->limits(null, null));
    }

    //
    // Encoding
    //

    /**
     * testLargeJpegIsConvertedAndReduced
     */
    public function testLargeJpegIsConvertedAndReduced()
    {
        $file = $this->makeImage('photo.jpg', 3000, 2000);

        $result = (new ImageOptimizer)->optimize($file, 'JPG', 1200, 600);

        $this->assertSame('webp', $result['extension']);
        $this->assertImage($result['contents'], 'image/webp', 1200, 800);
    }

    /**
     * testSmallJpegIsConvertedAtItsSize
     */
    public function testSmallJpegIsConvertedAtItsSize()
    {
        $file = $this->makeImage('photo.jpg', 600, 400);

        $result = (new ImageOptimizer)->optimize($file, 'jpg', 1200, 600);

        $this->assertImage($result['contents'], 'image/webp', 600, 400);
    }

    /**
     * testZoneWithoutSizeUsesTheMaximumWidth
     */
    public function testZoneWithoutSizeUsesTheMaximumWidth()
    {
        $file = $this->makeImage('photo.png', 3000, 1500);

        $result = (new ImageOptimizer(85, 2000))->optimize($file, 'png', null, null);

        $this->assertImage($result['contents'], 'image/webp', 2000, 1000);
    }

    /**
     * testOptimizedWebpIsKept as uploaded, re-encoding would only lose quality.
     */
    public function testOptimizedWebpIsKept()
    {
        $file = $this->makeImage('photo.webp', 800, 600);

        $this->assertNull((new ImageOptimizer)->optimize($file, 'webp', 1600, 900));
    }

    /**
     * testLargeWebpIsReduced
     */
    public function testLargeWebpIsReduced()
    {
        $file = $this->makeImage('photo.webp', 3200, 1800);

        $result = (new ImageOptimizer)->optimize($file, 'webp', 1600, 900);

        $this->assertImage($result['contents'], 'image/webp', 1600, 900);
    }

    /**
     * testKeepFormatOnlyResizes
     */
    public function testKeepFormatOnlyResizes()
    {
        $file = $this->makeImage('logo.png', 2000, 1000);

        $result = (new ImageOptimizer)->optimize($file, 'png', 500, null, true);

        $this->assertSame('png', $result['extension']);
        $this->assertImage($result['contents'], 'image/png', 500, 250);
        $this->assertNull((new ImageOptimizer)->optimize($this->makeImage('small.jpg', 400, 200), 'jpg', 500, null, true));
    }

    /**
     * testUnsupportedTypesAreKept: GIF animations, vectors.
     */
    public function testUnsupportedTypesAreKept()
    {
        $file = $this->makeImage('anim.gif', 3000, 2000);

        $this->assertNull((new ImageOptimizer)->optimize($file, 'gif', 300, 200));
        $this->assertNull((new ImageOptimizer)->optimize($file, 'svg', 300, 200));
    }

    /**
     * testTransparencyIsKept
     */
    public function testTransparencyIsKept()
    {
        $image = imagecreatetruecolor(400, 200);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagepng($image, $file = $this->folder.'/transparent.png');

        $result = (new ImageOptimizer)->optimize($file, 'png', 200, null);
        $decoded = imagecreatefromstring($result['contents']);

        $this->assertSame(127, imagecolorsforindex($decoded, imagecolorat($decoded, 10, 10))['alpha']);
    }

    /**
     * testExifOrientationIsApplied so portrait phone photos stay upright.
     */
    public function testExifOrientationIsApplied()
    {
        $jpeg = file_get_contents($this->makeImage('landscape.jpg', 400, 200));
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        file_put_contents($file = $this->folder.'/rotated.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));

        $result = (new ImageOptimizer)->optimize($file, 'jpg', 100, null);

        $this->assertImage($result['contents'], 'image/webp', 100, 200);
    }

    /**
     * testUnreadableImageIsKept
     */
    public function testUnreadableImageIsKept()
    {
        file_put_contents($file = $this->folder.'/broken.jpg', 'not an image');

        $this->assertNull((new ImageOptimizer)->optimize($file, 'jpg', 100, null));
    }

    //
    // Paths and settings
    //

    /**
     * testConvertedPathChangesTheExtension
     */
    public function testConvertedPathChangesTheExtension()
    {
        $this->assertSame('/team/photo.webp', ImageOptimizer::convertedPath('/team/photo.jpg', 'webp', fn () => false));
        $this->assertSame('/photo.webp', ImageOptimizer::convertedPath('/photo.jpg', 'webp', fn () => false));
    }

    /**
     * testConvertedPathNumbersTakenNames
     */
    public function testConvertedPathNumbersTakenNames()
    {
        $taken = ['/team/photo.webp', '/team/photo-2.webp'];

        $this->assertSame('/team/photo-3.webp', ImageOptimizer::convertedPath('/team/photo.jpg', 'webp', fn ($path) => in_array($path, $taken, true)));
    }

    /**
     * testConvertedPathKeepsAFileResizedInPlace
     */
    public function testConvertedPathKeepsAFileResizedInPlace()
    {
        $this->assertSame('/team/photo.webp', ImageOptimizer::convertedPath('/team/photo.webp', 'webp', fn () => true));
    }

    /**
     * testSettings
     */
    public function testSettings()
    {
        $optimizer = ImageOptimizer::fromSettings();
        $this->assertSame(85, $optimizer->quality);
        $this->assertSame(2000, $optimizer->fallbackWidth);

        EditorSetting::set(['optimize_images' => true, 'image_quality' => 70, 'image_max_width' => 1280]);
        $optimizer = ImageOptimizer::fromSettings();
        $this->assertSame(70, $optimizer->quality);
        $this->assertSame(1280, $optimizer->fallbackWidth);

        EditorSetting::set(['image_quality' => '', 'image_max_width' => '']);
        $optimizer = ImageOptimizer::fromSettings();
        $this->assertSame(85, $optimizer->quality);
        $this->assertSame(0, $optimizer->fallbackWidth);

        EditorSetting::set('optimize_images', false);
        $this->assertNull(ImageOptimizer::fromSettings());
    }

    //
    // Helpers
    //

    /**
     * makeImage writes an image of the given size, its type following the extension.
     */
    protected function makeImage(string $name, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 60, 40));
        $file = $this->folder.'/'.$name;

        match (pathinfo($name, PATHINFO_EXTENSION)) {
            'png' => imagepng($image, $file),
            'webp' => imagewebp($image, $file),
            'gif' => imagegif($image, $file),
            default => imagejpeg($image, $file),
        };

        return $file;
    }

    /**
     * assertImage checks the type and size of encoded image contents.
     */
    protected function assertImage(string $contents, string $mime, int $width, int $height): void
    {
        $size = getimagesizefromstring($contents);

        $this->assertSame($mime, $size['mime']);
        $this->assertSame([$width, $height], [$size[0], $size[1]]);
    }
}
