<?php namespace Publipresse\Tiptap\Tests;

use File;
use Config;
use Storage;
use BackendAuth;
use PluginTestCase;
use Backend\Models\User;
use Cms\Classes\Theme;
use Cms\Classes\Controller;
use Illuminate\Http\UploadedFile;
use Publipresse\Tiptap\Models\EditorSetting;

/**
 * TiptapComponentTest renders a page using the component from a throwaway
 * theme, as a visitor and as an editor, and drives its AJAX handlers.
 */
class TiptapComponentTest extends PluginTestCase
{
    /**
     * @var string themesPath holding the throwaway theme
     */
    protected string $themesPath;

    /**
     * @var string themeCode of the throwaway theme, unique as October caches theme datasources by code
     */
    protected string $themeCode;

    /**
     * setUp creates the theme: a layout declaring the component and a page
     * calling it for a text, a simple and an image zone.
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->themeCode = 'tiptap-'.uniqid();
        $this->themesPath = temp_path('tiptap-tests/'.$this->themeCode);
        $this->app->useThemesPath($this->themesPath);
        Config::set('cms.active_theme', $this->themeCode);
        Theme::resetCache();

        $this->writeThemeFile('layouts/default.htm', "[Tiptap editor]\n==\n{% page %}\n{% scripts %}");
        $this->writeThemeFile('pages/home.htm', implode("\n", [
            'url = "/"',
            'layout = "default"',
            '==',
            '{% component \'editor\' file="home/intro" class="intro" %}',
            '{% component \'editor\' file="home/title" mode="simple" tag="h1" %}',
            '{% component \'editor\' file="home/hero" mode="image" width=300 height=150 class="hero" %}',
            '{% component \'editor\' file="footer" shared=true tag="footer" %}',
        ]));

        $this->writeThemeFile('content/primary/home/intro.htm', '<p>Intro for <a href="/contact">us</a></p>');
        $this->writeThemeFile('content/primary/home/title.htm', 'Welcome <em>home</em>');
        $this->writeThemeFile('content/footer.htm', '<p>Shared footer</p>');
    }

    /**
     * tearDown removes the theme.
     */
    public function tearDown(): void
    {
        // The backend auth manager and the settings cache are static, they would leak into the next test
        BackendAuth::logout();
        EditorSetting::clearInternalCache();
        File::deleteDirectory(dirname($this->themesPath));

        parent::tearDown();
    }

    //
    // Rendering
    //

    /**
     * testVisitorsGetPlainZones
     */
    public function testVisitorsGetPlainZones()
    {
        $html = $this->renderHome();

        $this->assertStringContainsString('<div class="intro"><p>Intro for <a href="/contact">us</a></p></div>', $html);
        $this->assertStringContainsString('<h1>Welcome <em>home</em></h1>', $html);
        $this->assertStringContainsString('<footer><p>Shared footer</p></footer>', $html);
        $this->assertStringNotContainsString('data-tiptap', $html);
        $this->assertStringNotContainsString('tiptap.js', $html);
        $this->assertStringNotContainsString('class="hero"', $html, 'An empty media zone renders nothing for visitors');
    }

    /**
     * testEditorsGetEditableZones with the editor script and its configuration.
     */
    public function testEditorsGetEditableZones()
    {
        $this->actAsEditor();

        $html = $this->renderHome();

        $this->assertMatchesRegularExpression('#<div class="intro" data-tiptap="[^"]*&quot;mode&quot;:&quot;normal&quot;#', $html);
        $this->assertMatchesRegularExpression('#<h1 data-tiptap="[^"]*&quot;path&quot;:&quot;primary/home/title.htm&quot;#', $html);
        $this->assertMatchesRegularExpression('#<img src="data:image/svg\+xml,[^"]+" width="300" height="150" alt="" class="hero" data-tiptap=#', $html);
        $this->assertMatchesRegularExpression('#<script src="[^"]*/plugins/publipresse/tiptap/assets/dist/tiptap\.js\?v=\d+" type="module"></script>#', $html);
        $this->assertSame(1, substr_count($html, 'id="tiptap-config"'), 'The configuration is rendered once per page');
    }

    /**
     * testEditorsWithoutPermissionGetPlainZones
     */
    public function testEditorsWithoutPermissionGetPlainZones()
    {
        $this->actAsEditor([]);

        $this->assertStringNotContainsString('data-tiptap', $this->renderHome());
    }

