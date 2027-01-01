<?php
namespace GT\Cron;

/**
 * Serves a transformed cron script under a URL that contains the
 * original script path, so PHP reports warnings, errors and stack
 * traces against the original script instead of evaluated code.
 */
class CronScriptStreamWrapper {
	public mixed $context;

	/** @var array<string, string> */
	private static array $codeByPath = [];
	private string $code = "";
	private int $position = 0;

	public static function register(string $path, string $code):string {
		if(!in_array("gtcron", stream_get_wrappers(), true)) {
			stream_wrapper_register("gtcron", self::class);
		}

		self::$codeByPath[$path] = $code;
		return "gtcron://" . $path;
	}

	public function stream_open(
		string $path,
		string $mode,
		int $options,
		?string &$openedPath
	):bool {
		$scriptPath = substr($path, strlen("gtcron://"));
		if(!isset(self::$codeByPath[$scriptPath])) {
			return false;
		}

		$this->code = self::$codeByPath[$scriptPath];
		$this->position = 0;
		return true;
	}

	public function stream_read(int $count):string {
		$output = substr($this->code, $this->position, $count);
		$this->position += strlen($output);
		return $output;
	}

	public function stream_eof():bool {
		return $this->position >= strlen($this->code);
	}

	public function stream_tell():int {
		return $this->position;
	}

	public function stream_seek(int $offset, int $whence = SEEK_SET):bool {
		$position = match($whence) {
			SEEK_SET => $offset,
			SEEK_CUR => $this->position + $offset,
			SEEK_END => strlen($this->code) + $offset,
			default => -1,
		};
		if($position < 0 || $position > strlen($this->code)) {
			return false;
		}

		$this->position = $position;
		return true;
	}

	/** @return array<int|string, int> */
	public function stream_stat():array {
		return self::stat(strlen($this->code));
	}

	/** @return array<int|string, int>|false */
	public function url_stat(string $path, int $flags):array|false {
		$scriptPath = substr($path, strlen("gtcron://"));
		if(!isset(self::$codeByPath[$scriptPath])) {
			return false;
		}

		return self::stat(strlen(self::$codeByPath[$scriptPath]));
	}

	public function stream_set_option(
		int $option,
		int $arg1,
		?int $arg2
	):bool {
		return true;
	}

	/** @return array<int|string, int> */
	private static function stat(int $size):array {
		$stat = array_fill(0, 13, 0);
		$stat[2] = 0100644;
		$stat[7] = $size;
		$stat["mode"] = 0100644;
		$stat["size"] = $size;
		return $stat;
	}
}
