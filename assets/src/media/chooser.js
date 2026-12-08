import { h } from '../dom.js'
import { t } from '../i18n.js'
import { button } from '../ui/controls.js'
import { pickMedia } from './picker.js'
import { parseVideoUrl } from './video.js'

/**
 * openVideoChooser offers the media library and a video link field in a popover.
 *
 * @param {Ui} ui
 * @param {HTMLElement} anchor
 * @param {{accept: 'video'|'media', folder?: string, width?: number|null, height?: number|null, onPick: function({type: string, src: string, path?: string})}} options
 */
export function openVideoChooser(ui, anchor, { accept, folder, width, height, onPick }) {
    const input = h('input', { class: 'tt-input', type: 'url', placeholder: t('video.url'), 'aria-label': t('video.url') })

    const submitLink = () => {
        const video = parseVideoUrl(input.value)

        if (!video) {
            ui.toast(t('video.invalid'), 'warning')
            input.focus()
            return
        }

        ui.popover.close()
        onPick({ type: 'embed', src: video.src })
    }

    const browse = async () => {
        ui.popover.close()

        const item = await pickMedia(ui, { accept, folder, width, height })
        if (item) {
            onPick(item)
        }
    }

    input.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault()
            submitLink()
        }
    })

    ui.popover.open(anchor, h('div', { class: 'tt-form' }, [
        ui.config.pickerUrl ? button(t('video.library'), { icon: 'folder', onClick: browse, className: 'tt-btn--block' }) : null,
        h('div', { class: 'tt-form__divider', text: t('video.or') }),
        h('div', { class: 'tt-form__row' }, [input, button(t('video.insert'), { variant: 'primary', onClick: submitLink })]),
    ]))
}
