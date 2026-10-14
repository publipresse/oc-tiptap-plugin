<?php namespace Publipresse\Tiptap\Classes;

/**
 * VideoEmbed recognises YouTube, Vimeo and Dailymotion links and builds their
 * player URL. The JavaScript editor mirrors these rules for the live preview.
 */
class VideoEmbed
{
    public const YOUTUBE = 'youtube';
    public const VIMEO = 'vimeo';
    public const DAILYMOTION = 'dailymotion';

    /**
     * @param string $provider one of the provider constants
     * @param string $id video identifier on the provider
     * @param array<string, string> $query query parameters that must be kept (Vimeo privacy hash)
     */
    public function __construct(
        public string $provider,
        public string $id,
        public array $query = []
    ) {
    }

    /**
     * parse returns the embed of a video page or player URL, or null when the
     * URL does not belong to a supported provider.
     */
    public static function parse(?string $url): ?static
    {
        $url = trim((string) $url);

        if (preg_match('~^(?:https?:)?//(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([\w-]{11})~i', $url, $match)) {
            return new static(self::YOUTUBE, $match[1]);
        }

        if (preg_match('~^(?:https?:)?//(?:www\.|player\.)?vimeo\.com/(?:video/|channels/[\w-]+/|groups/[\w-]+/videos/)?(\d+)(?:/([\da-f]+))?~i', $url, $match)) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $hash = $match[2] ?? ($query['h'] ?? null);

            return new static(self::VIMEO, $match[1], $hash ? ['h' => (string) $hash] : []);
        }

        if (preg_match('~^(?:https?:)?//(?:www\.)?(?:dailymotion\.com/(?:embed/)?video/|dai\.ly/|geo\.dailymotion\.com/player\.html\?video=)([a-z0-9]+)~i', $url, $match)) {
            return new static(self::DAILYMOTION, $match[1]);
        }

        return null;
    }

    /**
     * url returns the canonical player URL stored in content.
     */
    public function url(): string
    {
        $url = match ($this->provider) {
            self::YOUTUBE => 'https://www.youtube-nocookie.com/embed/'.$this->id,
            self::VIMEO => 'https://player.vimeo.com/video/'.$this->id,
            self::DAILYMOTION => 'https://www.dailymotion.com/embed/video/'.$this->id,
        };

        return $this->query ? $url.'?'.http_build_query($this->query) : $url;
    }

    /**
     * playerUrl returns the player URL with the playback options of a zone.
     */
    public function playerUrl(bool $autoplay, bool $muted, bool $loop, bool $controls): string
    {
        $params = $this->query;

        if ($this->provider === self::YOUTUBE) {
            $params += array_filter([
                'autoplay' => $autoplay ? 1 : null,
                'mute' => $muted ? 1 : null,
                'loop' => $loop ? 1 : null,
                'playlist' => $loop ? $this->id : null,
                'controls' => $controls ? null : 0,
                'playsinline' => 1,
                'rel' => 0,
            ], fn ($value) => $value !== null);
        }
        elseif ($this->provider === self::VIMEO) {
            $params += array_filter([
                'autoplay' => $autoplay ? 1 : null,
                'muted' => $muted ? 1 : null,
                'loop' => $loop ? 1 : null,
                'controls' => $controls ? null : 0,
                'dnt' => 1,
            ], fn ($value) => $value !== null);
        }
        else {
            $params += array_filter([
                'autoplay' => $autoplay ? 1 : null,
                'mute' => $muted ? 1 : null,
                'loop' => $loop ? 1 : null,
                'controls' => $controls ? null : 0,
            ], fn ($value) => $value !== null);
        }

        $base = strtok($this->url(), '?');

        return $params ? $base.'?'.http_build_query($params) : $base;
    }
}
