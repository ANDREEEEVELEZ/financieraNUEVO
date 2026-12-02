<?php

test('the root path redirects to the dashboard login', function (): void {
    $this->get('/')
        ->assertRedirect(route('filament.dashboard.auth.login'));
});
