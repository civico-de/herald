<?php

declare(strict_types = 1);

namespace Civi\Herald\Channel;

use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use Civi\Test\TransactionalInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * @group headless
 */
class NtfyChannelTest extends TestCase implements HeadlessInterface, HookInterface, TransactionalInterface {

  /**
   * @var \GuzzleHttp\Psr7\Request[] */
  private array $capturedRequests = [];

  public function setUpHeadless() {
    return \Civi\Herald\HeadlessSite::standard()->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->capturedRequests = [];
  }

  /**
   * Send with the server a configured channel adds to every delivery.
   */
  private static function send(NtfyChannel $channel, string $body, array $config): void {
    $channel->send($body, $config + ['ntfy_server' => 'https://ntfy.example.com']);
  }

  private function makeMockedClient(Response $response): Client {
    $mock = new MockHandler([$response]);
    $stack = HandlerStack::create($mock);
    $stack->push(\GuzzleHttp\Middleware::history($this->capturedRequests));
    return new Client(['handler' => $stack]);
  }

  public function testSendsToTopicWithBody(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200, [], '')));
    self::send($channel, 'alarm!', ['ntfy_topic' => 'donations']);

    $req = $this->capturedRequests[0]['request'];
    $this->assertSame('POST', $req->getMethod());
    $this->assertSame('https://ntfy.example.com/donations', (string) $req->getUri());
    $this->assertSame('alarm!', (string) $req->getBody());
  }

  public function testDoesNotFollowRedirects(): void {
    $stack = HandlerStack::create(new MockHandler([
      new Response(302, ['Location' => 'http://127.0.0.1/internal']),
      new Response(200, [], ''),
    ]));
    $stack->push(\GuzzleHttp\Middleware::history($this->capturedRequests));
    $channel = new NtfyChannel(new Client(['handler' => $stack]));

    try {
      self::send($channel, 'alarm!', ['ntfy_topic' => 'donations']);
      $this->fail('A redirect must not count as a delivery.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('HTTP 302', $e->getMessage());
    }
    $this->assertCount(1, $this->capturedRequests);
  }

  public function testBodyIsTheVisibleTextOfTheHtmlBody(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200, [], '')));
    self::send($channel, "<b>Tom &amp; Jerry &lt;x&gt;</b>\nline 2", ['ntfy_topic' => 'donations']);

    $this->assertSame("Tom & Jerry <x>\nline 2", (string) $this->capturedRequests[0]['request']->getBody());
  }

  public function testFallsBackToTheChannelsDefaultTopic(): void {
    \Civi\Herald\ChannelFixture::add('alerts', 'ntfy', [
      'ntfy_server' => 'https://ntfy.example.com',
      'ntfy_topic' => 'fallback-topic',
    ]);
    $registry = new ChannelRegistry();
    $registry->register(new NtfyChannel($this->makeMockedClient(new Response(200, [], ''))));
    (new \Civi\Herald\Dispatch\ChannelSender($registry))->send('alerts', 'hi', ['ntfy_topic' => '']);
    $this->assertSame(
      'https://ntfy.example.com/fallback-topic',
      (string) $this->capturedRequests[0]['request']->getUri(),
    );
  }

  public function testFallsBackToPublicNtfyShWhenServerUnset(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200, [], '')));
    $channel->send('hi', ['ntfy_topic' => 'x']);
    $this->assertSame('https://ntfy.sh/x', (string) $this->capturedRequests[0]['request']->getUri());
  }

  public function testHeadersForwardMetadata(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200, [], '')));
    self::send($channel, 'body', [
      'ntfy_topic' => 't',
      'ntfy_title' => 'Donation alert',
      'ntfy_priority' => 4,
      'ntfy_tags' => 'tada,heart',
      'ntfy_click' => 'https://example.com/c',
      'ntfy_markdown' => TRUE,
    ]);
    $req = $this->capturedRequests[0]['request'];
    $this->assertSame('Donation alert', $req->getHeaderLine('X-Title'));
    $this->assertSame('4', $req->getHeaderLine('X-Priority'));
    $this->assertSame('tada,heart', $req->getHeaderLine('X-Tags'));
    $this->assertSame('https://example.com/c', $req->getHeaderLine('X-Click'));
    $this->assertSame('yes', $req->getHeaderLine('X-Markdown'));
  }

  public function testBearerTokenFromTheChannel(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200, [], '')));
    $token = bin2hex(random_bytes(8));
    self::send($channel, 'x', ['ntfy_topic' => 't', 'ntfy_token' => $token]);
    $this->assertSame("Bearer {$token}", $this->capturedRequests[0]['request']->getHeaderLine('Authorization'));
  }

  public function testThrowsWhenTopicMissing(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200, [], '')));
    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessageMatches('/ntfy_topic/');
    self::send($channel, 'x', []);
  }

  public function testThrowsOnHttpError(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(403, [], 'forbidden')));
    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessageMatches('/HTTP 403/');
    self::send($channel, 'x', ['ntfy_topic' => 't']);
  }

  public function testBuildHeadersPure(): void {
    $h = NtfyChannel::buildHeaders([
      'ntfy_title' => 'T',
      'ntfy_priority' => 3,
      'ntfy_markdown' => 1,
    ]);
    $this->assertSame('T', $h['X-Title']);
    $this->assertSame('3', $h['X-Priority']);
    $this->assertSame('yes', $h['X-Markdown']);
    $this->assertArrayNotHasKey('X-Tags', $h);
  }

  public function testRejectsInvalidTopicsBeforeSending(): void {
    $channel = new NtfyChannel($this->makeMockedClient(new Response(200)));
    foreach (['../other', 'alerts?x', 'a#b', str_repeat('a', 65)] as $topic) {
      try {
        self::send($channel, 'hello', ['ntfy_topic' => $topic]);
        self::fail('Invalid topic accepted');
      }
      catch (\CRM_Core_Exception $e) {
        self::assertStringContainsString('ntfy_topic', $e->getMessage());
      }
    }
    self::assertSame([], $this->capturedRequests);
  }

}
