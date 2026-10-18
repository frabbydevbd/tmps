/**
 * plugins/webfontloader.js
 *
 * webfontloader documentation: https://github.com/typekit/webfontloader
 */
export async function loadFonts() {
  const webFontLoader = await import(/* webpackChunkName: "webfontloader" */ 'webfontloader')

  webFontLoader.load({
    google: {
      families: [
        'Instrument Sans:400,500,600,700',
        'IBM Plex Mono:400,500,600',
      ],
    },
  })
}
export default function () {
  loadFonts()
}
