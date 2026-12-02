<?php

namespace App\Models\Concerns;

use App\Models\Builders\ReversalOnlyBuilder;
use BackedEnum;
use LogicException;

trait ProtectsPostedFinancialData
{
    public function newEloquentBuilder($query): ReversalOnlyBuilder
    {
        return new ReversalOnlyBuilder($query);
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            if (! $this->isDirty()) {
                return true;
            }
            $state = $this->getAttribute('estado');
            $state = $state instanceof BackedEnum ? $state->value : $state;

            if (! $this->isDirty('estado') || $state !== 'anulado'
                || ! in_array($this->getRawOriginal('estado'), ['registrado', 'activo'], true)
                || array_diff(array_keys($this->getDirty()), ['estado', 'updated_at']) !== []) {
                throw new LogicException('Posted amounts and references cannot be rewritten.');
            }
        }

        return parent::save($options);
    }
}
