<?php

/**
 * Run with: php tests/speech.php
 *
 * @copyright   (C) 2027 LAZYBIRD COMPANY LIMITED. <https://www.lazybird.app>
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

\define('_JEXEC', 1);
require __DIR__ . '/../plugin/src/Speech.php';

use Lazybird\Plugin\System\LazybirdReadAloud\Speech;

$cases = [
    'headings and lists get a full stop' => ['<h2>Start</h2><ul><li>One</li><li>Two!</li></ul>', "Start.\n\nOne.\n\nTwo!"],
    'code, images and scripts are left out' => ['<p>A.</p><pre>x()</pre><figure><img src="a"><figcaption>c</figcaption></figure><script>1</script><p>B.</p>', "A.\n\nB."],
    'plugin tags are left out' => ['<p>{loadposition a}Hi {name} there.{/x}</p><p>{gallery}a/b{/gallery}</p>', 'Hi there.'],
    'braces in prose stay' => ['<p>Use {1, 2} here.</p>', 'Use {1, 2} here.'],
    'line breaks in the source do not split a sentence' => ["<p>One\n  long\n line.</p>", 'One long line.'],
    'entities and inline tags' => ['<p>Tea &amp; <strong>toast</strong>&nbsp;now.</p>', 'Tea & toast now.'],
    'table cells are separated' => ['<table><tr><td>A</td><td>B</td></tr></table>', 'A, B.'],
    'nothing to read' => ['<p> </p><hr><p>—</p>', ''],
    'other scripts' => ['<p>今日は。</p><h3>مرحبا</h3>', "今日は。\n\nمرحبا."],
];

$failed = 0;

foreach ($cases as $name => [$html, $expected]) {
    $actual = Speech::fromHtml($html);

    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected: " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n  actual:   " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

if (Speech::fromHtml('<p>Body.</p>', 'Title') !== "Title.\n\nBody.") {
    $failed++;
    echo "FAIL title first\n";
}

// 100 frames of MPEG-2 layer III, 24 kHz, 64 kbps: 576 samples each, so 2.4 seconds.
$frame = "\xFF\xF3\x84\xC4" . str_repeat("\0", 188);

if (Speech::duration("ID3\4\0\0\0\0\0\5\0\0\0\0\0" . str_repeat($frame, 100)) !== 2 || Speech::duration('not audio') !== 0) {
    $failed++;
    echo "FAIL duration\n";
}

echo $failed ? "$failed failed\n" : "All passed\n";
exit($failed ? 1 : 0);
