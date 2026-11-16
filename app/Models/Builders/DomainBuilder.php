<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Eloquent builder shared by domain models.
 *
 * Bulk deletes and truncation are rejected because domain rows are retired through their
 * estado column, not removed. Raw query-builder deletes are outside this
 * guard by design: the database role, not global query interception, is the
 * last line of defence for direct SQL.
 */
class DomainBuilder extends Builder
{
    public function delete()
    {
        throw new LogicException(
            'Domain rows cannot be deleted in bulk. Retire them by updating estado.'
        );
    }

    public function forceDelete()
    {
        throw new LogicException(
            'Domain rows cannot be force deleted. Retire them by updating estado.'
        );
    }

    public function truncate(): never
    {
        throw new LogicException(
            'Domain tables cannot be truncated. Retire rows by updating estado.'
        );
    }
}
