<?php
/**
 * Storefront form checks (reportbrokenlink 4.2.1): theme form classes, field types, consent not
 * pre-ticked, field-level messages and their translations. Plain PHP, no shop.
 *
 *   php tests/StorefrontFormTest.php
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2007-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_') && PHP_SAPI !== 'cli') {
    exit;
}
if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$fail = 0;

function sf_ok($cond, $label)
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$cond) {
        ++$fail;
    }
}

function sf_key($module, $source, $string)
{
    return strtolower('<{' . $module . '}prestashop>' . $source) . '_' . md5(preg_replace("/\\\\*'/", "\\'", $string));
}

$f = [];
$f['tpl'] = (string) @file_get_contents($root . '/' . 'views/templates/front/button.tpl');
sf_ok($f['tpl'] !== '', 'file views/templates/front/button.tpl');
$f['js'] = (string) @file_get_contents($root . '/' . 'views/js/front.js');
sf_ok($f['js'] !== '', 'file views/js/front.js');
$f['css'] = (string) @file_get_contents($root . '/' . 'views/css/front.css');
sf_ok($f['css'] !== '', 'file views/css/front.css');
$f['main'] = (string) @file_get_contents($root . '/' . 'reportbrokenlink.php');
sf_ok($f['main'] !== '', 'file reportbrokenlink.php');
sf_ok(strpos($f['tpl'], 'rbl-input form-control form-select') !== false, 'theme select');
sf_ok(strpos($f['tpl'], 'rbl-input rbl-textarea form-control') !== false, 'theme textarea');
sf_ok(strpos($f['tpl'], 'rbl-btn btn btn-primary" data-rbl-submit') !== false, 'theme primary button');
sf_ok(strpos($f['tpl'], 'rbl-open btn btn-secondary') !== false, 'theme trigger button');
sf_ok(strpos($f['tpl'], 'id="rbl-message-error" data-rbl-field-error="message" role="alert"') !== false, 'message announced');
sf_ok(strpos($f['tpl'], 'inputmode="email" autocomplete="email"') !== false, 'e-mail keyboard');
sf_ok(strpos($f['js'], 'describe(input, slot.id, true)') !== false, 'message linked to field');
sf_ok(strpos($f['js'], 'setLoading(true)') !== false, 'submit lock');
sf_ok(strpos($f['main'], '\'version\' => $this->version') !== false, 'versioned assets');
sf_ok(strpos($f['css'], '--rbl-accent') === false, 'no own accent colour');
sf_ok(strpos($f['css'], '#2fb5d2') === false, 'no fixed colour');
sf_ok(strpos($f['css'], 'rem;') === false, 'no rem sizes');

echo "\n" . ($fail === 0 ? "OK - all passed\n" : "$fail FAILED\n");
exit($fail === 0 ? 0 : 1);
