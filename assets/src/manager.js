import { t } from './i18n.js'
import { Ui } from './ui/ui.js'
import { TextZone } from './zones/text-zone.js'
import { MediaZone } from './zones/media-zone.js'
import { loadMarkups, saveZones } from './api.js'

const MEDIA_MODES = ['image', 'video', 'media']

/**
 * Manager runs the edition of the page.
 *
 * Global mode: the launcher opens every zone at once, the session is saved
 * or cancelled as a whole. Inline mode: each zone has its own pencil and is
 * saved on its own.
 */
export class Manager {
    constructor(config) {
        this.config = config
        this.zones = []
        this.session = false
        this.activeZone = null
        this.busy = false
        this.ui = new Ui(this)

        window.addEventListener('beforeunload', event => {
            if (this.zones.some(zone => zone.isDirty())) {
                event.preventDefault()
                event.returnValue = ''
            }
        })

        document.addEventListener('keydown', event => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's' && this.isEditing()) {
                event.preventDefault()
                this.save()
            }
        })

        // A zone inside a link (a clickable card, a linked image) must not navigate while edited
        document.addEventListener('click', event => {
            const element = this.isEditing() ? event.target.closest?.('[data-tiptap]') : null

            if (element && this.zoneFor(element)?.isActive && event.target.closest('a[href]')) {
                event.preventDefault()
            }
        }, true)
    }

    get isGlobal() {
        return this.config.editMode !== 'inline'
    }

    /**
     * scan registers the zones of the page, again after a page swap.
     */
    scan() {
        this.ui.mount()
        this.zones = this.zones.filter(zone => zone.element.isConnected)

        for (const element of document.querySelectorAll('[data-tiptap]')) {
            if (this.zoneFor(element)) {
                continue
            }

            let options

            try {
                options = JSON.parse(element.dataset.tiptap)
            }
            catch (error) {
                console.error('Invalid Tiptap zone', element, error)
                continue
            }

            const Zone = MEDIA_MODES.includes(options.mode) ? MediaZone : TextZone
            this.zones.push(new Zone(this, element, options))
        }

        this.ui.refresh()
    }

    /**
     * zoneFor returns the zone of an element.
     */
    zoneFor(element) {
        return this.zones.find(zone => zone.element === element) || null
    }

    isEditing() {
        return this.session || !!this.activeZone
    }

    activeZones() {
        return this.zones.filter(zone => zone.isActive)
    }

    dirtyCount() {
        return this.zones.filter(zone => zone.isDirty()).length
    }

    /**
     * changed is called whenever a zone is edited.
     */
    changed() {
        this.ui.launcher?.render()
    }

    /**
     * focusZone shows the toolbar of the text zone holding the caret.
     */
    focusZone(zone) {
        if (zone.isActive) {
            this.ui.toolbar.attach(zone)
        }
    }

    /**
     * startSession opens every zone of the page (global mode).
     */
    async startSession() {
        if (this.session || this.busy) {
            return
        }

        await this.run(async () => {
            await this.activate(this.zones)
            this.session = true
            document.documentElement.classList.add('tt-editing')
        })
    }

    /**
     * editZone opens a single zone (inline mode).
     */
    async editZone(zone) {
        if (this.busy || this.activeZone === zone) {
            return
        }

        if (this.activeZone) {
            if (this.activeZone.isDirty()) {
                this.ui.toast(t('toast.finishFirst'), 'warning')
                return
            }

            this.ui.toolbar.detach()
            this.activeZone.deactivate()
            this.activeZone = null
        }

        await this.run(async () => {
            await this.activate([zone])
            this.activeZone = zone

            if (zone.kind === 'text') {
                this.ui.toolbar.attach(zone)
                zone.focus()
            }
        })
    }

    /**
     * save stores the modified zones and closes the edition.
     */
    async save() {
        const zones = this.activeZones()

        if (this.busy || !zones.length) {
            return
        }

        const dirty = zones.filter(zone => zone.isDirty())

        await this.run(async () => {
            const rendered = dirty.length ? await saveZones(dirty) : {}
            const ids = new Map(zones.map(zone => [zone, zone.id]))

            this.ui.toolbar.detach()

            for (const zone of zones) {
                zone.deactivate(dirty.includes(zone) ? rendered[ids.get(zone)] : undefined)
            }

            this.end()

            if (dirty.length) {
                this.ui.toast(t('toast.saved'), 'success')
            }
        })
    }

    /**
     * cancel closes the edition, discarding changes after confirmation.
     */
    cancel() {
        const zones = this.activeZones()

        if (this.busy) {
            return
        }

        if (zones.some(zone => zone.isDirty()) && !window.confirm(t('confirm.discard'))) {
            return
        }

        this.ui.toolbar.detach()
        zones.forEach(zone => zone.deactivate())
        this.end()
        this.ui.refresh()
    }

    /**
     * activate opens zones, loading the raw markup of text zones first.
     */
    async activate(zones) {
        const textZones = zones.filter(zone => zone.kind === 'text')
        const markups = textZones.length ? await loadMarkups(textZones) : {}

        for (const zone of zones) {
            zone.activate(markups[zone.id])
        }
    }

    end() {
        this.session = false
        this.activeZone = null
        document.documentElement.classList.remove('tt-editing')
    }

    /**
     * run executes an action while the interface shows a busy state.
     */
    async run(action) {
        this.busy = true
        this.ui.refresh()

        try {
            await action()
        }
        catch (error) {
            console.error(error)
            this.ui.toast(error.message || t('toast.error'), 'error')
        }
        finally {
            this.busy = false
            this.ui.refresh()
        }
    }
}
