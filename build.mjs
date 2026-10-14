import * as esbuild from 'esbuild'
import { rm } from 'node:fs/promises'

/**
 * Builds assets/dist from assets/src. The editor is an ES module; Filerobot
 * and React are split into a chunk loaded the first time an image is edited.
 *
 *     npm run build    # production build
 *     npm run watch    # rebuild on change
 */

const watch = process.argv.includes('--watch')

await rm('assets/dist', { recursive: true, force: true })

const options = {
    entryPoints: { tiptap: 'assets/src/index.js' },
    outdir: 'assets/dist',
    chunkNames: 'chunks/[name]-[hash]',
    bundle: true,
    format: 'esm',
    splitting: true,
    minify: true,
    target: ['es2020', 'chrome100', 'firefox100', 'safari15'],
    loader: { '.css': 'text' },
    define: { 'process.env.NODE_ENV': '"production"' },
    legalComments: 'linked',
    logLevel: 'info',
}

if (watch) {
    const context = await esbuild.context(options)
    await context.watch()
}
else {
    await esbuild.build(options)
}
