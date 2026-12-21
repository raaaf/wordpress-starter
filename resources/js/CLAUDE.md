# CLAUDE.md (resources/js)

## Design System page (`tokenPlayground`)

`resources/js/token-playground.ts` writes CSS variables inline on `<html>` and stores nothing. Its font row needs a plugin answering the filter `wp_starter_styleguide_font_pairings` (validated by `FontPairings`); once the visitor changed anything, the generator button carries the full look (`generatorUrl`).
