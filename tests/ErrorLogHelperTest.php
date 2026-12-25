<?php

use PHPUnit\Framework\TestCase;

/**
 * The Diagnostic tab read the whole PHP error log with file(); a production log of a few hundred MB ran out of
 * memory and showed "There has been a critical error on this website" (Second Booking, Dec 2026).
 */
class ErrorLogHelperTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();
        require_once STORELINKR_PLUGIN_DIR . 'helpers/class.storelinkr-error-log-helper.php';
        $this->logFile = tempnam(sys_get_temp_dir(), 'storelinkr-log');
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
        parent::tearDown();
    }

    public function testOnlyTheEndOfABigLogIsRead(): void
    {
        $noise = str_repeat("[21-Dec-2026 20:02:12 UTC] PHP Notice:  something else in /var/www/wp-includes/x.php\n", 20000);
        $error = "[22-Dec-2026 01:10:00 UTC] PHP Warning:  Undefined array key \"ean\" in /var/www/wp-content/plugins/storelinkr/services/class.storelinkr-woocommerce.php on line 130\n";
        file_put_contents($this->logFile, "[20-Dec-2026] PHP Fatal error: old in /plugins/storelinkr/a.php\n" . $noise . $error);

        $memoryBefore = memory_get_usage();
        $lines = StoreLinkrErrorLogHelper::recentStoreLinkrErrors($this->logFile, 64 * 1024);

        self::assertSame([trim($error)], $lines);
        self::assertLessThan(1024 * 1024, memory_get_usage() - $memoryBefore);
    }

    public function testNewestErrorsComeFirstAndOtherPluginsAreLeftOut(): void
    {
        file_put_contents($this->logFile, implode("\n", [
            'PHP Warning: first in /wp-content/plugins/storelinkr/a.php',
            'PHP Warning: other plugin in /wp-content/plugins/woocommerce/b.php',
            'PHP Notice: notice in /wp-content/plugins/storelinkr/a.php',
            'PHP Fatal error: second in /wp-content/plugins/storelinkr/c.php',
        ]) . "\n");

        self::assertSame([
            'PHP Fatal error: second in /wp-content/plugins/storelinkr/c.php',
            'PHP Warning: first in /wp-content/plugins/storelinkr/a.php',
        ], StoreLinkrErrorLogHelper::recentStoreLinkrErrors($this->logFile));
    }

    public function testAMissingOrUnsetLogGivesNoLines(): void
    {
        self::assertSame([], StoreLinkrErrorLogHelper::recentStoreLinkrErrors(false));
        self::assertSame([], StoreLinkrErrorLogHelper::recentStoreLinkrErrors(''));
        self::assertSame([], StoreLinkrErrorLogHelper::recentStoreLinkrErrors('/does/not/exist.log'));
    }
}
