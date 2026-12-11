<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Tests\Functional;

use SiGi\RagflowBundle\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ChatControllerTest extends WebTestCase
{
    private const HEADERS = ['HTTP_X_RAGFLOW_CHAT' => '1', 'CONTENT_TYPE' => 'application/json'];

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testWidgetIsRenderedWithoutSecrets(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/en');

        self::assertResponseIsSuccessful();
        $widgets = $crawler->filter('[data-controller="si-gi--ragflow-bundle--chat"]');
        self::assertCount(2, $widgets);
        $config = json_decode((string) $widgets->first()->attr('data-si-gi--ragflow-bundle--chat-config-value'), true);
        self::assertIsArray($config);
        self::assertSame('Support', $config['title']);
        self::assertSame('Hello! How can I help you?', $config['welcome_message']);
        self::assertSame('/ragflow/default/messages', $config['endpoints']['message']);
        self::assertSame('Sources', $config['labels']['sources']);
        self::assertCount(1, $crawler->filter('[data-si-gi--ragflow-bundle--chat-target="messages"]')->first());

        $html = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script', $html, 'JS is loaded by the asset pipeline, not by the widget.');
        self::assertStringNotContainsString('test-key', $html);
        self::assertStringNotContainsString('secret-chat-id', $html);
        self::assertSelectorExists('.rgf--inline');
    }

    public function testWidgetIsTranslated(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/fr');

        $config = json_decode((string) $crawler->filter('[data-controller="si-gi--ragflow-bundle--chat"]')->first()->attr('data-si-gi--ragflow-bundle--chat-config-value'), true);
        self::assertIsArray($config);
        self::assertSame('Bonjour ! Comment puis-je vous aider ?', $config['welcome_message']);
        self::assertSame('Nouvelle conversation', $config['labels']['reset']);
    }

    public function testStreamedMessageHistoryAndReset(): void
    {
        $client = self::createClient();
        $client->request('POST', '/ragflow/default/messages', [], [], self::HEADERS, '{"question":"Salut"}');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/event-stream; charset=utf-8');
        $body = $client->getInternalResponse()->getContent();
        self::assertStringContainsString("event: delta\ndata: {\"content\":\"Bonjour\"}", $body);
        self::assertStringContainsString('event: done', $body);
        self::assertStringContainsString('"document_name":"doc.pdf"', $body);

        $client->request('POST', '/ragflow/default/messages', [], [], self::HEADERS, '{"question":"Encore","stream":false}');
        self::assertResponseIsSuccessful();
        self::assertSame('Bonjour !', json_decode((string) $client->getResponse()->getContent(), true)['answer']);

        $client->request('GET', '/ragflow/default/history', [], [], self::HEADERS);
        self::assertCount(2, json_decode((string) $client->getResponse()->getContent(), true)['messages']);

        $client->request('DELETE', '/ragflow/default/session', [], [], self::HEADERS);
        self::assertResponseStatusCodeSame(204);
        $client->request('GET', '/ragflow/default/history', [], [], self::HEADERS);
        self::assertSame([], json_decode((string) $client->getResponse()->getContent(), true)['messages']);
    }

    public function testRagflowErrorIsHiddenFromTheBrowser(): void
    {
        $client = self::createClient();
        $client->request('POST', '/ragflow/rh/messages', [], [], self::HEADERS, '{"question":"x"}');

        $body = $client->getInternalResponse()->getContent();
        self::assertStringContainsString('event: error', $body);
        self::assertStringContainsString('The service is temporarily unavailable.', $body);
        self::assertStringNotContainsString('Agent not found', $body);
    }

    public function testGuards(): void
    {
        $client = self::createClient();
        $client->request('POST', '/ragflow/default/messages', [], [], ['CONTENT_TYPE' => 'application/json'], '{"question":"x"}');
        self::assertResponseStatusCodeSame(400);

        $client->request('POST', '/ragflow/unknown/messages', [], [], self::HEADERS, '{"question":"x"}');
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', '/ragflow/default/messages', [], [], self::HEADERS, '{"question":"  "}');
        self::assertResponseStatusCodeSame(400);
    }

    public function testStandalonePage(): void
    {
        $client = self::createClient();
        $client->request('GET', '/ragflow/chat/rh');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main .rgf--inline');
        self::assertSelectorTextContains('title', 'Assistant');

        $client->request('GET', '/ragflow/chat/unknown');
        self::assertResponseStatusCodeSame(404);
    }
}
