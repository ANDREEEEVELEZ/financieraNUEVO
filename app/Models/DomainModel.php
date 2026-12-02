<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use App\Models\Builders\DomainBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Base model for every domain entity.
 *
 * Domain rows are never physically deleted: calling delete() retires the row
 * by setting estado to inactivo, while bulk deletes and forceDelete() are
 * rejected. There is no global scope filtering inactive rows, so history
 * remains queryable.
 *
 * Subclasses whose estado cast is not EstadoRegistro must override retire().
 */
abstract class DomainModel extends Model
{
    use HasFactory;

    public function newEloquentBuilder($query): DomainBuilder
    {
        return new DomainBuilder($query);
    }

    public function delete()
    {
        if (! $this->exists) {
            return true;
        }

        if ($this->fireModelEvent('deleting') === false) {
            return false;
        }

        $this->retire();
        if (! $this->save()) {
            return false;
        }

        $this->fireModelEvent('deleted', false);

        return true;
    }

    public function forceDelete()
    {
        throw new LogicException(
            'Domain rows cannot be force deleted. Retire them by updating estado.'
        );
    }

    /**
     * Logical retirement used by delete(). Override when the model uses a
     * different estado enum, for example a financial lifecycle enum.
     */
    protected function retire(): void
    {
        $this->setAttribute('estado', EstadoRegistro::Inactivo);
    }
}
