/*
 * RAGFlow chat widget — Stimulus controller "si-gi--ragflow-bundle--chat".
 *
 * Rendered by the Twig function ragflow_chat(); talks only to the bundle's
 * endpoints (the RAGFlow API key never reaches the browser).
 *
 * Markdown answers are rendered by marked and sanitized by DOMPurify. Both are
 * installed by the application (AssetMapper importmap or npm), not shipped here.
 */
import { Controller } from '@hotwired/stimulus';
import { Marked } from 'marked';
import DOMPurify from 'dompurify';

const HEADERS = { 'X-Ragflow-Chat': '1' };

const DEFAULT_LABELS = {
    sources: 'Sources',
    error: 'An error occurred.',
    no_answer: 'No answer was received.',
};

const SANITIZE_OPTIONS = {
    USE_PROFILES: { html: true },
    // No images: an answer could embed a URL that leaks data (prompt injection).
    FORBID_TAGS: ['img', 'style', 'form', 'input', 'button', 'textarea', 'select', 'video', 'audio', 'source', 'picture'],
    FORBID_ATTR: ['style', 'class', 'id'],
    ALLOWED_URI_REGEXP: /^(?:https?:|mailto:)/i,
};

const markdownParser = new Marked({ gfm: true, breaks: true, async: false });

