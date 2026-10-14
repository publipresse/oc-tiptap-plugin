import { setLocale } from './i18n.js'
import { Manager } from './manager.js'

/**
 * Entry point of the frontend editor, loaded for backend users allowed to
 * edit. The page configuration is rendered by the Tiptap component.
 */

let manager = null

function boot() {
    const element = document.getElementById('tiptap-config')

    if (!element) {
        return
    }

    let config

    try {
        config = JSON.parse(element.textContent)
    }
    catch (error) {
        console.error('Invalid Tiptap configuration', error)
        return
    }

    if (!manager) {
        setLocale(config.locale)
        manager = new Manager(config)
    }

    manager.scan()
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot)
}
else {
    boot()
}

// October's turbo router swaps the page without reloading the script
window.addEventListener('page:loaded', boot)

// Partials updated by AJAX may bring new zones
window.addEventListener('ajax:update-complete', () => manager?.scan())
