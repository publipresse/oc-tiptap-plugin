import { h, relativeUrl } from '../dom.js'
import { t } from '../i18n.js'
import { openModal } from '../ui/modal.js'

const FILTERS = { image: 'image', video: 'video', media: 'everything' }

/**
 * pickMedia opens October's media manager in a frame and resolves with the
 * chosen file, or null when cancelled. Images uploaded in the frame are
 * reduced to the width and height of the zone.
 *
 * @param {Ui} ui
 * @param {{accept?: 'image'|'video'|'media', folder?: string, width?: number|null, height?: number|null}} options
 * @returns {Promise<{type: 'image'|'video', path: string, src: string}|null>}
 */
export function pickMedia(ui, { accept = 'image', folder = '', width = null, height = null } = {}) {
    return new Promise(resolve => {
        if (!ui.config.pickerUrl) {
            ui.toast(t('media.noAccess'), 'error')
            resolve(null)
            return
        }

        const url = new URL(ui.config.pickerUrl, window.location.href)
        url.searchParams.set('filter', FILTERS[accept] || 'everything')

        if (folder) {
            url.searchParams.set('folder', folder)
        }

        // The media manager posts its uploads to the frame URL
        for (const [name, value] of Object.entries({ width, height })) {
            if (value) {
                url.searchParams.set(name, value)
            }
        }

        let result = null
        const frame = h('iframe', { class: 'tt-picker-frame', src: url.toString(), title: t('media.pickerTitle') })

        const handleMessage = event => {
            if (event.source !== frame.contentWindow || event.data?.source !== 'tiptap-media-picker') {
                return
            }

            if (event.data.command === 'cancel') {
                modal.close()
                return
            }

            if (event.data.command !== 'insert') {
                return
            }

            const item = event.data.items?.[0]

            if (!item) {
                ui.toast(t('media.noSelection'), 'warning')
                return
            }

            const type = item.documentType

            if (!isAccepted(accept, type)) {
                ui.toast(t(accept === 'image' ? 'media.notImage' : accept === 'video' ? 'media.notVideo' : 'media.notMedia'), 'warning')
                return
            }

            result = { type, path: item.path, src: relativeUrl(item.publicUrl) }
            modal.close()
        }

        const modal = openModal(ui, {
            title: t('media.pickerTitle'),
            body: frame,
            size: 'picker',
            dismissible: false,
            onClose: () => {
                window.removeEventListener('message', handleMessage)
                resolve(result)
            },
        })

        window.addEventListener('message', handleMessage)
    })
}

/**
 * isAccepted tells if a media library document type fits the requested kind.
 */
function isAccepted(accept, type) {
    if (accept === 'media') {
        return type === 'image' || type === 'video'
    }

    return type === accept
}
