import { h } from '../dom.js'
import { t } from '../i18n.js'
import { icon } from '../icons.js'
import { button } from './controls.js'

const POSITIONS = ['bottom-left', 'bottom-right', 'top-left', 'top-right']

/**
 * Launcher is the corner button of the global mode: it opens every zone at
 * once, then becomes the save and cancel bar of the session.
 */
export class Launcher {
    constructor(ui) {
        this.ui = ui

        const position = POSITIONS.includes(ui.config.launcherPosition) ? ui.config.launcherPosition : 'bottom-left'
        this.element = h('div', { class: `tt-launcher tt-launcher--${position}` })

        ui.root.append(this.element)
    }

    /**
     * render shows the state of the session.
     */
    render() {
        const manager = this.ui.manager

        if (!manager.zones.length) {
            this.element.replaceChildren()
            return
        }

        if (!manager.session) {
            this.element.replaceChildren(h('button', {
                type: 'button',
                class: 'tt-launcher__button',
                disabled: manager.busy,
                onClick: () => manager.startSession(),
            }, [
                icon(manager.busy ? 'loader' : 'pencil', 18),
                h('span', { text: manager.busy ? t('launcher.loading') : t('launcher.edit') }),
            ]))

            this.element.querySelector('svg')?.classList.toggle('tt-spin', manager.busy)
            return
        }

        const count = manager.dirtyCount()
        const status = count === 0 ? t('changes.none') : count === 1 ? t('changes.one') : t('changes.many', { count })

        this.element.replaceChildren(h('div', { class: 'tt-launcher__bar' }, [
            h('span', { class: `tt-launcher__status${count ? ' is-dirty' : ''}`, text: manager.busy ? t('session.saving') : status }),
            button(t('session.cancel'), { onClick: () => manager.cancel(), disabled: manager.busy }),
            button(t('session.save'), { icon: manager.busy ? 'loader' : 'check', variant: 'primary', onClick: () => manager.save(), disabled: manager.busy }),
        ]))

        if (manager.busy) {
            this.element.querySelector('.tt-btn--primary svg')?.classList.add('tt-spin')
        }
    }
}
