<?php

use App\Models\AboutMe;
use Database\Seeders\AboutMeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('about me returns the seeded profile', function () {
    $this->seed(AboutMeSeeder::class);

    $this->getJson('/api/about-me')
        ->assertOk()
        ->assertJsonPath('name', 'Gilson de Almeida')
        ->assertJsonPath('role', 'Software Engineer')
        ->assertJsonMissingPath('cv_url')
        ->assertJsonCount(3, 'about')
        ->assertJsonCount(9, 'skills')
        ->assertJsonPath('skills.0', ['name' => 'React', 'icon' => 'react'])
        ->assertJsonCount(2, 'about_the_game.sections')
        ->assertJsonCount(3, 'about_the_game.sections.0.items')
        ->assertJsonCount(4, 'about_the_game.sections.1.items')
        ->assertJsonPath('about_the_game.sections.1.items.3.url', null)
        ->assertJsonPath('about_the_game.outro', 'It works on a phone too, with an on-screen joystick.');
});

test('about me is not found before it is seeded', function () {
    $this->getJson('/api/about-me')->assertNotFound();
});

test('seeding about me twice does not duplicate it', function () {
    $this->seed(AboutMeSeeder::class);
    $this->seed(AboutMeSeeder::class);

    expect(AboutMe::query()->count())->toBe(1);
});
