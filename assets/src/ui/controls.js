import { h } from '../dom.js'
import { icon } from '../icons.js'

/**
 * button creates a labelled button, optionally with an icon.
 *
 * @param {string} label
 * @param {{icon?: string, variant?: string, onClick?: function, disabled?: boolean, title?: string, className?: string}} options
 */
export function button(label, { icon: iconName, variant, onClick, disabled, title, className } = {}) {
    return h('button', {
        type: 'button',
        class: ['tt-btn', variant ? `tt-btn--${variant}` : '', className || ''].join(' ').trim(),
        title: title || null,
        disabled: !!disabled,
        onClick,
    }, [iconName ? icon(iconName, 16) : null, label ? h('span', { text: label }) : null])
}

/**
 * iconButton creates a square button labelled for assistive technologies only.
 */
export function iconButton(iconName, label, onClick, { variant, size = 18 } = {}) {
    return h('button', {
        type: 'button',
        class: `tt-btn tt-btn--icon${variant ? ` tt-btn--${variant}` : ''}`,
        title: label,
        'aria-label': label,
        onClick,
    }, [icon(iconName, size)])
}

/**
 * menu creates a vertical list of actions.
 *
 * @param {Array<{label: string, onClick: function, active?: boolean, disabled?: boolean, variant?: string}|'separator'>} items
 */
export function menu(items) {
    return h('div', { class: 'tt-menu', role: 'menu' }, items.map(item => {
        if (item === 'separator') {
            return h('div', { class: 'tt-menu__separator', role: 'separator' })
        }

        const element = button(item.label, {
            variant: item.variant,
            onClick: item.onClick,
            disabled: item.disabled,
            className: `tt-menu__item${item.active ? ' is-active' : ''}`,
        })
        element.setAttribute('role', 'menuitem')

        return element
    }))
}
