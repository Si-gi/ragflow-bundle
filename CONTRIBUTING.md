# Contributing to si-gi/ragflow-bundle

Thanks for your interest! This bundle integrates RAGFlow into Symfony applications. It relies on [si-gi/ragflow-client](https://github.com/si-gi/ragflow-client) for every call to the RAGFlow API.

**Does my change belong here?** Yes if it is about Symfony: configuration, services, controllers, Twig, translations, the JS/CSS widget, the console command. Anything about the RAGFlow API itself (endpoints, response formats, streaming) belongs in the client. The bundle must never call RAGFlow directly.

## Setup

```bash
git clone https://github.com/si-gi/ragflow-bundle.git
cd ragflow-bundle
composer install
composer qa          # coding style + Rector + PHPStan (level 8) + tests
(cd assets && npm install && npm test)
```

Individual commands: `composer test`, `composer phpstan`, `composer cs` / `composer cs-fix` (coding style), `composer rector` / `composer rector-fix` (automated refactorings, see `rector.php`).

### Working on the bundle and the client at the same time

Clone both repositories side by side, then point the bundle to your local client:

```bash
composer config repositories.ragflow-client path ../ragflow-client
composer require si-gi/ragflow-client:@dev
```

Do not commit these changes to `composer.json` and `composer.lock`.

### Trying your changes in a real application

In the application's `composer.json`, add a path repository to your clone, then require the development version:

```json
"repositories": [{ "type": "path", "url": "../ragflow-bundle" }]
```

```bash
composer require si-gi/ragflow-bundle:@dev
```

Then enable the Stimulus controller as described in the README (*Installation*). The path repository is a symlink, so changes to `assets/src/` are picked up immediately by AssetMapper. With Encore, run `npm install --force` then rebuild.

## Design rules

- Follow the [Symfony bundle best practices](https://symfony.com/doc/current/bundles/best_practices.html): services, parameters and routes are prefixed with `si_gi_ragflow`, templates live under `@SiGiRagflow`.
- Depend on interfaces (`ConversationClientInterface`, `CatalogClientInterface`, `ConversationStoreInterface`), not on implementations.
- Never expose the API key or RAGFlow ids to the browser: the front only knows assistant names.
- User-facing texts go through translations (`translations/si_gi_ragflow.*.xlf`). When you add a key, add it to every language.
- The widget is a Stimulus controller (`assets/src/controller.js`), written as a plain ES module: no build step, no TypeScript. Its only runtime libraries are marked and DOMPurify, declared as `peerDependencies` in `assets/package.json`: discuss any new one in an issue first.
- Never insert answer HTML into the page without `renderMarkdown()` (marked + `DOMPurify.sanitize()`).
- Keep the Stimulus identifier, targets, actions and values stable: users override the templates.

### JavaScript tests

```bash
cd assets
npm install
npm test        # vitest + jsdom
```

## Pull requests

- One pull request = one topic, with tests.
- Update `CHANGELOG.md` (*Unreleased* section).
- Commit messages follow [Conventional Commits](https://www.conventionalcommits.org/): `feat: …`, `fix: …`, `docs: …`.
- Changes to the configuration tree, routes, service ids, template blocks or `data-rgf-*` attributes are breaking changes: call them out in the pull request and in the changelog.
