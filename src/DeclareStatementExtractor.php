<?php
namespace GT\Cron;

use PhpToken;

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
	private const OPEN_TAG = "<?php ";
	private const IGNORABLE = [
		T_OPEN_TAG,
		T_WHITESPACE,
		T_COMMENT,
		T_DOC_COMMENT,
	];

	/** @return array{string, string} */
	public static function extract(string $code):array {
		$scan = self::scan($code);
		if(!$scan) {
			return ["", $code];
		}

		[$start, $end, $declare] = $scan;
		return [$declare, self::blank($code, $start, $end)];
	}

	private static function blank(
		string $code,
		int $start,
		int $end
	):string {
		$blanked = preg_replace(
			'/[^\n]/',
			" ",
			substr($code, $start, $end - $start)
		) ?? "";
		return substr($code, 0, $start) . $blanked
			. substr($code, $end);
	}

	/** @return null|array{int, int, string} */
	private static function scan(string $code):?array {
		$tokens = PhpToken::tokenize(self::OPEN_TAG . $code);
		$index = self::findDeclare($tokens);
		if($index === null) {
			return null;
		}
		return self::collect($tokens, $index);
	}

	/** @param array<PhpToken> $tokens */
	private static function findDeclare(array $tokens):?int {
		foreach($tokens as $index => $token) {
			if(self::isIgnorable($token)) {
				continue;
			}
			return $token->id === T_DECLARE ? $index : null;
		}
		return null;
	}

	/**
	 * @param array<PhpToken> $tokens
	 * @return null|array{int, int, string}
	 */
	private static function collect(
		array $tokens,
		int $index
	):?array {
		$start = self::offset($tokens[$index]);
		$declare = "";
		$depth = 0;

		foreach(array_slice($tokens, $index) as $token) {
			$depth = self::updateDepth($token->text, $depth);
			if($depth === null) {
				return null;
			}
			$declare .= self::movedText($token);
			if(self::isEnd($token, $depth)) {
				$end = self::offset($token) + 1;
				return [$start, $end, trim($declare)];
			}
		}
		return null;
	}

	private static function offset(PhpToken $token):int {
		return $token->pos - strlen(self::OPEN_TAG);
	}

	private static function movedText(PhpToken $token):string {
		return self::isIgnorable($token) ? " " : $token->text;
	}

	private static function isEnd(
		PhpToken $token,
		int $depth
	):bool {
		return $depth === 0 && $token->text === ";";
	}

	private static function isIgnorable(PhpToken $token):bool {
		return in_array($token->id, self::IGNORABLE, true);
	}

	private static function updateDepth(
		string $text,
		int $depth
	):?int {
		return match($text) {
			"(" => $depth + 1,
			")" => $depth - 1,
			"{" => $depth === 0 ? null : $depth,
			default => $depth,
		};
	}
}
