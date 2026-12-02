<?php

namespace App\Filament\Dashboard\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CambiarContrasena extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?string $title = 'Cambiar contraseña';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.dashboard.pages.cambiar-contrasena';

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->must_change_password;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('password')
                    ->label('Nueva contraseña')
                    ->password()
                    ->revealable()
                    ->required()
                    ->minLength(8)
                    ->dehydrated(),
                TextInput::make('password_confirmation')
                    ->label('Confirmar contraseña')
                    ->password()
                    ->revealable()
                    ->required()
                    ->same('password')
                    ->dehydrated(false),
            ])
            ->statePath('data');
    }

    public function cambiar(): void
    {
        $data = $this->form->getState();

        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $user->update([
            'password' => $data['password'],
            'must_change_password' => false,
        ]);

        Notification::make()
            ->success()
            ->title('Contraseña actualizada')
            ->send();

        redirect()->to(Filament::getPanel('dashboard')->getUrl());
    }
}
