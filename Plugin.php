<?php namespace Publipresse\Tiptap;

use Flash;
use Validator;
use ValidationException;
use System\Classes\PluginBase;
use System\Controllers\Settings;
use Publipresse\Tiptap\Console\Copy;

/**
 * Plugin Information File
 *
 * @link https://docs.octobercms.com/4.x/extend/system/plugins.html
 */
class Plugin extends PluginBase
{
    /**
     * pluginDetails about this plugin.
     */
    public function pluginDetails()
    {
        return [
            'name' => 'Tiptap',
            'description' => __('Edit your content directly from the frontend with Tiptap.'),
            'author' => 'Publipresse',
            'icon' => 'icon-pencil-square-o'
        ];
    }

    /**
     * register method, called when the plugin is first registered.
     */
    public function register()
    {
        $this->registerConsoleCommand('tiptap.copy', Copy::class);
    }

    /**
     * boot method, called right before the request route.
     */
    public function boot()
    {
        Settings::extend(function ($controller) {
            $controller->addDynamicMethod('onTiptapCopyContent', function () {
                $data = (array) post('EditorSetting');

                $validator = Validator::make($data, [
                    'copy_from' => 'required',
                    'copy_to' => 'required|different:copy_from',
                ]);

                $validator->setAttributeNames([
                    'copy_from' => __('Source'),
                    'copy_to' => __('Target'),
                ]);

                if ($validator->fails()) {
                    throw new ValidationException($validator);
                }

                $ignoredFolders = array_filter(array_map('trim', explode("\n", (string) ($data['copy_ignore'] ?? ''))));

                $errors = Copy::copyFiles(
                    (int) $data['copy_from'],
                    (int) $data['copy_to'],
                    (bool) ($data['copy_overwrite'] ?? false),
                    $ignoredFolders
                );

                if ($errors) {
                    Flash::error(__('Some files could not be copied, see the event log for details.'));
                }
                else {
                    Flash::success(__('All files copied successfully.'));
                }
            });
        });
    }

    /**
     * registerComponents used by the frontend.
     */
    public function registerComponents()
    {
        return [
            \Publipresse\Tiptap\Components\Tiptap::class => 'Tiptap',
        ];
    }

    /**
     * registerPermissions used by the backend.
     */
    public function registerPermissions()
    {
        return [
            'publipresse.tiptap.editor' => [
                'tab' => 'Tiptap',
                'label' => __('Edit content from the frontend')
            ],
            'publipresse.tiptap.settings' => [
                'tab' => 'Tiptap',
                'label' => __('Manage frontend editor settings')
            ],
        ];
    }

    /**
     * registerSettings used by the backend.
     */
    public function registerSettings()
    {
        return [
            'settings' => [
                'label' => __('Frontend editor'),
                'description' => __('Edition mode, toolbar presets, styles, colors and multisite tools.'),
                'icon' => 'icon-pencil-square-o',
                'class' => \Publipresse\Tiptap\Models\EditorSetting::class,
                'category' => 'Tiptap',
                'order' => 500,
                'permissions' => ['publipresse.tiptap.settings']
            ],
        ];
    }
}
