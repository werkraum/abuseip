# abuseip

Blocks requests from IP addresses that are known for abuse, before TYPO3
spends any work on them.

* TER: <https://extensions.typo3.org/extension/abuseip>
* Packagist: <https://packagist.org/packages/werkraum/abuseip>

## What does it do?

The extension adds a middleware to the TYPO3 frontend. For every frontend
request it checks the client's IP address and answers addresses that are
known for abuse with **403 Access Denied**.

The list of addresses comes from
[borestad/blocklist-abuseipdb](https://github.com/borestad/blocklist-abuseipdb),
which aggregates the most reported addresses of
[AbuseIPDB](https://www.abuseipdb.com/). By default the extension uses the
list of the last 14 days, with IPv4 addresses only. Your own addresses and
networks can be whitelisted or blacklisted on top of it.

Typical clients it keeps away: scanners probing for vulnerable paths, login
brute force against the frontend login, comment and form spam bots.

### How a request is checked

1. The middleware runs right after TYPO3 has read the server parameters and
   before the site is resolved. A blocked request never reaches eID
   scripts, static routes like `robots.txt`, redirects, maintenance mode,
   frontend user login or page rendering.
2. The client address is the one TYPO3 determines, so a configured reverse
   proxy is taken into account (see [Reverse proxy](#reverse-proxy)).
3. An address in `whitelistIps` passes, whatever else applies.
4. An address on the downloaded list or in `blacklistIps` is denied.
5. Every other request passes unchanged.

The denial is the generic TYPO3 error page with status 403 (or a JSON
error, if the client asks for JSON). Error handlers of the site
configuration do not apply, since the site is not resolved yet.

### Where the list lives

    source (GitHub)  --abuseip:update-->  var/abuseip/abuseip.json  -->  cache "abuseip"  -->  lookup

* `vendor/bin/typo3 abuseip:update` downloads the list and writes
  `var/abuseip/abuseip.json`. Nothing else downloads it; a frontend request
  never does.
* Frontend requests read the list from the cache `abuseip`. When the cache
  is empty, e.g. after "Flush all caches", the list is read from the local
  file again.
* Without a local list, requests are not checked against it and pass
  through; only the blacklist applies. A warning naming the command is
  logged then, at most every five minutes.

## Requirements

* PHP 8.1 or later
* TYPO3 12.4.9 or later, 13.4 or 14.3
* Outgoing HTTPS from the machine that runs `abuseip:update`

## Installation

Composer mode:

    composer req werkraum/abuseip

Classic mode: install the extension `abuseip` from the TER in the Extension
Manager.

Then download the list once:

    vendor/bin/typo3 abuseip:update

In classic mode the command is `typo3/sysext/core/bin/typo3 abuseip:update`.
See [How to run a command](https://docs.typo3.org/permalink/t3coreapi:how-to-run-a-command)
for other environments.

### Keeping the list current

The source is updated several times a day. Run the command regularly,
e.g. every six hours by cron:

    0 */6 * * * /path/to/project/vendor/bin/typo3 abuseip:update

or with the scheduler task **Execute console commands** (EXT:scheduler),
choosing `abuseip:update`.

The command exits with a non-zero code and an error message when the source
cannot be read, answers an HTTP error or holds no address. The previous list
stays in place then.

## Configuration

Set the options in the backend under *Admin Tools > Settings > Extension
Configuration > abuseip*, or in `config/system/settings.php` /
`additional.php`:

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['abuseip'] = [
        'whitelistIps' => '127.0.0.1, 192.0.2.0/24',
        'blacklistIps' => '2001:db8::/32',
    ];

Both options take a comma-separated list of IPv4 and IPv6 addresses and
networks in CIDR notation. Invalid entries are ignored.

| Option         | Default     | Effect                                         |
|----------------|-------------|------------------------------------------------|
| `whitelistIps` | `127.0.0.1` | Never blocked, even when listed or blacklisted |
| `blacklistIps` | (empty)     | Always blocked                                 |

The blacklist is the only way to block IPv6 clients, as the downloaded list
holds IPv4 addresses only.

### Reverse proxy

Behind a reverse proxy or load balancer every request seems to come from the
proxy. Tell TYPO3 about the proxy, otherwise the proxy's address is checked
instead of the client's:

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP'] = '10.0.0.1';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyHeaderMultiValue'] = 'last';

Both settings are needed: with the default `reverseProxyHeaderMultiValue =
none`, TYPO3 ignores the forwarded header.

### Another list

The source is the Symfony container parameter `abuseip.ip_source`. To use
the 30-day list, or a mirror of your own, override it in your site
package's `Configuration/Services.yaml`. The site package has to require
`werkraum/abuseip`, so its value is loaded last and wins:

    parameters:
      abuseip.ip_source: 'https://raw.githubusercontent.com/borestad/blocklist-abuseipdb/main/abuseipdb-s100-30d.ipv4'

The source is expected to hold one address per line; `#` starts a comment.
Lines without a valid IPv4 address are skipped. Do not use lists that reach
further back than 30 days: addresses get reassigned, and an old list blocks
people who never did anything.

## Troubleshooting

**Nothing is blocked.** Look for a warning of
`Werkraum\Abuseip\Service\AbuseipBackend` in `var/log/`. It says that no list
is available; run `abuseip:update`. Behind a proxy, check the
[reverse proxy settings](#reverse-proxy).

**Everybody is blocked.** The proxy's address is probably checked, see
[Reverse proxy](#reverse-proxy).

**A legitimate visitor is blocked.** Add their address to `whitelistIps`.

**`abuseip:update` fails.** The message names the reason. Check that the
machine reaches `raw.githubusercontent.com`, and the TYPO3 HTTP settings
(`$GLOBALS['TYPO3_CONF_VARS']['HTTP']`) if it needs an outgoing proxy.

## Limitations

* Only the frontend is protected. The TYPO3 backend (`/typo3`) is not.
* The downloaded list holds IPv4 addresses only.
* The list is only as current as the last run of `abuseip:update`.

## Upgrading from 1.0

* Run `vendor/bin/typo3 abuseip:update` after the update and schedule it
  (see [Keeping the list current](#keeping-the-list-current)). The list
  moved from `typo3temp/assets/abuseip/` to `var/abuseip/`. Until the
  command has written the new file, the old one keeps being used and a
  warning is logged. Afterwards you can delete `typo3temp/assets/abuseip/`.
* Frontend requests no longer download the list themselves.
* TYPO3 12 needs 12.4.9 or later.
* `whitelistIps` and `blacklistIps` accept IPv6 and CIDR networks now.

## Development

    composer install

| Command                         | Purpose                                         |
|---------------------------------|-------------------------------------------------|
| `composer test:unit`            | Unit tests                                      |
| `composer test:functional`      | Functional tests (needs a database, see below)  |
| `composer test`                 | Both test suites                                |
| `composer ci:php:lint`          | PHP syntax check                                |
| `composer ci:php:stan`          | PHPStan                                         |
| `composer ci:php:cs`            | Coding standards check (`fix:php:cs` fixes)     |
| `composer ci:composer:validate` | Validate composer.json                          |

Functional tests read the database from the environment, e.g. SQLite:

    typo3DatabaseDriver=pdo_sqlite composer test:functional

CI (`.github/workflows/ci.yml`) runs TYPO3 12.4 on PHP 8.1-8.4 and
TYPO3 13.4 / 14.3 on PHP 8.2-8.5.

### Releasing

1. Set the new version in `ext_emconf.php` (`version`) and in
   `composer.json` (`extra.typo3/cms.version`).
2. Commit, then tag it as `x.y.z` (no `v` prefix) and push the tag.
3. `.github/workflows/ter-release.yml` publishes the tag to the TER. It
   stops if `ext_emconf.php` names another version. It needs the repository
   secrets `TYPO3_API_TOKEN`, `TYPO3_API_USERNAME` and `TYPO3_API_PASSWORD`.

## Credits

The list is provided by
[borestad/blocklist-abuseipdb](https://github.com/borestad/blocklist-abuseipdb)
from the reports of [AbuseIPDB](https://www.abuseipdb.com/). Please consider
supporting AbuseIPDB.

Developed by [werkraum Digitalmanufaktur GmbH](https://werkraum.net).

## License

GPL-2.0-or-later, see [LICENSE.txt](LICENSE.txt).
