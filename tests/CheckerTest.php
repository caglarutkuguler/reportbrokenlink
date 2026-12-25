<?php
/**
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

/**
 * Tests for ReportBrokenLinkChecker (the back-office page check) and for the wiring of the
 * page check and the thank-you voucher. Plain PHP, no shop needed:
 *
 *     php tests/CheckerTest.php
 */
if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '8.0.0');
}

require_once dirname(__FILE__) . '/../classes/ReportBrokenLinkChecker.php';

$failed = 0;
$checks = 0;
function ok($label, $condition)
{
    global $failed, $checks;
    ++$checks;
    if (!$condition) {
        ++$failed;
        echo 'FAIL ' . $label . "\n";
    }
}

$hosts = ReportBrokenLinkChecker::hosts(array('Shop.Example.com', 'shop.example.com', '', 'localhost:8605', 'bad host', 'a/b'));
ok('hosts are lower case, unique, with their port', $hosts === array('shop.example.com', 'localhost:8605'));

ok('own address allowed', ReportBrokenLinkChecker::isAllowed('https://shop.example.com/img/a.jpg', $hosts));
ok('host compared without case', ReportBrokenLinkChecker::isAllowed('HTTPS://SHOP.EXAMPLE.COM/x', $hosts));
ok('own host with its port allowed', ReportBrokenLinkChecker::isAllowed('http://localhost:8605/x', $hosts));
ok('same name on another port refused', !ReportBrokenLinkChecker::isAllowed('http://localhost:22/x', $hosts) && !ReportBrokenLinkChecker::isAllowed('http://localhost/x', $hosts));
ok('other site refused', !ReportBrokenLinkChecker::isAllowed('https://example.org/x', $hosts));
ok('look-alike hosts refused', !ReportBrokenLinkChecker::isAllowed('https://shop.example.com.evil.test/x', $hosts)
    && !ReportBrokenLinkChecker::isAllowed('https://evilshop.example.com/x', $hosts));
ok('address with a user name refused', !ReportBrokenLinkChecker::isAllowed('https://shop.example.com@evil.test/x', $hosts)
    && !ReportBrokenLinkChecker::isAllowed('https://user:pw@shop.example.com/x', $hosts));
ok('other schemes refused', !ReportBrokenLinkChecker::isAllowed('ftp://shop.example.com/x', $hosts) && !ReportBrokenLinkChecker::isAllowed('file:///etc/passwd', $hosts)
    && !ReportBrokenLinkChecker::isAllowed('gopher://shop.example.com/', $hosts));
ok('internal addresses refused', !ReportBrokenLinkChecker::isAllowed('http://127.0.0.1/', $hosts) && !ReportBrokenLinkChecker::isAllowed('http://169.254.169.254/latest/meta-data/', $hosts)
    && !ReportBrokenLinkChecker::isAllowed('http://[::1]/', $hosts));
ok('rubbish refused', !ReportBrokenLinkChecker::isAllowed('', $hosts) && !ReportBrokenLinkChecker::isAllowed('//', $hosts) && !ReportBrokenLinkChecker::isAllowed('/img/a.jpg', $hosts));

$base = 'https://shop.example.com/en/tools/12-hammer.html';
ok('absolute kept', ReportBrokenLinkChecker::absolute('https://cdn.example.org/a.jpg', $base) === 'https://cdn.example.org/a.jpg');
ok('root path', ReportBrokenLinkChecker::absolute('/img/p/1.jpg', $base) === 'https://shop.example.com/img/p/1.jpg');
ok('relative path', ReportBrokenLinkChecker::absolute('manual.pdf', $base) === 'https://shop.example.com/en/tools/manual.pdf');
ok('scheme-relative', ReportBrokenLinkChecker::absolute('//shop.example.com/a.png', $base) === 'https://shop.example.com/a.png');
ok('entities decoded', ReportBrokenLinkChecker::absolute('/a?x=1&amp;y=2', $base) === 'https://shop.example.com/a?x=1&y=2');
ok('not web addresses dropped', ReportBrokenLinkChecker::absolute('mailto:a@b.c', $base) === '' && ReportBrokenLinkChecker::absolute('tel:+1', $base) === ''
    && ReportBrokenLinkChecker::absolute('javascript:void(0)', $base) === '' && ReportBrokenLinkChecker::absolute('data:image/png;base64,AAAA', $base) === ''
    && ReportBrokenLinkChecker::absolute('#top', $base) === '' && ReportBrokenLinkChecker::absolute('', $base) === '' && ReportBrokenLinkChecker::absolute("a b", $base) === '');

