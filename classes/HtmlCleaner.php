<?php namespace Publipresse\Tiptap\Classes;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * HtmlCleaner sanitizes the HTML sent by the editor before it is written to a
 * content file. Scripts, event handlers and javascript: URLs are removed while
 * the classes, ids and inline styles produced by the editor are kept.
 */
class HtmlCleaner
{
    /**
     * @var array<int, string> INLINE_ELEMENTS allowed in simple zones
     */
    public const INLINE_ELEMENTS = ['a', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'sub', 'sup', 'code', 'span', 'mark', 'small', 'br'];

    /**
     * clean sanitizes the markup of a zone. Simple zones keep inline elements
     * only, the text of any block element is preserved.
     */
    public function clean(string $html, bool $inlineOnly = false): string
    {
        $config = $inlineOnly ? $this->inlineConfig() : $this->blockConfig();
        $html = (new HtmlSanitizer($config))->sanitize($html);

        return trim($this->removeUnknownEmbeds($html));
    }

    /**
     * blockConfig allows the safe HTML elements plus the media the editor inserts.
     */
    protected function blockConfig(): HtmlSanitizerConfig
    {
        return $this->allowEditorAttributes(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowElement('iframe', ['src', 'width', 'height', 'title', 'allow', 'allowfullscreen', 'loading', 'referrerpolicy'])
                ->allowElement('video', ['src', 'width', 'height', 'poster', 'title', 'controls', 'autoplay', 'muted', 'loop', 'playsinline', 'preload'])
                ->allowAttribute('loading', ['img'])
        );
    }

    /**
     * inlineConfig allows inline formatting only.
     */
    protected function inlineConfig(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)->defaultAction(HtmlSanitizerAction::Block);

        foreach (self::INLINE_ELEMENTS as $element) {
            $config = $config->allowElement($element, ['href', 'title']);
        }

        return $this->allowEditorAttributes($config);
    }

    /**
     * allowEditorAttributes keeps the attributes the editor uses for styles,
     * anchors and links, and lifts the default 20 KB input limit.
     */
    protected function allowEditorAttributes(HtmlSanitizerConfig $config): HtmlSanitizerConfig
    {
        return $config
            ->allowAttribute('class', '*')
            ->allowAttribute('id', '*')
            ->allowAttribute('style', '*')
            ->allowAttribute('target', ['a'])
            ->allowAttribute('rel', ['a'])
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withMaxInputLength(-1);
    }

    /**
     * removeUnknownEmbeds drops iframes that are not a supported video player.
     */
    protected function removeUnknownEmbeds(string $html): string
    {
        if (stripos($html, '<iframe') === false) {
            return $html;
        }

        return preg_replace_callback('/<iframe\b[^>]*>.*?<\/iframe>/is', function (array $match): string {
            $src = HtmlAttributes::parse($match[0])['src'] ?? null;

            return is_string($src) && VideoEmbed::parse($src) ? $match[0] : '';
        }, $html);
    }
}
