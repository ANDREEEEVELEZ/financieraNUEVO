<?php

namespace App\Filament\Dashboard\Pages;

use Filament\Pages\Page;

/**
 * Retired page kept only as an explicit tombstone for the old SQL assistant.
 *
 * The `consultas_asistente` table is not part of the approved baseline and the
 * page is neither reachable nor registered in the panel navigation.
 */
class AsistenteVirtual extends Page
{
    protected static string $view = 'filament.dashboard.pages.asistente-virtual';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return false;
    }
}
