import { h, clamp } from '../dom.js'
import { t } from '../i18n.js'
import { icon } from '../icons.js'
import { button, iconButton } from './controls.js'
import { canRetouch } from '../media/image-editor.js'

/**
 * Overlay draws the buttons attached to zones: the pencil opening a zone in
 * inline mode, and the action bar of media zones being edited.
 */
export class Overlay {
    constructor(ui) {
        this.ui = ui
        this.entries = []
        this.hovered = null
        this.hideTimer = null
        this.isTouch = window.matchMedia('(hover: none)').matches

        this.layer = h('div', { class: 'tt-layer' })
        ui.root.append(this.layer)

        if (!ui.manager.isGlobal && !this.isTouch) {
            document.addEventListener('pointerover', this.handlePointerOver, true)
        }
    }

    /**
     * render rebuilds the buttons for the current state of the zones.
     */
    render() {
        const manager = this.ui.manager
        this.entries = []

        for (const zone of manager.zones) {
            if (!zone.element.isConnected) {
                continue
            }

            if (zone.kind === 'media' && zone.isActive) {
                this.entries.push({ zone, element: this.mediaBar(zone), kind: 'bar' })
            }
            else if (!manager.isGlobal && !zone.isActive && !manager.busy && (this.isTouch || this.hovered === zone)) {
                this.entries.push({ zone, element: this.pencil(zone), kind: 'pencil' })
            }
        }

        this.layer.replaceChildren(...this.entries.map(entry => entry.element))
        this.entries.forEach(entry => this.ui.observe(entry.zone.element))
        this.position()
    }

    /**
     * position keeps the buttons on their zone.
     */
    position() {
        const margin = 8

        for (const { zone, element, kind } of this.entries) {
            const rect = zone.element.getBoundingClientRect()
            const size = element.getBoundingClientRect()
            let top
            let left

            if (kind === 'pencil') {
                const isSmall = rect.height < size.height + margin * 2
                top = isSmall ? rect.top + (rect.height - size.height) / 2 : rect.top + 6
                left = isSmall ? rect.right + 6 : rect.right - size.width - 6
            }
            else {
                const fits = rect.width >= size.width + margin * 2 && rect.height >= size.height + margin * 2
                top = fits ? rect.top + margin : rect.top - size.height - 6
                left = fits ? rect.right - size.width - margin : rect.left
            }

            element.style.top = `${Math.round(clamp(top, margin, window.innerHeight - size.height - margin))}px`
            element.style.left = `${Math.round(clamp(left, margin, window.innerWidth - size.width - margin))}px`
            element.style.visibility = rect.bottom < 0 || rect.top > window.innerHeight ? 'hidden' : ''
        }
    }

    /**
     * pencil opens a zone in inline mode.
     */
    pencil(zone) {
        return h('button', {
            type: 'button',
            class: 'tt-pencil',
            title: t('zone.edit'),
            'aria-label': t('zone.edit'),
            onClick: () => this.ui.manager.editZone(zone),
        }, [icon('pencil', 15)])
    }

    /**
     * mediaBar lists the actions of a media zone being edited.
     */
    mediaBar(zone) {
        const manager = this.ui.manager
        const value = zone.value
        const children = []

        const choose = button(value ? t('media.replace') : t('media.choose'), {
            icon: value ? 'replace' : 'folder',
            onClick: () => zone.choose(choose),
        })
        children.push(choose)

        if (value?.type === 'image' && canRetouch(this.ui, value.src)) {
            children.push(iconButton('retouch', t('media.edit'), () => zone.retouch()))
        }

        if (value) {
            children.push(
                iconButton('alt', value.type === 'image' ? t('media.alt') : t('dialog.videoTitle'), () => zone.editText()),
                iconButton('trash', t('media.remove'), () => zone.clear())
            )
        }

        if (!manager.isGlobal) {
            children.push(
                h('span', { class: 'tt-separator' }),
                iconButton('close', t('zone.cancel'), () => manager.cancel()),
                iconButton('check', t('zone.save'), () => manager.save(), { variant: 'primary' })
            )
        }

        return h('div', { class: 'tt-media-bar' }, children)
    }

    handlePointerOver = event => {
        if (event.target === this.ui.host) {
            clearTimeout(this.hideTimer)
            return
        }

        const element = event.target.closest?.('[data-tiptap]')
        const zone = element ? this.ui.manager.zoneFor(element) : null

        clearTimeout(this.hideTimer)

        if (zone) {
            if (this.hovered !== zone) {
                this.hovered = zone
                this.render()
            }
        }
        else if (this.hovered) {
            this.hideTimer = setTimeout(() => {
                this.hovered = null
                this.render()
            }, 400)
        }
    }
}
