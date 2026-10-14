<?php namespace Publipresse\Tiptap\Classes;

/**
 * HtmlAttributes parses and builds the attributes of a single HTML tag.
 *
 * Working tag by tag keeps the surrounding markup byte-for-byte intact, which
 * a DOMDocument round-trip would not (it rewrites entities, self-closing tags
 * and the {placeholder} syntax used by October's text parser).
 */
class HtmlAttributes
{
    /**
     * parse returns the attributes of the first tag found in the given markup.
     *
     * @return array<string, string|true> attribute values, `true` for boolean attributes
     */
    public static function parse(string $tag): array
    {
        if (!preg_match('/^\s*<[a-z][a-z0-9-]*\b(.*?)\/?>/is', $tag, $match)) {
            return [];
        }

        preg_match_all(
            '/([^\s=\/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/s',
            $match[1],
            $pairs,
            PREG_SET_ORDER
        );

        $attributes = [];

        foreach ($pairs as $pair) {
            $name = strtolower($pair[1]);

            if (count($pair) === 2) {
                $attributes[$name] = true;
                continue;
            }

            $value = $pair[2] !== '' ? $pair[2] : ($pair[3] ?? '');
            if ($value === '' && isset($pair[4])) {
                $value = $pair[4];
            }

            $attributes[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    }

    /**
     * build renders attributes as an HTML string with a leading space. Null and
     * false values are skipped, `true` renders a boolean attribute.
     *
     * @param array<string, string|int|float|bool|null> $attributes
     */
    public static function build(array $attributes): string
    {
        $html = '';

        foreach ($attributes as $name => $value) {
            if ($value === null || $value === false || !preg_match('/^[a-z_:][a-z0-9_:.\-]*$/i', (string) $name)) {
                continue;
            }

            if ($value === true) {
                $html .= ' '.$name;
                continue;
            }

            $html .= ' '.$name.'="'.htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"';
        }

        return $html;
    }
}
