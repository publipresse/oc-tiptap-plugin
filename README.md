# Tiptap frontend editor for OctoberCMS

Edit content directly from the frontend with [Tiptap](https://tiptap.dev). Each editable zone is stored in a theme content file, per site.

Successor of Publipresse.FrontEditor, with three main improvements:

- **Images and videos are stored as bare elements.** A media zone saves `<img src="…" alt="…">` (or `<video>`, `<iframe>`) and renders the element itself, without wrapper. Sizes and resizing come from the component call, so they can change in the theme without editing content again.
- **October's media manager** opens from the frontend to browse, upload and crop files, and **Filerobot Image Editor** retouches images (crop to the zone ratio, rotate, filters, annotations, resize).
- **Two edition modes**: a corner button opening every zone at once, or a discreet pencil on each zone.

## Setup

1. Declare the component in your layout and make sure the AJAX framework and the scripts placeholder are there:

    ```twig
    [Tiptap editor]
    ==
    <head>
        {% styles %}
        {% framework %}
        {% scripts %}
    </head>
    ```

2. Give the **Edit content from the frontend** permission (`publipresse.tiptap.editor`) to the backend users who edit content. Browsing media also requires **Access the media library** (`media.library`), and saving retouched images **Upload media** (`media.library.create`).

3. Call the component wherever a zone is editable:

    ```twig
    {% component 'editor' file="home/intro" %}
    ```

Visitors get the plain content. Only signed in editors load the editor script.

## Modes

| Mode | Stored content | Rendered as |
| --- | --- | --- |
| `normal` (default) | Paragraphs, headings, lists, images, videos, tables… | `<div>` or the `tag` property |
| `simple` | Inline text only, Enter is disabled (Shift+Enter inserts a line break) | The `tag` property, e.g. `h1` |
| `image` | One `<img>` | The `<img>` itself |
| `video` | One `<video>` or YouTube, Vimeo, Dailymotion `<iframe>` | The element itself |
| `media` | One image or video | The element itself |

```twig
{% component 'editor' file="home/title" mode="simple" tag="h1" class="text-4xl" %}
{% component 'editor' file="home/intro" preset="basic" class="prose" %}
{% component 'editor' file="home/hero" mode="image" width=1600 height=900 class="w-full rounded-xl" loading="eager" fetchpriority="high" %}
{% component 'editor' file="home/clip" mode="video" width=1280 height=720 autoplay=true loop=true class="w-full aspect-video" %}
```

## Properties

| Property | Description |
| --- | --- |
| `file` | **Required.** Content file name, `.htm` is added when missing. Stored as `content/{site code}/{file}`. |
| `shared` | `true` stores one file for every site: `content/{file}`. |
| `mode` | `normal`, `simple`, `image`, `video` or `media`. Defaults to the preset mode, else `normal`. |
| `preset` | Code of a toolbar preset defined in the settings. Presets named `full` and `simple` are used by default. |
| `toolbar` | Tools separated by spaces and groups by `|`, overriding the preset. A single word naming a preset selects it, as with FrontEditor. |
| `styles` | Code of a style preset, used by the `styles` tool. |
| `placeholder` | Text shown in an empty zone while editing. |
| `tag` | Element wrapping a text zone, `div` by default. |
| `class` | Class of the wrapper, or of the media element in media zones. |
| `folder` | Media library folder opened when choosing a file. |
| `width`, `height` | Media size. Images are resized by October's resizer, `width` and `height` attributes are always rendered to avoid layout shifts. In text zones, they resize the inserted images. Images uploaded from the zone are reduced to this size, see [Uploaded images](#uploaded-images). |
| `resize` | Resizer mode: `crop` (default when both dimensions are set), `auto`, `exact`, `portrait`, `landscape`, `fit`, `cover`. |
| `quality`, `format` | Resizer quality (1-100) and output format (`webp`, `jpg`, `png`). |
| `alt` | Fallback alternative text when the editor left it empty. |
| `loading`, `fetchpriority` | Image loading attributes, `loading="lazy"` by default. |
| `autoplay`, `muted`, `loop`, `controls`, `playsinline`, `preload`, `poster`, `title` | Video options. Autoplaying videos are muted and inline by default, as browsers require. `poster` is a media path or URL. |

Any other property is rendered as a `data-` attribute, as with FrontEditor.

## Toolbar tools

`undo redo p h1 h2 h3 h4 h5 h6 styles bold italic underline strikethrough subscript superscript inlinecode link unlink forecolor backcolor bullist numlist blockquote hr alignleft aligncenter alignright alignjustify image media table removeformat code`

Names follow TinyMCE so FrontEditor presets keep working; unknown tools are ignored. `code` edits the HTML source. Block tools are not offered in simple zones.

Selecting an image in a text zone shows its actions: replace, retouch, alternative text, remove. Images can be resized with their corner handles.

## Settings

**Settings › Tiptap › Frontend editor**

- **General**: edition mode (all zones at once with a corner button, or one zone at a time with a pencil), button position, accent color.
- **Images**: enable Filerobot, save retouched images as a dated copy next to the original or over it, default media folder, optimization of uploaded images (WebP quality, maximum width).
- **Presets**: toolbar presets (code, mode, tools, style preset, placeholder).
- **Styles**: style presets mapping a title to an element and theme classes. A `p` or `h2` style turns the current block into that element with the class, `span` wraps the selection, `a`, `ul`, `ol`, `li`, `blockquote`, `img` and `table` styles add the class to the selected element.
- **Colors**: palettes of the `forecolor` and `backcolor` tools. Empty palettes show a free color picker.
- **Multisite**: copy the content of a site to another site sharing the theme.

## Uploaded images

Images uploaded from the editor, in the media manager or saved by Filerobot, are converted to WebP and reduced to the smallest size still covering their zone. Proportions are kept so the image can be cropped afterwards: a 5000×3000 photo uploaded in a `width=1600 height=900` zone is stored at 1600×960, never enlarged. A zone setting only `width` or `height` limits that side, a zone setting none uses the **Maximum width** setting (2000 px by default).

- `photo.jpg` is stored as `photo.webp`, or `photo-2.webp` when the name is taken. The uploaded file is not kept.
- Replacing an existing file (overwrite confirmed in the media manager, or Filerobot set to overwrite the original) keeps its format and only resizes it, so content linking to it keeps working.
- GIF, SVG and AVIF are stored as uploaded, as are WebP images already small enough.
- EXIF orientation is applied and metadata (including the GPS location of phone photos) is removed.
- Imagick is used when available, GD otherwise. An image the server cannot process is stored as uploaded and a warning is logged.

Turn it off with **Optimize uploaded images** in the settings. Images uploaded from the backend media manager are not affected.

## Multisite

Content is stored per site code, the same layout as Publipresse.FrontEditor: `themes/{theme}/content/{site code}/{file}.htm`. Shared zones are stored at the root of the content directory.

Copy a site's content from the settings, or from the command line:

```bash
php artisan tiptap:copy {from site id} {to site id} --ignore=blog,legal --overwrite
```

## Migrating from FrontEditor

Content files are compatible: replace `[TinyMCE editor]` with `[Tiptap editor]` in the layout and keep the `{% component 'editor' … %}` calls. The `media`, `mode="crop"` and `toolbar="preset"` properties of FrontEditor are understood. Images saved by FrontEditor with Twig sources (`{{ 'path'|media|resize(…) }}`) are converted to plain media URLs when displayed and when edited.

Update the permission checked in your pages, if any, from `publipresse.fronteditor.editor` to `publipresse.tiptap.editor`. The `{% placeholder frontEditor %}` tag is not needed anymore.

## Development

The editor is built from `assets/src` into `assets/dist`, which is committed so the plugin works without a build step.

```bash
cd plugins/publipresse/tiptap
npm install
npm run build   # or npm run watch
```

Filerobot and React are split into a chunk loaded the first time an image is retouched.

Tests: `vendor/bin/phpunit -c plugins/publipresse/tiptap/phpunit.xml` from the project root.

Bundled libraries: Tiptap and ProseMirror (MIT), Filerobot Image Editor (MIT), React (MIT), Lucide icons (ISC). Their licenses are listed in the `*.LEGAL.txt` files of `assets/dist`.
