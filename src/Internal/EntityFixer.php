<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Internal;

/**
 * Real ONIX feeds, especially ONIX 2.1 ones that relied on the DTD, use HTML named
 * entities such as &eacute; or &mdash;. Without the DTD those are fatal XML errors, so
 * they are rewritten as numeric character references. Unknown names are escaped so the
 * text survives as written, which also means no declared entity is ever expanded.
 *
 * CDATA sections, comments and processing instructions are copied unchanged: an
 * ampersand there is literal text. To be sure it is inside one, the fixer follows the
 * document type declaration too, whose quoted values may contain "<![CDATA[" or "<!--".
 *
 * The input can be given in pieces cut anywhere.
 *
 * @internal
 */
final class EntityFixer
{
    private const TEXT = 0;
    private const DOCTYPE = 1;
    private const LITERAL = 2;

    private const SECTIONS = ['<!--' => '-->', '<![CDATA[' => ']]>', '<?' => '?>'];

    /** The next marker that matters in text, and in a DOCTYPE. */
    private const TEXT_MARKERS = '/<(?:!--|!\[CDATA\[|\?|!DOCTYPE)/';
    private const DOCTYPE_MARKERS = '/["\'\[\]>]|<(?:!--|\?)/';

    /** Openers that may be cut off at the end of a piece. */
    private const OPENERS = [
        self::TEXT => ['<!--', '<![CDATA[', '<?', '<!DOCTYPE'],
        self::DOCTYPE => ['<!--', '<?'],
        self::LITERAL => [],
    ];

    /** A named reference, or the ampersand of a name longer than any HTML has (64 bytes is plenty). */
    private const REFERENCE = '/&(?!(?:amp|lt|gt|quot|apos);)(?:([A-Za-z_:\x80-\xFF][A-Za-z0-9._:\x80-\xFF-]{0,63}+);|(?=[A-Za-z_:\x80-\xFF][A-Za-z0-9._:\x80-\xFF-]{64}))/';

    /** A reference that the end of the piece may have cut off. */
    private const CUT_REFERENCE = '/\G&(?:[A-Za-z_:\x80-\xFF][A-Za-z0-9._:\x80-\xFF-]{0,63}+)?\z/';

    /** @var array<string, string> replacements of the HTML names met so far */
    private static array $known = [];

    private string $pending = '';

    private int $state = self::TEXT;

    /** The marker that ends the section being copied, if in one. */
    private ?string $closer = null;

    private string $quote = '';

    /** Whether the DOCTYPE's internal subset is open. */
    private bool $subset = false;

    public static function fix(string $xml): string
    {
        return str_contains($xml, '&') ? (new self())->write($xml, true) : $xml;
    }

    /**
     * @return string the output that is certain so far; $final flushes the rest
     */
    public function write(string $piece, bool $final = false): string
    {
        $data = $this->pending . $piece;
        $length = \strlen($data);
        $out = '';
        $at = 0;
        while ($at < $length) {
            if (null !== $this->closer) {
                $end = strpos($data, $this->closer, $at);
                if (false === $end) {
                    $stop = $final ? $length : max($at, $length - \strlen($this->closer) + 1);
                    $out .= substr($data, $at, $stop - $at);
                    $at = $stop;
                    break;
                }
                $end += \strlen($this->closer);
                $out .= substr($data, $at, $end - $at);
                $at = $end;
                $this->closer = null;
                continue;
            }

            $pattern = match ($this->state) {
                self::TEXT => self::TEXT_MARKERS,
                self::DOCTYPE => self::DOCTYPE_MARKERS,
                default => '/' . $this->quote . '/',
            };
            if (1 !== preg_match($pattern, $data, $match, \PREG_OFFSET_CAPTURE, $at)) {
                $stop = $final ? $length : $this->cut($data, $at);
                $out .= self::replace(substr($data, $at, $stop - $at));
                $at = $stop;
                break;
            }
            [$token, $found] = $match[0];
            $out .= self::replace(substr($data, $at, $found - $at));
            $at = $found;
            $this->enter($token);
            $out .= $token;
            $at += \strlen($token);
        }
        $this->pending = substr($data, $at);

        return $out;
    }

    private function enter(string $token): void
    {
        if (isset(self::SECTIONS[$token])) {
            $this->closer = self::SECTIONS[$token];
        } elseif (self::TEXT === $this->state) {
            $this->state = self::DOCTYPE;
            $this->subset = false;
        } elseif (self::LITERAL === $this->state) {
            $this->state = self::DOCTYPE;
        } elseif ('[' === $token || ']' === $token) {
            $this->subset = '[' === $token;
        } elseif ('>' === $token) {
            $this->state = $this->subset ? self::DOCTYPE : self::TEXT;
        } else {
            $this->quote = $token;
            $this->state = self::LITERAL;
        }
    }

    /**
     * Where the certain output ends: before a trailing reference or opener that may
     * continue in the next piece.
     */
    private function cut(string $data, int $from): int
    {
        $amp = strrpos($data, '&');
        if (false !== $amp && $amp >= $from && 1 === preg_match(self::CUT_REFERENCE, $data, $match, 0, $amp)) {
            return $amp;
        }
        $tag = strrpos($data, '<');
        if (false !== $tag && $tag >= $from) {
            $tail = substr($data, $tag);
            foreach (self::OPENERS[$this->state] as $opener) {
                if (str_starts_with($opener, $tail)) {
                    return $tag;
                }
            }
        }

        return \strlen($data);
    }

    private static function replace(string $run): string
    {
        if (!str_contains($run, '&')) {
            return $run;
        }

        return preg_replace_callback(
            self::REFERENCE,
            static fn(array $match): string => isset($match[1]) ? self::$known[$match[1]] ?? self::replacement($match[1]) : '&amp;',
            $run,
        ) ?? throw new \RuntimeException('Could not repair entities: ' . preg_last_error_msg());
    }

    private static function replacement(string $name): string
    {
        $entity = '&' . $name . ';';
        $character = html_entity_decode($entity, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        if ($character === $entity) {
            return '&amp;' . $name . ';';
        }

        return self::$known[$name] = self::numericReferences($character);
    }

    private static function numericReferences(string $utf8): string
    {
        $references = '';
        $length = \strlen($utf8);
        for ($i = 0; $i < $length;) {
            $byte = \ord($utf8[$i]);
            [$bytes, $codePoint] = match (true) {
                $byte < 0x80 => [1, $byte],
                $byte < 0xE0 => [2, $byte & 0x1F],
                $byte < 0xF0 => [3, $byte & 0x0F],
                default => [4, $byte & 0x07],
            };
            for ($j = 1; $j < $bytes && $i + $j < $length; ++$j) {
                $codePoint = ($codePoint << 6) | (\ord($utf8[$i + $j]) & 0x3F);
            }
            $references .= '&#' . $codePoint . ';';
            $i += $bytes;
        }

        return $references;
    }
}
