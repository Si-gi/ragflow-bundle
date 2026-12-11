// @vitest-environment jsdom
import { Application } from '@hotwired/stimulus';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ChatController, { parseSseBlock, renderMarkdown } from '../src/controller.js';

const IDENTIFIER = 'si-gi--ragflow-bundle--chat';

describe('renderMarkdown', () => {
    it('renders GitHub-flavoured markdown', () => {
        const html = renderMarkdown('## Title\n\n**bold**\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n- a\n  - b');

        expect(html).toContain('<h2>Title</h2>');
        expect(html).toContain('<strong>bold</strong>');
        expect(html).toContain('<table>');
        expect(html).toMatch(/<li>a<ul>\s*<li>b<\/li>/);
    });

    it('removes RAGFlow citation markers', () => {
        expect(renderMarkdown('Open on Monday [ID:0] and Tuesday ##1$$.')).toBe('<p>Open on Monday and Tuesday.</p>\n');
    });

    it('removes dangerous HTML coming from the answer', () => {
        const html = renderMarkdown(
            'Hi <script>alert(1)</script><img src=x onerror="alert(2)"> <a href="https://ok.example" onclick="alert(3)">ok</a> ' +
            '[js](javascript:alert(4)) ![pixel](https://evil.example/p.png?d=secret) <span style="color:red">x</span>',
        );

        expect(html).not.toMatch(/<script|<img|onerror|onclick|javascript:|style=|evil\.example/i);
        expect(html).toContain('<a href="https://ok.example">ok</a>');
    });
});

describe('parseSseBlock', () => {
    it('parses an event block', () => {
        expect(parseSseBlock('event: delta\ndata: {"content":"Hi"}')).toEqual({ event: 'delta', data: { content: 'Hi' } });
    });

    it('ignores blocks without valid data', () => {
        expect(parseSseBlock('event: delta')).toBeNull();
        expect(parseSseBlock('data: not json')).toBeNull();
    });
});

describe('chat controller', () => {
    let application;

    const config = {
        mode: 'inline',
        welcome_message: 'Hello!',
        show_references: true,
        stream: true,
        labels: { sources: 'Sources', error: 'Error', no_answer: 'No answer' },
        endpoints: { message: '/ragflow/default/messages', history: '/ragflow/default/history', reset: '/ragflow/default/session' },
    };

    const sse = (events) =>
        new Response(events.map(([event, data]) => `event: ${event}\ndata: ${JSON.stringify(data)}\n\n`).join(''), {
            headers: { 'Content-Type': 'text/event-stream' },
        });

    const json = (data, status = 200) => new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } });

    const flush = () => new Promise((resolve) => setTimeout(resolve, 50));

    async function mount(fetchMock) {
        globalThis.fetch = fetchMock;
        document.body.innerHTML = `
            <div data-controller="${IDENTIFIER}" data-${IDENTIFIER}-config-value='${JSON.stringify(config)}'>
                <section data-${IDENTIFIER}-target="panel">
                    <div data-${IDENTIFIER}-target="messages"></div>
                    <form data-action="${IDENTIFIER}#submit">
                        <textarea data-${IDENTIFIER}-target="input"></textarea>
                        <button type="submit" data-${IDENTIFIER}-target="send">Send</button>
                    </form>
                </section>
            </div>`;
        application = Application.start();
        application.register(IDENTIFIER, ChatController);
        await flush();
    }

    const messages = () => [...document.querySelectorAll('.rgf__msg')];

    async function ask(question) {
        document.querySelector('textarea').value = question;
        document.querySelector('form').requestSubmit();
        await flush();
    }

    beforeEach(() => {
        globalThis.requestAnimationFrame = (callback) => setTimeout(callback, 0);
    });

    afterEach(() => {
        application?.stop();
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('shows the welcome message and the history, without the RAGFlow prologue', async () => {
        await mount(vi.fn(async () => json({ messages: [{ role: 'assistant', content: 'Prologue' }, { role: 'user', content: 'Q1' }, { role: 'assistant', content: 'A1' }] })));

        await vi.waitFor(() => expect(messages().map((m) => m.textContent.trim())).toEqual(['Hello!', 'Q1', 'A1']));
    });

    it('streams an answer, renders markdown and sources, and sends the CSRF header', async () => {
        const fetchMock = vi.fn(async (url) =>
            url.endsWith('/history')
                ? json({ messages: [] })
                : sse([
                      ['delta', { content: 'Open **Mon' }],
                      ['delta', { content: 'day** [ID:0]' }],
                      ['done', { answer: 'Open **Monday** [ID:0]', references: [{ document_name: 'guide.pdf', snippet: 'Hours', url: null }] }],
                  ]),
        );
        await mount(fetchMock);
        const answered = vi.fn();
        document.querySelector(`[data-controller]`).addEventListener(`${IDENTIFIER}:answer`, answered);

        await ask('When?');

        const [, question, answer] = messages();
        expect(question.textContent).toBe('When?');
        expect(answer.querySelector('.rgf__bubble').innerHTML).toBe('<p>Open <strong>Monday</strong></p>\n');
        expect(answer.querySelector('.rgf__sources summary').textContent).toBe('Sources (1)');
        expect(answered).toHaveBeenCalledOnce();

        const [, options] = fetchMock.mock.calls.find(([url]) => url.endsWith('/messages'));
        expect(options.headers['X-Ragflow-Chat']).toBe('1');
        expect(JSON.parse(options.body)).toEqual({ question: 'When?', stream: true });
    });

    it('opens links in a new tab and sanitizes streamed HTML', async () => {
        await mount(vi.fn(async (url) =>
            url.endsWith('/history') ? json({ messages: [] }) : sse([['delta', { content: '[site](https://ok.example) <img src=x onerror="alert(1)">' }]]),
        ));

        await ask('Link?');

        const bubble = messages().at(-1).querySelector('.rgf__bubble');
        expect(bubble.querySelector('img')).toBeNull();
        const link = bubble.querySelector('a');
        expect(link.target).toBe('_blank');
        expect(link.rel).toBe('noopener noreferrer nofollow');
    });

    it('shows the error sent by the server', async () => {
        await mount(vi.fn(async (url) => (url.endsWith('/history') ? json({ messages: [] }) : sse([['error', { message: 'Service unavailable.' }]]))));

        await ask('Hello?');

        const last = messages().at(-1);
        expect(last.classList.contains('rgf__msg--error')).toBe(true);
        expect(last.textContent).toBe('Service unavailable.');
    });

    it('shows HTTP errors', async () => {
        await mount(vi.fn(async (url) => (url.endsWith('/history') ? json({ messages: [] }) : json({ error: 'Bad question.' }, 400))));

        await ask('Hello?');

        expect(messages().at(-1).textContent).toBe('Bad question.');
    });
});
