<?php namespace Publipresse\Tiptap\Models;

use Site;
use System\Models\SettingModel;
use Publipresse\Tiptap\Classes\Zone;

/**
 * EditorSetting stores the frontend editor configuration: edition mode,
 * toolbar presets, style presets, color palettes and image options.
 */
class EditorSetting extends SettingModel
{
    use \October\Rain\Database\Traits\Validation;

    public const EDIT_MODE_GLOBAL = 'global';
    public const EDIT_MODE_INLINE = 'inline';

    /**
     * @var string settingsCode
     */
    public $settingsCode = 'publipresse_tiptap_settings';

    /**
     * @var string settingsFields
     */
    public $settingsFields = 'fields.yaml';

    /**
     * @var array rules for validation
     */
    public $rules = [
        'edit_mode' => 'required|in:global,inline',
        'presets.*.code' => 'required|alpha_dash',
        'presets.*.mode' => 'required|in:simple,normal',
        'styles.*.code' => 'required|alpha_dash',
        'image_quality' => 'nullable|integer|between:1,100',
        'image_max_width' => 'nullable|integer|min:0',
    ];

    /**
     * @var array attributeNames for validation messages
     */
    public $attributeNames = [
        'presets.*.code' => 'Code',
        'presets.*.mode' => 'Mode',
        'styles.*.code' => 'Code',
        'image_quality' => 'WebP quality',
        'image_max_width' => 'Maximum width',
    ];

    /**
     * initSettingsData sets the defaults used before the settings are saved.
     */
    public function initSettingsData()
    {
        $this->edit_mode = self::EDIT_MODE_GLOBAL;
        $this->launcher_position = 'bottom-left';
        $this->accent_color = '#2563eb';
        $this->image_editor = true;
        $this->edited_images = 'copy';
        $this->optimize_images = true;
        $this->image_quality = 85;
        $this->image_max_width = 2000;
        $this->presets = [
            ['code' => 'full', 'mode' => Zone::MODE_NORMAL, 'toolbar' => Zone::FULL_TOOLBAR],
            ['code' => 'basic', 'mode' => Zone::MODE_NORMAL, 'toolbar' => 'p h2 h3 | bold italic link | bullist numlist'],
            ['code' => 'simple', 'mode' => Zone::MODE_SIMPLE, 'toolbar' => Zone::SIMPLE_TOOLBAR],
            ['code' => 'title', 'mode' => Zone::MODE_SIMPLE, 'toolbar' => ''],
        ];
        $this->styles = [];
        $this->text_colors = [];
        $this->background_colors = [];
    }

    /**
     * findPreset returns a toolbar preset by its code.
     *
     * @return array{code: string, mode: string, toolbar: string, styles?: string, placeholder?: string}|null
     */
    public static function findPreset(?string $code): ?array
    {
        if (!$code) {
            return null;
        }

        foreach ((array) static::get('presets', []) as $preset) {
            if (($preset['code'] ?? null) === $code) {
                return $preset;
            }
        }

        return null;
    }

    /**
     * stylePresets returns the style presets indexed by code.
     *
     * @return array<string, array<int, array{title: string, element: string, classes: string}>>
     */
    public static function stylePresets(): array
    {
        $presets = [];

        foreach ((array) static::get('styles', []) as $preset) {
            $items = array_values(array_filter((array) ($preset['items'] ?? []), fn ($item) => !empty($item['title'])));

            $presets[$preset['code'] ?? ''] = array_map(fn ($item) => [
                'title' => (string) $item['title'],
                'element' => (string) ($item['element'] ?? 'span'),
                'classes' => trim((string) ($item['classes'] ?? '')),
            ], $items);
        }

        unset($presets['']);

        return $presets;
    }

    /**
     * palette returns the colors of a datatable setting.
     *
     * @return array<int, array{color: string, name: string}>
     */
    public static function palette(string $key): array
    {
        $colors = array_filter((array) static::get($key, []), fn ($row) => !empty($row['color']));

        return array_values(array_map(fn ($row) => [
            'color' => trim((string) $row['color']),
            'name' => trim((string) ($row['name'] ?? $row['color'])),
        ], $colors));
    }

    /**
     * getCopyFromOptions lists the sites for the content copy tool.
     */
    public function getCopyFromOptions(): array
    {
        return $this->getSiteOptions();
    }

    /**
     * getCopyToOptions lists the sites for the content copy tool.
     */
    public function getCopyToOptions(): array
    {
        return $this->getSiteOptions();
    }

    /**
     * getSiteOptions lists the sites, prefixed by their group name.
     *
     * @return array<int, string>
     */
    protected function getSiteOptions(): array
    {
        $options = [];

        foreach (Site::listSites() as $site) {
            $options[$site->id] = ($site->group ? '['.$site->group->name.'] ' : '').$site->name;
        }

        return $options;
    }
}
