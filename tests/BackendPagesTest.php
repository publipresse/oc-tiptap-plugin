<?php namespace Publipresse\Tiptap\Tests;

use Backend;
use BackendAuth;
use PluginTestCase;
use ForbiddenException;
use Backend\Models\User;

/**
 * BackendPagesTest covers the media picker opened in a frame by the editor,
 * and the settings form.
 */
class BackendPagesTest extends PluginTestCase
{
    /**
     * tearDown signs out, the backend auth manager being a static singleton.
     */
    public function tearDown(): void
    {
        BackendAuth::logout();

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
