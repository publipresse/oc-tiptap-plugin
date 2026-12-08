<?php namespace Publipresse\Tiptap\Tests;

use Backend;
use Storage;
use BackendAuth;
use PluginTestCase;
use ForbiddenException;
use Backend\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Publipresse\Tiptap\Models\EditorSetting;

/**
 * BackendPagesTest covers the media picker opened in a frame by the editor,
 * and the settings form.
 */
class BackendPagesTest extends PluginTestCase
{
    /**
     * setUp replaces the media disk, uploads must not reach the real library.
     */
    public function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    /**
     * tearDown signs out and forgets the settings, the backend auth manager
     * and the settings cache being static.
     */
    public function tearDown(): void
    {
        BackendAuth::logout();
        EditorSetting::clearInternalCache();

        parent::tearDown();
    }

    /**
     * testMediaPickerShowsTheMediaManager in a bare page posting the selection back.
     */
    public function testMediaPickerShowsTheMediaManager()
    {
        $this->signIn(['general.backend' => 1, 'publipresse.tiptap.editor' => 1, 'media.library' => 1]);

        $response = $this->get(Backend::url('publipresse/tiptap/mediapicker').'?filter=image');

        $response->assertStatus(200);
        $response->assertSee('data-control="media-manager"', false);
        $response->assertSee('data-bottom-toolbar="true"', false);
        $response->assertSee("source = 'tiptap-media-picker'", false);
        $response->assertDontSee('id="layout-mainmenu"', false);
    }

    /**
     * testMediaPickerRequiresTheMediaLibraryPermission. The testing exception
     * handler renders forbidden pages as errors, the exception is what counts.
     */
    public function testMediaPickerRequiresTheMediaLibraryPermission()
    {
        $this->signIn(['general.backend' => 1, 'publipresse.tiptap.editor' => 1]);

        $response = $this->get(Backend::url('publipresse/tiptap/mediapicker'));

        $this->assertInstanceOf(ForbiddenException::class, $response->exception);
        $response->assertDontSee('data-control="media-manager"', false);
    }

    /**
     * testMediaPickerRequiresTheEditorPermission
     */
    public function testMediaPickerRequiresTheEditorPermission()
    {
        $this->signIn(['general.backend' => 1, 'media.library' => 1]);

        $response = $this->get(Backend::url('publipresse/tiptap/mediapicker'));

        $this->assertInstanceOf(ForbiddenException::class, $response->exception);
        $response->assertDontSee('data-control="media-manager"', false);
    }

    /**
     * testPickerUploadsAreConvertedAndReduced to the size of the zone, the
     * original file being replaced.
     */
    public function testPickerUploadsAreConvertedAndReduced()
    {
        $response = $this->uploadToPicker('?filter=image&width=1200&height=600', UploadedFile::fake()->image('photo.jpg', 3000, 2000));

        $response->assertStatus(200);
        $this->assertStringEndsWith('/uploads/photo.webp', $response->json('link'));
        $this->assertFalse(Storage::disk('media')->exists('uploads/photo.jpg'));
        $this->assertMediaImage('uploads/photo.webp', 'image/webp', 1200, 800);
    }

    /**
     * testPickerUploadsWithoutZoneSizeUseTheMaximumWidth
     */
    public function testPickerUploadsWithoutZoneSizeUseTheMaximumWidth()
    {
        $response = $this->uploadToPicker('?filter=image', UploadedFile::fake()->image('wide.png', 3000, 1000));

        $response->assertStatus(200);
        $this->assertMediaImage('uploads/wide.webp', 'image/webp', 2000, 667);
    }

    /**
     * testPickerUploadsDoNotReplaceAnotherImage of the converted name.
     */
    public function testPickerUploadsDoNotReplaceAnotherImage()
    {
        Storage::disk('media')->put('uploads/photo.webp', 'existing');

        $response = $this->uploadToPicker('?width=500', UploadedFile::fake()->image('photo.jpg', 1000, 500));

        $response->assertStatus(200);
        $this->assertSame('existing', Storage::disk('media')->get('uploads/photo.webp'));
        $this->assertMediaImage('uploads/photo-2.webp', 'image/webp', 500, 250);
    }

    /**
     * testPickerOverwriteKeepsTheFormat so content linking to the replaced
     * file keeps working.
     */
    public function testPickerOverwriteKeepsTheFormat()
    {
        Storage::disk('media')->put('uploads/photo.jpg', 'existing');

        $response = $this->uploadToPicker('?width=500', UploadedFile::fake()->image('photo.jpg', 1000, 500), ['force_overwrite' => 1]);

        $response->assertStatus(200);
        $this->assertFalse(Storage::disk('media')->exists('uploads/photo.webp'));
        $this->assertMediaImage('uploads/photo.jpg', 'image/jpeg', 500, 250);
    }

    /**
     * testPickerUploadsAreKeptWhenOptimizationIsOff
     */
    public function testPickerUploadsAreKeptWhenOptimizationIsOff()
    {
        EditorSetting::set('optimize_images', false);

        $response = $this->uploadToPicker('?width=500', UploadedFile::fake()->image('photo.jpg', 1000, 500));

        $response->assertStatus(200);
        $this->assertMediaImage('uploads/photo.jpg', 'image/jpeg', 1000, 500);
    }

    /**
     * testSettingsFormRenders
     */
    public function testSettingsFormRenders()
    {
        $this->signIn(['general.backend' => 1, 'publipresse.tiptap.settings' => 1, 'system.settings' => 1]);

        $response = $this->get(Backend::url('system/settings/update/publipresse/tiptap/settings'));

        $response->assertStatus(200);
        $response->assertSee('EditorSetting[edit_mode]', false);
        $response->assertSee('EditorSetting[presets]', false);
        $response->assertSee('onTiptapCopyContent', false);
        $response->assertSee('EditorSetting[optimize_images]', false);
    }

    /**
     * uploadToPicker posts a file to the media manager of the picker, as its
     * uploader does, in the /uploads folder.
     *
     * @param array<string, mixed> $data
     */
    protected function uploadToPicker(string $query, UploadedFile $file, array $data = []): TestResponse
    {
        $this->signIn([
            'general.backend' => 1,
            'publipresse.tiptap.editor' => 1,
            'media.library' => 1,
            'media.library.create' => 1,
            'media.library.delete' => 1,
        ]);

        return $this->withHeaders(['X-OCTOBER-FILEUPLOAD' => 'MediaManager-manager'])
            ->post(Backend::url('publipresse/tiptap/mediapicker').$query, ['path' => '/uploads', 'file_data' => $file] + $data);
    }

    /**
     * assertMediaImage checks the type and size of an image of the media disk.
     */
    protected function assertMediaImage(string $path, string $mime, int $width, int $height): void
    {
        $this->assertTrue(Storage::disk('media')->exists($path), $path.' is missing');

        $size = getimagesizefromstring(Storage::disk('media')->get($path));

        $this->assertSame($mime, $size['mime']);
        $this->assertSame([$width, $height], [$size[0], $size[1]]);
    }

    /**
     * signIn signs in a backend user with the given permissions.
     *
     * @param array<string, int> $permissions
     */
    protected function signIn(array $permissions): void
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
}
