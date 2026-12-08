import { Selection } from '@tiptap/pm/state'
import { h } from '../dom.js'
import { t } from '../i18n.js'
import { button, menu } from '../ui/controls.js'
import { promptText } from '../ui/modal.js'
import { pickMedia } from '../media/picker.js'
import { openVideoChooser } from '../media/chooser.js'
import { editImage, canRetouch } from '../media/image-editor.js'
import { applyStyle, canApplyStyle, isStyleActive } from './styles.js'

/**
 * Tools available in the toolbar. Names follow TinyMCE so FrontEditor
 * presets keep working; unknown names are ignored.
 *
 * A tool runs a command, or opens a popover next to its button. Block tools
 * are not offered in simple zones.
 *
 * @typedef {{editor: Editor, zone: TextZone, ui: Ui}} ToolContext
 */

const chain = ({ editor }) => editor.chain().focus()

/**
 * insertBlock inserts an image or video without replacing a selected one,
 * then puts the caret after it so typing cannot replace it either.
 */
const insertBlock = (context, content) => {
    const { selection } = context.editor.state
    const commands = selection.node ? chain(context).insertContentAt(selection.to, content) : chain(context).insertContent(content)

    return commands.command(({ tr }) => {
        if (tr.selection.node) {
            tr.setSelection(Selection.near(tr.doc.resolve(tr.selection.to), 1))
        }

        return true
    }).run()
}

const mark = (iconName, command, markName) => ({
    icon: iconName,
    label: `tool.${iconName}`,
    run: context => chain(context)[command]().run(),
    active: editor => editor.isActive(markName),
})

const align = (name, value) => ({
    block: true,
    icon: name,
    label: `tool.${name}`,
    run: context => chain(context).setTextAlign(value).run(),
    active: editor => editor.isActive({ textAlign: value }),
})

const heading = level => ({
    block: true,
    icon: `h${level}`,
    label: () => t('tool.heading', { level }),
    run: context => chain(context).toggleHeading({ level }).run(),
    active: editor => editor.isActive('heading', { level }),
})

export const TOOLS = {
    undo: { icon: 'undo', label: 'tool.undo', run: context => chain(context).undo().run(), enabled: editor => editor.can().undo() },
    redo: { icon: 'redo', label: 'tool.redo', run: context => chain(context).redo().run(), enabled: editor => editor.can().redo() },
    p: { block: true, icon: 'p', label: 'tool.p', run: context => chain(context).setParagraph().run(), active: editor => editor.isActive('paragraph') },
    h1: heading(1),
    h2: heading(2),
    h3: heading(3),
    h4: heading(4),
    h5: heading(5),
    h6: heading(6),
    bold: mark('bold', 'toggleBold', 'bold'),
    italic: mark('italic', 'toggleItalic', 'italic'),
    underline: mark('underline', 'toggleUnderline', 'underline'),
    strikethrough: mark('strikethrough', 'toggleStrike', 'strike'),
    subscript: mark('subscript', 'toggleSubscript', 'subscript'),
    superscript: mark('superscript', 'toggleSuperscript', 'superscript'),
    inlinecode: mark('inlinecode', 'toggleCode', 'code'),
    link: { icon: 'link', label: 'tool.link', popover: openLinkPopover, active: editor => editor.isActive('link') },
    unlink: {
        icon: 'unlink',
        label: 'tool.unlink',
        run: context => chain(context).extendMarkRange('link').unsetLink().run(),
        enabled: editor => editor.isActive('link'),
    },
    forecolor: {
        icon: 'forecolor',
        label: 'tool.forecolor',
        popover: (context, anchor) => openColorPopover(context, anchor, 'text'),
        active: editor => !!editor.getAttributes('textStyle').color,
    },
    backcolor: {
        icon: 'backcolor',
        label: 'tool.backcolor',
        popover: (context, anchor) => openColorPopover(context, anchor, 'background'),
        active: editor => !!editor.getAttributes('textStyle').backgroundColor,
    },
    bullist: { block: true, icon: 'bullist', label: 'tool.bullist', run: context => chain(context).toggleBulletList().run(), active: editor => editor.isActive('bulletList') },
    numlist: { block: true, icon: 'numlist', label: 'tool.numlist', run: context => chain(context).toggleOrderedList().run(), active: editor => editor.isActive('orderedList') },
    blockquote: { block: true, icon: 'blockquote', label: 'tool.blockquote', run: context => chain(context).toggleBlockquote().run(), active: editor => editor.isActive('blockquote') },
    hr: { block: true, icon: 'hr', label: 'tool.hr', run: context => chain(context).setHorizontalRule().run() },
    alignleft: align('alignleft', 'left'),
    aligncenter: align('aligncenter', 'center'),
    alignright: align('alignright', 'right'),
    alignjustify: align('alignjustify', 'justify'),
    styles: { icon: 'styles', label: 'tool.styles', popover: openStylesMenu },
    image: { block: true, icon: 'image', label: 'tool.image', run: insertImage, available: ui => !!ui.config.pickerUrl },
    media: { block: true, icon: 'media', label: 'tool.media', popover: (context, anchor) => openVideoPopover(context, anchor) },
    table: { block: true, icon: 'table', label: 'tool.table', popover: openTableMenu, active: editor => editor.isActive('table') },
    removeformat: {
        icon: 'removeformat',
        label: 'tool.removeformat',
        run: context => (context.zone.isSimple ? chain(context).unsetAllMarks() : chain(context).unsetAllMarks().clearNodes()).run(),
    },
    code: { icon: 'code', label: 'tool.code', run: editSource },
}

