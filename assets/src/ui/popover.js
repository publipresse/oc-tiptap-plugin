import { h, clamp } from '../dom.js'

/**
 * Popover shows a floating panel under a toolbar button. Only one is open at
 * a time; it closes on outside clicks and Escape.
 */
export class Popover {
    constructor(ui) {
        this.ui = ui
        this.element = null
        this.anchor = null
        this.onClose = null

        document.addEventListener('pointerdown', this.handlePointerDown, true)
        document.addEventListener('keydown', this.handleKeyDown, true)
    }

    /**
     * isOpenFor tells if the popover belongs to a button, to toggle it.
     */
    isOpenFor(anchor) {
        return !!this.element && this.anchor === anchor
    }

    /**
     * open shows content next to an anchor element and focuses its first field.
     */
    open(anchor, content, { onClose } = {}) {
        this.close()

        this.anchor = anchor
        this.onClose = onClose || null
        this.element = h('div', { class: 'tt-popover' }, [content])
        this.ui.root.append(this.element)
        this.position()

        const field = this.element.querySelector('input:not([type="checkbox"]), textarea, select')
        if (field) {
            requestAnimationFrame(() => field.focus())
        }
    }

    /**
     * close removes the popover.
     */
    close() {
        if (!this.element) {
            return
        }

        this.element.remove()
        this.element = null
        this.anchor = null

        const onClose = this.onClose
        this.onClose = null
        onClose?.()
    }

    /**
     * position keeps the popover under its anchor, or above it near the bottom of the screen.
     */
    position() {
        if (!this.element || !this.anchor) {
            return
        }

        if (!this.anchor.isConnected) {
            this.close()
            return
        }

        const anchor = this.anchor.getBoundingClientRect()
        const panel = this.element.getBoundingClientRect()
        let top = anchor.bottom + 6

        if (top + panel.height > window.innerHeight - 8 && anchor.top - panel.height - 6 > 8) {
            top = anchor.top - panel.height - 6
        }

        this.element.style.top = `${Math.round(top)}px`
        this.element.style.left = `${Math.round(clamp(anchor.left, 8, window.innerWidth - panel.width - 8))}px`
    }

    handlePointerDown = event => {
        if (!this.element) {
            return
        }

        const path = event.composedPath()

        if (!path.includes(this.element) && !path.includes(this.anchor)) {
            this.close()
        }
    }

    handleKeyDown = event => {
        if (this.element && event.key === 'Escape') {
            event.stopPropagation()
            this.close()
        }
    }
}
