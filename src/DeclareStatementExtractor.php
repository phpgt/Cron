<?php
namespace GT\Cron;

/**
 * Moves a cron script's declare statement ahead of the namespace
 * that GoFunctionExecutor prepends, as a declare statement must be
 * the first statement in the file. The script is tokenised rather
 * than matched with a regular expression, so comments before or
 * inside the statement (including line comments inside a multiline
 * declare) cannot confuse the extraction. The original statement
 * is blanked out, preserving its line breaks, and the moved copy
 * is collapsed onto the first line so it adds no line breaks of
 * its own. A declare block is left in place, as it applies to the
 * block that follows it rather than the whole file.
 */
class DeclareStatementExtractor {
	/** @return array{string, string} */
	public static function extract(string $code):array {
		$scan = self::scan($code);
		if(!$scan) {
			return ["", $code];
		}

		[$start, $end, $declare] = $scan;
		$blanked = preg_replace(
			'/[^\n]/',
			" ",
			substr($code, $start, $end - $start)
		) ?? "";
		$code = substr($code, 0, $start) . $blanked
			. substr($code, $end);
		return [$declare, $code];
	}

	/** @return null|array{int, int, string} */
	private static function scan(string $code):?array {
		$offset = -strlen("<?php ");
		$declareStart = null;
		$declare = "";
		$depth = 0;

		foreach(token_get_all("<?php " . $code) as $token) {
			$text = is_array($token) ? $token[1] : $token;

			if($declareStart === null) {
				if(self::isIgnorableToken($token)) {
					$offset += strlen($text);
					continue;
				}
				if(!self::isDeclareToken($token)) {
					return null;
				}
				$declareStart = $offset;
			}

			$depth = self::updateDepth($text, $depth);
			if($depth === null) {
				return null;
			}
			$declare .= self::isIgnorableToken($token)
				? " " : $text;
			$offset += strlen($text);

			if($depth === 0 && $text === ";") {
				return [$declareStart, $offset, trim($declare)];
			}
		}

		return null;
	}

	/** @param array{int, string, int}|string $token */
	private static function isDeclareToken(array|string $token):bool {
		return is_array($token) && $token[0] === T_DECLARE;
	}

	/** @param array{int, string, int}|string $token */
	private static function isIgnorableToken(
		array|string $token
	):bool {
		return is_array($token) && in_array($token[0], [
			T_OPEN_TAG,
			T_WHITESPACE,
			T_COMMENT,
			T_DOC_COMMENT,
		], true);
	}

	private static function updateDepth(
		string $text,
		int $depth
	):?int {
		if($text === "(") {
			return $depth + 1;
		}
		if($text === ")") {
			return $depth - 1;
		}
		if($depth === 0 && $text === "{") {
			return null;
		}
		return $depth;
	}
}