TOOLS.video = TOOLS.media

/**
 * selectedMedia returns the image, video or embed node selected in the editor.
 */
export function selectedMedia(editor) {
    const { node, from } = editor.state.selection

    return node && ['image', 'video', 'embed'].includes(node.type.name) ? { node, pos: from } : null
}

/**
 * mediaTools returns the actions shown in the toolbar when a media node is selected.
 *
 * @returns {Array<{icon: string, label: string, run: function(ToolContext, HTMLElement)}>}
 */
export function mediaTools(context) {
    const media = selectedMedia(context.editor)

    if (!media) {
        return []
    }

    const isImage = media.node.type.name === 'image'
    const tools = [{
        icon: 'replace',
        label: t('media.replace'),
        run: (context, anchor) => (isImage ? replaceImage(context, media) : openVideoPopover(context, anchor, { replace: true })),
    }]

    if (isImage && canRetouch(context.ui, media.node.attrs.src)) {
        tools.push({ icon: 'retouch', label: t('media.edit'), run: context => retouchImage(context, media) })
    }

    tools.push(
        { icon: 'alt', label: isImage ? t('media.alt') : t('dialog.videoTitle'), run: context => editMediaText(context, media) },
        { icon: 'trash', label: t('media.remove'), run: context => chain(context).deleteSelection().run() }
    )

    return tools
}

//
// Images and videos
//

/**
 * imagePickerOptions opens the media library on the zone folder, reducing
 * uploaded images to the size the zone displays.
 */
function imagePickerOptions(context) {
    const { folder, width, height } = context.zone.options

    return { accept: 'image', folder, width, height }
}

async function insertImage(context) {
    const item = await pickMedia(context.ui, imagePickerOptions(context))

    if (item) {
        insertBlock(context, { type: 'image', attrs: { src: item.src, alt: '' } })
    }
    else {
        context.editor.commands.focus()
    }
}

async function replaceImage(context, { pos }) {
    const item = await pickMedia(context.ui, imagePickerOptions(context))

    if (item) {
        chain(context).setNodeSelection(pos).updateAttributes('image', { src: item.src, width: null, height: null }).run()
    }
    else {
        context.editor.commands.focus()
    }
}

async function retouchImage(context, { node, pos }) {
    const { width, height, handler } = context.zone.options
    const result = await editImage(context.ui, { src: node.attrs.src, handler, limit: { width, height } })

    if (result) {
        chain(context).setNodeSelection(pos).updateAttributes('image', { src: result.src }).run()
    }
    else {
        context.editor.commands.focus()
    }
}

async function editMediaText(context, { node, pos }) {
    const isImage = node.type.name === 'image'
    const attribute = isImage ? 'alt' : 'title'

    const value = await promptText(context.ui, {
        title: isImage ? t('dialog.altTitle') : t('dialog.videoTitle'),
        help: isImage ? t('dialog.altHelp') : t('dialog.videoHelp'),
        value: node.attrs[attribute] || '',
    })

    if (value === null) {
        context.editor.commands.focus()
        return
    }

    chain(context).setNodeSelection(pos).updateAttributes(node.type.name, { [attribute]: isImage ? value.trim() : value.trim() || null }).run()
}

function openVideoPopover(context, anchor, { replace = false } = {}) {
    openVideoChooser(context.ui, anchor, {
        accept: 'video',
        folder: context.zone.options.folder,
        onPick: item => {
            const content = { type: item.type === 'embed' ? 'embed' : 'video', attrs: { src: item.src } }

            if (replace) {
                chain(context).insertContent(content).run()
            }
            else {
                insertBlock(context, content)
            }
        },
    })
}

//
// Formatting
//

