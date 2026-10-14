<?php namespace Publipresse\Tiptap\Classes;

/**
 * ZoneRenderer builds the HTML of an editable zone.
 *
 * Text zones are wrapped in their tag. Media zones render the media element
 * itself, without wrapper, carrying the class and data attributes of the
 * component call.
 */
class ZoneRenderer
{
    /**
     * renderText wraps the processed content of a text zone.
     *
     * @param array<string, string> $editorAttributes attributes only rendered for editors
     */
    public function renderText(Zone $zone, string $html, array $editorAttributes = []): string
    {
        $tag = $zone->tag();
        $attributes = ['class' => $zone->cssClass()] + $zone->extraAttributes() + $editorAttributes;

        return '<'.$tag.HtmlAttributes::build($attributes).'>'.$html.'</'.$tag.'>';
    }

    /**
     * processImages normalizes the images of a text zone: legacy FrontEditor
     * sources are converted, images are resized when the zone sets a width or
     * height, and missing size and loading attributes are added.
     */
    public function processImages(Zone $zone, string $html): string
    {
        if (stripos($html, '<img') === false) {
            return $html;
        }

        return preg_replace_callback('/<img\b[^>]*>/i', function (array $match) use ($zone): string {
            $attributes = HtmlAttributes::parse($match[0]);
            $src = $attributes['src'] ?? null;

            if (!is_string($src) || trim($src) === '' || str_starts_with($src, 'data:')) {
                return $match[0];
            }

            unset($attributes['data-filepath']);

            $image = ImageResizer::resize($src, $zone->width(), $zone->height(), $zone->resizeOptions());
            $attributes['src'] = $image['src'];

            if (!isset($attributes['width']) && !isset($attributes['height'])) {
                $attributes['width'] = $image['width'];
                $attributes['height'] = $image['height'];
            }

            $attributes['loading'] ??= (string) $zone->get('loading', 'lazy');

            return '<img'.HtmlAttributes::build($attributes).'>';
        }, $html);
    }

    /**
     * normalizeLegacySources converts the Twig image sources written by
     * Publipresse.FrontEditor into plain media URLs, before the markup is
     * handed to the editor: the HTML sanitizer would drop them on save.
     */
    public function normalizeLegacySources(string $html): string
    {
        if (!str_contains($html, '{{')) {
            return $html;
        }

        return preg_replace_callback('/<img\b[^>]*>/i', function (array $match): string {
            $attributes = HtmlAttributes::parse($match[0]);
            $src = $attributes['src'] ?? null;

            if (!is_string($src) || !str_contains($src, '{{')) {
                return $match[0];
            }

            unset($attributes['data-filepath']);
            $attributes['src'] = MediaUrl::normalize($src);

            return '<img'.HtmlAttributes::build($attributes).'>';
        }, $html);
    }

    /**
     * renderMedia renders the media element of a media zone. Empty zones render
     * nothing for visitors and a sized placeholder for editors.
     *
     * @param array<string, string> $editorAttributes attributes only rendered for editors
     */
    public function renderMedia(Zone $zone, ?MediaItem $item, array $editorAttributes = []): string
    {
        $attributes = ['class' => $zone->cssClass()] + $zone->extraAttributes() + $editorAttributes;

        if (!$item || !$zone->accepts($item->type)) {
            return $editorAttributes ? $this->renderPlaceholder($zone, $attributes) : '';
        }

        return match ($item->type) {
            MediaItem::TYPE_IMAGE => $this->renderImage($zone, $item, $attributes),
            MediaItem::TYPE_VIDEO => $this->renderVideo($zone, $item, $attributes),
            MediaItem::TYPE_EMBED => $this->renderEmbed($zone, $item, $attributes),
        };
    }

    /**
     * renderImage renders an image resized to the zone dimensions.
     *
     * @param array<string, string|null> $attributes
     */
    protected function renderImage(Zone $zone, MediaItem $item, array $attributes): string
    {
        $image = ImageResizer::resize($item->src, $zone->width(), $zone->height(), $zone->resizeOptions());

        return '<img'.HtmlAttributes::build([
            'src' => $image['src'],
            'width' => $image['width'],
            'height' => $image['height'],
            'alt' => $item->alt ?: (string) $zone->get('alt', ''),
            'loading' => (string) $zone->get('loading', 'lazy'),
            'fetchpriority' => $zone->get('fetchpriority'),
        ] + $attributes).'>';
    }

