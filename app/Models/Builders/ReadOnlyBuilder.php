<?php

namespace App\Models\Builders;

use LogicException;

/**
 * Builder for read-only views and append-only history tables.
 *
 * Reads are unrestricted, while bulk updates and deletes are rejected because
 * those rows are projections or audit trail, not editable domain state.
 */
class ReadOnlyBuilder extends DomainBuilder
{
    use RejectsFinancialRewrites;

    public function update(array $values)
    {
        throw new LogicException('Read-only rows cannot be updated in bulk.');
    }

    public function delete()
    {
        throw new LogicException('Read-only rows cannot be deleted in bulk.');
    }

    public function forceDelete()
    {
        throw new LogicException('Read-only rows cannot be force deleted in bulk.');
    }
}