    //
    // AJAX handlers
    //

    /**
     * testLoadReturnsRawMarkup instead of the processed content shown on the page.
     */
    public function testLoadReturnsRawMarkup()
    {
        $this->actAsEditor();

        $response = $this->callHandler('onTiptapLoad', [
            'zones' => [
                'a' => ['file' => 'home/title', 'mode' => 'simple'],
                'b' => ['file' => 'home/missing'],
            ],
        ]);

        $this->assertSame(['a' => 'Welcome <em>home</em>', 'b' => ''], $response['markups']);
    }

    /**
     * testSaveWritesSiteContentAndReturnsRenderedZone
     */
    public function testSaveWritesSiteContentAndReturnsRenderedZone()
    {
        $this->actAsEditor();

        $response = $this->callHandler('onTiptapSave', [
            'zones' => [
                'intro' => [
                    'props' => ['file' => 'home/intro', 'class' => 'intro'],
                    'html' => '<h2>New</h2><p onclick="steal()">Text<script>steal()</script></p>',
                ],
            ],
        ]);

        $this->assertSame('<h2>New</h2><p>Text</p>', file_get_contents($this->themePath().'/content/primary/home/intro.htm'));
        $this->assertMatchesRegularExpression('#^<div class="intro" data-tiptap="[^"]+"><h2>New</h2><p>Text</p></div>$#', $response['zones']['intro']);
    }

    /**
     * testSaveStoresBareMediaElement without any wrapper.
     */
    public function testSaveStoresBareMediaElement()
    {
        $this->actAsEditor();

        $response = $this->callHandler('onTiptapSave', [
            'zones' => [
                'hero' => [
                    'props' => ['file' => 'home/hero', 'mode' => 'image', 'width' => '300', 'height' => '150', 'class' => 'hero'],
                    'media' => ['type' => 'image', 'path' => '/team/photo.jpg', 'alt' => 'Team'],
                ],
            ],
        ]);

        $this->assertSame(
            '<img src="/storage/app/media/team/photo.jpg" alt="Team">',
            file_get_contents($this->themePath().'/content/primary/home/hero.htm')
        );
        $this->assertStringStartsWith('<img src="/storage/app/media/team/photo.jpg" width="300" height="150" alt="Team" loading="lazy" class="hero" data-tiptap=', $response['zones']['hero']);
    }

    /**
     * testSaveClearsMediaZone when the image is removed. The AJAX framework
     * does not send the empty media object at all.
     */
    public function testSaveClearsMediaZone()
    {
        $this->actAsEditor();
        $this->writeThemeFile('content/primary/home/hero.htm', '<img src="/storage/app/media/team/photo.jpg" alt="Team">');

        $response = $this->callHandler('onTiptapSave', [
            'zones' => ['hero' => ['props' => ['file' => 'home/hero', 'mode' => 'image', 'width' => '300', 'height' => '150']]],
        ]);

        $this->assertSame('', file_get_contents($this->themePath().'/content/primary/home/hero.htm'));
        $this->assertStringStartsWith('<img src="data:image/svg+xml,', $response['zones']['hero']);
        $this->assertStringContainsString('data-tiptap=', $response['zones']['hero']);
    }

    /**
     * testSaveSharedZoneWritesSharedFile
     */
    public function testSaveSharedZoneWritesSharedFile()
    {
        $this->actAsEditor();

        $this->callHandler('onTiptapSave', [
            'zones' => ['f' => ['props' => ['file' => 'footer', 'shared' => '1', 'tag' => 'footer'], 'html' => '<p>New footer</p>']],
        ]);

        $this->assertSame('<p>New footer</p>', file_get_contents($this->themePath().'/content/footer.htm'));
        $this->assertFileDoesNotExist($this->themePath().'/content/primary/footer.htm');
    }

    /**
     * testSaveRejectsWrongMediaType
     */
    public function testSaveRejectsWrongMediaType()
    {
        $this->actAsEditor();

        $response = $this->callHandler('onTiptapSave', [
            'zones' => ['hero' => [
                'props' => ['file' => 'home/hero', 'mode' => 'image'],
                'media' => ['type' => 'embed', 'src' => 'https://youtu.be/dQw4w9WgXcQ'],
            ]],
        ], 400);

        $this->assertSame(__('publipresse.tiptap::lang.zone.wrong_media'), $response['__ajax']['message']);
        $this->assertFileDoesNotExist($this->themePath().'/content/primary/home/hero.htm');
    }