function openLinkPopover(context, anchor) {
    const { editor, ui } = context
    const attributes = editor.getAttributes('link')

    const input = h('input', { class: 'tt-input', type: 'text', placeholder: t('link.url'), 'aria-label': t('tool.link') })
    input.value = attributes.href || ''

    const newTab = h('input', { type: 'checkbox' })
    newTab.checked = attributes.target === '_blank'

    const apply = () => {
        const href = input.value.trim()
        ui.popover.close()

        if (!href) {
            chain(context).extendMarkRange('link').unsetLink().run()
            return
        }

        const link = { href, target: newTab.checked ? '_blank' : null, rel: newTab.checked ? 'noopener' : null }

        if (editor.state.selection.empty && !editor.isActive('link')) {
            chain(context).insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: link }] }).run()
        }
        else {
            chain(context).extendMarkRange('link').setLink(link).run()
        }
    }

    input.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault()
            apply()
        }
    })

    ui.popover.open(anchor, h('div', { class: 'tt-form' }, [
        input,
        h('label', { class: 'tt-check' }, [newTab, h('span', { text: t('link.newTab') })]),
        h('div', { class: 'tt-form__actions' }, [
            attributes.href ? button(t('link.remove'), {
                variant: 'danger',
                onClick: () => {
                    ui.popover.close()
                    chain(context).extendMarkRange('link').unsetLink().run()
                },
            }) : null,
            button(t('link.apply'), { variant: 'primary', onClick: apply }),
        ]),
    ]))
}

function openColorPopover(context, anchor, kind) {
    const { editor, ui } = context
    const palette = ui.config.colors?.[kind] || []
    const attribute = kind === 'text' ? 'color' : 'backgroundColor'
    const current = editor.getAttributes('textStyle')[attribute]

    const apply = color => {
        ui.popover.close()

        const commands = chain(context)

        if (kind === 'text') {
            (color ? commands.setColor(color) : commands.unsetColor()).run()
        }
        else {
            (color ? commands.setBackgroundColor(color) : commands.unsetBackgroundColor()).run()
        }
    }

    let content

    if (palette.length) {
        content = h('div', { class: 'tt-swatches' }, [
            h('button', { type: 'button', class: 'tt-swatch tt-swatch--none', title: t('color.remove'), 'aria-label': t('color.remove'), onClick: () => apply(null) }),
            ...palette.map(({ color, name }) => {
                const swatch = h('button', {
                    type: 'button',
                    class: `tt-swatch${current === color ? ' is-active' : ''}`,
                    title: name,
                    'aria-label': name,
                    onClick: () => apply(color),
                })
                swatch.style.background = color

                return swatch
            }),
        ])
    }
    else {
        const input = h('input', { class: 'tt-color-input', type: 'color', value: /^#[0-9a-f]{6}$/i.test(current || '') ? current : '#000000' })

        content = h('div', { class: 'tt-form__row' }, [
            input,
            button(t('color.remove'), { onClick: () => apply(null) }),
            button(t('color.apply'), { variant: 'primary', onClick: () => apply(input.value) }),
        ])
    }

    ui.popover.open(anchor, content)
}

function openStylesMenu(context, anchor) {
    const { editor, zone, ui } = context
    const presets = ui.config.styles || {}
    const styles = presets[zone.options.styles] || Object.values(presets)[0] || []

    if (!styles.length) {
        ui.popover.open(anchor, h('div', { class: 'tt-menu__empty', text: t('styles.empty') }))
        return
    }

    ui.popover.open(anchor, menu(styles.map(style => ({
        label: style.title,
        active: isStyleActive(editor, style),
        disabled: !canApplyStyle(editor, style),
        onClick: () => {
            ui.popover.close()
            applyStyle(editor, style)
        },
    }))))
}

function openTableMenu(context, anchor) {
    const { editor, ui } = context

    const item = (key, command, variant) => ({
        label: t(key),
        variant,
        disabled: !command(editor.can().chain().focus()).run(),
        onClick: () => {
            ui.popover.close()
            command(chain(context)).run()
        },
    })

    const items = editor.isActive('table')
        ? [
            item('table.addRowBefore', commands => commands.addRowBefore()),
            item('table.addRowAfter', commands => commands.addRowAfter()),
            item('table.deleteRow', commands => commands.deleteRow()),
            'separator',
            item('table.addColumnBefore', commands => commands.addColumnBefore()),
            item('table.addColumnAfter', commands => commands.addColumnAfter()),
            item('table.deleteColumn', commands => commands.deleteColumn()),
            'separator',
            item('table.toggleHeaderRow', commands => commands.toggleHeaderRow()),
            item('table.delete', commands => commands.deleteTable(), 'danger'),
        ]
        : [item('table.insert', commands => commands.insertTable({ rows: 3, cols: 3, withHeaderRow: true }))]

    ui.popover.open(anchor, menu(items))
}

async function editSource(context) {
    const { editor, ui } = context

    const value = await promptText(ui, {
        title: t('dialog.sourceTitle'),
        help: t('dialog.sourceHelp'),
        value: formatHtml(context.zone.value()),
        multiline: true,
    })

    if (value === null) {
        editor.commands.focus()
        return
    }

    chain(context).setContent(value, { emitUpdate: true }).run()
}

/**
 * formatHtml puts each block on its own line to make the source readable.
 */
function formatHtml(html) {
    return html.replace(/(<\/(?:p|h[1-6]|ul|ol|li|blockquote|div|table|thead|tbody|tr|pre)>|<hr>|<img[^>]*>|<\/video>|<\/iframe>)/g, '$1\n').trim()
}
