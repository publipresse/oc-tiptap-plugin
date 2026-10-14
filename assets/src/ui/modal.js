import { h } from '../dom.js'
import { t } from '../i18n.js'
import { button, iconButton } from './controls.js'

/**
 * openModal shows a dialog over the page.
 *
 * @param {Ui} ui
 * @param {{title: string, body: Node|Node[], footer?: Node[], size?: string, dismissible?: boolean, onClose?: function}} options
 * @returns {{close: function, element: HTMLElement}}
 */
export function openModal(ui, { title, body, footer, size = 'md', dismissible = true, onClose }) {
    let closed = false

    const close = () => {
        if (closed) {
            return
        }

        closed = true
        backdrop.remove()
        lockPageScroll(false)
        document.removeEventListener('keydown', handleKeyDown, true)
        onClose?.()
    }

    const handleKeyDown = event => {
        if (event.key === 'Escape') {
            event.stopPropagation()
            close()
        }
    }

    const backdrop = h('div', {
        class: 'tt-modal-backdrop',
        onPointerdown: event => {
            if (dismissible && event.target === backdrop) {
                close()
            }
        },
    }, [
        h('div', { class: `tt-modal tt-modal--${size}`, role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, [
            h('div', { class: 'tt-modal__header' }, [
                h('h2', { class: 'tt-modal__title', text: title }),
                iconButton('close', t('dialog.close'), close),
            ]),
            h('div', { class: 'tt-modal__body' }, [].concat(body)),
            footer ? h('div', { class: 'tt-modal__footer' }, footer) : null,
        ]),
    ])

    ui.popover.close()
    ui.root.append(backdrop)
    lockPageScroll(true)
    document.addEventListener('keydown', handleKeyDown, true)

    return { close, element: backdrop }
}

let openModals = 0

/**
 * lockPageScroll keeps the page still behind dialogs, wheel events would
 * otherwise chain from the dialog to the page.
 */
function lockPageScroll(isLocked) {
    openModals = Math.max(0, openModals + (isLocked ? 1 : -1))
    document.documentElement.classList.toggle('tt-modal-open', openModals > 0)
}

/**
 * promptText asks for a text value, resolving null when cancelled.
 *
 * @param {Ui} ui
 * @param {{title: string, help?: string, value?: string, multiline?: boolean}} options
 * @returns {Promise<string|null>}
 */
export function promptText(ui, { title, help, value = '', multiline = false }) {
    return new Promise(resolve => {
        let result = null

        const field = multiline
            ? h('textarea', { class: 'tt-input', rows: 18, spellcheck: 'false' })
            : h('input', { class: 'tt-input', type: 'text' })

        field.value = value

        const submit = () => {
            result = field.value
            modal.close()
        }

        field.addEventListener('keydown', event => {
            if (event.key === 'Enter' && (!multiline || event.ctrlKey || event.metaKey)) {
                event.preventDefault()
                submit()
            }
        })

        const modal = openModal(ui, {
            title,
            size: multiline ? 'wide' : 'md',
            body: [help ? h('p', { class: 'tt-modal__help', text: help }) : null, field].filter(Boolean),
            footer: [
                button(t('dialog.cancel'), { onClick: () => modal.close() }),
                button(t('dialog.ok'), { variant: 'primary', onClick: submit }),
            ],
            onClose: () => resolve(result),
        })

        requestAnimationFrame(() => {
            field.focus()

            if (!multiline) {
                field.select()
            }
        })
    })
}
