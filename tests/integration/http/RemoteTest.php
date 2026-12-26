<?php

namespace ErnestDefoe\Flarumverse\Tests\integration\http;

use ErnestDefoe\Flarumverse\Http\Protocol;
use ErnestDefoe\Flarumverse\Http\Remote;
use ErnestDefoe\Flarumverse\Http\UrlGuard;
use ErnestDefoe\Flarumverse\Tests\integration\Listener;
use Flarum\Testing\integration\TestCase;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;

/** Where requests to other forums go, and how much is taken from them. */
class RemoteTest extends TestCase
{
    private const FORUM = 'https://forum.example';

    /** @var list<array{RequestInterface, array<string, mixed>}> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-flarumverse');
    }

    /** A guard that found this address for every host. */
    private function guard(string $ip): void
    {
        $guard = $this->createStub(UrlGuard::class);
        $guard->method('pinnedIp')->willReturn($ip);
        $this->app()->getContainer()->instance(UrlGuard::class, $guard);
    }

    /** With a forum that answers this, its body in pieces as cURL does it. */
    private function remote(Response $answer): Remote
    {
        $this->guard('1.1.1.1');

        return $this->app()->getContainer()->make(Remote::class, ['handler' => function (RequestInterface $request, array $options) use ($answer) {
            $this->asked[] = [$request, $options];
            $options['on_headers']($answer);
            foreach (str_split((string) $answer->getBody(), 16384) as $part) {
                if ($options['sink']->write($part) !== strlen($part)) {
                    return Create::rejectionFor(new RequestException('Failed writing', $request));
                }
            }

            return Create::promiseFor($answer);
        }]);
    }

    public static function requests(): array
    {
        return ['reading about a forum' => ['about'], 'its threads' => ['threads'], 'sending to it' => ['send']];
    }

    private function ask(string $what, Remote $remote, string $forum): mixed
    {
        return $what === 'send' ? $remote->send($forum, ['type' => 'pair-request']) : $remote->$what($forum);
    }

    #[Test]
    #[DataProvider('requests')]
    public function the_connection_goes_to_the_address_that_was_checked(string $what)
    {
        $listener = new Listener();
        $this->guard('127.0.0.1');

        $this->ask($what, $this->app()->getContainer()->make(Remote::class), "https://nowhere.invalid:{$listener->port}");

        $this->assertTrue($listener->wasReached());
    }

    #[Test]
    #[DataProvider('requests')]
    public function neither_a_proxy_nor_a_redirect_leads_past_the_check(string $what)
    {
        $result = $this->ask($what, $this->remote(new Response(302, ['Location' => 'https://127.0.0.1/'])), self::FORUM);

        $this->assertContains($result, [null, [302, null]]);
        $this->assertCount(1, $this->asked);
        [, $options] = $this->asked[0];
        $this->assertSame('', $options['proxy']);
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame(['forum.example:443:1.1.1.1'], $options['curl'][CURLOPT_RESOLVE]);
    }

    #[Test]
    public function a_forum_describes_itself()
    {
        $about = ['protocol' => Protocol::VERSION, 'url' => self::FORUM, 'name' => 'Theirs', 'description' => 'A forum', 'publicKey' => base64_encode(str_repeat('k', SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES))];

        $this->assertSame('Theirs', $this->remote(new Response(200, [], json_encode($about)))->about(self::FORUM)['name'] ?? null);
        $this->assertNull($this->remote(new Response(200, [], json_encode(['url' => 'https://other.example'] + $about)))->about(self::FORUM), 'It speaks only for itself');
    }

    #[Test]
    public function an_answer_may_be_256_kilobytes()
    {
        $answer = fn (int $bytes) => new Response(200, [], json_encode(['fill' => str_repeat('a', $bytes)]));

        $this->assertSame([200, ['fill' => str_repeat('a', 262000)]], $this->remote($answer(262000))->threads(self::FORUM));
        $this->assertSame([200, null], $this->remote($answer(262144))->threads(self::FORUM));
        $this->assertSame([403, ['error' => 'declined']], $this->remote(new Response(403, [], '{"error":"declined"}'))->send(self::FORUM, []));
    }

    #[Test]
    public function only_public_addresses_are_asked()
    {
        $guard = new UrlGuard();

        foreach (['1.1.1.1', '[2606:4700::1111]'] as $host) {
            $this->assertSame(trim($host, '[]'), $guard->pinnedIp("https://$host/a"), $host);
        }
        foreach ([
            'localhost', 'example.com.', '127.0.0.1', '0177.0.0.1', '2130706433', '10.0.0.1', '100.64.0.1', '168.63.129.16', '169.254.169.254', '192.0.2.1', '198.18.0.1', '224.0.0.1',
            '[::1]', '[::ffff:8.8.8.8]', '[64:ff9b::7f00:1]', '[2001::1]', '[2002:7f00:1::]', '[3fff::1]', '[5f00::1]', '[fc00::1]', '[fec0::1]', '[ff02::1]',
        ] as $host) {
            $this->assertNull($guard->pinnedIp("https://$host/a"), $host);
        }
        $this->assertNull($guard->pinnedIp('http://1.1.1.1/a'));
    }
}
