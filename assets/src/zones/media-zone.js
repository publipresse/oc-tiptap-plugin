import { t } from '../i18n.js'
import { htmlToElement } from '../dom.js'
import { promptText } from '../ui/modal.js'
import { pickMedia } from '../media/picker.js'
import { editImage } from '../media/image-editor.js'
import { openVideoChooser } from '../media/chooser.js'

const CROP_MODES = ['crop', 'exact', 'cover']

/**
 * MediaZone edits a zone holding one image or video. The zone element is the
 * media itself: changes are previewed by swapping the element, and the server
 * renders the final, resized element on save.
 */
export class MediaZone {
    constructor(manager, element, options) {
        this.kind = 'media'
        this.manager = manager
        this.element = element
        this.original = null
        this.active = false
        this.setOptions(options)
        this.value = this.initialValue
    }

    get isActive() {
        return this.active
    }

    get ui() {
        return this.manager.ui
    }

    /**
     * setOptions reads the zone configuration rendered by the server.
     */
    setOptions(options) {
        this.options = options
        this.id = options.id
        this.media = options.media || {}
        this.initialValue = this.media.value ? { ...this.media.value } : null
    }

    activate() {
        if (this.active) {
            return
        }

        this.active = true
        this.original = this.element
        this.value = this.initialValue
    }

    isDirty() {
        return this.active && JSON.stringify(this.value) !== JSON.stringify(this.initialValue)
    }

    payload() {
        return {
            props: this.options.props,
            media: this.value
                ? { type: this.value.type, src: this.value.src, path: this.value.path || '', alt: this.value.alt ?? '' }
                : {},
        }
    }

    /**
     * choose opens the media library, with a video link field for video zones.
     */
    async choose(anchor) {
        const accept = this.options.mode

        if (accept === 'image') {
            const item = await pickMedia(this.ui, { accept, folder: this.media.folder, width: this.media.width, height: this.media.height })

            if (item) {
                this.set({ type: 'image', src: item.src, path: item.path, alt: this.value?.alt ?? '' })
            }

            return
        }

        openVideoChooser(this.ui, anchor, {
            accept,
            folder: this.media.folder,
            width: this.media.width,
            height: this.media.height,
            onPick: item => this.set({ type: item.type, src: item.src, path: item.path || null, alt: this.value?.alt ?? '' }),
        })
    }

    /**
     * retouch opens the image editor, cropping to the zone ratio by default.
     */
    async retouch() {
        if (this.value?.type !== 'image') {
            return
        }

        const result = await editImage(this.ui, {
            src: this.value.src,
            handler: this.options.handler,
            width: this.media.width,
            height: this.media.height,
        })

        if (result) {
            this.set({ ...this.value, src: result.src, path: result.path })
        }
    }

    /**
     * editText edits the alternative text of an image, or the title of a video.
     */
    async editText() {
        if (!this.value) {
            return
        }

        const isImage = this.value.type === 'image'
        const text = await promptText(this.ui, {
            title: isImage ? t('dialog.altTitle') : t('dialog.videoTitle'),
            help: isImage ? t('dialog.altHelp') : t('dialog.videoHelp'),
            value: this.value.alt || '',
        })

        if (text !== null) {
            this.set({ ...this.value, alt: text.trim() })
        }
    }

    clear() {
        this.set(null)
    }

    set(value) {
        this.value = value
        this.preview()
        this.manager.changed()
    }

    /**
     * preview swaps the zone element for one showing the chosen media.
     */
    preview() {
        const element = this.buildPreview()

        this.element.replaceWith(element)
        this.element = element
        this.ui.refresh()
    }

    /**
     * deactivate ends the edition, showing the element rendered by the server
     * after a save, or the original element otherwise.
     */
    deactivate(rendered) {
        if (!this.active) {
            return
        }

        this.active = false
        const fresh = rendered === undefined ? null : htmlToElement(rendered)

        if (fresh?.dataset.tiptap) {
            this.element.replaceWith(fresh)
            this.element = fresh

            try {
                this.setOptions(JSON.parse(fresh.dataset.tiptap))
            }
            catch (error) {
                console.error(error)
            }
        }
        else if (this.element !== this.original) {
            this.element.replaceWith(this.original)
            this.element = this.original
        }

        this.original = null
        this.value = this.initialValue
    }

    /**
     * buildPreview creates the element of the current value, keeping the
     * class and data attributes of the zone.
     */
    buildPreview() {
        const value = this.value
        const { width, height, resize } = this.media
        let element

        if (!value) {
            element = document.createElement('img')
            element.src = placeholder(width, height)
            element.alt = ''
        }
        else if (value.type === 'image') {
            element = document.createElement('img')
            element.src = value.src
            element.alt = value.alt || ''

            if (width && height && CROP_MODES.includes(resize)) {
                element.style.objectFit = 'cover'
                element.style.aspectRatio = `${width} / ${height}`
            }
        }
        else if (value.type === 'video') {
            element = document.createElement('video')
            element.src = value.src
            element.controls = true
            element.muted = true
            element.playsInline = true
            element.preload = 'metadata'
        }
        else {
            element = document.createElement('iframe')
            element.src = value.src
            element.title = value.alt || ''
            element.allow = 'autoplay; picture-in-picture; encrypted-media'
            element.allowFullscreen = true
        }

        if (width) {
            element.setAttribute('width', width)
        }

        if (height) {
            element.setAttribute('height', height)
        }

        for (const attribute of Array.from(this.original.attributes)) {
            if (attribute.name === 'class' || attribute.name.startsWith('data-')) {
                element.setAttribute(attribute.name, attribute.value)
            }
        }

        return element
    }
}

/**
 * placeholder returns the image shown in an empty media zone.
 */
function placeholder(width, height) {
    width = width || (height ? Math.round(height * 16 / 9) : 1280)
    height = height || Math.round(width * 9 / 16)

    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}"><rect width="100%" height="100%" fill="#e2e8f0"/></svg>`

    return `data:image/svg+xml,${encodeURIComponent(svg)}`
}
