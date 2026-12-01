<?php
/** Standalone regression cases for the session scoring policy. */
declare(strict_types=1);
define('_JEXEC', 1);
require __DIR__ . '/../com_pungaanalytics/admin/src/Service/InteractionEvidence.php';
use Punga\Component\PungaAnalytics\Administrator\Service\InteractionEvidence as Evidence;

/** @return object Synthetic event with a UTC timestamp. */
function event(int $seconds, string $type = 'pageview', string $path = '/', string $item = '', bool $bot = false): object
{
	return (object) ['visited_at' => gmdate('Y-m-d H:i:s', 1795996800 + $seconds), 'event_type' => $type,
		'path' => $path, 'component' => 'com_example', 'item_type' => 'media', 'item_id' => $item,
		'http_status' => 200, 'is_bot' => (int) $bot];
}
/** @param bool $ok Assertion result. @param string $message Regression case. */
function check(bool $ok, string $message): void
{
	if (!$ok)
	{
		throw new RuntimeException($message);
	}
	echo "PASS: $message\n";
}
$defs = ['media.play' => ['record' => true, 'human_weight' => 2],
	'vote.like' => ['record' => true, 'human_weight' => 3],
	'js.ready' => ['record' => true, 'human_weight' => 0],
	'wrong.source' => ['record' => true, 'human_weight' => 3, 'source_component' => 'com_other']];
$pages = [];
for ($i = 0; $i < 10; ++$i)
{
	$pages[] = event($i, 'pageview', '/page/' . $i);
}
$before = Evidence::score($pages, $defs, true);
check($before['raw'] === 7 && $before['automated'], 'Rapid hosting crawler is suspected');
$js = Evidence::score([...$pages, event(20, 'js.ready')], $defs, true);
check($js['human'] === 0 && $js['automated'], 'JavaScript execution alone gives no credit');
$repeated = array_fill(0, 100, event(20, 'media.play', '/media', '1'));
$one = Evidence::score([...$pages, $repeated[0]], $defs, true);
$many = Evidence::score([...$pages, ...$repeated], $defs, true);
check($one === $many && $many['automated'], 'Identical synthetic interactions cannot inflate points');
$diverse = Evidence::score([...$pages, event(20, 'media.play', '/media', '1'), event(35, 'vote.like', '/media', '1')], $defs, true);
check($diverse['raw'] === 7 && $diverse['human'] === 6 && $diverse['effective'] === 3 && $diverse['likely'], 'Late meaningful interactions retrospectively restore an ambiguous session');
$distinct = Evidence::score([event(0, 'media.play', '/', '1'), event(10, 'media.play', '/', '2'), event(20, 'media.play', '/', '3')], $defs, false);
check($distinct['human'] === 3, 'Different targets get one bounded repeat bonus');
$late = Evidence::score([...$pages, event(900, 'media.play')], $defs, true);
check($late['raw'] === $before['raw'], 'Late event does not hide a rapid page-view burst');
$nav = Evidence::score([event(0, 'pageview', '/a'), event(30, 'pageview', '/b'), event(60, 'pageview', '/c'), event(90, 'pageview', '/d'), event(120, 'pageview', '/e')], $defs, false);
check($nav['human'] === 2, 'Plausible distinct navigation earns bounded credit');
$bad = Evidence::score([event(0, 'wrong.source')], $defs, false);
check($bad['human'] === 0, 'Wrong source component gives no credit');
$bulk = [];
for ($i = 0; $i < 250; ++$i)
{
	$bulk[] = event(0, 'pageview', '/bulk/' . $i);
}
$extreme = Evidence::score([...$bulk, event(20, 'media.play'), event(30, 'vote.like')], $defs, true);
check($extreme['raw'] === 13 && $extreme['automated'], 'Strong automation survives positive mitigation');
$split = iterator_to_array(Evidence::sessions([event(0), event(1800), event(3601), event(3630, 'vote.like')]));
check(count($split) === 2 && count($split[0]) === 2 && Evidence::score($split[0], $defs, false)['human'] === 0, 'Inactivity boundary and session isolation');
check(iterator_to_array(Evidence::sessions([event(0, 'vote.like', '/', '', true)])) === [], 'Detected crawler is excluded from session scorer');
$viral = Evidence::score([event(0), event(20, 'vote.like')], $defs, true);
$reader = Evidence::score([event(0)], $defs, true);
check($viral['likely'] && !$reader['automated'], 'Viral hosting-network visitors and passive readers are not blocked by ASN alone');
check(Evidence::score($pages, $defs, true, 8)['automated'] === false, 'Configurable automation threshold');
check(Evidence::score([event(0, 'vote.like')], $defs, false, 4, 4)['likely'] === false, 'Configurable human threshold');