    /**
     * testUploadConvertsRetouchedImages to WebP, reduced to the zone size.
     */
    public function testUploadConvertsRetouchedImages()
    {
        $response = $this->uploadRetouchedImage(UploadedFile::fake()->image('blob.png', 3000, 1500), [
            'source' => '/storage/app/media/team/photo.png',
            'width' => 1200,
        ]);

        $this->assertMatchesRegularExpression('#^/team/photo-edit-\d{14}\.webp$#', $response['path']);
        $this->assertSame([1200, 600, 'image/webp'], $this->mediaImageSize($response['path']));
    }

    /**
     * testUploadOverwritingKeepsTheFormat of the original.
     */
    public function testUploadOverwritingKeepsTheFormat()
    {
        EditorSetting::set('edited_images', 'overwrite');

        $response = $this->uploadRetouchedImage(UploadedFile::fake()->image('blob.png', 3000, 1500), [
            'source' => '/storage/app/media/team/photo.png',
            'width' => 1200,
        ]);

        $this->assertSame('/team/photo.png', $response['path']);
        $this->assertSame([1200, 600, 'image/png'], $this->mediaImageSize('/team/photo.png'));
    }

    /**
     * testHandlersRejectVisitors
     */
    public function testHandlersRejectVisitors()
    {
        $response = $this->callHandler('onTiptapSave', [
            'zones' => ['intro' => ['props' => ['file' => 'home/intro'], 'html' => '<p>Hacked</p>']],
        ], 400);

        $this->assertSame('Access Denied', $response['__ajax']['message']);
        $this->assertSame('<p>Intro for <a href="/contact">us</a></p>', file_get_contents($this->themePath().'/content/primary/home/intro.htm'));
    }

    //
    // Helpers
    //

    /**
     * renderHome renders the page of the throwaway theme.
     */
    protected function renderHome(): string
    {
        return (new Controller(Theme::load($this->themeCode)))->run('/')->getContent();
    }

    /**
     * callHandler posts an AJAX request to a component handler.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function callHandler(string $handler, array $data, int $status = 200): array
    {
        $response = $this->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'X-AJAX-HANDLER' => 'editor::'.$handler,
        ])->postJson('/', $data);

        $this->assertSame($status, $response->getStatusCode(), (string) $response->getContent());

        return (array) $response->json();
    }

    /**
     * uploadRetouchedImage posts an image saved by the image editor, as an
     * editor allowed to upload media, to a fake media disk.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function uploadRetouchedImage(UploadedFile $image, array $data): array
    {
        Storage::fake('media');
        $this->actAsEditor(['publipresse.tiptap.editor' => 1, 'media.library' => 1, 'media.library.create' => 1]);

        $response = $this->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'X-AJAX-HANDLER' => 'editor::onTiptapUpload',
        ])->post('/', ['image' => $image] + $data);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return (array) $response->json();
    }

    /**
     * mediaImageSize returns the width, height and type of a media library image.
     *
     * @return array{0: int, 1: int, 2: string}
     */
    protected function mediaImageSize(string $path): array
    {
        $size = getimagesizefromstring(Storage::disk('media')->get($path));

        return [$size[0], $size[1], $size['mime']];
    }

    /**
     * actAsEditor signs in a backend user with the given permissions.
     *
     * @param array<string, int> $permissions
     */
    protected function actAsEditor(array $permissions = ['publipresse.tiptap.editor' => 1]): void
    {
        $user = User::forceCreate([
            'login' => 'editor'.uniqid(),
            'email' => uniqid().'@example.com',
            'password' => 'Password-1234',
            'password_confirmation' => 'Password-1234',
            'permissions' => $permissions,
            'is_activated' => true,
        ]);

        BackendAuth::setUser($user);
    }

    /**
     * themePath returns the directory of the throwaway theme.
     */
    protected function themePath(): string
    {
        return $this->themesPath.'/'.$this->themeCode;
    }

    /**
     * writeThemeFile writes a file of the throwaway theme.
     */
    protected function writeThemeFile(string $path, string $content): void
    {
        $file = $this->themePath().'/'.$path;
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $content);
    }
}
