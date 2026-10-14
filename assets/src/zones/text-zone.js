import { Editor } from '@tiptap/core'
import { buildExtensions } from '../editor/extensions.js'
import { htmlToElement, snapshotAttributes, restoreAttributes } from '../dom.js'

/**
 * TextZone edits a text zone in place: the zone element itself becomes the
 * editable root, so the theme's styles apply while editing and no wrapper
 * ends up in the saved content.
 */
export class TextZone {
    constructor(manager, element, options) {
        this.kind = 'text'
        this.manager = manager
        this.element = element
        this.options = options
        this.id = options.id
        this.editor = null
        this.snapshot = null
        this.initialValue = ''
    }

    get isActive() {
        return !!this.editor
    }

    get isSimple() {
        return this.options.mode === 'simple'
    }

    /**
     * activate mounts the editor on the zone with its stored markup.
     */
    activate(markup) {
        if (this.editor) {
            return
        }

        this.snapshot = {
            html: this.element.innerHTML,
            attributes: snapshotAttributes(this.element),
        }

        this.editor = new Editor({
            element: { mount: this.element },
            content: markup ?? this.element.innerHTML,
            extensions: buildExtensions({ simple: this.isSimple, placeholder: this.options.placeholder }),
            autofocus: false,
        })

        this.editor.on('focus', () => this.manager.focusZone(this))
        this.editor.on('update', () => this.manager.changed())
        this.initialValue = this.value()
    }

    /**
     * value returns the HTML to save, empty for an empty document.
     */
    value() {
        return !this.editor || this.editor.isEmpty ? '' : unwrapListParagraphs(this.editor.getHTML())
    }

    /**
     * isDirty tells if the zone changed since it was opened.
     */
    isDirty() {
        return !!this.editor && this.value() !== this.initialValue
    }

    /**
     * payload is sent to the server when saving.
     */
    payload() {
        return { props: this.options.props, html: this.value() }
    }

    /**
     * focus puts the caret at the end of the zone.
     */
    focus() {
        this.editor?.commands.focus('end')
    }

    /**
     * deactivate removes the editor, showing the HTML rendered by the server
     * after a save, or the original HTML otherwise.
     */
    deactivate(rendered) {
        if (!this.editor) {
            return
        }

        this.editor.destroy()
        this.editor = null

        restoreAttributes(this.element, this.snapshot.attributes)

        if (rendered === undefined) {
            this.element.innerHTML = this.snapshot.html
        }
        else {
            this.element.innerHTML = htmlToElement(rendered)?.innerHTML ?? ''
        }

        this.snapshot = null
    }
}

/**
 * unwrapListParagraphs turns `<li><p>Text</p></li>` back into `<li>Text</li>`.
 * The editor schema wraps list item text in a paragraph, which themes style
 * with paragraph margins; plain list items are what content usually holds.
 */
function unwrapListParagraphs(html) {
    if (!html.includes('<li')) {
        return html
    }

    const template = document.createElement('template')
    template.innerHTML = html

    for (const item of template.content.querySelectorAll('li')) {
        const [first, ...others] = item.children

        if (first?.tagName !== 'P' || first.attributes.length || others.some(child => !['UL', 'OL'].includes(child.tagName))) {
            continue
        }

        first.replaceWith(...first.childNodes)
    }

    return template.innerHTML
}
