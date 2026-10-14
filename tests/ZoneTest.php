<?php namespace Publipresse\Tiptap\Tests;

use PluginTestCase;
use Publipresse\Tiptap\Classes\Zone;
use Publipresse\Tiptap\Classes\MediaItem;

/**
 * ZoneTest covers how the properties of a component call are read, including
 * the property names of Publipresse.FrontEditor that must keep working when a
 * layout swaps the TinyMCE component for this one.
 */
class ZoneTest extends PluginTestCase
{
    //
    // Modes
    //

    /**
     * testModeDefaultsToNormal
     */
    public function testModeDefaultsToNormal()
    {
        $zone = new Zone(['file' => 'home/intro']);

        $this->assertSame(Zone::MODE_NORMAL, $zone->mode());
        $this->assertFalse($zone->isMedia());
        $this->assertFalse($zone->hasExplicitMode());
    }

    /**
     * testExplicitModeIsUsed
     */
    public function testExplicitModeIsUsed()
    {
        $this->assertSame(Zone::MODE_SIMPLE, (new Zone(['mode' => 'simple']))->mode());
        $this->assertSame(Zone::MODE_IMAGE, (new Zone(['mode' => 'IMAGE']))->mode());
        $this->assertTrue((new Zone(['mode' => 'video']))->isMedia());
    }

    /**
     * testFrontEditorMediaPropertySelectsMediaModes
     */
    public function testFrontEditorMediaPropertySelectsMediaModes()
    {
        $this->assertSame(Zone::MODE_IMAGE, (new Zone(['media' => 'image']))->mode());
        $this->assertSame(Zone::MODE_VIDEO, (new Zone(['media' => 'video']))->mode());
        $this->assertSame(Zone::MODE_MEDIA, (new Zone(['media' => true]))->mode());
        $this->assertSame(Zone::MODE_NORMAL, (new Zone(['media' => 'false']))->mode());
    }

    /**
     * testFrontEditorResizeModeIsReadFromMode keeps `mode="crop"` working: in
     * FrontEditor that property held the resize mode of media blocks.
     */
    public function testFrontEditorResizeModeIsReadFromMode()
    {
        $zone = new Zone(['media' => 'image', 'mode' => 'fit', 'width' => 400, 'height' => 300]);

        $this->assertSame(Zone::MODE_IMAGE, $zone->mode());
        $this->assertSame('fit', $zone->resizeMode());
    }

    /**
     * testResizeModeDefaultsToCropWhenBothDimensionsAreSet
     */
    public function testResizeModeDefaultsToCropWhenBothDimensionsAreSet()
    {
        $this->assertSame('crop', (new Zone(['width' => 400, 'height' => 300]))->resizeMode());
        $this->assertSame('auto', (new Zone(['width' => 400]))->resizeMode());
        $this->assertSame('exact', (new Zone(['width' => 400, 'height' => 300, 'resize' => 'exact']))->resizeMode());
    }

    /**
     * testZeroDimensionsMeanUnconstrained matches FrontEditor, where 0 meant "no resize".
     */
    public function testZeroDimensionsMeanUnconstrained()
    {
        $zone = new Zone(['width' => 0, 'height' => '0']);

        $this->assertNull($zone->width());
        $this->assertNull($zone->height());
    }

    /**
     * testResizeOptionsKeepValidQualityAndFormat
     */
    public function testResizeOptionsKeepValidQualityAndFormat()
    {
        $this->assertSame(
            ['mode' => 'crop', 'quality' => 80, 'extension' => 'webp'],
            (new Zone(['width' => 10, 'height' => 10, 'quality' => 80, 'format' => 'webp']))->resizeOptions()
        );

        $this->assertSame(
            ['mode' => 'auto'],
            (new Zone(['quality' => 150, 'format' => 'bmp']))->resizeOptions()
        );
    }

    /**
     * testAcceptedMediaTypesFollowTheMode
     */
    public function testAcceptedMediaTypesFollowTheMode()
    {
        $image = new Zone(['mode' => 'image']);
        $video = new Zone(['mode' => 'video']);
        $media = new Zone(['mode' => 'media']);

        $this->assertTrue($image->accepts(MediaItem::TYPE_IMAGE));
        $this->assertFalse($image->accepts(MediaItem::TYPE_EMBED));
        $this->assertTrue($video->accepts(MediaItem::TYPE_EMBED));
        $this->assertFalse($video->accepts(MediaItem::TYPE_IMAGE));
        $this->assertTrue($media->accepts(MediaItem::TYPE_VIDEO));
        $this->assertFalse((new Zone([]))->accepts(MediaItem::TYPE_IMAGE));
    }

    //
    // Presets
    //

