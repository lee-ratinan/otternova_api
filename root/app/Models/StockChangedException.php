<?php

namespace App\Models;

use RuntimeException;

/**
 * A stock count that ArtifactMasterModel::saveArtifact() did not save because the stock moved after the count was
 * shown (an order took some, or another count was saved); nothing was written
 * - changed: [{variant: the variant's index in what was saved, store_id, quantity: the stock now}]
 */
class StockChangedException extends RuntimeException
{
    public function __construct(public readonly array $changed)
    {
        parent::__construct('Stock changed since it was shown');
    }
}
