<?php namespace Publipresse\Tiptap\Classes;

/**
 * Zone reads the properties passed to one `{% component %}` call.
 *
 * Accepts the property names of Publipresse.FrontEditor as well, so a page
 * written for the TinyMCE component keeps working: `media="image"` selects
 * the image mode and `mode="crop"` is understood as the resize mode.
 */
class Zone
{
    public const MODE_SIMPLE = 'simple';
    public const MODE_NORMAL = 'normal';
    public const MODE_IMAGE = 'image';
    public const MODE_VIDEO = 'video';
    public const MODE_MEDIA = 'media';

    /**
     * @var array<int, string> MODES available for a zone
     */
    public const MODES = [self::MODE_SIMPLE, self::MODE_NORMAL, self::MODE_IMAGE, self::MODE_VIDEO, self::MODE_MEDIA];

    /**
     * @var string FULL_TOOLBAR used by normal zones without toolbar nor preset
     */
    public const FULL_TOOLBAR = 'undo redo | p h2 h3 h4 | styles | bold italic underline strikethrough | link | forecolor backcolor | bullist numlist blockquote hr | alignleft aligncenter alignright | image media table | removeformat code';

    /**
     * @var string SIMPLE_TOOLBAR used by simple zones without toolbar nor preset
     */
    public const SIMPLE_TOOLBAR = 'bold italic link';

    /**
     * @var array<int, string> RESIZE_MODES understood by October's image resizer
     */
    public const RESIZE_MODES = ['auto', 'exact', 'portrait', 'landscape', 'crop', 'fit', 'cover'];

    /**
     * @var array<int, string> RESERVED property names, every other property is rendered as a data attribute
     */
    public const RESERVED = [
        'file', 'shared', 'mode', 'media', 'preset', 'toolbar', 'styles', 'placeholder', 'tag', 'class',
        'width', 'height', 'resize', 'quality', 'format', 'loading', 'fetchpriority', 'alt', 'title',
        'autoplay', 'muted', 'loop', 'controls', 'playsinline', 'preload', 'poster', 'folder',
    ];

    /**
     * @param array<string, mixed> $properties
     */
    public function __construct(public array $properties)
    {
    }

