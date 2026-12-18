<?php

namespace Tests\Unit;

use App\Services\RouterOsApiClient;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/** In-memory duplex stream: no network, real NAS or customer credentials. */
class RouterOsReplyStream
{
    public $context;

    public static string $reply = '';

    public static array $queuedReplies = [];

    public static array $timeouts = [];

    private int $position = 0;

    public function stream_open($path, $mode, $options, &$openedPath): bool
    {
        return true;
    }

    public function stream_read($count): string
    {
        $result = substr(self::$reply, $this->position, $count);
        $this->position += strlen($result);

        return $result;
    }

    public function stream_write($data): int
    {
        self::$reply = array_shift(self::$queuedReplies) ?? '';
        $this->position = 0;

        return strlen($data);
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$reply);
    }

    public function stream_stat(): array
    {
        return [];
    }

    public function stream_set_option($option, $arg1, $arg2): bool
    {
        self::$timeouts[] = [$option, $arg1, $arg2];

        return true;
    }
}

class RouterOsApiClientTest extends TestCase
{
    private function client(array $sentences): RouterOsApiClient
    {
        if (! in_array('ont-routeros-test', stream_get_wrappers(), true)) {
            stream_wrapper_register('ont-routeros-test', RouterOsReplyStream::class);
        }
        RouterOsReplyStream::$reply = '';
        RouterOsReplyStream::$queuedReplies = [];
        RouterOsReplyStream::$timeouts = [];
        $reply = '';
        foreach ($sentences as $words) {
            foreach ($words as $word) {
                $reply .= chr(strlen($word)).$word;
            }
            $reply .= chr(0);
            if ($words[0] === '!done') {
                RouterOsReplyStream::$queuedReplies[] = $reply;
                $reply = '';
            }
        }
        if ($reply !== '') {
            RouterOsReplyStream::$queuedReplies[] = $reply;
        }
        $client = new RouterOsApiClient;
        (new ReflectionProperty($client, 'socket'))->setValue($client, fopen('ont-routeros-test://reply', 'r+'));

        return $client;
    }

    public function test_empty_marker_does_not_consume_next_commands_reply(): void
    {
        $client = $this->client([['!empty'], ['!done'], ['!re', '=name=synthetic'], ['!done']]);
        $this->assertSame([], $client->command('/test/empty')['rows']);
        $this->assertSame([['name' => 'synthetic']], $client->command('/test/next')['rows']);
    }

    public function test_trap_is_drained_and_next_reply_is_preserved(): void
    {
        $client = $this->client([['!trap', '=message=synthetic rejection'], ['!done'], ['!done', '=ret=next']]);
        try {
            $client->command('/test/trap');
            $this->fail('Expected trap');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('synthetic rejection', $e->getMessage());
        }
        $this->assertSame('next', $client->command('/test/next')['done']['ret']);
    }

    public function test_incomplete_reply_closes_stream_so_late_replies_cannot_be_reused(): void
    {
        $client = $this->client([['!re', '=name=partial']]);
        try {
            $client->command('/test/incomplete');
            $this->fail('Expected closed connection');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('terputus', $e->getMessage());
        }
        $this->assertNull((new ReflectionProperty($client, 'socket'))->getValue($client));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hubungkan ulang');
        $client->command('/test/late-response');
    }

    public function test_slow_operation_can_change_only_its_stream_read_timeout(): void
    {
        $client = $this->client([['!done']]);
        $client->setReadTimeout(30);
        $client->setReadTimeout(4);
        $this->assertSame([[STREAM_OPTION_READ_TIMEOUT, 30, 0], [STREAM_OPTION_READ_TIMEOUT, 4, 0]], RouterOsReplyStream::$timeouts);
        $this->assertSame([], $client->command('/test')['rows']);
    }
}
