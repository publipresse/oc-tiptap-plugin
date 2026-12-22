<?php namespace Publipresse\Tiptap\Components;

use App;
use Site;
use Event;
use Input;
use Backend;
use BackendAuth;
use ForbiddenException;
use ApplicationException;
use Cms\Classes\Content;
use Cms\Classes\PageManager;
use Cms\Classes\ComponentBase;
use Media\Classes\MediaLibrary;
use Backend\Models\Preference;
use System\Helpers\View as ViewHelper;
use October\Rain\Parse\Bracket as TextParser;
use Publipresse\Tiptap\Classes\Zone;
use Publipresse\Tiptap\Classes\MediaUrl;
use Publipresse\Tiptap\Classes\MediaItem;
use Publipresse\Tiptap\Classes\ContentPath;
use Publipresse\Tiptap\Classes\HtmlCleaner;
use Publipresse\Tiptap\Classes\ImageOptimizer;
use Publipresse\Tiptap\Classes\ZoneRenderer;
use Publipresse\Tiptap\Classes\EditedImagePath;
use Publipresse\Tiptap\Models\EditorSetting;

/**
 * Tiptap renders editable zones stored in theme content files and lets
 * backend users with the editor permission edit them from the frontend.
 *
 * Declare it once in the layout, then call it for each zone:
 *
 *     {% component 'editor' file="home/intro" %}
 *     {% component 'editor' file="home/title" mode="simple" tag="h1" %}
 *     {% component 'editor' file="home/hero" mode="image" width=1600 height=900 class="w-full" %}
 *
 * @link https://docs.octobercms.com/4.x/extend/cms-components.html
 */
class Tiptap extends ComponentBase
{
    /**
     * @var array<string, mixed> declaredProperties set on the CMS object, restored after each zone
     */
    protected array $declaredProperties = [];

    /**
     * @var int zoneCount of zones rendered by this component instance
     */
    protected int $zoneCount = 0;

    /**
     * @var bool|null canEditCache memoizes the permission check
     */
    protected ?bool $canEditCache = null;

    /**
     * componentDetails
     */
    public function componentDetails()
    {
        return [
            'name' => 'Tiptap',
            'description' => __('Editable zone stored in a content file, edited from the frontend with Tiptap.')
        ];
    }

    /**
     * defineProperties. Zones are usually configured inline in the component
     * call, these properties document the most common ones for the CMS editor.
     *
     * @link https://docs.octobercms.com/4.x/element/inspector-types.html
     */
    public function defineProperties()
    {
        return [
            'file' => [
                'title' => 'File',
                'description' => 'Content file storing the zone, relative to the site folder of the theme content directory.',
                'type' => 'string',
            ],
            'shared' => [
                'title' => 'Shared',
                'description' => 'Share the content between every site instead of one file per site.',
                'type' => 'checkbox',
            ],
            'mode' => [
                'title' => 'Mode',
                'type' => 'dropdown',
                'options' => [
                    '' => 'From preset',
                    Zone::MODE_NORMAL => 'Normal',
                    Zone::MODE_SIMPLE => 'Simple',
                    Zone::MODE_IMAGE => 'Image',
                    Zone::MODE_VIDEO => 'Video',
                    Zone::MODE_MEDIA => 'Image or video',
                ],
            ],
            'preset' => [
                'title' => 'Preset',
                'description' => 'Code of a toolbar preset defined in the settings.',
                'type' => 'string',
            ],
            'tag' => [
                'title' => 'Tag',
                'description' => 'Element wrapping a text zone (div by default).',
                'type' => 'string',
            ],
            'class' => [
                'title' => 'Class',
                'type' => 'string',
            ],
        ];
    }

    /**
     * init keeps the properties declared on the CMS object, as each component
     * call merges its own properties into the shared instance.
     */
    public function init()
    {
        $this->declaredProperties = $this->getProperties();
    }

    /**
     * onRun loads the editor for backend users allowed to edit.
     */
    public function onRun()
    {
        if (!$this->canEdit()) {
            return;
        }

        $script = plugins_path('publipresse/tiptap/assets/dist/tiptap.js');

        $this->addJs('assets/dist/tiptap.js?v='.(is_file($script) ? filemtime($script) : 0), ['type' => 'module']);
    }

    /**
     * onRender renders one zone with the properties of the component call.
     */
    public function onRender()
    {
        $zone = $this->makeZone($this->getProperties());
        $this->setProperties($this->declaredProperties);

        $html = $this->renderZone($zone);

        if ($this->canEdit() && $this->zoneCount === 1) {
            $this->renderPartial('@config', ['configJson' => $this->encode($this->editorConfig())]);
        }

        return $html;
    }

