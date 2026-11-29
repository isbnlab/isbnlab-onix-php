<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Internal;

/**
 * ONIX 2.1 product form (list 7) and product form detail (list 78) codes that cannot be
 * labelled from their ONIX 3.0 successors (150, 175): codes the successor dropped, gave to
 * something else, or narrowed. EDItEUR no longer publishes lists 7 and 78, so these labels
 * are this package's own words, not EDItEUR's.
 *
 * @internal
 */
final class Onix21Labels
{
    /** @var array<int, array<string, string>> */
    public const LABELS = [
        7 => [
            'DA' => 'Digital, format unspecified',
            'DD' => 'DVD, type unspecified',
            'DG' => 'Ebook (electronic text)',
            'DH' => 'Online product',
            'DO' => 'License key for a digital product',
            'DZ' => 'Digital, other format',
            'FB' => 'Film, type unspecified',
            'VB' => 'VHS video (PAL)',
            'VC' => 'VHS video (NTSC)',
            'VD' => 'Betamax video (PAL)',
            'VE' => 'Betamax video (NTSC)',
            'VG' => 'VHS video (SECAM)',
            'VH' => 'Betamax video (SECAM)',
            'WW' => 'Mixed media',
            'WX' => 'Pack of multiple copies',
            'XJ' => 'Spinner display',
        ],
        78 => [
            'B203' => 'Book with fuzzy texture',
            'B211' => 'Toy book or die-cut book',
            'B407' => 'Plastic cover',
            'B408' => 'Vinyl cover',
        ],
    ];

    /**
     * Adds the labels to code lists read from EDItEUR's file; the file's own come first.
     *
     * @param array<int, array<string, string>> $lists
     *
     * @return array<int, array<string, string>>
     */
    public static function addTo(array $lists): array
    {
        foreach (self::LABELS as $list => $labels) {
            $lists[$list] = ($lists[$list] ?? []) + $labels;
        }

        return $lists;
    }

    /**
     * Whether the code means the same in the list's ONIX 3.0 successor, if it is there.
     */
    public static function sameInSuccessor(int $list, string $value): bool
    {
        return !isset(self::LABELS[$list][$value]);
    }
}
