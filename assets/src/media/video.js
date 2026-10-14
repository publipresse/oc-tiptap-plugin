/**
 * parseVideoUrl recognises YouTube, Vimeo and Dailymotion links and returns
 * their canonical player URL. Mirrors Publipresse\Tiptap\Classes\VideoEmbed.
 *
 * @returns {{provider: string, id: string, src: string}|null}
 */
export function parseVideoUrl(url) {
    url = String(url || '').trim()

    let match = url.match(/^(?:https?:)?\/\/(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/|v\/)|youtu\.be\/)([\w-]{11})/i)
    if (match) {
        return { provider: 'youtube', id: match[1], src: `https://www.youtube-nocookie.com/embed/${match[1]}` }
    }

    match = url.match(/^(?:https?:)?\/\/(?:www\.|player\.)?vimeo\.com\/(?:video\/|channels\/[\w-]+\/|groups\/[\w-]+\/videos\/)?(\d+)(?:\/([\da-f]+))?/i)
    if (match) {
        let hash = match[2]

        if (!hash) {
            try {
                hash = new URL(url, window.location.href).searchParams.get('h')
            }
            catch (error) {
                hash = null
            }
        }

        return {
            provider: 'vimeo',
            id: match[1],
            src: `https://player.vimeo.com/video/${match[1]}${hash ? `?h=${encodeURIComponent(hash)}` : ''}`,
        }
    }

    match = url.match(/^(?:https?:)?\/\/(?:www\.)?(?:dailymotion\.com\/(?:embed\/)?video\/|dai\.ly\/|geo\.dailymotion\.com\/player\.html\?video=)([a-z0-9]+)/i)
    if (match) {
        return { provider: 'dailymotion', id: match[1], src: `https://www.dailymotion.com/embed/video/${match[1]}` }
    }

    return null
}
