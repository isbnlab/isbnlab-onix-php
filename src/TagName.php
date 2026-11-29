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
}
