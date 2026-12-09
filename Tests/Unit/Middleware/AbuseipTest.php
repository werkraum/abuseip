<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Unit\Middleware;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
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
        $backend = new AbuseipBackend($cache, self::createStub(RequestFactory::class), 'unused');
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