    /**
     * testPresetFillsOptionsTheCallDoesNotSet
     */
    public function testPresetFillsOptionsTheCallDoesNotSet()
    {
        $zone = (new Zone(['file' => 'x', 'placeholder' => 'Mine']))->withPreset([
            'code' => 'title',
            'mode' => 'simple',
            'toolbar' => 'bold',
            'styles' => 'headings',
            'placeholder' => 'Theirs',
        ]);

        $this->assertSame(Zone::MODE_SIMPLE, $zone->mode());
        $this->assertSame(['bold'], $zone->toolbar());
        $this->assertSame('headings', $zone->get('styles'));
        $this->assertSame('Mine', $zone->get('placeholder'));
        $this->assertSame('title', $zone->get('preset'));
    }

    /**
     * testExplicitModeWinsOverPresetMode
     */
    public function testExplicitModeWinsOverPresetMode()
    {
        $zone = (new Zone(['mode' => 'normal']))->withPreset(['code' => 'simple', 'mode' => 'simple', 'toolbar' => 'bold']);

        $this->assertSame(Zone::MODE_NORMAL, $zone->mode());
    }

    /**
     * testPresetModeKeepsFrontEditorResizeMode
     */
    public function testPresetModeKeepsFrontEditorResizeMode()
    {
        $zone = (new Zone(['mode' => 'crop']))->withPreset(['code' => 'full', 'mode' => 'normal', 'toolbar' => 'bold']);

        $this->assertSame(Zone::MODE_NORMAL, $zone->mode());
        $this->assertSame('crop', $zone->resizeMode());
    }

    /**
     * testSingleWordToolbarNamesAPreset as FrontEditor allowed `toolbar="full"`.
     */
    public function testSingleWordToolbarNamesAPreset()
    {
        $zone = new Zone(['toolbar' => 'full']);
        $this->assertSame(['full', true], $zone->presetCode());

        $zone = $zone->withPreset(['code' => 'full', 'mode' => 'normal', 'toolbar' => 'bold | italic'], true);
        $this->assertSame(['bold', '|', 'italic'], $zone->toolbar());
    }

    /**
     * testPresetPropertyWinsOverToolbar
     */
    public function testPresetPropertyWinsOverToolbar()
    {
        $this->assertSame(['basic', false], (new Zone(['preset' => 'basic', 'toolbar' => 'full']))->presetCode());
        $this->assertNull((new Zone(['toolbar' => 'bold italic']))->presetCode());
    }

    /**
     * testEmptyToolbarIsKept so a preset can offer plain text editing.
     */
    public function testEmptyToolbarIsKept()
    {
        $zone = (new Zone([]))->withPreset(['code' => 'title', 'mode' => 'simple', 'toolbar' => '']);

        $this->assertSame([], $zone->toolbar());
    }

    /**
     * testToolbarDefaultsDependOnMode
     */
    public function testToolbarDefaultsDependOnMode()
    {
        $this->assertSame(['bold', 'italic', 'link'], (new Zone(['mode' => 'simple']))->toolbar());
        $this->assertContains('image', (new Zone([]))->toolbar());
    }

    //
    // Attributes
    //

    /**
     * testExtraPropertiesBecomeDataAttributes
     */
    public function testExtraPropertiesBecomeDataAttributes()
    {
        $zone = new Zone([
            'file' => 'x',
            'class' => 'lead',
            'animation' => 'fade',
            'Delay' => 200,
            'flag' => true,
            'bad name!' => 'y',
            'empty' => '',
            'list' => ['a'],
        ]);

        $this->assertSame([
            'data-animation' => 'fade',
            'data-delay' => '200',
            'data-flag' => 'true',
            'data-badname' => 'y',
        ], $zone->extraAttributes());
    }

    /**
     * testTagFallsBackToDivWhenInvalid
     */
    public function testTagFallsBackToDivWhenInvalid()
    {
        $this->assertSame('h1', (new Zone(['tag' => 'H1']))->tag());
        $this->assertSame('div', (new Zone(['tag' => 'div onclick=x']))->tag());
        $this->assertSame('div', (new Zone([]))->tag());
    }

    /**
     * testBooleanPropertiesAcceptTwigStrings
     */
    public function testBooleanPropertiesAcceptTwigStrings()
    {
        $zone = new Zone(['a' => 'false', 'b' => '1', 'c' => true, 'd' => 'no']);

        $this->assertFalse($zone->bool('a'));
        $this->assertTrue($zone->bool('b'));
        $this->assertTrue($zone->bool('c'));
        $this->assertFalse($zone->bool('d'));
        $this->assertNull($zone->bool('missing'));
        $this->assertTrue($zone->bool('missing', true));
    }
}
