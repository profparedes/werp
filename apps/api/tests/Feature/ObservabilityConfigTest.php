<?php

namespace Tests\Feature;

use App\Support\Observability\SentryEventFilter;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Sentry\Event;
use Sentry\UserDataBag;
use Tests\TestCase;

class ObservabilityConfigTest extends TestCase
{
    public function test_json_log_channel_writes_json_to_stdout(): void
    {
        $channel = config('logging.channels.json');

        $this->assertIsArray($channel);
        $this->assertSame('monolog', $channel['driver']);
        $this->assertSame(StreamHandler::class, $channel['handler']);
        $this->assertSame('php://stdout', $channel['handler_with']['stream']);
        $this->assertSame(JsonFormatter::class, $channel['formatter']);
    }

    public function test_sentry_is_disabled_by_default_and_does_not_send_pii(): void
    {
        $this->assertNull(config('sentry.dsn'));
        $this->assertFalse(config('sentry.send_default_pii'));

        $ignoreExceptions = config('sentry.ignore_exceptions');
        $this->assertIsArray($ignoreExceptions);
        $this->assertContains(ValidationException::class, $ignoreExceptions);
        $this->assertContains(AuthenticationException::class, $ignoreExceptions);
    }

    public function test_sentry_event_filter_scrubs_sensitive_data(): void
    {
        $event = Event::createEvent();
        $event->setUser(UserDataBag::createFromUserIdentifier('user-1')->setEmail('demo@example.com'));
        $event->setRequest([
            'url' => 'https://api.example.test/api/projects?token=secret-token&page=1',
            'method' => 'POST',
            'headers' => [
                'Authorization' => 'Bearer secret',
                'X-Cron-Secret' => 'secret',
                'X-Request-Id' => 'abc-123',
            ],
            'cookies' => ['session' => 'abc'],
            'data' => [
                'email' => 'demo@example.com',
                'password' => 'Werp123!',
                'nested' => ['access_token' => 'token'],
                'name' => 'João',
            ],
            'query_string' => 'token=secret-token&page=1',
            'env' => ['REMOTE_ADDR' => '203.0.113.10'],
        ]);

        $filtered = SentryEventFilter::beforeSend($event);

        $this->assertNotNull($filtered);
        $this->assertNull($filtered->getUser());

        $request = $filtered->getRequest();
        $this->assertSame('[Filtered]', $request['headers']['Authorization']);
        $this->assertSame('[Filtered]', $request['headers']['X-Cron-Secret']);
        $this->assertSame('abc-123', $request['headers']['X-Request-Id']);
        $this->assertSame([], $request['cookies']);
        $this->assertSame('[Filtered]', $request['data']['password']);
        $this->assertSame('[Filtered]', $request['data']['nested']['access_token']);
        $this->assertSame('João', $request['data']['name']);
        $this->assertSame('demo@example.com', $request['data']['email']);
        $this->assertSame('token=%5BFiltered%5D&page=1', $request['query_string']);
        $this->assertStringContainsString('token=%5BFiltered%5D', $request['url']);
        $this->assertStringContainsString('page=1', $request['url']);
    }

    public function test_sentry_event_filter_handles_raw_body(): void
    {
        $event = Event::createEvent();
        $event->setRequest(['method' => 'POST', 'data' => 'password=Werp123!']);

        $filtered = SentryEventFilter::beforeSend($event);

        $this->assertSame('[Filtered]', $filtered?->getRequest()['data'] ?? null);
    }
}
