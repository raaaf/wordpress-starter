# CLAUDE.md (tests)

### E2E gegen die Styleguide-Seite

Die Styleguide-Seite ist `private` und damit nur eingeloggt erreichbar. Der Spec
`tests/e2e/styleguide.spec.ts` prueft dort Sprungnavigation, Anker-Eindeutigkeit,
Farbschema-Umschalter und axe-Verstoesse. Ohne Zugangsdaten ueberspringt er sich
selbst, statt rot zu werden.

```bash
PLAYWRIGHT_BASE_URL=http://wordpress-network.local \
WP_USER=<login> WP_PASSWORD=<passwort> \
npm run test:styleguide
```

Optional: `WP_STYLEGUIDE_PATH` (Standard `/styleguide/`).
