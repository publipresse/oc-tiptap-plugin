<?php namespace Publipresse\Tiptap\Tests;

use File;
use PluginTestCase;
use Publipresse\Tiptap\Classes\Zone;
use Publipresse\Tiptap\Classes\MediaItem;
use Publipresse\Tiptap\Classes\ImageResizer;
use Publipresse\Tiptap\Classes\ZoneRenderer;

/**
 * ZoneRendererTest covers the HTML visitors receive. Media zones must output
 * the media element alone, sized by the component call.
 */
class ZoneRendererTest extends PluginTestCase
{
    /**
     * @var string folder of the test images, inside the media library
     */
    protected string $folder;

    /**
     * setUp creates a 400×200 JPEG in the media library.
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('app/media/tiptap-tests');
        File::ensureDirectoryExists($this->folder);

        $image = imagecreatetruecolor(400, 200);
        imagejpeg($image, $this->folder.'/photo.jpg');
        imagedestroy($image);
    }

    /**
     * tearDown removes the test images.
     */
    public function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    //
    // Images
    //

    /**
     * testImageIsRenderedWithoutWrapper
     */
    public function testImageIsRenderedWithoutWrapper()
    {
        $zone = new Zone(['mode' => 'image', 'width' => 300, 'height' => 300, 'class' => 'cover', 'parallax' => 'slow']);
        $item = new MediaItem('image', '/storage/app/media/tiptap-tests/photo.jpg', 'A "photo"');

        $html = (new ZoneRenderer)->renderMedia($zone, $item);

        $this->assertMatchesRegularExpression('#^<img src="[^"]*/resize/[^"]+" width="300" height="300" alt="A &quot;photo&quot;" loading="lazy" class="cover" data-parallax="slow">$#', $html);
    }

