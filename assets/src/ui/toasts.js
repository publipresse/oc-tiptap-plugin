import { h } from '../dom.js'
import { icon } from '../icons.js'

/**
 * Toasts shows short status messages at the bottom of the screen.
 */
export class Toasts {
    constructor(root) {
        this.container = h('div', { class: 'tt-toasts', role: 'status', 'aria-live': 'polite' })
        root.append(this.container)
    }

    /**
     * show displays a message. Sticky messages stay until closed, which is
     * useful for progress messages.
     *
     * @returns {{close: function}}
     */
    show(message, type = 'info', { sticky = false, duration = 4000 } = {}) {
        const element = h('div', { class: `tt-toast tt-toast--${type}` }, [
            sticky ? icon('loader', 16) : null,
            h('span', { text: message }),
        ])

        element.querySelector('svg')?.classList.add('tt-spin')
        this.container.append(element)

        const close = () => element.remove()

        if (!sticky) {
            setTimeout(close, type === 'error' ? duration * 2 : duration)
        }

        return { close }
    }
}