$html = '<p><IMG class="x" src="/img/1.jpg"><img alt=\'a\' src=\'/img/2.jpg\'><img data-src="/lazy.jpg" src="/img/1.jpg"><a href="/doc.pdf">d</a></p>';
ok('image addresses found, both quote styles, data-src ignored', ReportBrokenLinkChecker::attributes($html, 'img', 'src') === array('/img/1.jpg', '/img/2.jpg', '/img/1.jpg'));
ok('link addresses found', ReportBrokenLinkChecker::attributes($html, 'a', 'href') === array('/doc.pdf'));

$page = '<img src="/img/1.jpg"><img src="https://cdn.example.org/2.jpg"><img src="/img/1.jpg"><a href="/theme-link">not from the description</a>';
$description = '<a href="/doc.pdf">a</a><a href="https://example.org/ext">b</a><a href="mailto:x@y.z">c</a><a href="other.html">d</a>';
$plan = ReportBrokenLinkChecker::plan($base, $page, $description, $hosts);
ok('plan: own images and description links only, each once', $plan['urls'] === array(
    'https://shop.example.com/img/1.jpg' => 'image',
    'https://shop.example.com/doc.pdf' => 'link',
    'https://shop.example.com/en/tools/other.html' => 'link',
));
ok('plan: two addresses on other sites counted, not requested', $plan['skipped'] === 2);
$many = '';
for ($i = 0; $i < 80; ++$i) {
    $many .= '<img src="/i/' . $i . '.jpg"><a href="/l/' . $i . '">x</a>';
}
$plan = ReportBrokenLinkChecker::plan($base, $many, $many, $hosts);
ok('plan: at most 30 images and 15 links', count($plan['urls']) === 45);

ok('broken statuses', ReportBrokenLinkChecker::isBroken(0) && ReportBrokenLinkChecker::isBroken(404) && ReportBrokenLinkChecker::isBroken(500)
    && !ReportBrokenLinkChecker::isBroken(200) && !ReportBrokenLinkChecker::isBroken(301) && !ReportBrokenLinkChecker::isBroken(304));

// run() with a scripted requester: every request is recorded.
$requested = array();
$answers = array(
    'https://shop.example.com/en/tools/12-hammer.html' => array(200, '<img src="/img/ok.jpg"><img src="/img/gone.jpg"><img src="/img/headless.jpg"><img src="https://tracker.example.org/p.gif">', ''),
    'https://shop.example.com/img/ok.jpg' => array(200, '', ''),
    'https://shop.example.com/img/gone.jpg' => array(404, '', ''),
    'https://shop.example.com/doc.pdf' => array(301, '', '/files/doc.pdf'),
);
$request = function ($url, $headOnly, $timeout) use (&$requested, $answers) {
    $requested[] = ($headOnly ? 'HEAD ' : 'GET ') . $url;
    if ($url === 'https://shop.example.com/img/headless.jpg') {
        return $headOnly ? array(405, '', '') : array(200, '', '');
    }

    return isset($answers[$url]) ? $answers[$url] : array(0, '', '');
};
$out = ReportBrokenLinkChecker::run($base, '<a href="/doc.pdf">manual</a><a href="http://169.254.169.254/x">meta</a>', array('shop.example.com'), $request);
ok('run: broken found', $out['result'] === 'broken' && $out['detail']['page'] === 200 && $out['detail']['checked'] === 4 && $out['detail']['skipped'] === 2);
ok('run: only the missing image is listed', $out['detail']['broken'] === array(array('https://shop.example.com/img/gone.jpg', 404, 'image')) && $out['detail']['broken_total'] === 1);
ok('run: a refused HEAD is settled with a GET', in_array('GET https://shop.example.com/img/headless.jpg', $requested, true));
ok('run: a redirect counts as working and is not followed', !in_array('HEAD https://shop.example.com/files/doc.pdf', $requested, true));
$foreign = array_filter($requested, function ($line) {
    return strpos($line, 'https://shop.example.com/') === false;
});
ok('run: nothing was requested outside the shop', count($foreign) === 0);

$requested = array();
$out = ReportBrokenLinkChecker::run('https://example.org/product', '', array('shop.example.com'), $request);
ok('run: a page on another site is not requested at all', $out['result'] === 'unreachable' && $requested === array());

$requested = array();
$redirect = function ($url, $headOnly, $timeout) use (&$requested) {
    $requested[] = $url;
    if ($url === 'https://shop.example.com/old') {
        return array(301, '', 'https://shop.example.com/new');
    }
    if ($url === 'https://shop.example.com/out') {
        return array(302, '', 'https://example.org/elsewhere');
    }

    return array(200, '<p>fine</p>', '');
};
$out = ReportBrokenLinkChecker::run('https://shop.example.com/old', '', array('shop.example.com'), $redirect);
ok('run: one redirect of the product page inside the shop is followed', $out['result'] === 'ok' && $requested === array('https://shop.example.com/old', 'https://shop.example.com/new'));
$requested = array();
$out = ReportBrokenLinkChecker::run('https://shop.example.com/out', '', array('shop.example.com'), $redirect);
ok('run: a redirect of the product page to another site is not followed', $requested === array('https://shop.example.com/out') && $out['result'] === 'ok');

