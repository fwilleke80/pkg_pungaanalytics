<?php

declare(strict_types=1);

use Punga\Component\PungaAnalytics\Administrator\Service\AsnDatabaseService;
use Punga\Component\PungaAnalytics\Administrator\Service\CountryDatabaseService;
use Punga\Component\PungaAnalytics\Administrator\Service\DatabaseUpdateFiles;

/** Tests local validation, publication and skip logic without a Joomla installation. */
$root = sys_get_temp_dir() . '/punga-db-test-' . bin2hex(random_bytes(8));
define('_JEXEC', 1);
define('JPATH_ROOT', $root);
$services = dirname(__DIR__) . '/com_pungaanalytics/admin/src/Service/';
foreach (['DatabaseUpdateFiles', 'CountryDatabaseService', 'AsnDatabaseService'] as $name)
{
	require $services . $name . '.php';
}
$dir = $root . '/cache/com_pungaanalytics';
mkdir($dir, 0755, true);

/** @param bool $ok Assertion result. @param string $message Assertion label. */
function check(bool $ok, string $message): void
{
	if (!$ok)
	{
		throw new RuntimeException('FAIL: ' . $message);
	}
	echo 'PASS: ' . $message . PHP_EOL;
}

/** @param callable $operation Operation expected to fail. @return bool Whether it threw. */
function fails(callable $operation): bool
{
	try
	{
		$operation();
		return false;
	}
	catch (Throwable)
	{
		return true;
	}
}

try
{
	$gz = $dir . '/sample.gz';
	$valid = gzencode(str_repeat("test data\n", 20000));
	file_put_contents($gz, $valid);
	DatabaseUpdateFiles::validateGzip($gz);
	check(true, 'Valid gzip passes checksum and length verification');
	file_put_contents($gz, substr($valid, 0, -4));
	check(fails(fn () => DatabaseUpdateFiles::validateGzip($gz)), 'Truncated gzip rejected');
	$bad = $valid;
	$bad[strlen($bad) - 8] = chr(ord($bad[strlen($bad) - 8]) ^ 1);
	file_put_contents($gz, $bad);
	check(fails(fn () => DatabaseUpdateFiles::validateGzip($gz)), 'Corrupt gzip CRC rejected');
	file_put_contents($gz, 'not a gzip');
	check(fails(fn () => DatabaseUpdateFiles::validateGzip($gz)), 'Non-gzip response rejected');

	$a = $dir . '/a'; $b = $dir . '/b';
	file_put_contents($a, 'old-a'); file_put_contents($b, 'old-b');
	file_put_contents($a . '.tmp', 'new-a');
	check(fails(fn () => DatabaseUpdateFiles::publish([$a => $a . '.tmp', $b => $b . '.tmp'])) && file_get_contents($a) === 'old-a' && file_get_contents($b) === 'old-b', 'Missing staged file preserves both original files');
	file_put_contents($b . '.tmp', 'new-b');
	DatabaseUpdateFiles::publish([$a => $a . '.tmp', $b => $b . '.tmp']);
	check(file_get_contents($a) === 'new-a' && file_get_contents($b) === 'new-b', 'Successful staged publication');
	// Reusing the same staged path forces the second rename to fail after the first succeeds.
	file_put_contents($a . '.tmp', 'attempt');
	check(fails(fn () => DatabaseUpdateFiles::publish([$a => $a . '.tmp', $b => $a . '.tmp'])) && file_get_contents($a) === 'new-a' && file_get_contents($b) === 'new-b', 'Rollback restores originals after partial publication');
	check(glob($dir . '/*.backup-*') === [], 'Publication leaves no obsolete backups');

	DatabaseUpdateFiles::locked($dir, 'country', function () use ($dir): array
	{
		check(fails(fn () => DatabaseUpdateFiles::locked($dir, 'country', fn () => [])), 'Concurrent same-database writer rejected');
		check(DatabaseUpdateFiles::locked($dir, 'asn', fn () => ['ok' => true])['ok'], 'Other database can update independently');
		return [];
	});
	$meta = ['release' => gmdate('Y-m'), 'ipv4_count' => 1, 'ipv6_count' => 1, 'updated_at' => gmdate('c')];
	file_put_contents($dir . '/country-ipv4.bin', str_repeat('a', 10));
	file_put_contents($dir . '/country-ipv6.bin', str_repeat('b', 34));
	DatabaseUpdateFiles::stageMetadata($dir . '/metadata.json', $meta);
	check((new CountryDatabaseService())->update(true)['skipped'] === true, 'Healthy current country database skips download');
	file_put_contents($dir . '/asn-ipv4.bin', str_repeat('a', 12));
	file_put_contents($dir . '/asn-ipv6.bin', str_repeat('b', 36));
	file_put_contents($dir . '/asn-organizations.json', '{}');
	file_put_contents($dir . '/asn-automation-signals.json', '{}');
	DatabaseUpdateFiles::stageMetadata($dir . '/asn-metadata.json', $meta + ['organization_count' => 1]);
	check((new AsnDatabaseService())->update(true)['skipped'] === true, 'Healthy current ASN database skips download');
}
finally
{
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry)
	{
		$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
	}
	rmdir($root);
}
