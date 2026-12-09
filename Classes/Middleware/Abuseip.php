<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use Werkraum\Abuseip\Service\AbuseipBackend;

final class Abuseip implements MiddlewareInterface
{
    public function __construct(
        private readonly AbuseipBackend $backend,
        private readonly ExtensionConfiguration $extensionConfiguration,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Honours $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP'].
        $normalizedParams = $request->getAttribute('normalizedParams') ?? NormalizedParams::createFromRequest($request);
        $remoteAddress = $normalizedParams->getRemoteAddress();

        if ($this->isListed($remoteAddress, 'whitelistIps')) {
            return $handler->handle($request);
        }

        if ($this->backend->isAbusedIp($remoteAddress) || $this->isListed($remoteAddress, 'blacklistIps')) {
            return GeneralUtility::makeInstance(ErrorController::class)
                ->accessDeniedAction($request, 'Your IP address has been blocked');
        }

        return $handler->handle($request);
    }

    /**
     * Whether the address matches an entry of the configured list. An entry
     * is a single IPv4 or IPv6 address or a network in CIDR notation, like
     * 192.0.2.0/24 or 2001:db8::/32. Invalid entries are ignored.
     */
    private function isListed(string $address, string $configurationKey): bool
    {
        $isIpv6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        $entries = array_filter(
            $this->configuredEntries($configurationKey),
            static fn(string $entry): bool => self::isValidEntry($entry, $isIpv6)
        );
        return $entries !== [] && GeneralUtility::cmpIP($address, implode(',', $entries));
    }

    /**
     * @return list<string>
     */
    private function configuredEntries(string $configurationKey): array
    {
        $list = $this->extensionConfiguration->get('abuseip', $configurationKey);
        $list = is_array($list) ? implode(',', array_filter($list, is_string(...))) : (string)$list;
        return GeneralUtility::trimExplode(',', $list, true);
    }

    /**
     * Keeps entries of the address family at hand only, as cmpIP() would
     * read an entry of the other family as one of its own.
     */
    private static function isValidEntry(string $entry, bool $ipv6): bool
    {
        [$ip, $prefix] = array_pad(explode('/', $entry, 2), 2, null);
        if (filter_var($ip, FILTER_VALIDATE_IP, $ipv6 ? FILTER_FLAG_IPV6 : FILTER_FLAG_IPV4) === false) {
            return false;
        }
        if ($prefix === null) {
            return true;
        }
        $maximum = $ipv6 ? 128 : 32;
        return ctype_digit($prefix) && (int)$prefix >= 1 && (int)$prefix <= $maximum;
    }
}
