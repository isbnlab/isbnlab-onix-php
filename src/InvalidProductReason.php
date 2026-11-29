<?php

declare(strict_types=1);

namespace ISBNLab\Onix;

/**
 * Why a product could not be read.
 */
enum InvalidProductReason: string
{
    /** The XML is empty or not well-formed. */
    case MalformedXml = 'malformed_xml';

    /** The XML is well-formed but holds no Product element. */
    case NoProduct = 'no_product';

    /** The product has neither a RecordReference nor a product identifier. */
    case NoIdentifier = 'no_identifier';

    /** The product could not be mapped to the model; the exception's previous one says why. */
    case MappingFailed = 'mapping_failed';
}
