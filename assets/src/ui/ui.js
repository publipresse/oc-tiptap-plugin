import { h } from '../dom.js'
import uiCss from '../styles/ui.css'
import pageCss from '../styles/page.css'
import { Toasts } from './toasts.js'
import { Popover } from './popover.js'
import { Toolbar } from './toolbar.js'
import { Overlay } from './overlay.js'
import { Launcher } from './launcher.js'

/**
 * Ui owns the editor interface. It lives in a shadow root so the theme's CSS
 * cannot restyle it; only the zone outlines are page styles.
 */
export class Ui {
    constructor(manager) {
        this.manager = manager
        this.config = manager.config

        const accent = this.config.accentColor || '#2563eb'

        // data-lenis-prevent keeps smooth scroll libraries from hijacking the wheel in menus and dialogs
        this.host = h('div', { id: 'tiptap-editor-ui', 'data-lenis-prevent': true })
        this.host.style.cssText = 'position:fixed;top:0;left:0;width:0;height:0;z-index:2147483647;'
        this.shadow = this.host.attachShadow({ mode: 'open' })
        this.root = h('div', { class: 'tt-root' })
        this.root.style.setProperty('--accent', accent)
        this.shadow.append(h('style', { text: uiCss }), this.root)

        this.pageStyle = h('style', { id: 'tiptap-editor-page', text: pageCss })
        document.documentElement.style.setProperty('--tt-accent', accent)

        this.toasts = new Toasts(this.root)
        this.popover = new Popover(this)
        this.overlay = new Overlay(this)
        this.toolbar = new Toolbar(this)
        this.launcher = manager.isGlobal ? new Launcher(this) : null

        this.positionScheduled = false
        this.resizeObserver = new ResizeObserver(this.schedulePosition)

        window.addEventListener('scroll', this.schedulePosition, { passive: true, capture: true })
        window.addEventListener('resize', this.schedulePosition, { passive: true })
    }

    /**
     * mount attaches the interface to the page, again after a page swap.
     */
    mount() {
        if (!this.host.isConnected) {
            document.body.append(this.host)
        }

        if (!this.pageStyle.isConnected) {
            document.head.append(this.pageStyle)
        }
    }

    /**
     * refresh redraws what depends on the zones and the session.
     */
    refresh() {
        this.overlay.render()
        this.launcher?.render()
        this.schedulePosition()
    }

    /**
     * schedulePosition repositions the floating elements on the next frame.
     */
    schedulePosition = () => {
        if (this.positionScheduled) {
            return
        }

        this.positionScheduled = true

        requestAnimationFrame(() => {
            this.positionScheduled = false
            this.toolbar.position()
            this.overlay.position()
            this.popover.position()
        })
    }

    /**
     * observe repositions the interface when a zone changes size.
     */
    observe(element) {
        this.resizeObserver.observe(element)
    }

    /**
     * toast shows a short message.
     */
    toast(message, type = 'info') {
        return this.toasts.show(message, type)
    }

    /**
     * setSuspended hides the interface, except messages, while the image editor is open.
     */
    setSuspended(isSuspended) {
        this.root.classList.toggle('is-suspended', isSuspended)
    }
}