$down = function ($url, $headOnly, $timeout) {
    return array(503, '', '');
};
$out = ReportBrokenLinkChecker::run($base, '', array('shop.example.com'), $down);
ok('run: a page that does not open is reported as such', $out['result'] === 'unreachable' && $out['detail']['page'] === 503 && $out['detail']['checked'] === 0);

$time = 0;
$clock = function () use (&$time) {
    $time += 6;

    return $time;
};
$slowPage = '';
for ($i = 0; $i < 20; ++$i) {
    $slowPage .= '<img src="/s/' . $i . '.jpg">';
}
$calls = 0;
$slow = function ($url, $headOnly, $timeout) use (&$calls, $slowPage) {
    ++$calls;

    return array(200, $headOnly ? '' : $slowPage, '');
};
$out = ReportBrokenLinkChecker::run($base, '', array('shop.example.com'), $slow, $clock);
ok('run: stops when the time budget is used up', $out['detail']['checked'] < 20 && $out['detail']['checked'] >= 1);

$summary = ReportBrokenLinkChecker::summarize(200, array_fill(0, 14, array('u', 404, 'image')), 20, 0);
ok('summary lists ten at most and keeps the total', count($summary['detail']['broken']) === 10 && $summary['detail']['broken_total'] === 14);

// Wiring.
$root = dirname(dirname(__FILE__));
$main = (string) file_get_contents($root . '/reportbrokenlink.php');
$checker = (string) file_get_contents($root . '/classes/ReportBrokenLinkChecker.php');
$front = (string) file_get_contents($root . '/controllers/front/report.php');
$tpl = (string) file_get_contents($root . '/views/templates/admin/reports.tpl');
ok('redirects are never followed by the requester', strpos($checker, 'CURLOPT_FOLLOWLOCATION => false') !== false && strpos($checker, 'CURLOPT_FOLLOWLOCATION => true') === false);
ok('only http and https leave the requester', strpos($checker, 'CURLPROTO_HTTP | CURLPROTO_HTTPS') !== false);
ok('the storefront never runs the check', strpos($front, 'ReportBrokenLinkChecker') === false);
ok('the check runs on a POST of the back office only', strpos($main, "\$isPost && Tools::isSubmit('rbl_check_report')") !== false
    && substr_count($main, 'ReportBrokenLinkChecker::run(') === 1);
ok('the checker is loaded only where it is used', substr_count($main, "ReportBrokenLinkChecker.php") === 1);
ok('the domains come from the shop of the report', strpos($main, "FROM `' . _DB_PREFIX_ . 'shop_url` WHERE `id_shop` = ' . \$idShop") !== false);
ok('voucher: off unless switched on', strpos($main, "(bool) Configuration::get('REPORTBROKENLINK_VOUCHER')") !== false && strpos($tpl, '{if $rbl_voucher_enabled}') !== false);
ok('voucher: one per address in 30 days', strpos($main, 'countVouchersSince($email, date(\'Y-m-d H:i:s\', time() - 30 * 86400)) > 0') !== false);
ok('voucher: single use, per customer, not combinable, not on discounted products', strpos($main, '$rule->quantity = 1;') !== false && strpos($main, '$rule->quantity_per_user = 1;') !== false
    && strpos($main, '$rule->cart_rule_restriction = 1;') !== false && strpos($main, '$rule->reduction_exclude_special = 1;') !== false && strpos($main, '$rule->highlight = 0;') !== false);
ok('voucher: no core helper that PrestaShop 9 dropped', strpos($main, 'Tools::getBytes(') === false && strpos($main, 'catch (Throwable $e)') !== false);
ok('voucher: deleted when the e-mail did not go out', strpos($main, 'if ($voucher && !$notified) {') !== false && strpos($main, '$rule->delete();') !== false);
ok('voucher: only on the transition to resolved, with the e-mail', strpos($main, "\$wantVoucher = \$this->isVoucherEnabled() && Tools::getValue('rbl_send_voucher_' . \$idReport);") !== false);
foreach (array('en', 'tr') as $iso) {
    ok('mail template ' . $iso . ' carries the voucher', strpos((string) file_get_contents($root . '/mails/' . $iso . '/report_resolved.html'), '{voucher_html}') !== false
        && strpos((string) file_get_contents($root . '/mails/' . $iso . '/report_resolved.txt'), '{voucher_txt}') !== false);
}

echo $checks . ' checks, ' . ($checks - $failed) . ' passed, ' . $failed . " failed.\n";
exit($failed ? 1 : 0);
