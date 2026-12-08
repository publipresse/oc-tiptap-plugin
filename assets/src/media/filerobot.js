import Konva from 'konva'
import { DD } from 'konva/lib/DragAndDrop'
import React from 'react'
import { createRoot } from 'react-dom/client'
import FilerobotImageEditor, { TABS, TOOLS } from 'react-filerobot-image-editor'
import french from './filerobot-fr.js'

/**
 * Bundled as a separate chunk, loaded the first time an image is retouched:
 * Filerobot and React weigh far more than the text editor.
 */

// Konva detects browsers with {}.toString.call(window) === '[object Window]'. UMD
// bundles exporting onto window (Fancybox 6 does) set window[Symbol.toStringTag]
// to "Module": Konva then creates no canvas, and skips the window listeners its
// drag and drop relies on (the crop area cannot be moved). Restore both.
if (!Konva.isBrowser && typeof window !== 'undefined') {
    Konva.isBrowser = true
    window.addEventListener('mouseup', DD._endDragBefore, true)
    window.addEventListener('touchend', DD._endDragBefore, true)
    window.addEventListener('mousemove', DD._drag)
    window.addEventListener('touchmove', DD._drag)
    window.addEventListener('mouseup', DD._endDragAfter, false)
    window.addEventListener('touchend', DD._endDragAfter, false)
}

const SAVED_TYPES = { 'image/jpeg': 'jpeg', 'image/png': 'png', 'image/webp': 'webp' }

/**
 * openImageEditor mounts Filerobot in a container and returns its unmount function.
 *
 * @param {HTMLElement} container
 * @param {{source: string, locale: string, ratio: number|null, size: string|null, accent: string, onSave: function(Blob): Promise, onClose: function}} options
 */
export function openImageEditor(container, { source, locale, ratio, size, accent, onSave, onClose }) {
    // Filerobot commits an edited text on Enter, or on a click reaching window,
    // which React 18 never lets through. Commit on any press outside the field;
    // the press is consumed, letting it through to the canvas reverts the text.
    container.addEventListener('pointerdown', event => {
        const field = container.querySelector('textarea[style*="absolute"]')

        if (field && event.target !== field) {
            event.preventDefault()
            event.stopPropagation()
            field.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
        }
    }, true)

    const root = createRoot(container)
    const translations = {
        ...(locale === 'fr' ? french : {}),
        zoneFormat: locale === 'fr' ? 'Format de la zone' : 'Zone format',
        zoneFormatSize: size || '',
    }

    const handleSave = async imageData => {
        const blob = await canvasToBlob(imageData)
        await onSave(blob)
    }

    root.render(React.createElement(FilerobotImageEditor, {
        source,
        onSave: handleSave,
        onBeforeSave: () => false,
        onClose: () => onClose(),
        closeAfterSave: false,
        useBackendTranslations: false,
        language: locale,
        translations,
        tabsIds: [TABS.ADJUST, TABS.FINETUNE, TABS.FILTERS, TABS.ANNOTATE, TABS.WATERMARK, TABS.RESIZE],
        defaultTabId: TABS.ADJUST,
        defaultToolId: TOOLS.CROP,
        Crop: {
            ratio: ratio || 'original',
            ratioTitleKey: ratio ? 'zoneFormat' : undefined,
            presetsItems: ratio ? [{ titleKey: 'zoneFormat', descriptionKey: 'zoneFormatSize', ratio }] : [],
        },
        Rotate: { angle: 90, componentType: 'buttons' },
        Text: { text: locale === 'fr' ? 'Votre texte' : 'Your text' },
        theme: {
            palette: {
                'accent-primary': accent,
                'accent-primary-active': accent,
            },
            typography: { fontFamily: 'system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif' },
        },
        defaultSavedImageType: SAVED_TYPES[mimeTypeOf(source)] || 'jpeg',
        defaultSavedImageQuality: 0.9,
        savingPixelRatio: 1,
        previewPixelRatio: window.devicePixelRatio || 1,
        avoidChangesNotSavedAlertOnLeave: true,
    }))

    return () => root.unmount()
}

/**
 * canvasToBlob converts the edited image to a file.
 */
function canvasToBlob(imageData) {
    return new Promise((resolve, reject) => {
        if (imageData.imageCanvas?.toBlob) {
            imageData.imageCanvas.toBlob(
                blob => (blob ? resolve(blob) : reject(new Error('Empty image'))),
                imageData.mimeType,
                imageData.quality
            )
            return
        }

        fetch(imageData.imageBase64).then(response => response.blob()).then(resolve, reject)
    })
}

/**
 * mimeTypeOf guesses the type of the original image from its extension.
 */
function mimeTypeOf(url) {
    const extension = String(url).split(/[?#]/)[0].split('.').pop().toLowerCase()

    return { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp' }[extension] || 'image/jpeg'
}
