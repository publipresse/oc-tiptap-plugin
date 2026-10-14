<?php namespace Publipresse\Tiptap\Tests;

use PluginTestCase;
use Publipresse\Tiptap\Classes\HtmlCleaner;

/**
 * HtmlCleanerTest covers the sanitizing of edited HTML before it reaches a
 * content file: dangerous markup goes, editor formatting stays.
 */
class HtmlCleanerTest extends PluginTestCase
{
    /**
     * testScriptsAndHandlersAreRemoved
     */
    public function testScriptsAndHandlersAreRemoved()
    {
        $html = (new HtmlCleaner)->clean('<p onclick="steal()">Hi<script>steal()</script> <a href="javascript:steal()">x</a></p>');

        $this->assertSame('<p>Hi <a>x</a></p>', $html);
    }

    /**
     * testEditorFormattingIsKept. The sanitizer serializes an empty alt as the
     * equivalent boolean form.
     */
    public function testEditorFormattingIsKept()
    {
        $text = '<h2 id="intro" class="lead">Title</h2>'
            .'<p style="text-align: center">A <span style="color: #ff0000" class="accent">word</span> and <a href="/contact" target="_blank" rel="noopener" class="btn">link</a></p>';

        $html = (new HtmlCleaner)->clean($text.'<img src="/storage/app/media/a.jpg" alt="" width="200" height="100" loading="lazy">');

        $this->assertSame($text.'<img src="/storage/app/media/a.jpg" alt width="200" height="100" loading="lazy" />', $html);
    }

    /**
     * testSupportedPlayersAreKept
     */
    public function testSupportedPlayersAreKept()
    {
        $player = '<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" width="640" height="360" allowfullscreen></iframe>';
        $video = '<video src="/storage/app/media/clip.mp4" controls></video>';

        $html = (new HtmlCleaner)->clean($player.$video.'<iframe src="https://evil.example/frame"></iframe>');

        $this->assertSame($player.$video, $html);
    }

    /**
     * testSimpleZonesKeepInlineTextOnly
     */
    public function testSimpleZonesKeepInlineTextOnly()
    {
        $html = (new HtmlCleaner)->clean('<p>My <strong>title</strong><br>second line</p><ul><li>item</li></ul>', true);

        $this->assertSame('My <strong>title</strong><br />second lineitem', $html);
    }

    /**
     * testTextVariablesSurvive as October replaces them at render time.
     */
    public function testTextVariablesSurvive()
    {
        $this->assertSame('<p>{company_name} © {{ year }}</p>', (new HtmlCleaner)->clean('<p>{company_name} © {{ year }}</p>'));
    }

    /**
     * testLongContentIsNotTruncated by the sanitizer's default 20 KB limit.
     */
    public function testLongContentIsNotTruncated()
    {
        $source = str_repeat('<p>'.str_repeat('a', 990).'</p>', 50);

        $this->assertSame($source, (new HtmlCleaner)->clean($source));
    }
}
