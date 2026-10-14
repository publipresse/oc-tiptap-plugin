<?php namespace Publipresse\Tiptap\Tests;

use PluginTestCase;
use Publipresse\Tiptap\Classes\MediaItem;

/**
 * MediaItemTest covers what a media zone stores: the bare media element, read
 * back from content written by this plugin or by Publipresse.FrontEditor.
 */
class MediaItemTest extends PluginTestCase
{
    //
    // Reading content
    //

    /**
     * testImageIsReadFromBareElement
     */
    public function testImageIsReadFromBareElement()
    {
        $item = MediaItem::fromMarkup('<img src="/storage/app/media/team/photo.jpg" alt="L&#039;équipe">');

        $this->assertSame(MediaItem::TYPE_IMAGE, $item->type);
        $this->assertSame('/storage/app/media/team/photo.jpg', $item->src);
        $this->assertSame("L'équipe", $item->alt);
    }

    /**
     * testWrappedFrontEditorImageIsRead finds the image TinyMCE wrapped in a
     * paragraph and converts its Twig source to a plain media URL.
     */
    public function testWrappedFrontEditorImageIsRead()
    {
        $markup = "<p><img src=\"{{ 'team/photo.jpg'|media|resize(500, 500, 'crop') }}\" width=\"500\" height=\"500\" data-filepath=\"team/photo.jpg\" loading=\"lazy\"></p>";

        $item = MediaItem::fromMarkup($markup);

        $this->assertSame(MediaItem::TYPE_IMAGE, $item->type);
        $this->assertSame('/storage/app/media/team/photo.jpg', $item->src);
    }

    /**
     * testVideoSourceElementIsRead
     */
    public function testVideoSourceElementIsRead()
    {
        $item = MediaItem::fromMarkup('<video controls><source src="/storage/app/media/clip.mp4" type="video/mp4"></video>');

        $this->assertSame(MediaItem::TYPE_VIDEO, $item->type);
        $this->assertSame('/storage/app/media/clip.mp4', $item->src);
    }

    /**
     * testIframeIsReadAsCanonicalEmbed
     */
    public function testIframeIsReadAsCanonicalEmbed()
    {
        $item = MediaItem::fromMarkup('<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ?autoplay=1" title="Clip"></iframe>');

        $this->assertSame(MediaItem::TYPE_EMBED, $item->type);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $item->src);
        $this->assertSame('Clip', $item->alt);
    }

    /**
     * testUnknownIframeAndEmptyContentAreIgnored
     */
    public function testUnknownIframeAndEmptyContentAreIgnored()
    {
        $this->assertNull(MediaItem::fromMarkup('<iframe src="https://evil.example/x"></iframe>'));
        $this->assertNull(MediaItem::fromMarkup('<p>Text only</p>'));
        $this->assertNull(MediaItem::fromMarkup('<img alt="no source">'));
        $this->assertNull(MediaItem::fromMarkup(null));
    }

    //
    // Saving
    //

    /**
     * testPayloadPathBecomesMediaUrl
     */
    public function testPayloadPathBecomesMediaUrl()
    {
        $item = MediaItem::fromPayload(['type' => 'image', 'path' => '/team/group photo.jpg', 'alt' => ' <b>Team</b> ']);

        $this->assertSame('/storage/app/media/team/group%20photo.jpg', $item->src);
        $this->assertSame('Team', $item->alt);
        $this->assertSame('<img src="/storage/app/media/team/group%20photo.jpg" alt="Team">', $item->toMarkup());
    }

    /**
     * testPayloadEmbedIsCanonicalised
     */
    public function testPayloadEmbedIsCanonicalised()
    {
        $item = MediaItem::fromPayload(['type' => 'embed', 'src' => 'https://youtu.be/dQw4w9WgXcQ']);

        $this->assertSame('<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"></iframe>', $item->toMarkup());
    }

    /**
     * testUnsafePayloadsAreRejected
     */
    public function testUnsafePayloadsAreRejected()
    {
        $this->assertNull(MediaItem::fromPayload(['type' => 'image', 'src' => 'javascript:alert(1)']));
        $this->assertNull(MediaItem::fromPayload(['type' => 'embed', 'src' => 'https://evil.example/player']));
        $this->assertNull(MediaItem::fromPayload(['type' => 'script', 'src' => '/x.js']));
        $this->assertNull(MediaItem::fromPayload([]));
    }

    /**
     * testAbsoluteUrlOfThisSiteIsStoredRelative
     */
    public function testAbsoluteUrlOfThisSiteIsStoredRelative()
    {
        $item = MediaItem::fromPayload(['type' => 'video', 'src' => url('/storage/app/media/clip.mp4')]);

        $this->assertSame('<video src="/storage/app/media/clip.mp4"></video>', $item->toMarkup());
    }

    /**
     * testToArrayExposesTheMediaPath used by the editor to reopen the file.
     */
    public function testToArrayExposesTheMediaPath()
    {
        $this->assertSame(
            ['type' => 'image', 'src' => '/storage/app/media/a%20b.jpg', 'alt' => '', 'path' => '/a b.jpg'],
            (new MediaItem('image', '/storage/app/media/a%20b.jpg', ''))->toArray()
        );

        $this->assertNull((new MediaItem('image', 'https://cdn.example/a.jpg'))->toArray()['path']);
    }
}
