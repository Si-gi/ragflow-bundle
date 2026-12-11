<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Tests\Fixtures;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fake RAGFlow 1.0 server used by the functional tests.
 */
final class FakeRagflowServer
{
    public function __invoke(string $method, string $url): MockResponse
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);

        return match (true) {
            'POST' === $method && str_ends_with($path, '/sessions') => new MockResponse('{"code":0,"data":{"id":"sess-1"}}'),
            'POST' === $method && '/api/v1/chat/completions' === $path => new MockResponse([
                'data:{"code":0,"data":{"answer":"Bonjour","reference":{},"session_id":"sess-1"}}'."\n\n",
                'data:{"code":0,"data":{"answer":" !","reference":{"chunks":[{"document_id":"d","document_name":"doc.pdf","content":"c"}]},"session_id":"sess-1"}}'."\n\n",
                'data:{"code":0,"data":true}'."\n\n",
            ]),
            'POST' === $method && '/api/v1/agents/chat/completions' === $path => new MockResponse('{"code":102,"message":"Agent not found."}', ['http_code' => 404]),
            'GET' === $method && str_ends_with($path, '/sessions') => new MockResponse('{"code":0,"data":[{"id":"sess-1","messages":[{"role":"assistant","content":"Hi"},{"role":"user","content":"Q"}]}]}'),
            default => new MockResponse('{"code":102,"message":"unexpected '.$method.' '.$path.'"}'),
        };
    }
}
