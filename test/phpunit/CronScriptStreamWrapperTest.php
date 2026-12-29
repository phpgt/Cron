<?php
namespace GT\Cron\Test;

use GT\Cron\CronScriptStreamWrapper;
use PHPUnit\Framework\TestCase;

class CronScriptStreamWrapperTest extends TestCase {
	public function testRegister_openReadSeekTellAndEof():void {
		$path = "/tmp/cron-script-" . uniqid() . ".php";
		$code = "<?php function go():void {}";
		$url = CronScriptStreamWrapper::register($path, $code);

		self::assertSame("gtcron://" . $path, $url);
		$handle = fopen($url, "r");
		self::assertNotFalse($handle);
		self::assertSame(0, ftell($handle));
		self::assertFalse(feof($handle));
		self::assertSame("<?php", fread($handle, 5));
		self::assertSame(5, ftell($handle));

		self::assertSame(0, fseek($handle, 6, SEEK_SET));
		self::assertSame("function", fread($handle, 8));
		self::assertSame(0, fseek($handle, -8, SEEK_CUR));
		self::assertSame("function", fread($handle, 8));
		self::assertSame(0, fseek($handle, -2, SEEK_END));
		self::assertSame("{}", fread($handle, 2));
		self::assertTrue(feof($handle));

		self::assertSame(-1, fseek($handle, -1, SEEK_SET));
		self::assertSame(
			-1,
			fseek($handle, strlen($code) + 1, SEEK_SET)
		);
		fclose($handle);
	}

	public function testStatAndUrlStat():void {
		$path = "/tmp/cron-script-" . uniqid() . ".php";
		$code = "<?php function go():void {}";
		$url = CronScriptStreamWrapper::register($path, $code);

		$stat = stat($url);
		self::assertNotFalse($stat);
		self::assertSame(strlen($code), $stat["size"]);
		self::assertSame(0100644, $stat["mode"]);
		self::assertSame(strlen($code), filesize($url));

		$handle = fopen($url, "r");
		self::assertNotFalse($handle);
		$handleStat = fstat($handle);
		self::assertNotFalse($handleStat);
		self::assertSame(strlen($code), $handleStat["size"]);
		fclose($handle);
	}

	public function testUnknownPath_openAndStatFail():void {
		$url = "gtcron:///tmp/unknown-" . uniqid() . ".php";

		self::assertFalse(@fopen($url, "r"));
		self::assertFalse(@stat($url));
	}

	public function testStreamSetOption():void {
		$path = "/tmp/cron-script-" . uniqid() . ".php";
		$url = CronScriptStreamWrapper::register($path, "<?php");
		$handle = fopen($url, "r");
		self::assertNotFalse($handle);
		self::assertTrue(stream_set_blocking($handle, false));
		self::assertTrue(stream_set_blocking($handle, true));
		fclose($handle);
	}

	public function testRegister_samePathReplacesCode():void {
		$path = "/tmp/cron-script-" . uniqid() . ".php";
		$url = CronScriptStreamWrapper::register($path, "first");
		CronScriptStreamWrapper::register($path, "second");

		self::assertSame("second", file_get_contents($url));
	}
}
