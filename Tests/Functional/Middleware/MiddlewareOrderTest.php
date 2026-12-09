<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\MiddlewareStackResolver;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MiddlewareOrderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['werkraum/abuseip'];

    public static function middlewaresThatMustNotSeeBlockedRequestsDataProvider(): array
    {
        return [
            'site resolution' => ['typo3/cms-frontend/site'],
            'eID' => ['typo3/cms-frontend/eid'],
            'maintenance mode' => ['typo3/cms-frontend/maintenance-mode'],
            'frontend user authentication' => ['typo3/cms-frontend/authentication'],
            'page resolver' => ['typo3/cms-frontend/page-resolver'],
        ];
    }

    #[Test]
    #[DataProvider('middlewaresThatMustNotSeeBlockedRequestsDataProvider')]
    public function blockingRunsBefore(string $middleware): void
    {
        $order = $this->executionOrder();

        self::assertLessThan($order[$middleware], $order['werkraum/abuseip']);
    }

    #[Test]
    public function blockingRunsAfterNormalizedParamsAreAvailable(): void
    {
        $order = $this->executionOrder();

        self::assertGreaterThan($order['typo3/cms-core/normalized-params-attribute'], $order['werkraum/abuseip']);
    }

    /**
     * @return array<string, int> middleware identifier => position, 0 runs first
     */
    private function executionOrder(): array
    {
        // The resolved stack lists the innermost middleware first. TYPO3 14
        // returns it as an ArrayObject, TYPO3 12 and 13 as an array.
        $stack = $this->get(MiddlewareStackResolver::class)->resolve('frontend');
        $stack = $stack instanceof \ArrayObject ? $stack->getArrayCopy() : $stack;
        return array_flip(array_reverse(array_keys($stack)));
    }
}
