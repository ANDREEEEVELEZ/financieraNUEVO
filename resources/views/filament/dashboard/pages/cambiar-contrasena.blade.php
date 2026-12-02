<x-filament-panels::page>
    <form wire:submit="cambiar">
        {{ $this->form }}

        <div class="mt-6">
            <x-filament::button type="submit">
                Guardar nueva contraseña
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