    /**
     * get returns a raw property value.
     */
    public function get(string $name, mixed $default = null): mixed
    {
        $value = $this->properties[$name] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    /**
     * file is the content file name given to the component.
     */
    public function file(): string
    {
        return (string) $this->get('file', '');
    }

    /**
     * isShared is true when every site reads the same content file.
     */
    public function isShared(): bool
    {
        return (bool) $this->bool('shared', false);
    }

    /**
     * mode returns the edition mode of the zone.
     */
    public function mode(): string
    {
        $mode = strtolower((string) $this->get('mode', ''));

        if (in_array($mode, self::MODES, true)) {
            return $mode;
        }

        $media = $this->get('media');
        if ($media !== null && $media !== false && !in_array($media, ['0', 'false'], true)) {
            return match (strtolower((string) $media)) {
                'image' => self::MODE_IMAGE,
                'video' => self::MODE_VIDEO,
                default => self::MODE_MEDIA,
            };
        }

        return self::MODE_NORMAL;
    }

    /**
     * hasExplicitMode is true when the component call chooses the mode, which
     * then wins over the mode of a preset.
     */
    public function hasExplicitMode(): bool
    {
        return in_array(strtolower((string) $this->get('mode', '')), self::MODES, true)
            || $this->get('media') !== null;
    }

    /**
     * presetCode returns the preset named by `preset`, or by a single word
     * `toolbar` as with FrontEditor. The caller checks that the preset exists.
     *
     * @return array{0: string, 1: bool}|null the code, and whether it came from `toolbar`
     */
    public function presetCode(): ?array
    {
        $preset = trim((string) $this->get('preset', ''));
        if ($preset !== '') {
            return [$preset, false];
        }

        $toolbar = trim((string) $this->get('toolbar', ''));
        if (preg_match('/^[\w-]+$/', $toolbar)) {
            return [$toolbar, true];
        }

        return null;
    }

    /**
     * withPreset returns a zone using the preset values for every option the
     * component call does not set.
     *
     * @param array{code?: string, mode?: string, toolbar?: string, styles?: string, placeholder?: string} $preset
     */
    public function withPreset(array $preset, bool $namedByToolbar = false): static
    {
        $properties = $this->properties;

        if ($namedByToolbar) {
            unset($properties['toolbar']);
        }

        $presetMode = $preset['mode'] ?? null;
        if (!$this->hasExplicitMode() && in_array($presetMode, [self::MODE_SIMPLE, self::MODE_NORMAL], true)) {
            if (isset($properties['mode']) && !isset($properties['resize'])) {
                $properties['resize'] = $properties['mode'];
            }

            $properties['mode'] = $presetMode;
        }

        if (!array_key_exists('toolbar', $properties) && array_key_exists('toolbar', $preset)) {
            $properties['toolbar'] = (string) $preset['toolbar'];
        }

        foreach (['styles', 'placeholder'] as $name) {
            if (($properties[$name] ?? '') === '' && !empty($preset[$name])) {
                $properties[$name] = $preset[$name];
            }
        }

        $properties['preset'] = $preset['code'] ?? null;

        return new static($properties);
    }

    /**
     * toolbar returns the tools of a text zone, `|` separating groups. An empty
     * toolbar is valid and leaves plain text editing.
     *
     * @return array<int, string>
     */
    public function toolbar(): array
    {
        $toolbar = $this->properties['toolbar'] ?? null;

        if (!is_string($toolbar)) {
            $toolbar = $this->isSimple() ? self::SIMPLE_TOOLBAR : self::FULL_TOOLBAR;
        }

        return array_values(array_filter(preg_split('/\s+/', strtolower($toolbar)), 'strlen'));
    }

    /**
     * isMedia is true for zones holding a single image or video.
     */
    public function isMedia(): bool
    {
        return in_array($this->mode(), [self::MODE_IMAGE, self::MODE_VIDEO, self::MODE_MEDIA], true);
    }

    /**
     * isSimple is true for zones holding inline text only.
     */
    public function isSimple(): bool
    {
        return $this->mode() === self::MODE_SIMPLE;
    }

    /**
     * accepts tells if the zone can hold the given media type (image, video or embed).
     */
    public function accepts(string $type): bool
    {
        return match ($this->mode()) {
            self::MODE_IMAGE => $type === MediaItem::TYPE_IMAGE,
            self::MODE_VIDEO => in_array($type, [MediaItem::TYPE_VIDEO, MediaItem::TYPE_EMBED], true),
            self::MODE_MEDIA => in_array($type, [MediaItem::TYPE_IMAGE, MediaItem::TYPE_VIDEO, MediaItem::TYPE_EMBED], true),
            default => false,
        };
    }

    /**
     * tag is the element wrapping a text zone.
     */
    public function tag(): string
    {
        $tag = strtolower((string) $this->get('tag', 'div'));

        return preg_match('/^[a-z][a-z0-9-]*$/', $tag) ? $tag : 'div';
    }

    /**
     * cssClass returns the class attribute of the zone element.
     */
    public function cssClass(): ?string
    {
        $class = trim((string) $this->get('class', ''));

        return $class !== '' ? $class : null;
    }

    /**
     * width of the rendered media, null when not constrained.
     */
    public function width(): ?int
    {
        return $this->dimension('width');
    }

    /**
     * height of the rendered media, null when not constrained.
     */
    public function height(): ?int
    {
        return $this->dimension('height');
    }

    /**
     * resizeMode returns the October resizer mode. The FrontEditor `mode`
     * property is honoured when it holds a resize mode.
     */
    public function resizeMode(): string
    {
        foreach (['resize', 'mode'] as $name) {
            $value = strtolower((string) $this->get($name, ''));
            if (in_array($value, self::RESIZE_MODES, true)) {
                return $value;
            }
        }

        return $this->width() && $this->height() ? 'crop' : 'auto';
    }

    /**
     * resizeOptions returns the options passed to October's image resizer.
     *
     * @return array{mode: string, quality?: int, extension?: string}
     */
    public function resizeOptions(): array
    {
        $options = ['mode' => $this->resizeMode()];

        $quality = (int) $this->get('quality', 0);
        if ($quality > 0 && $quality <= 100) {
            $options['quality'] = $quality;
        }

        $format = strtolower((string) $this->get('format', ''));
        if (in_array($format, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $options['extension'] = $format;
        }

        return $options;
    }

    /**
     * bool reads a boolean property, accepting the string forms used in Twig calls.
     */
    public function bool(string $name, ?bool $default = null): ?bool
    {
        $value = $this->get($name);

        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        return !in_array(strtolower(trim((string) $value)), ['0', 'false', 'no', 'off'], true);
    }

    /**
     * extraAttributes returns the non reserved properties as data attributes,
     * matching the output of Publipresse.FrontEditor.
     *
     * @return array<string, string>
     */
    public function extraAttributes(): array
    {
        $attributes = [];

        foreach ($this->properties as $name => $value) {
            if (in_array($name, self::RESERVED, true) || !is_scalar($value) || $value === '') {
                continue;
            }

            $name = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $name));
            if ($name === '') {
                continue;
            }

            $attributes['data-'.$name] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return $attributes;
    }

    /**
     * clientProperties returns the scalar properties sent back by the editor
     * when it saves, so the zone can be rendered again with the same options.
     *
     * @return array<string, scalar>
     */
    public function clientProperties(): array
    {
        return array_filter($this->properties, fn ($value) => is_scalar($value));
    }

    /**
     * dimension reads a positive integer property. FrontEditor used 0 for "none".
     */
    protected function dimension(string $name): ?int
    {
        $value = (int) $this->get($name, 0);

        return $value > 0 ? $value : null;
    }
}
