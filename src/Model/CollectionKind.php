<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Model;

/**
 * Which ONIX composite a Collection was read from.
 */
enum CollectionKind: string
{
    /** ONIX 3.0 Collection; its type (list 148) says more. */
    case Collection = 'collection';

    /** ONIX 2.1 Series. */
    case Series = 'series';

    /** ONIX 2.1 Set: a multi-volume work or boxed set the product is part of. */
    case Set = 'set';
}
