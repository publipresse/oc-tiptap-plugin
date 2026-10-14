/**
 * h creates an element. Attributes starting with "on" bind listeners, `text`
 * sets the text content, `true` renders a boolean attribute.
 */
export function h(tag, attributes = {}, children = []) {
    const element = document.createElement(tag)

    for (const [name, value] of Object.entries(attributes)) {
        if (value === null || value === undefined || value === false) {
            continue
        }

        if (name === 'class') {
            element.className = value
        }
        else if (name === 'text') {
            element.textContent = value
        }
        else if (name.startsWith('on') && typeof value === 'function') {
            element.addEventListener(name.slice(2).toLowerCase(), value)
        }
        else {
            element.setAttribute(name, value === true ? '' : value)
        }
    }

    for (const child of [].concat(children)) {
        if (child !== null && child !== undefined && child !== false) {
            element.append(child instanceof Node ? child : String(child))
        }
    }

    return element
}

/**
 * htmlToElement returns the first element of an HTML string.
 */
export function htmlToElement(html) {
    const template = document.createElement('template')
    template.innerHTML = String(html || '').trim()

    return template.content.firstElementChild
}

/**
 * snapshotAttributes keeps the attributes of an element before the editor changes them.
 */
export function snapshotAttributes(element) {
    return Array.from(element.attributes, attribute => [attribute.name, attribute.value])
}

/**
 * restoreAttributes puts back the attributes taken by snapshotAttributes.
 */
export function restoreAttributes(element, attributes) {
    const names = new Set(attributes.map(([name]) => name))

    for (const attribute of Array.from(element.attributes)) {
        if (!names.has(attribute.name)) {
            element.removeAttribute(attribute.name)
        }
    }

    for (const [name, value] of attributes) {
        element.setAttribute(name, value)
    }
}

/**
 * relativeUrl strips the origin of URLs pointing to the current site, as
 * content files store site-relative URLs.
 */
export function relativeUrl(url) {
    try {
        const parsed = new URL(url, window.location.href)

        return parsed.origin === window.location.origin
            ? parsed.pathname + parsed.search + parsed.hash
            : url
    }
    catch (error) {
        return url
    }
}

/**
 * clamp keeps a number between two bounds.
 */
export function clamp(value, min, max) {
    return Math.max(min, Math.min(value, max))
}
