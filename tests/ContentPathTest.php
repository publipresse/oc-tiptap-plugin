<?php namespace Publipresse\Tiptap\Tests;

use PluginTestCase;
use ApplicationException;
use Publipresse\Tiptap\Classes\ContentPath;

/**
 * ContentPathTest pins the content file layout shared with
 * Publipresse.FrontEditor: one folder per site code, no prefix when shared.
 */
class ContentPathTest extends PluginTestCase
{
    /**
     * testSiteCodePrefixesThePath
     */
    public function testSiteCodePrefixesThePath()
    {
        $this->assertSame('fr/home/intro.htm', ContentPath::resolve('home/intro', false, 'fr'));
    }

    /**
     * testSharedZonesHaveNoPrefix
     */
    public function testSharedZonesHaveNoPrefix()
    {
        $this->assertSame('footer/address.htm', ContentPath::resolve('footer/address', true, 'fr'));
    }

    /**
     * testContentExtensionIsKept
     */
    public function testContentExtensionIsKept()
    {
        $this->assertSame('fr/legal/legal.html', ContentPath::resolve('legal/legal.html', false, 'fr'));
        $this->assertSame('fr/legal.htm', ContentPath::resolve('/legal.htm', false, 'fr'));
    }

    /**
     * testUnknownExtensionIsTreatedAsPartOfTheName
     */
    public function testUnknownExtensionIsTreatedAsPartOfTheName()
    {
        $this->assertSame('fr/home.intro.htm', ContentPath::resolve('home.intro', false, 'fr'));
    }

    /**
     * testParentFolderIsRejected
     */
    public function testParentFolderIsRejected()
    {
        $this->expectException(ApplicationException::class);

        ContentPath::resolve('../../config/app', false, 'fr');
    }

    /**
     * testUnsafeCharactersAreRejected
     */
    public function testUnsafeCharactersAreRejected()
    {
        $this->expectException(ApplicationException::class);

        ContentPath::resolve('home/<intro>', false, 'fr');
    }

    /**
     * testEmptyFileIsRejected
     */
    public function testEmptyFileIsRejected()
    {
        $this->expectException(ApplicationException::class);

        ContentPath::resolve(' / ', false, 'fr');
    }
}
