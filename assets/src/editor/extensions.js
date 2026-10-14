import { Extension, Mark, Node, mergeAttributes } from '@tiptap/core'
import { Plugin } from '@tiptap/pm/state'
import Document from '@tiptap/extension-document'
import StarterKit from '@tiptap/starter-kit'
import Image from '@tiptap/extension-image'
import TextAlign from '@tiptap/extension-text-align'
import Subscript from '@tiptap/extension-subscript'
import Superscript from '@tiptap/extension-superscript'
import { TextStyle, Color, BackgroundColor } from '@tiptap/extension-text-style'
import { TableKit } from '@tiptap/extension-table'
import { Placeholder } from '@tiptap/extensions'
import { parseVideoUrl } from '../media/video.js'

/**
 * @var {string[]} CLASS_TYPES nodes keeping their class attribute, so theme
 * classes survive an edit and style presets can set them
 */
const CLASS_TYPES = [
    'paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList', 'listItem',
    'codeBlock', 'horizontalRule', 'image', 'video', 'embed', 'table', 'div',
]

/**
 * ClassAttributes keeps the class and id attributes of block nodes.
 */
const ClassAttributes = Extension.create({
    name: 'classAttributes',

    addGlobalAttributes() {
        return [
            {
                types: CLASS_TYPES,
                attributes: {
                    class: {
                        default: null,
                        parseHTML: element => element.getAttribute('class') || null,
                        renderHTML: attributes => (attributes.class ? { class: attributes.class } : {}),
                    },
                },
            },
            {
                types: ['paragraph', 'heading', 'div'],
                attributes: {
                    id: {
                        default: null,
                        parseHTML: element => element.getAttribute('id') || null,
                        renderHTML: attributes => (attributes.id ? { id: attributes.id } : {}),
                    },
                },
            },
        ]
    },
})

/**
 * ClassSpan is an inline span carrying classes, used by inline style presets
 * and to keep the classed spans of existing content.
 */
const ClassSpan = Mark.create({
    name: 'classSpan',

    addAttributes() {
        return {
            class: {
                default: null,
                parseHTML: element => element.getAttribute('class') || null,
            },
        }
    },

    parseHTML() {
        return [{ tag: 'span[class]', consuming: false }]
    },

    renderHTML({ HTMLAttributes }) {
        return ['span', HTMLAttributes, 0]
    },
})

/**
 * Div keeps the layout containers of existing content.
 */
const Div = Node.create({
    name: 'div',
    group: 'block',
    content: 'block+',
    defining: true,

    parseHTML() {
        return [{ tag: 'div', priority: 40 }]
    },

    renderHTML({ HTMLAttributes }) {
        return ['div', HTMLAttributes, 0]
    },
})

/**
 * Video is a video file of the media library.
 */
const Video = Node.create({
    name: 'video',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return {
            src: { default: null },
            title: { default: null },
            width: { default: null },
            height: { default: null },
            poster: { default: null },
            controls: {
                default: true,
                parseHTML: element => element.hasAttribute('controls'),
                renderHTML: attributes => (attributes.controls ? { controls: '' } : {}),
            },
        }
    },

    parseHTML() {
        return [{
            tag: 'video',
            getAttrs: element => {
                const src = element.getAttribute('src') || element.querySelector('source[src]')?.getAttribute('src')
                return src ? { src } : false
            },
        }]
    },

    renderHTML({ HTMLAttributes }) {
        return ['video', mergeAttributes({ preload: 'metadata' }, HTMLAttributes)]
    },

    addCommands() {
        return {
            setVideo: attributes => ({ commands }) => commands.insertContent({ type: this.name, attrs: attributes }),
        }
    },
})

/**
 * Embed is a YouTube, Vimeo or Dailymotion player. Other frames are dropped.
 */
const Embed = Node.create({
    name: 'embed',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return {
            src: { default: null },
            title: { default: null },
            width: { default: 640 },
            height: { default: 360 },
        }
    },

    parseHTML() {
        return [{
            tag: 'iframe[src]',
            getAttrs: element => {
                const video = parseVideoUrl(element.getAttribute('src'))
                return video ? { src: video.src } : false
            },
        }]
    },

    renderHTML({ HTMLAttributes }) {
        return ['iframe', mergeAttributes(HTMLAttributes, {
            allow: 'autoplay; picture-in-picture; encrypted-media',
            allowfullscreen: 'true',
            loading: 'lazy',
            referrerpolicy: 'strict-origin-when-cross-origin',
        })]
    },

    addCommands() {
        return {
            setEmbed: attributes => ({ commands }) => commands.insertContent({ type: this.name, attrs: attributes }),
        }
    },
})

/**
 * ZoneImage is a block image: it is stored as a bare <img>, never wrapped in
 * a paragraph, and can be resized with handles.
 */
const ZoneImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            loading: { default: null },
        }
    },
}).configure({
    inline: false,
    allowBase64: false,
    resize: {
        enabled: true,
        directions: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
        minWidth: 40,
        minHeight: 40,
        alwaysPreserveAspectRatio: true,
    },
})

/**
 * SingleLine blocks new paragraphs in simple zones. Shift+Enter still inserts
 * a line break.
 */
const SingleLine = Extension.create({
    name: 'singleLine',

    addKeyboardShortcuts() {
        return { Enter: () => true }
    },
})

/**
 * InlinePlaceholder shows the placeholder of an empty simple zone. The
 * Placeholder extension decorates empty blocks, which simple zones have none of.
 */
const InlinePlaceholder = Extension.create({
    name: 'inlinePlaceholder',

    addOptions() {
        return { placeholder: '' }
    },

    addProseMirrorPlugins() {
        const placeholder = this.options.placeholder

        return [new Plugin({
            props: {
                attributes: state => (state.doc.content.size === 0
                    ? { class: 'tt-is-empty', 'data-tt-placeholder': placeholder }
                    : {}),
            },
        })]
    },
})

/**
 * buildExtensions returns the extensions of a zone editor. Simple zones hold
 * inline content only: the document cannot contain blocks.
 */
export function buildExtensions({ simple, placeholder }) {
    const link = {
        openOnClick: false,
        HTMLAttributes: { target: null, rel: null, class: null },
    }

    const extensions = [
        TextStyle,
        Color,
        BackgroundColor,
        Subscript,
        Superscript,
        ClassSpan,
        ClassAttributes,
    ]

    if (simple) {
        return [
            Document.extend({ content: 'inline*' }),
            StarterKit.configure({
                document: false,
                blockquote: false,
                bulletList: false,
                orderedList: false,
                listItem: false,
                listKeymap: false,
                codeBlock: false,
                heading: false,
                horizontalRule: false,
                dropcursor: false,
                gapcursor: false,
                trailingNode: false,
                link,
            }),
            SingleLine,
            ...(placeholder ? [InlinePlaceholder.configure({ placeholder })] : []),
            ...extensions,
        ]
    }

    return [
        StarterKit.configure({
            heading: { levels: [1, 2, 3, 4, 5, 6] },
            trailingNode: false,
            link,
        }),
        TextAlign.configure({ types: ['heading', 'paragraph'] }),
        ZoneImage,
        Video,
        Embed,
        Div,
        TableKit.configure({ table: { resizable: false } }),
        ...(placeholder ? [Placeholder.configure({ placeholder })] : []),
        ...extensions,
    ]
}
