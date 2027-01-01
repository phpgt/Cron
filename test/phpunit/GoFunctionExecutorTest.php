<?php
namespace GT\Cron\Test;

use DirectoryIterator;
use Error;
use ParseError;
use GT\Cron\CronScript;
use GT\Cron\GoFunctionExecutor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class GoFunctionExecutorTest extends TestCase {
	private string $projectDirectory;

	protected function setUp():void {
		$this->projectDirectory = implode(DIRECTORY_SEPARATOR, [
			sys_get_temp_dir(),
			"phpgt",
			"cron",
			"test-project-" . uniqid(),
		]);
		mkdir($this->projectDirectory . "/cron", 0775, true);
	}

	protected function tearDown():void {
		$this->recursiveRemove($this->projectDirectory);
	}

	public function testExecute_warningReportsOriginalScriptAndLine():void {
		$path = $this->writeCronScript("warn", <<<PHP
		<?php
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = null;
		set_error_handler(
			function(
				int $severity,
				string $message,
				string $file,
				int $line
			) use(&$warning):bool {
				$warning = [$severity, $message, $file, $line];
				return true;
			}
		);
		try {
			$this->execute($path);
		}
		finally {
			restore_error_handler();
		}

		self::assertNotNull($warning);
		self::assertSame(E_WARNING, $warning[0]);
		self::assertStringContainsString(
			"Failed to open stream: No such file or directory",
			$warning[1]
		);
		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(3, $warning[3]);
	}

	public function testExecute_exceptionReportsOriginalScriptAndLine():void {
		$path = $this->writeCronScript("throw", <<<PHP
		<?php
		function helper():void {
			throw new RuntimeException("boom");
		}
		function go():void {
			helper();
		}
		PHP);

		try {
			$this->execute($path);
			self::fail("Expected RuntimeException to be thrown");
		}
		catch(RuntimeException $exception) {
			self::assertSame("boom", $exception->getMessage());
			self::assertSame(
				"gtcron://" . $path,
				$exception->getFile()
			);
			self::assertSame(3, $exception->getLine());
			self::assertStringContainsString(
				$path,
				$exception->getTraceAsString()
			);
		}
	}

	public function testExecute_errorReportsOriginalScriptAndLine():void {
		$path = $this->writeCronScript("error", <<<PHP
		<?php
		function go():void {
			undefinedFunctionXYZ();
		}
		PHP);

		try {
			$this->execute($path);
			self::fail("Expected Error to be thrown");
		}
		catch(Error $error) {
			self::assertStringContainsString(
				"undefinedFunctionXYZ",
				$error->getMessage()
			);
			self::assertSame("gtcron://" . $path, $error->getFile());
			self::assertSame(3, $error->getLine());
		}
	}

	public function testExecute_strictTypesScriptStillRuns():void {
		$outputPath = $this->projectDirectory . "/output.txt";
		$path = $this->writeCronScript("strict", <<<PHP
		<?php
		declare(strict_types=1);
		function go():void {
			file_put_contents("$outputPath", "yes");
		}
		PHP);

		$this->execute($path);

		self::assertSame("yes", file_get_contents($outputPath));
	}

	public function testExecute_topCommentsReportOriginalLine():void {
		$path = $this->writeCronScript("commented", <<<PHP
		<?php
		// First comment.
		/* Block
		   comment. */
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(6, $warning[3]);
	}

	public function testExecute_commentBeforeDeclareReportsOriginalLine(
	):void {
		$path = $this->writeCronScript("comment-declare", <<<PHP
		<?php
		// A comment before the declare statement.
		declare(strict_types=1);
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(5, $warning[3]);
	}

	public function testExecute_multilineDeclareReportsOriginalLine(
	):void {
		$path = $this->writeCronScript("multiline-declare", <<<PHP
		<?php
		declare(
			strict_types=1
		);
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(6, $warning[3]);
	}

	public function testExecute_blockCommentBeforeMultilineDeclare():void {
		$path = $this->writeCronScript("block-declare", <<<PHP
		<?php
		/**
		 * Header comment.
		 */
		declare(
			strict_types=1
		);
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(9, $warning[3]);
	}

	public function testExecute_commentInsideDeclareReportsOriginalLine(
	):void {
		$path = $this->writeCronScript("comment-in-declare", <<<PHP
		<?php
		declare(
			// This comment is stupid, but breaks things
			ticks=1
		);
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(7, $warning[3]);
	}

	public function testExecute_hashCommentInsideDeclareReportsLine(
	):void {
		$path = $this->writeCronScript("hash-in-declare", <<<PHP
		<?php
		declare(
			# A hash comment inside the declare statement.
			strict_types=1
		);
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(7, $warning[3]);
	}

	public function testExecute_blockCommentInsideDeclareReportsLine(
	):void {
		$path = $this->writeCronScript("block-in-declare", <<<PHP
		<?php
		declare(
			/* A block comment containing ); must not end it. */
			strict_types=1
		);
		function go():void {
			file_put_contents("data/content/x.dat", "y");
		}
		PHP);

		$warning = $this->captureWarning($path);

		self::assertSame("gtcron://" . $path, $warning[2]);
		self::assertSame(7, $warning[3]);
	}

	public function testExecute_declareBlockStillRuns():void {
		$outputPath = $this->projectDirectory . "/output.txt";
		$path = $this->writeCronScript("declare-block", <<<PHP
		<?php
		declare(ticks=1) {
			function go():void {
				file_put_contents("$outputPath", "yes");
			}
		}
		PHP);

		$this->execute($path);

		self::assertSame("yes", file_get_contents($outputPath));
	}

	public function testExecute_unterminatedDeclareThrowsParseError(
	):void {
		$path = $this->writeCronScript("unterminated-declare", <<<PHP
		<?php
		declare(strict_types=1
		function go():void {
		}
		PHP);

		$this->expectException(ParseError::class);
		$this->execute($path);
	}

	/** @return array{int, string, string, int} */
	private function captureWarning(string $path):array {
		$warning = null;
		set_error_handler(
			function(
				int $severity,
				string $message,
				string $file,
				int $line
			) use(&$warning):bool {
				$warning = [$severity, $message, $file, $line];
				return true;
			}
		);
		try {
			$this->execute($path);
		}
		finally {
			restore_error_handler();
		}

		self::assertNotNull($warning);
		return $warning;
	}

	private function execute(string $path):void {
		$executor = new GoFunctionExecutor($this->projectDirectory);
		$executor->execute(new CronScript($path));
	}

	private function writeCronScript(string $name, string $code):string {
		$path = $this->projectDirectory . "/cron/$name.php";
		file_put_contents($path, $code);
		return realpath($path) ?: $path;
	}

	private function recursiveRemove(string $path):void {
		if(!is_dir($path)) {
			unlink($path);
			return;
		}

		foreach(new DirectoryIterator($path) as $file) {
			if($file->isDot()) {
				continue;
			}
			$this->recursiveRemove($file->getPathname());
		}
		rmdir($path);
	}
}
