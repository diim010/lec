<?php

use Modules\Core\Filament\NavigationGroup;

it('renders translated navigation group labels in the admin sidebar', function () {
    $this->actingAs($this->superAdmin())
        ->get('/admin')
        ->assertOk()
        ->assertSee(NavigationGroup::System->getLabel())
        ->assertDontSee('core::navigation.groups');
});

it('renders navigation item labels in sentence case', function () {
    $this->actingAs($this->superAdmin())
        ->get('/admin')
        ->assertOk()
        ->assertSee('Тенанты и субдомены')
        ->assertSee('Роли и права')
        ->assertSee('Журнал аудита')
        ->assertDontSee('Роли И Права');
});
