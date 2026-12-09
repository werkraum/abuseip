<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Unit\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Werkraum\Abuseip\Middleware\Abuseip;
use Werkraum\Abuseip\Service\AbuseipBackend;

final class AbuseipTest extends UnitTestCase
{
    private const ABUSED_IP = '192.0.2.1';

    #[Test]
    public function unlistedAddressIsPassedToNextHandler(): void
    {
        $response = $this->buildSubject(whitelist: '', blacklist: '')
            ->process($this->requestFrom('203.0.113.5'), $this->handlerReturning(200));

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function abusedAddressIsDenied(): void
    {
        $this->expectAccessDenied();

        $response = $this->buildSubject(whitelist: '', blacklist: '')
            ->process($this->requestFrom(self::ABUSED_IP), $this->handlerReturning(200));

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function blacklistedAddressIsDenied(): void
    {
        $this->expectAccessDenied();

        $response = $this->buildSubject(whitelist: '', blacklist: '203.0.113.7, 203.0.113.9')
            ->process($this->requestFrom('203.0.113.9'), $this->handlerReturning(200));

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function whitelistedAddressPassesEvenIfAbused(): void
    {
        $response = $this->buildSubject(whitelist: '127.0.0.1, ' . self::ABUSED_IP, blacklist: '')
            ->process($this->requestFrom(self::ABUSED_IP), $this->handlerReturning(200));

        self::assertSame(200, $response->getStatusCode());
    }

    public static function blacklistMatchesDataProvider(): array
    {
        return [
            'IPv4 network' => ['203.0.113.0/24', '203.0.113.200'],
            'IPv4 address among others' => ['198.51.100.1, 203.0.113.9', '203.0.113.9'],
            'IPv6 address' => ['2001:db8::1', '2001:db8::1'],
            'IPv6 network' => ['2001:db8::/32', '2001:db8:abcd::42'],
            'IPv6 network beside IPv4 entries' => ['203.0.113.0/24, 2001:db8::/32', '2001:db8::7'],
        ];
    }

    #[Test]
    #[DataProvider('blacklistMatchesDataProvider')]
    public function blacklistEntryDeniesMatchingAddress(string $blacklist, string $ip): void
    {
        $this->expectAccessDenied();

        $response = $this->buildSubject(whitelist: '', blacklist: $blacklist)
            ->process($this->requestFrom($ip), $this->handlerReturning(200));

        self::assertSame(403, $response->getStatusCode());
    }

    public static function blacklistMissesDataProvider(): array
    {
        return [
            'outside IPv4 network' => ['203.0.113.0/24', '203.0.114.1'],
            'outside IPv6 network' => ['2001:db8::/32', '2001:db9::1'],
            'IPv6 entry for an IPv4 client' => ['::/1', '0.0.0.1'],
            'IPv4 entry for an IPv6 client' => ['0.0.0.0/1', '::1'],
            'invalid entries' => ['not-an-ip, 203.0.113.0/33, 203.0.113.0/0, *', '203.0.113.5'],
            'empty list' => ['', '203.0.113.5'],
        ];
    }

    #[Test]
    #[DataProvider('blacklistMissesDataProvider')]
    public function blacklistEntryLetsOtherAddressesPass(string $blacklist, string $ip): void
    {
        $response = $this->buildSubject(whitelist: '', blacklist: $blacklist)
            ->process($this->requestFrom($ip), $this->handlerReturning(200));

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function whitelistedNetworkPassesEvenIfAbused(): void
    {
        $response = $this->buildSubject(whitelist: '192.0.2.0/28', blacklist: '192.0.2.0/24')
            ->process($this->requestFrom(self::ABUSED_IP), $this->handlerReturning(200));

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function clientAddressBehindTrustedReverseProxyIsChecked(): void
    {
        $this->expectAccessDenied();
        $serverParams = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => self::ABUSED_IP];
        $request = (new ServerRequest('https://example.com/', 'GET', null, [], $serverParams))
            ->withAttribute('normalizedParams', new NormalizedParams(
                $serverParams,
                ['reverseProxyIP' => '10.0.0.1', 'reverseProxyHeaderMultiValue' => 'last'],
                '',
                ''
            ));

        $response = $this->buildSubject(whitelist: '', blacklist: '')
            ->process($request, $this->handlerReturning(200));

        self::assertSame(403, $response->getStatusCode());
    }

    private function buildSubject(string $whitelist, string $blacklist): Abuseip
    {
        $cache = self::createStub(FrontendInterface::class);
        $cache->method('get')->willReturn(array_flip([ip2long(self::ABUSED_IP)]));
        $backend = new AbuseipBackend($cache, self::createStub(RequestFactory::class), new NullLogger(), 'unused');
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturnMap([
            ['abuseip', 'whitelistIps', $whitelist],
            ['abuseip', 'blacklistIps', $blacklist],
        ]);
        return new Abuseip($backend, $extensionConfiguration);
    }

    private function expectAccessDenied(): void
    {
        $errorController = $this->createMock(ErrorController::class);
        $errorController->expects($this->once())->method('accessDeniedAction')
            ->willReturn(new Response(null, 403));
        GeneralUtility::addInstance(ErrorController::class, $errorController);
    }

    private function requestFrom(string $ip): ServerRequestInterface
    {
        $serverParams = ['REMOTE_ADDR' => $ip];
        return (new ServerRequest('https://example.com/', 'GET', null, [], $serverParams))
            ->withAttribute('normalizedParams', new NormalizedParams($serverParams, [], '', ''));
    }

    private function handlerReturning(int $status): RequestHandlerInterface
    {
        return new class ($status) implements RequestHandlerInterface {
            public function __construct(private readonly int $status) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(null, $this->status);
            }
        };
    }
}