/** Removes RAGFlow citation markers: [ID:3] (>= 0.15) and ##3$$ (older versions). */
export function stripCitations(text) {
    return text.replace(/\s*\[ID:\d+\]/g, '').replace(/\s*##\d+\$\$/g, '');
}

/** Markdown -> sanitized HTML string. */
export function renderMarkdown(source) {
    return DOMPurify.sanitize(markdownParser.parse(stripCitations(source)), SANITIZE_OPTIONS);
}

/** Parses one Server-Sent Events block into {event, data}, or null. */
export function parseSseBlock(block) {
    let event = 'message';
    let data = '';
    for (const line of block.split('\n')) {
        if (line.startsWith('event:')) {
            event = line.slice(6).trim();
        } else if (line.startsWith('data:')) {
            data += line.slice(5).trim();
        }
    }
    if (!data) {
        return null;
    }
    try {
        return { event, data: JSON.parse(data) };
    } catch {
        return null;
    }
}

export default class extends Controller {
    static values = { config: Object };
    static targets = ['panel', 'messages', 'input', 'send', 'launcher'];

    connect() {
        this.busy = false;
        this.loaded = false;
        this.request = null;
        if (this.isInline() || !this.panelTarget.hidden) {
            this.load();
        }
    }

    disconnect() {
        this.request?.abort();
    }

    // ------------------------------------------------------------ actions

    toggle() {
        this.setOpen(this.panelTarget.hidden);
    }

    close() {
        if (!this.isInline()) {
            this.setOpen(false);
        }
    }

    async reset() {
        if (this.busy) {
            return;
        }
        try {
            await fetch(this.configValue.endpoints.reset, { method: 'DELETE', headers: HEADERS, credentials: 'same-origin' });
        } finally {
            this.messagesTarget.replaceChildren();
            this.welcome();
            this.inputTarget.focus();
        }
    }

    submit(event) {
        event.preventDefault();
        const question = this.inputTarget.value.trim();
        if (!question || this.busy) {
            return;
        }
        this.inputTarget.value = '';
        this.autoGrow();
        this.addBubble('user').setText(question);
        this.ask(question);
    }

    /** Enter sends, shift+enter adds a line break. */
    keydown(event) {
        if ('Enter' === event.key && !event.shiftKey && !event.isComposing) {
            this.submit(event);
        }
    }

    autoGrow() {
        this.inputTarget.style.height = 'auto';
        this.inputTarget.style.height = `${Math.min(this.inputTarget.scrollHeight, 140)}px`;
    }

    // ------------------------------------------------------------ internals

    isInline() {
        return 'inline' === this.configValue.mode;
    }

    label(key) {
        return this.configValue.labels?.[key] || DEFAULT_LABELS[key] || key;
    }

    setOpen(open) {
        this.panelTarget.hidden = !open;
        this.element.classList.toggle('rgf--open', open);
        if (this.hasLauncherTarget) {
            this.launcherTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (open) {
            this.load();
            this.inputTarget.focus();
        }
    }

    async load() {
        if (this.loaded) {
            return;
        }
        this.loaded = true;
        this.welcome();

        try {
            const response = await fetch(this.configValue.endpoints.history, { headers: HEADERS, credentials: 'same-origin' });
            const history = response.ok ? ((await response.json()).messages || []) : [];
            // The first assistant message is the RAGFlow prologue: our welcome message replaces it.
            if (history.length && 'assistant' === history[0].role) {
                history.shift();
            }
            for (const message of history.filter((m) => m.content)) {
                this.addBubble(message.role).setText(message.content);
            }
        } catch {
            // History is optional.
        }
    }

    welcome() {
        if (this.configValue.welcome_message) {
            this.addBubble('assistant').setText(this.configValue.welcome_message);
        }
    }

    scroll() {
        this.messagesTarget.scrollTop = this.messagesTarget.scrollHeight;
    }

    setBusy(busy) {
        this.busy = busy;
        this.sendTarget.disabled = busy;
        this.element.classList.toggle('rgf--busy', busy);
    }

    /** Adds a message bubble and returns a small API to update it. */
    addBubble(role) {
        const element = document.createElement('div');
        element.className = `rgf__msg rgf__msg--${role}`;
        const body = document.createElement('div');
        body.className = 'rgf__bubble';
        element.append(body);
        this.messagesTarget.append(element);

        let pending = null;
        let text = '';
        let failed = false;

        return {
            setText: (value) => {
                text = value;
                if (pending) {
                    return;
                }
                pending = requestAnimationFrame(() => {
                    pending = null;
                    if (failed) {
                        return;
                    }
                    if ('user' === role) {
                        body.textContent = text;
                    } else {
                        body.innerHTML = renderMarkdown(text);
                        for (const link of body.querySelectorAll('a[href]')) {
                            link.target = '_blank';
                            link.rel = 'noopener noreferrer nofollow';
                        }
                    }
                    this.scroll();
                });
            },
            typing: () => {
                body.innerHTML = '<span class="rgf__typing"><i></i><i></i><i></i></span>';
                this.scroll();
            },
            sources: (references) => {
                if (!this.configValue.show_references || !references?.length) {
                    return;
                }
                element.append(this.renderSources(references));
                this.scroll();
            },
            error: (message) => {
                failed = true;
                element.classList.add('rgf__msg--error');
                body.textContent = message;
                this.scroll();
            },
        };
    }

    renderSources(references) {
        const details = document.createElement('details');
        details.className = 'rgf__sources';
        const summary = document.createElement('summary');
        summary.textContent = `${this.label('sources')} (${references.length})`;
        const list = document.createElement('ul');

        for (const reference of references) {
            const item = document.createElement('li');
            const name = document.createElement(reference.url ? 'a' : 'strong');
            name.textContent = reference.document_name;
            if (reference.url) {
                name.href = reference.url;
                name.target = '_blank';
                name.rel = 'noopener noreferrer';
            }
            item.append(name);
            if (reference.snippet) {
                const snippet = document.createElement('p');
                snippet.textContent = reference.snippet;
                item.append(snippet);
            }
            list.append(item);
        }

        details.append(summary, list);

        return details;
    }

    async ask(question) {
        const answer = this.addBubble('assistant');
        answer.typing();
        this.setBusy(true);

        const stream = false !== this.configValue.stream;
        const state = { text: '', failed: false };
        this.request = new AbortController();

        try {
            const response = await fetch(this.configValue.endpoints.message, {
                method: 'POST',
                credentials: 'same-origin',
                signal: this.request.signal,
                headers: { 'Content-Type': 'application/json', Accept: stream ? 'text/event-stream' : 'application/json', ...HEADERS },
                body: JSON.stringify({ question, stream }),
            });

            if (!response.ok) {
                const json = await response.json().catch(() => ({}));
                throw new Error(json.error || json.detail || `${this.label('error')} (${response.status})`);
            }

            if (!stream) {
                const json = await response.json();
                state.text = json.answer || '';
                answer.setText(state.text);
                answer.sources(json.references);
            } else {
                await this.readStream(response, (message) => this.handleEvent(message, answer, state));
            }

            if (!state.failed && !state.text) {
                answer.error(this.label('no_answer'));
            } else if (!state.failed) {
                this.dispatch('answer', { detail: { question, answer: state.text } });
            }
        } catch (error) {
            if ('AbortError' !== error?.name) {
                answer.error(error?.message || this.label('error'));
                this.dispatch('error', { detail: { question, error } });
            }
        } finally {
            this.request = null;
            this.setBusy(false);
            this.inputTarget.focus();
        }
    }

    async readStream(response, onMessage) {
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        for (;;) {
            const { done, value } = await reader.read();
            if (done) {
                break;
            }
            buffer += decoder.decode(value, { stream: true }).replace(/\r\n/g, '\n');
            let index;
            while (-1 !== (index = buffer.indexOf('\n\n'))) {
                const message = parseSseBlock(buffer.slice(0, index));
                buffer = buffer.slice(index + 2);
                if (message) {
                    onMessage(message);
                }
            }
        }

        const last = parseSseBlock(buffer);
        if (last) {
            onMessage(last);
        }
    }

    handleEvent({ event, data }, answer, state) {
        switch (event) {
            case 'delta':
                state.text += data.content || '';
                answer.setText(state.text);
                break;
            case 'replace':
                state.text = data.content || '';
                answer.setText(state.text);
                break;
            case 'done':
                if (data.answer) {
                    state.text = data.answer;
                    answer.setText(state.text);
                }
                answer.sources(data.references);
                break;
            case 'error':
                state.failed = true;
                answer.error(data.message || this.label('error'));
                break;
        }
    }
}
