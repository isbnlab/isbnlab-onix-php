<?php

declare(strict_types=1);

namespace ISBNLab\Onix;

/**
 * ONIX element names, for code that walks a file itself.
 */
final class TagName
{
    /**
     * The reference name of an element: "RecordReference" for the short tag "a001". Any
     * other name, including a reference name, is returned unchanged. Give the local name,
     * without a namespace prefix; names are case-sensitive.
     */
    public static function toReference(string $name): string
    {
        return Internal\TagMap::toReference($name) ?? $name;
    }

    /**
     * Every short tag and its reference name, for ONIX 2.1, 3.0 and 3.1 together.
     *
     * A few reference names have two short tags, because the tag changed between ONIX
     * versions, so flipping the map does not give the right short tag for every version.
     *
     * @return array<string, string>
     */
    public static function shortToReference(): array
    {
        return Internal\TagMap::SHORT_TO_REFERENCE;
    }
}
