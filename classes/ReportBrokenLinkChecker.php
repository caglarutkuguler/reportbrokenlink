<?php
/**
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Checks the page a report is about: the product page itself, the images on it and the links
 * in the product description. Run from the back office only, when the merchant asks for it.
 *
 * Only addresses on the shop's own domains are ever requested. Anything else is counted as
 * "another site" and left alone, so a link somebody typed into a description can never make
 * this server call a host the shop does not own. Redirects are not followed, except one step
 * of the product page itself to another address of the shop.
 *
 * Everything except request() is a pure function - see tests/CheckerTest.php.
 */
class ReportBrokenLinkChecker
{
    const MAX_IMAGES = 30;
    const MAX_LINKS = 15;
    const MAX_REPORTED = 10;
    const PAGE_TIMEOUT = 6;
    const ITEM_TIMEOUT = 4;
    const BUDGET = 20;

    /**
     * @param array $domains
     *
     * @return array lower-case host names, without empty entries
     */
    public static function hosts(array $domains)
    {
        $hosts = array();
        foreach ($domains as $domain) {
            $host = strtolower(trim((string) $domain));
            // domain may carry a port ("localhost:8080"); the port is kept, it is part of the origin.
            if ($host !== '' && preg_match('/^[a-z0-9.-]+(:[0-9]{1,5})?$/', $host)) {
                $hosts[$host] = true;
            }
        }

        return array_keys($hosts);
    }

    /**
     * Whether an address may be requested: http or https, no user name, and a host of the shop.
     *
     * @param string $url
     * @param array $hosts Result of hosts()
     *
     * @return bool
     */
    public static function isAllowed($url, array $hosts)
    {
        $parts = @parse_url((string) $url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])
            || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
            || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        $withPort = isset($parts['port']) ? $host . ':' . (int) $parts['port'] : $host;

