<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Internal;

use php_user_filter;

/**
 * Stream filter that applies EntityFixer to a file as XMLReader reads it. The fixer keeps
 * its state, and anything cut off at the end of a chunk, between calls.
 *
 * @internal
 */
final class EntityFixFilter extends php_user_filter
{
    public const NAME = 'isbnlab.onix.entities';

    private ?EntityFixer $fixer = null;

    public static function register(): void
    {
        if (!\in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
    }

    /**
     * @param resource $in
     * @param resource $out
     * @param int $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $data = '';
        while ($bucket = stream_bucket_make_writeable($in)) {
            $chunk = $bucket->data;
            if (\is_string($chunk)) {
                $data .= $chunk;
                $consumed += \strlen($chunk);
            }
        }

        $this->fixer ??= new EntityFixer();
        $fixed = $this->fixer->write($data, $closing);
        if ('' === $fixed || !\is_resource($this->stream)) {
            return \PSFS_FEED_ME;
        }
        $bucket = stream_bucket_new($this->stream, $fixed);
        stream_bucket_append($out, $bucket);

        return \PSFS_PASS_ON;
    }
}