    /**
     * renderVideo renders a video file. Autoplaying videos are muted and
     * inline by default, as browsers block autoplay otherwise.
     *
     * @param array<string, string|null> $attributes
     */
    protected function renderVideo(Zone $zone, MediaItem $item, array $attributes): string
    {
        $autoplay = (bool) $zone->bool('autoplay', false);
        $poster = $zone->get('poster');

        if (is_string($poster) && !preg_match('#^(https?:)?//|^/storage/#i', $poster)) {
            $poster = MediaUrl::fromPath('/'.ltrim($poster, '/'));
        }

        return '<video'.HtmlAttributes::build([
            'src' => $item->src,
            'width' => $zone->width(),
            'height' => $zone->height(),
            'poster' => $poster,
            'title' => $item->alt ?: $zone->get('title'),
            'controls' => $zone->bool('controls', !$autoplay),
            'autoplay' => $autoplay,
            'muted' => $zone->bool('muted', $autoplay),
            'loop' => $zone->bool('loop', false),
            'playsinline' => $zone->bool('playsinline', $autoplay),
            'preload' => (string) $zone->get('preload', 'metadata'),
        ] + $attributes).'></video>';
    }

    /**
     * renderEmbed renders a YouTube, Vimeo or Dailymotion player.
     *
     * @param array<string, string|null> $attributes
     */
    protected function renderEmbed(Zone $zone, MediaItem $item, array $attributes): string
    {
        $embed = VideoEmbed::parse($item->src);
        $autoplay = (bool) $zone->bool('autoplay', false);

        if (!$embed) {
            return '';
        }

        return '<iframe'.HtmlAttributes::build([
            'src' => $embed->playerUrl(
                $autoplay,
                (bool) $zone->bool('muted', $autoplay),
                (bool) $zone->bool('loop', false),
                (bool) $zone->bool('controls', true)
            ),
            'width' => $zone->width(),
            'height' => $zone->height(),
            'title' => $item->alt ?: (string) $zone->get('title', __('publipresse.tiptap::lang.zone.video')),
            'loading' => (string) $zone->get('loading', 'lazy'),
            'allow' => 'autoplay; picture-in-picture; encrypted-media',
            'allowfullscreen' => true,
            'referrerpolicy' => 'strict-origin-when-cross-origin',
        ] + $attributes).'></iframe>';
    }

    /**
     * renderPlaceholder renders the sized placeholder of an empty media zone.
     *
     * @param array<string, string|null> $attributes
     */
    protected function renderPlaceholder(Zone $zone, array $attributes): string
    {
        $width = $zone->width() ?? ($zone->height() ? (int) round($zone->height() * 16 / 9) : 1280);
        $height = $zone->height() ?? (int) round($width * 9 / 16);

        $label = match ($zone->mode()) {
            Zone::MODE_IMAGE => __('publipresse.tiptap::lang.zone.image'),
            Zone::MODE_VIDEO => __('publipresse.tiptap::lang.zone.video'),
            default => __('publipresse.tiptap::lang.zone.media'),
        };

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d">'
            .'<rect width="100%%" height="100%%" fill="#e2e8f0"/>'
            .'<text x="50%%" y="50%%" fill="#64748b" font-family="system-ui,sans-serif" font-size="%3$d" text-anchor="middle" dominant-baseline="middle">%4$s</text>'
            .'</svg>',
            $width,
            $height,
            max(12, (int) round(min($width, $height) / 12)),
            htmlspecialchars($label.' · '.$width.' × '.$height, ENT_XML1)
        );

        return '<img'.HtmlAttributes::build([
            'src' => 'data:image/svg+xml,'.rawurlencode($svg),
            'width' => $width,
            'height' => $height,
            'alt' => '',
        ] + $attributes).'>';
    }
}
