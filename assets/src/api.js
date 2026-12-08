import { t } from './i18n.js'

/**
 * send calls a component AJAX handler through October's framework, which
 * takes care of the CSRF token. Errors reject instead of showing an alert.
 */
function send(handler, data, { files = false } = {}) {
    return new Promise((resolve, reject) => {
        if (!window.oc?.ajax) {
            reject(new Error(t('error.noFramework')))
            return
        }

        const request = window.oc.ajax(handler, {
            data,
            files,
            bulk: !files,
            successFunc: (element, context, response) => resolve(response || {}),
            errorFunc: (element, context, response) => {
                reject(new Error(errorMessage(response)))
                return false
            },
        })

        // The promise rejects alongside errorFunc, which already reported it
        request?.catch?.(() => {})
    })
}

/**
 * errorMessage extracts the message of a failed response.
 */
function errorMessage(response) {
    return response?.$env?.getMessage?.()
        || response?.message
        || (typeof response === 'string' && response.length < 500 ? response : t('toast.error'))
}

/**
 * groupByHandler sends zones to the component instance that rendered them.
 */
function groupByHandler(zones) {
    const groups = new Map()

    for (const zone of zones) {
        const handler = zone.options.handler
        groups.set(handler, [...(groups.get(handler) || []), zone])
    }

    return groups
}

/**
 * loadMarkups returns the raw stored markup of text zones, by zone id.
 */
export async function loadMarkups(zones) {
    const markups = {}

    for (const [handler, group] of groupByHandler(zones)) {
        const response = await send(`${handler}::onTiptapLoad`, {
            zones: Object.fromEntries(group.map(zone => [zone.id, zone.options.props])),
        })

        Object.assign(markups, response.markups || {})
    }

    return markups
}

/**
 * saveZones stores the edited zones and returns their rendered HTML, by zone id.
 */
export async function saveZones(zones) {
    const rendered = {}

    for (const [handler, group] of groupByHandler(zones)) {
        const response = await send(`${handler}::onTiptapSave`, {
            zones: Object.fromEntries(group.map(zone => [zone.id, zone.payload()])),
        })

        Object.assign(rendered, response.zones || {})
    }

    return rendered
}

/**
 * uploadImage stores an image edited in the browser in the media library,
 * reduced to the width and height of its zone.
 *
 * @param {string} handler
 * @param {Blob} blob
 * @param {string} source
 * @param {{width?: number|null, height?: number|null}} size
 * @returns {Promise<{path: string, src: string}>}
 */
export function uploadImage(handler, blob, source, { width = null, height = null } = {}) {
    return send(`${handler}::onTiptapUpload`, { image: blob, source: source || '', width: width || '', height: height || '' }, { files: true })
}
