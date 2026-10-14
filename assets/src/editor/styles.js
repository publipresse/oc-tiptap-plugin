/**
 * Style presets apply theme classes. A paragraph or heading style turns the
 * current block into that element, `span` wraps the selection, and other
 * elements receive the class when the selection is inside them.
 */

const NODE_TYPES = {
    blockquote: 'blockquote',
    ul: 'bulletList',
    ol: 'orderedList',
    li: 'listItem',
    img: 'image',
    table: 'table',
}

/**
 * isTextBlock tells if a style targets a paragraph or a heading.
 */
function isTextBlock(element) {
    return element === 'p' || /^h[1-6]$/.test(element)
}

/**
 * isStyleActive tells if a style applies to the current selection.
 */
export function isStyleActive(editor, style) {
    const element = style.element || 'span'
    const attributes = { class: style.classes || null }

    if (element === 'span') {
        return editor.isActive('classSpan', attributes)
    }

    if (element === 'a') {
        return editor.isActive('link', attributes)
    }

    if (element === 'p') {
        return editor.isActive('paragraph', attributes)
    }

    if (isTextBlock(element)) {
        return editor.isActive('heading', { level: Number(element[1]), ...attributes })
    }

    return NODE_TYPES[element] ? editor.isActive(NODE_TYPES[element], attributes) : false
}

/**
 * canApplyStyle tells if a style can apply to the current selection.
 */
export function canApplyStyle(editor, style) {
    const element = style.element || 'span'

    if (element === 'a') {
        return editor.isActive('link')
    }

    if (element === 'span' || isTextBlock(element)) {
        return true
    }

    return NODE_TYPES[element] ? editor.isActive(NODE_TYPES[element]) : false
}

/**
 * applyStyle toggles a style on the current selection.
 */
export function applyStyle(editor, style) {
    const element = style.element || 'span'
    const classes = style.classes || null
    const active = isStyleActive(editor, style)
    const chain = editor.chain().focus()

    if (element === 'span') {
        return active
            ? chain.unsetMark('classSpan').run()
            : chain.setMark('classSpan', { class: classes }).run()
    }

    if (element === 'a') {
        return chain.extendMarkRange('link').updateAttributes('link', { class: active ? null : classes }).run()
    }

    if (isTextBlock(element)) {
        const type = element === 'p' ? 'paragraph' : 'heading'

        if (element === 'p') {
            chain.setParagraph()
        }
        else {
            chain.setHeading({ level: Number(element[1]) })
        }

        return chain.updateAttributes(type, { class: active ? null : classes }).run()
    }

    return NODE_TYPES[element]
        ? chain.updateAttributes(NODE_TYPES[element], { class: active ? null : classes }).run()
        : false
}
