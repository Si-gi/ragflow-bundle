# si-gi/ragflow-bundle

Symfony UX bundle that integrates a [RAGFlow](https://ragflow.io) instance (chat assistants **and** agents) into any application, with a ready-to-use chat widget. It is built on [`si-gi/ragflow-client`](https://github.com/si-gi/ragflow-client).

- Server-side proxy: **the API key never reaches the browser**, which only knows the assistant's *name*.
- Chat widget built as a [Symfony UX](https://ux.symfony.com) Stimulus controller, loaded by AssetMapper or Webpack Encore like any UX package:
  - floating bubble or embedded in the page;
  - streamed answers, cited sources, markdown (tables, nested lists, code) rendered by [marked](https://github.com/markedjs/marked) and sanitized by [DOMPurify](https://github.com/cure53/DOMPurify);
  - dark mode, mobile, translated into English and French.
- One conversation per visitor and per assistant. It is stored in the Symfony session by default, and the storage can be replaced.
- Compatible with RAGFlow **1.0** and **0.x**, Symfony 6.4 / 7.x / 8.x, PHP ≥ 8.1.

## Installation

```bash
composer require si-gi/ragflow-bundle
```

Without Symfony Flex, register the bundle in `config/bundles.php`:

```php
SiGi\RagflowBundle\SiGiRagflowBundle::class => ['all' => true],
```

The widget is a Stimulus controller. The application loads it with its own asset pipeline, and installs its two JavaScript libraries (marked and DOMPurify) with its own tools, so their security updates do not depend on a release of this bundle.

If your application does not use Stimulus yet, the recipe of `symfony/stimulus-bundle` (installed with this bundle) creates `assets/bootstrap.js` and `assets/controllers.json`.

### With AssetMapper (default in new Symfony projects)

1. Enable the controller in `assets/controllers.json`:

    ```json
    {
        "controllers": {
            "@si-gi/ragflow-bundle": {
                "chat": {
                    "enabled": true,
                    "fetch": "eager",
                    "autoimport": {
                        "@si-gi/ragflow-bundle/src/ragflow-chat.css": true
                    }
                }
            }
        }
    }
    ```

2. Add the JavaScript libraries to the importmap:

    ```bash
    php bin/console importmap:require marked dompurify
    ```

Later, `php bin/console importmap:audit` reports known vulnerabilities and `importmap:outdated` / `importmap:update` keep the libraries up to date.

### With Webpack Encore

1. Add the package to your `package.json`, then install it (npm installs marked and DOMPurify as peer dependencies):

    ```json
    "devDependencies": {
        "@si-gi/ragflow-bundle": "file:vendor/si-gi/ragflow-bundle/assets"
    }
    ```

    ```bash
    npm install
    ```

2. Enable the controller in `assets/controllers.json` (same content as above), then rebuild: `npm run build`.

## Configuration

`.env.local`:

```dotenv
RAGFLOW_BASE_URL=https://ragflow.example.com
RAGFLOW_API_KEY=ragflow-xxxxxxxxxxxxxxxx
RAGFLOW_CHAT_ID=0b2cbc8c877f11ef89070242ac120005
```

`config/packages/si_gi_ragflow.yaml`:

```yaml
si_gi_ragflow:
    base_url: '%env(RAGFLOW_BASE_URL)%'
    api_key: '%env(RAGFLOW_API_KEY)%'
    api_version: '1.0'            # "legacy" if your instance runs 0.x
    http:
        timeout: 120              # max idle time, in seconds
        verify_peer: true
    hide_reasoning: true          # hides <think> blocks

    default_assistant: default
    assistants:
        default:
            type: chat
            id: '%env(RAGFLOW_CHAT_ID)%'
            title: 'Documentation assistant'
        hr:
            type: agent
            id: '%env(RAGFLOW_AGENT_HR_ID)%'
            title: 'HR assistant'
            welcome_message: 'An HR question?'

    security:
        role: null                # e.g. ROLE_USER (requires symfony/security-bundle)
        max_question_length: 4000

    widget:                       # defaults, overridable in Twig; null texts = translations
        title: null
        welcome_message: null
        placeholder: null
        mode: floating            # floating | inline
        position: bottom-right    # bottom-right | bottom-left
        primary_color: '#2563eb'
        show_references: true
        stream: true
        open: false
```

`config/routes/si_gi_ragflow.yaml`:

```yaml
si_gi_ragflow:
    resource: '@SiGiRagflowBundle/config/routes.php'
    prefix: /ragflow
```

Symfony sessions must be enabled (`framework.session`).

### Checking the connection

```bash
php bin/console si-gi:ragflow:check
```

To ask a real question:

```bash
php bin/console si-gi:ragflow:check --ask "What are the opening hours?" -a default
```

If the command returns a 404 or "method not allowed", switch `api_version` (`'1.0'` ↔ `legacy`).

## Usage

### The widget

```twig
{# floating bubble, default assistant — e.g. in base.html.twig before </body> #}
{{ ragflow_chat() }}

{# another assistant, embedded in the page #}
<div style="height: 600px">
    {{ ragflow_chat('hr', { mode: 'inline', title: 'HR help', primary_color: '#059669' }) }}
</div>
```

A full-page chat is available at `/ragflow/chat/{assistant?}` (route `si_gi_ragflow_page`). It extends your application's `base.html.twig` (block `body`), which loads the assets.

The controller dispatches DOM events you can listen to, for example for analytics:

| Event | `event.detail` |
|---|---|
| `si-gi--ragflow-bundle--chat:answer` | `{question, answer}` |
| `si-gi--ragflow-bundle--chat:error` | `{question, error}` |

### In PHP

Inject the client's interfaces, which are already configured:

```php
use SiGi\Ragflow\ConversationClientInterface;
use SiGi\RagflowBundle\Assistant\AssistantRegistry;

public function __construct(
    private ConversationClientInterface $conversations,
    private AssistantRegistry $assistants,
) {}

$answer = $this->conversations->ask($this->assistants->get('default')->assistant, 'My question');
```

Services available for autowiring:
- `ConversationClientInterface` and `CatalogClientInterface`;
- `ApiTransport`, to call any endpoint;
- `AssistantRegistry`, `ConversationStoreInterface` and `WidgetConfigFactory`.

## Exposed endpoints

| Route | Method | Role |
|---|---|---|
| `/ragflow/{assistant}/messages` | POST `{"question": "...", "stream": true}` | Answer as SSE (`delta`, `replace`, `done`, `error`), or JSON if `stream: false` |
| `/ragflow/{assistant}/history` | GET | History of the current conversation |
| `/ragflow/{assistant}/session` | DELETE | Starts a new conversation |
| `/ragflow/chat/{assistant?}` | GET | Standalone chat page |

XHR calls must send the `X-Ragflow-Chat: 1` header. A third-party site cannot add it without a CORS preflight, so this header acts as CSRF protection.

## Customization

| Need | How |
|---|---|
| Colors, sizes | CSS variables: `.rgf { --rgf-primary: …; --rgf-radius: 4px; --rgf-width: 420px; }` |
| Texts | Translations in the `si_gi_ragflow` domain: create `translations/si_gi_ragflow.en.yaml` in your application to override a key |
| Templates | Copy `templates/widget.html.twig` or `page.html.twig` to `templates/bundles/SiGiRagflowBundle/`. Available blocks: `ragflow_launcher`, `ragflow_header`, `ragflow_form`. Keep the Stimulus attributes (`data-controller`, `data-*-target`, `data-action`) |
| Your own CSS | Set `autoimport` to `false` in `assets/controllers.json` and style the `.rgf*` classes yourself |
| Storing conversations elsewhere (database, link to the user) | Implement `ConversationStoreInterface`, then redefine the `si_gi_ragflow.conversation_store` alias |
| Turbo / dynamic content | Nothing to do: Stimulus connects widgets added to the page, and aborts a pending answer when a widget is removed |
| Your own UI | `{{ ragflow_chat_config('default')|json_encode }}` |

Example of replacing the conversation storage:

```yaml
# config/services.yaml
services:
    si_gi_ragflow.conversation_store: '@App\Chat\DoctrineConversationStore'
```

## Deployment: streaming

- **nginx**: the bundle sends `X-Accel-Buffering: no`. Disable `gzip` on these routes if needed.
- **Apache / mod_proxy_fcgi**: add `flushpackets=on`.
- **PHP-FPM**: each stream holds a worker for the whole answer. Size `pm.max_children` and `max_execution_time` accordingly.

## Widget design choices

This section explains why the widget is built this way. It helps when you customize it, and when you propose a change (see also [CONTRIBUTING.md](CONTRIBUTING.md)).

| Choice | Why | Alternatives set aside |
|---|---|---|
| **Server-side proxy** (the browser only talks to the bundle's routes) | The RAGFlow API key and the assistant ids stay on the server. The application keeps control: access role, question length, conversation storage, logs. | RAGFlow's iframe embed: quick to set up, but the embed URL carries an access token visible in the page, and the look and the access rules are outside the application's control. |
| **Symfony UX Stimulus controller** | It is the standard way to ship JavaScript with a Symfony bundle. The application loads it with its own pipeline (AssetMapper or Encore) and the usual tools (`controllers.json`, `importmap:*`, `npm`). Stimulus connects widgets added later (Turbo, dynamic content) and cleans up when they are removed. | A vanilla script copied to `public/` with `assets:install`: no dependency management, and library updates needed a custom script. A React/Vue/Lit component: a heavier runtime and a build step for a small widget. |
| **Plain ES module, no build step, no TypeScript** | The file published in the package is the file you read and debug. AssetMapper serves it as is. Contributors need no JS toolchain except for running the tests. | TypeScript or a bundler: types, but a compiled `dist/` to keep in sync with the sources. |
| **StimulusBundle required** | It finds the controller through `assets/package.json` and `controllers.json`, like every Symfony UX package. Its `^2.20 \|\| ^3.0` range keeps PHP 8.1 / Symfony 6.4 supported. | — |
| **Stimulus attributes written in the template** (not the `stimulus_controller()` helper) | The overridable template shows the whole contract (identifier, targets, actions, value) in plain HTML. | The Twig helpers: shorter, but they hide what an override must keep. |
| **Only two runtime libraries: marked and DOMPurify** | Answers are markdown (tables, lists, code). Rendering and, above all, sanitizing HTML are hard to get right, so the widget uses small, widely used, maintained libraries instead of in-house code. | A hand-written markdown parser: less code to install, but more bugs and XSS risk. markdown-it: equivalent, slightly larger. A markdown component framework: too heavy. |
| **Libraries installed by the application** (`peerDependencies`, `symfony.importmap`) | A DOMPurify security fix reaches your application through `importmap:update` or `npm update`, without waiting for a release of this bundle. `importmap:audit` / `npm audit` report vulnerabilities. | Shipping copies of the libraries in the bundle: simpler to install, but every security fix depends on this bundle. |
| **Streaming over `fetch()`** (Server-Sent Events read from the response body) | Answers appear as they are generated. `fetch()` can send a POST with a JSON body and the `X-Ragflow-Chat` header, and can be aborted. | `EventSource`: GET only and no custom headers, so the question would go in the URL and the CSRF header would be lost. WebSockets: needs a separate server. |
| **`X-Ragflow-Chat` header as CSRF protection** | A third-party site cannot send a custom header without a CORS preflight, and the bundle does not allow cross-origin requests. It works without a token in the page, so the widget can be cached. | A CSRF token: also safe, but it ties the widget's HTML to the user's session. |
| **CSS scoped under `.rgf`, themed with `--rgf-*` variables** | The widget looks right in any application and does not leak styles into it. Colors and sizes change without overriding selectors. The CSS is optional (`autoimport: false`). | Shadow DOM: strong isolation, but harder to theme from the application. |
| **Texts in Symfony translations** (`si_gi_ragflow` domain, passed to the controller) | The JavaScript holds no text to translate: the application overrides labels the usual Symfony way. | Labels in the JavaScript: a second translation system to maintain. |

## Third-party libraries and security

The widget renders the assistant's answers as markdown with two libraries, installed by your application (importmap or npm), as declared in [`assets/package.json`](assets/package.json):

| Library | License | Role |
|---|---|---|
| [marked](https://github.com/markedjs/marked) | MIT | Markdown → HTML |
| [DOMPurify](https://github.com/cure53/DOMPurify) | Apache-2.0 OR MPL-2.0 | Removes any dangerous HTML before display |

Answers come from an LLM and may contain injected content, so the rendered HTML is always sanitized:

- scripts, event handlers, forms and styles are removed;
- links are limited to `http:`, `https:` and `mailto:`, and open in a new tab with `rel="noopener noreferrer nofollow"`;
- images are not displayed, so an answer cannot leak data through an image URL.

Keep DOMPurify up to date: `php bin/console importmap:audit` (AssetMapper) or `npm audit` and Dependabot (Encore) report its security fixes.

## Contributing

Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). To report a vulnerability, see [SECURITY.md](SECURITY.md).

```bash
composer install
composer qa                          # PHP: coding style + Rector + PHPStan + tests
cd assets && npm install && npm test # JS: Stimulus controller tests
```

## License

MIT — see [LICENSE](LICENSE).
