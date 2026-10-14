import { h, clamp } from '../dom.js'
import { t } from '../i18n.js'
import { button, iconButton } from './controls.js'
import { TOOLS, mediaTools, selectedMedia } from '../editor/tools.js'

/**
 * Toolbar floats above the text zone being edited. It sticks to the top of
 * the screen while the zone scrolls, and follows the zone otherwise.
 */
export class Toolbar {
    constructor(ui) {
        this.ui = ui
        this.zone = null
        this.editor = null
        this.controls = []
        this.mediaKey = null

        this.element = h('div', { class: 'tt-toolbar', role: 'toolbar', hidden: true })

        // Clicking a tool must not take the focus, nor the selection, away from the editor
        this.element.addEventListener('mousedown', event => {
            if (!event.target.closest('input, textarea, select')) {
                event.preventDefault()
            }
        })

        ui.root.append(this.element)
    }

    /**
     * attach shows the toolbar of a text zone.
     */
    attach(zone) {
        if (this.zone === zone) {
            this.update()
            return
        }

        this.detach()

        this.zone = zone
        this.editor = zone.editor
        this.build()
        this.editor.on('transaction', this.update)
        this.element.hidden = !this.controls.length && this.ui.manager.isGlobal
        this.update()
    }

    /**
     * detach hides the toolbar.
     */
    detach() {
        if (this.editor) {
            this.editor.off('transaction', this.update)
        }

        this.ui.popover.close()
        this.zone = null
        this.editor = null
        this.controls = []
        this.mediaKey = null
        this.element.replaceChildren()
        this.element.hidden = true
    }

    /**
     * build creates the tool buttons of the zone, groups being separated by `|`.
     */
    build() {
        const groups = [[]]

        for (const name of this.zone.options.toolbar || []) {
            if (name === '|') {
                groups.push([])
                continue
            }

            const tool = TOOLS[name]

            if (!tool || (tool.block && this.zone.isSimple) || (tool.available && !tool.available(this.ui))) {
                continue
            }

            groups[groups.length - 1].push(this.createControl(tool))
        }

        this.mediaGroup = h('div', { class: 'tt-toolbar__group tt-toolbar__media', hidden: true })

        const children = groups
            .filter(group => group.length)
            .map(group => h('div', { class: 'tt-toolbar__group' }, group))

        children.push(this.mediaGroup)

        if (!this.ui.manager.isGlobal) {
            children.push(h('div', { class: 'tt-toolbar__group tt-toolbar__actions' }, [
                button(t('zone.cancel'), { onClick: () => this.ui.manager.cancel() }),
                button(t('zone.save'), { icon: 'check', variant: 'primary', onClick: () => this.ui.manager.save() }),
            ]))
        }

        this.element.replaceChildren(...children)
    }

    /**
     * createControl creates the button of a tool.
     */
    createControl(tool) {
        const label = typeof tool.label === 'function' ? tool.label() : t(tool.label)

        const element = iconButton(tool.icon, label, () => {
            if (tool.popover) {
                if (this.ui.popover.isOpenFor(element)) {
                    this.ui.popover.close()
                }
                else {
                    tool.popover(this.context(), element)
                }
            }
            else {
                tool.run(this.context(), element)
            }
        })

        if (tool.popover) {
            element.setAttribute('aria-haspopup', 'true')
        }

        this.controls.push({ tool, element })

        return element
    }

    /**
     * context is passed to the tools.
     */
    context() {
        return { editor: this.editor, zone: this.zone, ui: this.ui }
    }

    /**
     * update reflects the editor state on the buttons.
     */
    update = () => {
        if (!this.editor || this.editor.isDestroyed) {
            return
        }

        for (const { tool, element } of this.controls) {
            const isActive = !!tool.active?.(this.editor)
            element.classList.toggle('is-active', isActive)
            element.setAttribute('aria-pressed', isActive ? 'true' : 'false')
            element.disabled = tool.enabled ? !tool.enabled(this.editor) : false
        }

        this.updateMediaGroup()
        this.ui.schedulePosition()
    }

    /**
     * updateMediaGroup shows the actions of a selected image or video.
     */
    updateMediaGroup() {
        const media = selectedMedia(this.editor)
        const key = media ? `${media.pos}:${media.node.type.name}:${media.node.attrs.src}` : null

        if (key === this.mediaKey) {
            return
        }

        this.mediaKey = key
        this.mediaGroup.hidden = !media
        this.mediaGroup.replaceChildren(...mediaTools(this.context()).map(tool => {
            const element = iconButton(tool.icon, tool.label, () => tool.run(this.context(), element))
            return element
        }))
    }

    /**
     * position places the toolbar above the zone, below it when there is no
     * room above, or stuck to the top of the screen while the zone scrolls.
     */
    position() {
        if (!this.zone || this.element.hidden) {
            return
        }

        // Measured at the left edge, a fixed element shrinks to the room left on its right
        this.element.style.left = '0px'

        const zone = this.zone.element.getBoundingClientRect()
        const bar = this.element.getBoundingClientRect()
        const margin = 8
        let top = zone.top - bar.height - margin

        if (top < margin) {
            top = zone.top >= 0 && zone.bottom + margin + bar.height <= window.innerHeight - margin
                ? zone.bottom + margin
                : Math.min(margin, zone.bottom - bar.height - margin)
        }

        this.element.style.top = `${Math.round(top)}px`
        this.element.style.left = `${Math.round(clamp(zone.left, margin, window.innerWidth - bar.width - margin))}px`
    }
}