    /**
     * onTiptapLoad returns the stored markup of the zones about to be edited.
     * Pages display processed content (links, snippets, variables), the editor
     * works on the raw markup.
     *
     * @return array{markups: array<string, string>}
     */
    public function onTiptapLoad()
    {
        $this->authorizeEditor();

        $markups = [];
        $renderer = new ZoneRenderer;

        foreach ((array) post('zones') as $id => $properties) {
            $zone = $this->makeZone((array) $properties);
            $markup = (string) $this->loadContent($this->contentPath($zone))?->markup;
            $markups[$id] = $renderer->normalizeLegacySources($markup);
        }

        return ['markups' => $markups];
    }

    /**
     * onTiptapSave writes the edited zones and returns their new HTML.
     *
     * @return array{zones: array<string, string>}
     */
    public function onTiptapSave()
    {
        $this->authorizeEditor();

        $rendered = [];
        $cleaner = new HtmlCleaner;

        foreach ((array) post('zones') as $id => $payload) {
            $payload = (array) $payload;
            $zone = $this->makeZone((array) ($payload['props'] ?? []));

            if ($zone->isMedia()) {
                $item = MediaItem::fromPayload((array) ($payload['media'] ?? []));

                if ($item && !$zone->accepts($item->type)) {
                    throw new ApplicationException(__('publipresse.tiptap::lang.zone.wrong_media'));
                }

                $markup = $item?->toMarkup() ?? '';
            }
            else {
                $markup = $cleaner->clean((string) ($payload['html'] ?? ''), $zone->isSimple());
            }

            $this->saveContent($this->contentPath($zone), $markup);
            $rendered[$id] = $this->renderZone($zone);
        }

        $this->touchPage();

        return ['zones' => $rendered];
    }

    /**
     * onTiptapUpload stores an image edited in the browser in the media
     * library, optimized for the size of its zone.
     *
     * @return array{path: string, src: string}
     */
    public function onTiptapUpload()
    {
        $this->authorizeEditor();

        if (!BackendAuth::userHasAccess('media.library.create')) {
            throw new ForbiddenException;
        }

        $file = Input::file('image');

        if (!$file || !$file->isValid()) {
            throw new ApplicationException(__('publipresse.tiptap::lang.upload.failed'));
        }

        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => throw new ApplicationException(__('publipresse.tiptap::lang.upload.invalid_type')),
        };

        $source = MediaUrl::toPath((string) post('source'));
        $overwrite = EditorSetting::get('edited_images') === 'overwrite';
        $optimized = null;

        if ($optimizer = ImageOptimizer::fromSettings()) {
            // Overwriting keeps the format of the original, so the content linking to it keeps working
            $optimized = $optimizer->optimize(
                $file->getRealPath() ?: $file->getPathname(),
                $extension,
                (int) post('width') ?: null,
                (int) post('height') ?: null,
                $overwrite && $source && strtolower(pathinfo($source, PATHINFO_EXTENSION)) === $extension
            );
        }

        $path = EditedImagePath::make(
            $source,
            $optimized['extension'] ?? $extension,
            $overwrite,
            (string) EditorSetting::get('media_folder', '/')
        );

        if ($optimized) {
            MediaLibrary::instance()->put($path, $optimized['contents']);
        }
        else {
            MediaLibrary::instance()->putFile($path, $file);
        }