        return in_array($withPort, $hosts, true) || (!isset($parts['port']) && in_array($host, $hosts, true));
    }

    /**
     * Absolute form of an address found in a page, or '' for one that is not a web address.
     *
     * @param string $found
     * @param string $base Address of the page it was found in
     *
     * @return string
     */
    public static function absolute($found, $base)
    {
        $found = trim(html_entity_decode((string) $found, ENT_QUOTES, 'UTF-8'));
        if ($found === '' || $found[0] === '#' || preg_match('/[\x00-\x20]/', $found)) {
            return '';
        }
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $found)) {
            return preg_match('/^https?:\/\//i', $found) ? $found : '';
        }
        $parts = @parse_url((string) $base);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        $origin = strtolower($parts['scheme']) . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        if (strpos($found, '//') === 0) {
            return strtolower($parts['scheme']) . ':' . $found;
        }
        if ($found[0] === '/') {
            return $origin . $found;
        }
        $path = isset($parts['path']) ? $parts['path'] : '/';
        $dir = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $origin . ($dir !== '' ? $dir : '/') . $found;
    }

    /**
     * Values of one attribute of one tag, in page order.
     *
     * @param string $html
     * @param string $tag img or a
     * @param string $attribute src or href
     *
     * @return array
     */
    public static function attributes($html, $tag, $attribute)
    {
        $found = array();
        $pattern = '/<' . preg_quote($tag, '/') . '\b[^>]*?\s' . preg_quote($attribute, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i';
        if (preg_match_all($pattern, (string) $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $found[] = isset($match[2]) && $match[2] !== '' ? $match[2] : $match[1];
            }
        }

        return $found;
    }

    /**
     * What to request for a page: its images and the links of the product description.
     *
     * @param string $pageUrl
     * @param string $pageHtml
     * @param string $descriptionHtml
     * @param array $hosts Result of hosts()
     *
     * @return array urls => address => kind (image or link), skipped => addresses on other sites
     */
    public static function plan($pageUrl, $pageHtml, $descriptionHtml, array $hosts)
    {
        $urls = array();
        $skipped = array();
        $sets = array(
            array('image', self::attributes($pageHtml, 'img', 'src'), self::MAX_IMAGES),
            array('link', self::attributes($descriptionHtml, 'a', 'href'), self::MAX_LINKS),
        );
        foreach ($sets as $set) {
            $taken = 0;
            foreach ($set[1] as $found) {
                $url = self::absolute($found, $pageUrl);
                if ($url === '' || isset($urls[$url]) || isset($skipped[$url])) {
                    continue;
                }
                if (!self::isAllowed($url, $hosts)) {
                    $skipped[$url] = true;
                    continue;
                }
                if ($taken >= $set[2]) {
                    continue;
                }
                $urls[$url] = $set[0];
                ++$taken;
            }
        }

        return array('urls' => $urls, 'skipped' => count($skipped));
    }

    /**
     * @param int $status HTTP status, 0 when there was no answer
     *
     * @return bool
     */
    public static function isBroken($status)
    {
        return (int) $status < 200 || (int) $status >= 400;
    }

    /**
     * @param int $pageStatus
     * @param array $broken List of array(url, status, kind)
     * @param int $checked
     * @param int $skipped
     *
     * @return array result (ok, broken or unreachable) and detail (for storage)
     */
    public static function summarize($pageStatus, array $broken, $checked, $skipped)
    {
        $result = self::isBroken($pageStatus) ? 'unreachable' : ($broken ? 'broken' : 'ok');

        return array(
            'result' => $result,
            'detail' => array(
                'page' => (int) $pageStatus,
                'checked' => (int) $checked,
                'skipped' => (int) $skipped,
                'broken_total' => count($broken),
                'broken' => array_slice(array_values($broken), 0, self::MAX_REPORTED),
            ),
        );
    }

    /**
     * Run the check.
     *
     * @param string $pageUrl Address of the product page
     * @param string $descriptionHtml Description of the product
     * @param array $domains Domains of the shop
     * @param callable|null $request function ($url, $headOnly, $timeout) returning array(status, body, location); the real one when null
     * @param callable|null $clock function () returning seconds; microtime when null
     *
     * @return array See summarize()
     */
    public static function run($pageUrl, $descriptionHtml, array $domains, $request = null, $clock = null)
    {
        $hosts = self::hosts($domains);
        $request = $request !== null ? $request : array(__CLASS__, 'request');
        $now = $clock !== null ? $clock : function () {
            return microtime(true);
        };
        if (!self::isAllowed($pageUrl, $hosts)) {
            return self::summarize(0, array(), 0, 0);
        }
        $started = call_user_func($now);
        $page = call_user_func($request, $pageUrl, false, self::PAGE_TIMEOUT);
        if ((int) $page[0] >= 300 && (int) $page[0] < 400 && !empty($page[2])) {
            $target = self::absolute($page[2], $pageUrl);
            if ($target !== '' && self::isAllowed($target, $hosts)) {
                $pageUrl = $target;
                $page = call_user_func($request, $pageUrl, false, self::PAGE_TIMEOUT);
            }
        }
        if (self::isBroken($page[0])) {
            return self::summarize($page[0], array(), 0, 0);
        }
        $plan = self::plan($pageUrl, (string) $page[1], (string) $descriptionHtml, $hosts);
        $broken = array();
        $checked = 0;
        foreach ($plan['urls'] as $url => $kind) {
            if (call_user_func($now) - $started > self::BUDGET) {
                break;
            }
            $answer = call_user_func($request, $url, true, self::ITEM_TIMEOUT);
            if (self::isBroken($answer[0])) {
                // Some servers refuse HEAD; a GET settles it.
                $answer = call_user_func($request, $url, false, self::ITEM_TIMEOUT);
            }
            ++$checked;
            if (self::isBroken($answer[0])) {
                $broken[] = array($url, (int) $answer[0], $kind);
            }
        }

        return self::summarize($page[0], $broken, $checked, $plan['skipped']);
    }

    /**
     * One request, without following redirects.
     *
     * @param string $url
     * @param bool $headOnly
     * @param int $timeout Seconds
     *
     * @return array status (0 without an answer), body (empty for HEAD), Location header
     */
    public static function request($url, $headOnly, $timeout)
    {
        if (!function_exists('curl_init')) {
            return array(0, '', '');
        }
        $location = '';
        $body = '';
        $handle = curl_init($url);
        $options = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOBODY => (bool) $headOnly,
            CURLOPT_CONNECTTIMEOUT => min(3, (int) $timeout),
            CURLOPT_TIMEOUT => (int) $timeout,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; reportbrokenlink page check)',
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$location) {
                if (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($curl, $chunk) use (&$body) {
                // Two megabytes are plenty to find the images of a page.
                if (strlen($body) < 2097152) {
                    $body .= $chunk;
                }

                return strlen($chunk);
            },
        );
        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($handle, $options);
        curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        return array($status, $headOnly ? '' : $body, $location);
    }
}
