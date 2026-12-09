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

        $whitelist = $this->extensionConfiguration->get('abuseip', 'whitelistIps');
        $whitelist = $this->parseIpList($whitelist);

        if (in_array($remoteAddress, $whitelist, true)) {
            return $handler->handle($request);
        }

        $blacklist = $this->extensionConfiguration->get('abuseip', 'blacklistIps');
        $blacklist = $this->parseIpList($blacklist);

        if ($this->backend->isAbusedIp($remoteAddress) || in_array($remoteAddress, $blacklist)) {
            return GeneralUtility::makeInstance(ErrorController::class)
                ->accessDeniedAction($request, 'Your IP address has been blocked');
        }

        return $handler->handle($request);
    }

    /**
     * @return list<string>
     */
    private function parseIpList(mixed $list): array
    {
        $list = is_array($list) ? array_map(trim(...), $list) : GeneralUtility::trimExplode(',', (string)$list, true);
        return array_values(array_filter(
            $list,
            static fn(mixed $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false
        ));
    }
}