        return ['path' => $path, 'src' => MediaUrl::fromPath($path)];
    }

    /**
     * canEdit tells if the current backend user may edit zones.
     */
    public function canEdit(): bool
    {
        return $this->canEditCache ??= (bool) BackendAuth::userHasAccess('publipresse.tiptap.editor');
    }

    /**
     * makeZone builds a zone from component properties, applying its preset.
     *
     * @param array<string, mixed> $properties
     */
    protected function makeZone(array $properties): Zone
    {
        $zone = new Zone($properties);
        $presetCode = $zone->presetCode();

        if (!$presetCode && !$zone->isMedia() && !array_key_exists('toolbar', $properties)) {
            $presetCode = [$zone->isSimple() ? 'simple' : 'full', false];
        }

        if ($presetCode && ($preset = EditorSetting::findPreset($presetCode[0]))) {
            $zone = $zone->withPreset($preset, $presetCode[1]);
        }

        return $zone;
    }

    /**
     * renderZone renders the HTML of a zone, with the editor attributes when
     * the current user can edit.
     */
    protected function renderZone(Zone $zone): string
    {
        $path = $this->contentPath($zone);
        $content = $this->loadContent($path);
        $renderer = new ZoneRenderer;

        if ($zone->isMedia()) {
            $item = MediaItem::fromMarkup($content?->markup);

            return $renderer->renderMedia($zone, $item, $this->editorAttributes($zone, $path, $item));
        }

        $html = $content ? $this->processContent($zone, $content, $renderer) : '';

        return $renderer->renderText($zone, $html, $this->editorAttributes($zone, $path));
    }

    /**
     * processContent applies to a text zone the processing October applies to
     * `{% content %}` tags: links, snippets, markup events and view variables.
     */
    protected function processContent(Zone $zone, Content $content, ZoneRenderer $renderer): string
    {
        $html = $renderer->processImages($zone, (string) $content->parsedMarkup);

        // isMarkupProcessable() n'existe pas dans toutes les versions d'October (absente en 4.4)
        if (!method_exists($content, 'isMarkupProcessable') || $content->isMarkupProcessable()) {
            if ($this->controller->getPage()) {
                $html = PageManager::processSnippets($html);
            }

            Event::fire('cms.content.postProcessMarkup', [&$html]);
        }

        if ($globalVars = ViewHelper::getGlobalVars()) {
            $html = TextParser::parse($html, $globalVars);
        }

        return $html;
    }

    /**
     * editorAttributes returns the data attribute read by the editor script.
     *
     * @return array<string, string>
     */
    protected function editorAttributes(Zone $zone, string $path, ?MediaItem $item = null): array
    {
        if (!$this->canEdit()) {
            return [];
        }

        $this->zoneCount++;
        $folder = (string) $zone->get('folder', EditorSetting::get('media_folder', ''));

        $data = [
            'id' => 'tt-'.substr(md5($path), 0, 8).'-'.$this->zoneCount,
            'handler' => $this->alias,
            'path' => $path,
            'mode' => $zone->mode(),
            'props' => $zone->clientProperties(),
        ];

        if ($zone->isMedia()) {
            $data['media'] = [
                'value' => $item?->toArray(),
                'width' => $zone->width(),
                'height' => $zone->height(),
                'resize' => $zone->resizeMode(),
                'folder' => $folder,
            ];
        }
        else {
            $data['toolbar'] = $zone->toolbar();
            $data['styles'] = $zone->get('styles');
            $data['placeholder'] = $zone->get('placeholder');
            $data['folder'] = $folder;
            $data['width'] = $zone->width();
            $data['height'] = $zone->height();
        }

        return ['data-tiptap' => $this->encode($data)];
    }

    /**
     * editorConfig returns the page level configuration of the editor script.
     *
     * @return array<string, mixed>
     */
    protected function editorConfig(): array
    {
        $canBrowse = BackendAuth::userHasAccess('media.library');
        $canUpload = $canBrowse && BackendAuth::userHasAccess('media.library.create');
        $locale = substr((string) (Preference::get('locale') ?: App::getLocale()), 0, 2);

        return [
            'editMode' => EditorSetting::get('edit_mode', EditorSetting::EDIT_MODE_GLOBAL),
            'launcherPosition' => EditorSetting::get('launcher_position', 'bottom-left'),
            'accentColor' => EditorSetting::get('accent_color', '#2563eb'),
            'locale' => in_array($locale, ['fr', 'en'], true) ? $locale : 'en',
            'pickerUrl' => $canBrowse ? Backend::url('publipresse/tiptap/mediapicker') : null,
            'imageEditor' => $canUpload && (bool) EditorSetting::get('image_editor', true),
            'styles' => EditorSetting::stylePresets(),
            'colors' => [
                'text' => EditorSetting::palette('text_colors'),
                'background' => EditorSetting::palette('background_colors'),
            ],
        ];
    }

    /**
     * contentPath returns the content file of a zone for the current site.
     */
    protected function contentPath(Zone $zone): string
    {
        return ContentPath::resolve($zone->file(), $zone->isShared(), Site::getSiteFromContext()?->code);
    }

    /**
     * loadContent loads the exact content file of a zone. October's localized
     * lookup is bypassed so a shared zone never displays another file.
     */
    protected function loadContent(string $path): ?Content
    {
        return Content::loadCached($this->getTheme(), $path) ?: null;
    }

    /**
     * saveContent writes the markup of a zone, creating the file if needed.
     */
    protected function saveContent(string $path, string $markup): void
    {
        $theme = $this->getTheme();
        $content = Content::load($theme, $path) ?: Content::inTheme($theme);

        $content->fill([
            'fileName' => $path,
            'markup' => $markup,
        ]);

        $content->save();
    }

    /**
     * touchPage updates the modification date of the current page, as
     * Publipresse.FrontEditor does, so caches and sitemaps see the change.
     */
    protected function touchPage(): void
    {
        $file = $this->controller->getPage()?->getFilePath();

        if ($file && is_file($file) && is_writable($file)) {
            @touch($file);
        }
    }

    /**
     * authorizeEditor stops AJAX handlers for users without the editor permission.
     *
     * @throws ForbiddenException
     */
    protected function authorizeEditor(): void
    {
        if (!$this->canEdit()) {
            throw new ForbiddenException;
        }
    }

    /**
     * encode returns JSON safe to embed in HTML attributes and script tags.
     *
     * @param array<string, mixed> $data
     */
    protected function encode(array $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
