<?php namespace Publipresse\Tiptap\Tests;

use PluginTestCase;
use Publipresse\Tiptap\Classes\VideoEmbed;

/**
 * VideoEmbedTest covers the video links an editor may paste. The JavaScript
 * preview in assets/src/media/video.js follows the same rules.
 */
class VideoEmbedTest extends PluginTestCase
{
    /**
     * testYoutubeLinksAreRecognised
     *
     * @dataProvider youtubeLinks
     */
    public function testYoutubeLinksAreRecognised(string $url)
    {
        $embed = VideoEmbed::parse($url);

        $this->assertNotNull($embed);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $embed->url());
    }

    /**
     * youtubeLinks
     *
     * @return array<string, array{0: string}>
     */
    public function youtubeLinks(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            'watch with params' => ['https://www.youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=10'],
            'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc'],
            'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ'],
            'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ'],
            'nocookie' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1'],
            'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ'],
        ];
    }

    /**
     * testVimeoPrivacyHashIsKept so unlisted videos still play.
     */
    public function testVimeoPrivacyHashIsKept()
    {
        $this->assertSame('https://player.vimeo.com/video/76979871', VideoEmbed::parse('https://vimeo.com/76979871')->url());
        $this->assertSame('https://player.vimeo.com/video/76979871?h=8272103f6e', VideoEmbed::parse('https://vimeo.com/76979871/8272103f6e')->url());
        $this->assertSame('https://player.vimeo.com/video/76979871?h=8272103f6e', VideoEmbed::parse('https://player.vimeo.com/video/76979871?h=8272103f6e&badge=0')->url());
    }

    /**
     * testDailymotionLinksAreRecognised
     */
    public function testDailymotionLinksAreRecognised()
    {
        $this->assertSame('https://www.dailymotion.com/embed/video/x8abc12', VideoEmbed::parse('https://www.dailymotion.com/video/x8abc12')->url());
        $this->assertSame('https://www.dailymotion.com/embed/video/x8abc12', VideoEmbed::parse('https://dai.ly/x8abc12')->url());
    }

    /**
     * testOtherLinksAreRejected
     */
    public function testOtherLinksAreRejected()
    {
        $this->assertNull(VideoEmbed::parse('https://example.com/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(VideoEmbed::parse('javascript:alert(1)'));
        $this->assertNull(VideoEmbed::parse(''));
    }

    /**
     * testYoutubeLoopNeedsThePlaylistParameter
     */
    public function testYoutubeLoopNeedsThePlaylistParameter()
    {
        $url = VideoEmbed::parse('https://youtu.be/dQw4w9WgXcQ')->playerUrl(true, true, true, false);

        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&mute=1&loop=1&playlist=dQw4w9WgXcQ&controls=0&playsinline=1&rel=0',
            $url
        );
    }

    /**
     * testVimeoPlayerOptions
     */
    public function testVimeoPlayerOptions()
    {
        $url = VideoEmbed::parse('https://vimeo.com/76979871/8272103f6e')->playerUrl(true, true, false, true);

        $this->assertSame('https://player.vimeo.com/video/76979871?h=8272103f6e&autoplay=1&muted=1&dnt=1', $url);
    }
}
