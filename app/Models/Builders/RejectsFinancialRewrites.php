<?php

namespace App\Models\Builders;

use LogicException;

trait RejectsFinancialRewrites
{
    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Posted financial values cannot be incremented.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Posted financial values cannot be decremented.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Posted financial values cannot be upserted.');
    }

    public function __call($method, $parameters)
    {
        if (in_array(strtolower($method), ['incrementeach', 'decrementeach', 'updateorinsert', 'truncate'], true)) {
            throw new LogicException('Use the authorized financial workflow instead of bulk rewriting.');
        }

        return parent::__call($method, $parameters);
    }
}
