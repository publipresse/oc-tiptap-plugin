import { h } from '../dom.js'
import { t, getLocale } from '../i18n.js'
import { uploadImage } from '../api.js'

/**
 * canRetouch tells if an image can be opened in the image editor: the canvas
 * export needs an image served from this site.
 */
export function canRetouch(ui, src) {
    if (!ui.config.imageEditor || !src) {
        return false
    }

    try {
        return new URL(src, window.location.href).origin === window.location.origin
    }
    catch (error) {
        return false
    }
}

/**
 * editImage opens Filerobot on an image, saves the result in the media
 * library and resolves with it, or null when closed without saving.
 *
 * `width` and `height` set the crop ratio offered by default, `limit` the size
 * the saved image is reduced to, the zone size by default.
 *
 * @param {Ui} ui
 * @param {{src: string, handler: string, width?: number, height?: number, limit?: {width?: number|null, height?: number|null}}} options
 * @returns {Promise<{path: string, src: string}|null>}
 */
export async function editImage(ui, { src, handler, width, height, limit = { width, height } }) {
    const loading = ui.toasts.show(t('toast.loadingEditor'), 'info', { sticky: true })
    let module

    try {
        module = await import('./filerobot.js')
    }
    catch (error) {
        console.error(error)
        ui.toast(t('toast.error'), 'error')
        return null
    }
    finally {
        loading.close()
    }

    return new Promise(resolve => {
        // Smooth scroll libraries (Lenis) would scroll the page behind the editor
        const container = h('div', { class: 'tt-image-editor', 'data-lenis-prevent': true })
        let unmount = null

        const finish = result => {
            unmount?.()
            container.remove()
            document.documentElement.classList.remove('tt-image-editor-open')
            ui.setSuspended(false)
            resolve(result)
        }

        document.body.append(container)
        document.documentElement.classList.add('tt-image-editor-open')
        ui.popover.close()
        ui.setSuspended(true)

        unmount = module.openImageEditor(container, {
            source: new URL(src, window.location.href).toString(),
            locale: getLocale(),
            ratio: width && height ? width / height : null,
            size: width && height ? `${width} × ${height}` : null,
            accent: ui.config.accentColor || '#2563eb',
            onSave: async blob => {
                try {
                    const result = await uploadImage(handler, blob, src, limit)
                    ui.toast(t('toast.imageSaved'), 'success')
                    finish(result)
                }
                catch (error) {
                    ui.toast(error.message, 'error')
                }
            },
            onClose: () => finish(null),
        })
    })
}
