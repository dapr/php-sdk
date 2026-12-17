<?php

use Dapr\Actors\ActorReference;
use Dapr\Actors\Internal\KeyResponse;
use Dapr\Actors\Reminder;
use Dapr\Actors\Timer;
use Dapr\Deserialization\IDeserializer;
use Dapr\Serialization\ISerializer;
use Dapr\State\Internal\Transaction;
use GuzzleHttp\Psr7\Response;

require_once __DIR__ . '/DaprTests.php';

/**
 * Class ActorHttpClientTest
 *
 * Every value the caller supplies to an actor operation (actor type, actor id, method, state key,
 * reminder name, timer name) is a single path segment and must be percent-encoded individually.
 */
class ActorHttpClientTest extends DaprTests
{
    private const ACTOR_TYPE = 'type/with/slash';
    private const ACTOR_ID = 'id/with/slash';
    private const NAME = 'name/with/slash';
    private const KEY = 'key/with/slash';
    private const METHOD = 'method/with/slash';

    private function get_actor(): ActorReference
    {
        return new ActorReference(self::ACTOR_ID, self::ACTOR_TYPE);
    }

    private function get_transaction(): Transaction
    {
        $transaction = new Transaction(
            $this->container->get(ISerializer::class),
            $this->container->get(IDeserializer::class)
        );
        $transaction->upsert(self::KEY, 'value');

        return $transaction;
    }

    private function assertActorUri(string $expectedSuffix, \GuzzleHttp\Psr7\Request $request): void
    {
        $this->assertRequestUri(
            '/v1.0/actors/type%2Fwith%2Fslash/id%2Fwith%2Fslash/' . $expectedSuffix,
            $request
        );
    }

    public function testInvokeActorMethodEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(200, body: '"ok"')]);
        $client = $this->get_new_client_with_http($stack->client);

        $this->assertSame('ok', $client->invokeActorMethod('POST', $this->get_actor(), self::METHOD, 'parameter'));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('POST', $request);
        $this->assertActorUri('method/method%2Fwith%2Fslash', $request);
        $this->assertRequestBody('"parameter"', $request);
    }

    public function testSaveActorStateEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(204)]);
        $client = $this->get_new_client_with_http($stack->client);

        $this->assertTrue($client->saveActorState($this->get_actor(), $this->get_transaction()));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('POST', $request);
        $this->assertActorUri('state', $request);
        // The transaction body carries state keys as data, so they stay raw.
        $this->assertRequestBody(
            json_encode(
                [
                    [
                        'operation' => 'upsert',
                        'request' => [
                            'key' => self::KEY,
                            'value' => 'value',
                        ],
                    ],
                ]
            ),
            $request
        );
    }

    public function testGetActorStateEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(KeyResponse::SUCCESS, body: '"hello world"')]);
        $client = $this->get_new_client_with_http($stack->client);

        $this->assertSame('hello world', $client->getActorState($this->get_actor(), self::KEY));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('GET', $request);
        $this->assertActorUri('state/key%2Fwith%2Fslash', $request);
    }

    public function testCreateActorReminderEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(204)]);
        $client = $this->get_new_client_with_http($stack->client);
        $reminder = new Reminder(self::NAME, new DateInterval('PT1S'), null, new DateInterval('PT10S'));

        $this->assertTrue($client->createActorReminder($this->get_actor(), $reminder));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('POST', $request);
        $this->assertActorUri('reminders/name%2Fwith%2Fslash', $request);
    }

    public function testGetActorReminderEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack(
            [new Response(200, body: json_encode(['dueTime' => '1s', 'period' => '10s', 'data' => 'null']))]
        );
        $client = $this->get_new_client_with_http($stack->client);

        $reminder = $client->getActorReminder($this->get_actor(), self::NAME);

        $this->assertSame(self::NAME, $reminder?->name);
        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('GET', $request);
        $this->assertActorUri('reminders/name%2Fwith%2Fslash', $request);
    }

    public function testDeleteActorReminderEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(204)]);
        $client = $this->get_new_client_with_http($stack->client);

        $this->assertTrue($client->deleteActorReminder($this->get_actor(), self::NAME));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('DELETE', $request);
        $this->assertActorUri('reminders/name%2Fwith%2Fslash', $request);
    }

    public function testCreateActorTimerEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(204)]);
        $client = $this->get_new_client_with_http($stack->client);
        $timer = new Timer(self::NAME, new DateInterval('PT1S'), new DateInterval('PT1S'), 'callback');

        $this->assertTrue($client->createActorTimer($this->get_actor(), $timer));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('POST', $request);
        $this->assertActorUri('timers/name%2Fwith%2Fslash', $request);
    }

    public function testDeleteActorTimerEncodesPathSegments()
    {
        $stack = $this->get_http_client_stack([new Response(204)]);
        $client = $this->get_new_client_with_http($stack->client);

        $this->assertTrue($client->deleteActorTimer($this->get_actor(), self::NAME));

        $request = $this->get_last_request($stack);
        $this->assertRequestMethod('DELETE', $request);
        $this->assertActorUri('timers/name%2Fwith%2Fslash', $request);
    }
}
