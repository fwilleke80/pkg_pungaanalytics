<?php

declare(strict_types=1);

namespace Punga\Component\PungaAnalytics\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Serializes database writers and publishes validated files with rollback on failure.
 */
final class DatabaseUpdateFiles
{
	/**
	 * Runs an update under the same advisory lock for manual and scheduled writers.
	 *
	 * @param string $directory Database directory.
	 * @param string $kind Database identifier.
	 * @param callable $update Update operation.
	 * @return array Update result.
	 */
	public static function locked(string $directory, string $kind, callable $update): array
	{
		if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory))
		{
			throw new \RuntimeException('Could not create the Punga Analytics cache directory.');
		}

		$lock = @fopen($directory . '/' . $kind . '-update.lock', 'c');
		if ($lock === false)
		{
			throw new \RuntimeException('Could not open the database update lock.');
		}

		try
		{
			if (!flock($lock, LOCK_EX | LOCK_NB))
			{
				throw new \RuntimeException('A database update is already running.');
			}

			return $update();
		}
		finally
		{
			fclose($lock);
		}
	}

	/**
	 * Checks the integrity of a single-member gzip download, including the CRC and length.
	 *
	 * @param string $path Downloaded file.
	 * @return void
	 */
	public static function validateGzip(string $path): void
	{
		$file = @fopen($path, 'rb');
		if ($file === false)
		{
			throw new \RuntimeException('Could not read the downloaded database.');
		}
		try
		{
			$header = fread($file, 3);
			if ($header !== "\x1f\x8b\x08" || fseek($file, -8, SEEK_END) !== 0)
			{
				throw new \RuntimeException('The downloaded database is not a valid gzip file.');
			}
			$footer = fread($file, 8);
			if ($footer === false || strlen($footer) !== 8)
			{
				throw new \RuntimeException('The downloaded database has an incomplete gzip trailer.');
			}
		}
		finally
		{
			fclose($file);
		}

		$gzip = @gzopen($path, 'rb');
		if ($gzip === false)
		{
			throw new \RuntimeException('Could not decompress the downloaded database.');
		}
		$crc = hash_init('crc32b');
		$size = 0;
		try
		{
			while (!gzeof($gzip))
			{
				$chunk = @gzread($gzip, 65536);
				if ($chunk === false || ($chunk === '' && !gzeof($gzip)))
				{
					throw new \RuntimeException('Database decompression failed.');
				}
				hash_update($crc, $chunk);
				$size = ($size + strlen($chunk)) & 0xffffffff;
			}
		}
		finally
		{
			gzclose($gzip);
		}

		if (hash_final($crc) !== bin2hex(strrev(substr($footer, 0, 4)))
			|| pack('V', $size) !== substr($footer, 4, 4))
		{
			throw new \RuntimeException('The database gzip checksum or length is invalid.');
		}
	}

	/**
	 * Stages metadata without changing the installed release.
	 *
	 * @param string $path Temporary path.
	 * @param array $metadata Database metadata.
	 * @return void
	 */
	public static function stageMetadata(string $path, array $metadata): void
	{
		$content = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		if (file_put_contents($path, $content, LOCK_EX) !== strlen($content))
		{
			throw new \RuntimeException('Could not write database metadata.');
		}
	}

	/**
	 * Replaces complete staged files with individual atomic renames, metadata last.
	 * Existing files are backed up before publication; on ordinary exceptions all
	 * changed files are restored. An abrupt process/host failure is not a transaction.
	 *
	 * @param array<string,string> $files Destination paths mapped to staged paths.
	 * @return void
	 */
	public static function publish(array $files): void
	{
		$backups = [];
		$published = [];
		$keep = [];
		try
		{
			foreach ($files as $destination => $temporary)
			{
				clearstatcache(true, $temporary);
				if (!is_file($temporary) || !is_readable($temporary) || filesize($temporary) <= 0)
				{
					throw new \RuntimeException('A staged database file is missing or empty.');
				}
				if (file_exists($destination) || is_link($destination))
				{
					if (!is_file($destination) || is_link($destination))
					{
						throw new \RuntimeException('Invalid database destination: ' . basename($destination));
					}
					$backup = $destination . '.backup-' . bin2hex(random_bytes(8));
					$backups[$destination] = $backup;
					if (!@link($destination, $backup) && !@copy($destination, $backup))
					{
						throw new \RuntimeException('Could not back up ' . basename($destination));
					}
				}
			}

			foreach ($files as $destination => $temporary)
			{
				if (!@rename($temporary, $destination))
				{
					throw new \RuntimeException('Could not activate ' . basename($destination));
				}
				$published[] = $destination;
				clearstatcache(true, $destination);
			}
		}
		catch (\Throwable $exception)
		{
			foreach (array_reverse($published) as $destination)
			{
				$restored = isset($backups[$destination])
					? @rename($backups[$destination], $destination) : @unlink($destination);
				clearstatcache(true, $destination);
				if (!$restored)
				{
					$keep[$destination] = true;
				}
			}
			if ($keep !== [])
			{
				throw new \RuntimeException('Database update failed and rollback was incomplete. Recovery files have been retained where available. ' . $exception->getMessage(), 0, $exception);
			}
			throw $exception;
		}
		finally
		{
			foreach ($backups as $destination => $backup)
			{
				if (!isset($keep[$destination]))
				{
					@unlink($backup);
				}
			}
		}
	}
}