    /**
     * testImageWithoutDimensionsKeepsOriginal and announces its intrinsic size.
     */
    public function testImageWithoutDimensionsKeepsOriginal()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'image', 'loading' => 'eager', 'fetchpriority' => 'high']),
            new MediaItem('image', '/storage/app/media/tiptap-tests/photo.jpg', '')
        );

        $this->assertSame('<img src="/storage/app/media/tiptap-tests/photo.jpg" width="400" height="200" alt="" loading="eager" fetchpriority="high">', $html);
    }

    /**
     * testAltPropertyIsTheFallbackOfAnEmptyAlt
     */
    public function testAltPropertyIsTheFallbackOfAnEmptyAlt()
    {
        $zone = new Zone(['mode' => 'image', 'alt' => 'Default text']);

        $this->assertStringContainsString('alt="Default text"', (new ZoneRenderer)->renderMedia($zone, new MediaItem('image', '/storage/app/media/tiptap-tests/photo.jpg', '')));
        $this->assertStringContainsString('alt="Edited"', (new ZoneRenderer)->renderMedia($zone, new MediaItem('image', '/storage/app/media/tiptap-tests/photo.jpg', 'Edited')));
    }

    /**
     * testWidthOnlyKeepsTheImageRatio
     */
    public function testWidthOnlyKeepsTheImageRatio()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'image', 'width' => 100]),
            new MediaItem('image', '/storage/app/media/tiptap-tests/photo.jpg', '')
        );

        $this->assertStringContainsString('width="100" height="50"', $html);
    }

    /**
     * testTargetSizeFollowsResizeMode
     */
    public function testTargetSizeFollowsResizeMode()
    {
        $this->assertSame([300, 300], ImageResizer::targetSize(300, 300, 400, 200, 'crop'));
        $this->assertSame([300, 150], ImageResizer::targetSize(300, 300, 400, 200, 'auto'));
        $this->assertSame([200, 100], ImageResizer::targetSize(300, 100, 400, 200, 'fit'));
        $this->assertSame([600, 300], ImageResizer::targetSize(300, 300, 400, 200, 'portrait'));
        $this->assertSame([300, null], ImageResizer::targetSize(300, null, null, null, 'auto'));
    }

    /**
     * testMissingImageKeepsItsSource instead of producing a broken resizer URL.
     */
    public function testMissingImageKeepsItsSource()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'image', 'width' => 300, 'height' => 300]),
            new MediaItem('image', '/storage/app/media/tiptap-tests/missing.jpg', '')
        );

        $this->assertStringStartsWith('<img src="/storage/app/media/tiptap-tests/missing.jpg" width="300" height="300"', $html);
    }

    //
    // Empty zones
    //

    /**
     * testEmptyZoneRendersNothingForVisitors
     */
    public function testEmptyZoneRendersNothingForVisitors()
    {
        $this->assertSame('', (new ZoneRenderer)->renderMedia(new Zone(['mode' => 'image']), null));
    }

    /**
     * testEmptyZoneRendersSizedPlaceholderForEditors
     */
    public function testEmptyZoneRendersSizedPlaceholderForEditors()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'image', 'width' => 800, 'height' => 600, 'class' => 'hero']),
            null,
            ['data-tiptap' => '{}']
        );

        $this->assertStringStartsWith('<img src="data:image/svg+xml,', $html);
        $this->assertStringContainsString('width="800" height="600" alt="" class="hero" data-tiptap="{}"', $html);
    }

    /**
     * testMediaOfAnotherTypeIsNotRendered
     */
    public function testMediaOfAnotherTypeIsNotRendered()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'image']),
            new MediaItem('embed', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        );

        $this->assertSame('', $html);
    }

    //
    // Videos
    //

    /**
     * testAutoplayVideoIsMutedAndInline as browsers block autoplay otherwise.
     */
    public function testAutoplayVideoIsMutedAndInline()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'video', 'autoplay' => true, 'loop' => true, 'class' => 'bg']),
            new MediaItem('video', '/storage/app/media/clip.mp4')
        );

        $this->assertSame('<video src="/storage/app/media/clip.mp4" autoplay muted loop playsinline preload="metadata" class="bg"></video>', $html);
    }

    /**
     * testVideoHasControlsByDefault
     */
    public function testVideoHasControlsByDefault()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'video', 'width' => 640, 'height' => 360, 'poster' => 'posters/clip.jpg']),
            new MediaItem('video', '/storage/app/media/clip.mp4', 'Our clip')
        );

        $this->assertSame('<video src="/storage/app/media/clip.mp4" width="640" height="360" poster="/storage/app/media/posters/clip.jpg" title="Our clip" controls preload="metadata"></video>', $html);
    }

    /**
     * testEmbedIsRenderedAsPlayer
     */
    public function testEmbedIsRenderedAsPlayer()
    {
        $html = (new ZoneRenderer)->renderMedia(
            new Zone(['mode' => 'video', 'width' => 640, 'height' => 360]),
            new MediaItem('embed', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        );

        $this->assertSame(
            '<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?playsinline=1&amp;rel=0" width="640" height="360" title="'.e(__('publipresse.tiptap::lang.zone.video')).'" loading="lazy" allow="autoplay; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>',
            $html
        );
    }

    //
    // Text
    //

    /**
     * testTextZoneIsWrappedInItsTag
     */
    public function testTextZoneIsWrappedInItsTag()
    {
        $html = (new ZoneRenderer)->renderText(new Zone(['tag' => 'h1', 'class' => 'title', 'reveal' => 'up']), 'Hello <em>you</em>');

        $this->assertSame('<h1 class="title" data-reveal="up">Hello <em>you</em></h1>', $html);
    }

    /**
     * testTextImagesAreNormalized converts FrontEditor sources and adds the
     * size and loading attributes, leaving the rest of the markup untouched.
     */
    public function testTextImagesAreNormalized()
    {
        $html = "<p>{company_name}&nbsp;:</p>\n<img src=\"{{ 'tiptap-tests/photo.jpg'|media|resize(500, 500, 'crop') }}\" data-filepath=\"tiptap-tests/photo.jpg\" alt=\"\">";

        $result = (new ZoneRenderer)->processImages(new Zone([]), $html);

        $this->assertSame("<p>{company_name}&nbsp;:</p>\n<img src=\"/storage/app/media/tiptap-tests/photo.jpg\" alt=\"\" width=\"400\" height=\"200\" loading=\"lazy\">", $result);
    }

    /**
     * testLegacySourcesAreConvertedForTheEditor so the sanitizer keeps them on save.
     */
    public function testLegacySourcesAreConvertedForTheEditor()
    {
        $html = "<p>Text {company_name}</p><p><img src=\"{{ 'team/a b.jpg'|media|resize(500, 500, 'crop') }}\" data-filepath=\"team/a b.jpg\" width=\"500\"></p>";

        $this->assertSame(
            '<p>Text {company_name}</p><p><img src="/storage/app/media/team/a%20b.jpg" width="500"></p>',
            (new ZoneRenderer)->normalizeLegacySources($html)
        );
    }

    /**
     * testTextImagesKeepTheSizeChosenInTheEditor
     */
    public function testTextImagesKeepTheSizeChosenInTheEditor()
    {
        $result = (new ZoneRenderer)->processImages(
            new Zone([]),
            '<img src="/storage/app/media/tiptap-tests/photo.jpg" width="120" loading="eager">'
        );

        $this->assertSame('<img src="/storage/app/media/tiptap-tests/photo.jpg" width="120" loading="eager">', $result);
    }
}
