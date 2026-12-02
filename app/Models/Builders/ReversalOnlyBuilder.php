<?php

namespace App\Models\Builders;

use BackedEnum;
use LogicException;

class ReversalOnlyBuilder extends DomainBuilder
{
    use RejectsFinancialRewrites;

    public function update(array $values)
    {
        $state = $values['estado'] ?? null;
        $state = $state instanceof BackedEnum ? $state->value : $state;

        if ($state !== 'anulado' || array_diff(array_keys($values), ['estado', 'updated_at']) !== []) {
            throw new LogicException('Posted financial data only permits the one-way reversal state transition.');
        }

        $this->whereIn($this->getModel()->qualifyColumn('estado'), ['registrado', 'activo']);

        return parent::update($values);
    }
}
