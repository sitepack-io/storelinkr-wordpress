<?php

if (!defined('ABSPATH')) {
    // Exit if accessed directly
    exit;
}

class StoreLinkrErrorLogHelper
{
    /** The end of the log is enough to find recent StoreLinkr errors; a whole production log does not fit in memory. */
    public const MAX_BYTES = 512 * 1024;
    public const MAX_LINES = 200;

    /**
     * The newest PHP warnings and fatal errors from StoreLinkr in the log, newest first.
     *
     * @return string[]
     */
    public static function recentStoreLinkrErrors($logFile, int $maxBytes = self::MAX_BYTES): array
    {
        $errors = [];
        foreach (self::readTail($logFile, $maxBytes) as $line) {
            if (
                str_contains($line, 'plugins/storelinkr')
                && (str_contains($line, 'PHP Warning') || str_contains($line, 'PHP Fatal error'))
            ) {
                $errors[] = $line;
            }
        }

        return array_slice(array_reverse($errors), 0, self::MAX_LINES);
    }

    /**
     * @return string[]
     */
    public static function readTail($logFile, int $maxBytes): array
    {
        if (!is_string($logFile) || $logFile === '' || !@is_file($logFile) || !@is_readable($logFile)) {
            return [];
        }

        $handle = @fopen($logFile, 'rb');
        if ($handle === false) {
            return [];
        }

        try {
            $size = (int)@filesize($logFile);
            $offset = max(0, $size - $maxBytes);
            if ($offset > 0) {
                fseek($handle, $offset);
            }

            $content = stream_get_contents($handle, $maxBytes);
        } finally {
            fclose($handle);
        }

        if (!is_string($content) || $content === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $content);
        // Reading from the middle of the file starts halfway a line.
        if ($offset > 0) {
            array_shift($lines);
        }

        return array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
    }
}
