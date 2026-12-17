<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Closure;
use InvalidArgumentException;

/**
 * @internal
 * @template T
 */
final readonly class Live
{
    /** @param (Closure(): T)|Deferred<T> $provider */
    public function __construct(
        public Closure|Deferred $provider,
        private string $channel,
        private string $event,
        private string $type,
    ) {
        if (trim($channel) === '' || trim($event) === '' || trim($type) === '') {
            throw new InvalidArgumentException('A live prop needs a channel, event and channel type.');
        }
    }

    /** @return array{listeners: list<array{channel: array{name: string, type: string}, events: list<string>}>} */
    public function metadata(): array
    {
        return [
            'listeners' => [[
                'channel' => ['name' => $this->channel, 'type' => $this->type],
                'events' => [$this->event],
            ]],
        ];
    }
}
