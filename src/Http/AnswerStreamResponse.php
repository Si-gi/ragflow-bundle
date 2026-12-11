<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Http;

use SiGi\Ragflow\Exception\RagflowException;
use SiGi\Ragflow\Model\StreamEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Server-Sent Events response relaying normalized RAGFlow events to the browser:
 * "delta", "replace", "done", or "error".
 */
final class AnswerStreamResponse extends StreamedResponse
{
    /**
     * @param \Closure(): iterable<StreamEvent>  $events  called once the headers are sent
     * @param \Closure(RagflowException): string $onError returns the message shown to the user
     */
    public function __construct(\Closure $events, \Closure $onError)
    {
        parent::__construct(static function () use ($events, $onError): void {
            try {
                foreach ($events() as $event) {
                    self::writeEvent($event->type, $event->toArray());
                }
            } catch (RagflowException $e) {
                self::writeEvent('error', ['message' => $onError($e)]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no', // nginx
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function writeEvent(string $event, array $data): void
    {
        echo 'event: '.$event."\n";
        echo 'data: '.json_encode($data, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE)."\n\n";

        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }
}
