<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Werkraum\Abuseip\Service\AbuseipBackend;

final class AbuseipBackendTest extends UnitTestCase
{
    private AbuseipBackend $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $cache = self::createStub(FrontendInterface::class);
        $cache->method('get')->willReturn(
            array_flip([ip2long('192.0.2.1'), ip2long('198.51.100.23')])
        );
        $this->subject = new AbuseipBackend($cache, self::createStub(RequestFactory::class), new NullLogger(), 'unused');
    }

    #[Test]
    public function isAbusedIpReturnsTrueForListedAddress(): void
    {
        self::assertTrue($this->subject->isAbusedIp('198.51.100.23'));
    }

    #[Test]
    public function isAbusedIpReturnsFalseForUnlistedAddress(): void
    {
        self::assertFalse($this->subject->isAbusedIp('203.0.113.5'));
    }

    #[Test]
    public function isAbusedIpReturnsFalseForIpv6Address(): void
    {
        self::assertFalse($this->subject->isAbusedIp('2001:db8::1'));
    }

    #[Test]
    public function isAbusedIpAcceptsLongRepresentation(): void
    {
        self::assertTrue($this->subject->isAbusedIp(ip2long('192.0.2.1')));
        self::assertTrue($this->subject->isAbusedIp((string)ip2long('192.0.2.1')));
    }
}
