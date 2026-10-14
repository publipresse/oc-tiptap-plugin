<?php namespace Publipresse\Tiptap\Classes;

/**
 * MediaItem is the image or video stored by a media zone.
 *
 * The content file holds the bare element (`<img>`, `<video>` or `<iframe>`)
 * pointing at the original file, without wrapper. Sizes, resizing and player
 * options come from the component call at render time, so changing them in
 * the theme never requires editing the content again.
 */
class MediaItem
{
    public const TYPE_IMAGE = 'image';
    public const TYPE_VIDEO = 'video';
    public const TYPE_EMBED = 'embed';

    /**
     * @param string $type one of the TYPE_* constants
     * @param string $src original source URL (site-relative for local files)
     * @param string|null $alt alternative text of an image, or title of a video
     */
    public function __construct(
        public string $type,
        public string $src,
        public ?string $alt = null
    ) {
    }

    /**
     * fromMarkup reads the first media element of a content file. Elements
     * wrapped by an older editor (`<p><img></p>`) are found too.
     */
    public static function fromMarkup(?string $markup): ?static
    {
        if (!$markup || !preg_match('/<(img|video|iframe)\b[^>]*>/i', $markup, $match)) {
            return null;
        }

        $tag = strtolower($match[1]);
        $attributes = HtmlAttributes::parse($match[0]);

        if (!is_string($attributes['src'] ?? null) && $tag === 'video' && preg_match('/<source\b[^>]*>/i', $markup, $source)) {
            $attributes['src'] = HtmlAttributes::parse($source[0])['src'] ?? null;
        }

        $src = $attributes['src'] ?? null;

        if (!is_string($src) || trim($src) === '') {
            return null;
        }

        $alt = $attributes[$tag === 'img' ? 'alt' : 'title'] ?? null;
        $alt = is_string($alt) ? $alt : null;

        if ($tag === 'iframe') {
            $embed = VideoEmbed::parse($src);

            return $embed ? new static(self::TYPE_EMBED, $embed->url(), $alt) : null;
        }

        return new static($tag === 'img' ? self::TYPE_IMAGE : self::TYPE_VIDEO, MediaUrl::normalize($src), $alt);
    }

    /**
     * fromPayload builds the item sent by the editor when a zone is saved.
     *
     * @param array{type?: string, src?: string, path?: string, alt?: string} $data
     */
    public static function fromPayload(array $data): ?static
    {
        $type = (string) ($data['type'] ?? '');
        $alt = isset($data['alt']) ? trim(strip_tags((string) $data['alt'])) : null;

        if ($type === self::TYPE_EMBED) {
            $embed = VideoEmbed::parse((string) ($data['src'] ?? ''));

            return $embed ? new static(self::TYPE_EMBED, $embed->url(), $alt) : null;
        }

        if (!in_array($type, [self::TYPE_IMAGE, self::TYPE_VIDEO], true)) {
            return null;
        }

        $src = !empty($data['path'])
            ? MediaUrl::fromPath((string) $data['path'])
            : MediaUrl::normalize((string) ($data['src'] ?? ''));

        if ($src === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $src)) {
            return null;
        }

        return new static($type, $src, $alt);
    }

    /**
     * toMarkup returns the markup saved in the content file.
     */
    public function toMarkup(): string
    {
        return match ($this->type) {
            self::TYPE_IMAGE => '<img'.HtmlAttributes::build(['src' => $this->src, 'alt' => (string) $this->alt]).'>',
            self::TYPE_VIDEO => '<video'.HtmlAttributes::build(['src' => $this->src, 'title' => $this->alt ?: null]).'></video>',
            self::TYPE_EMBED => '<iframe'.HtmlAttributes::build(['src' => $this->src, 'title' => $this->alt ?: null]).'></iframe>',
        };
    }

    /**
     * toArray returns the item as sent to the editor.
     *
     * @return array{type: string, src: string, alt: string|null, path: string|null}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'src' => $this->src,
            'alt' => $this->alt,
            'path' => $this->type === self::TYPE_EMBED ? null : MediaUrl::toPath($this->src),
        ];
    }
}
