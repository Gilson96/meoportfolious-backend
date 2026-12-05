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
        ->assertJsonPath('cv_url', null)
        ->assertJsonCount(1, 'about')
        ->assertJsonCount(9, 'skills')
        ->assertJsonPath('skills.0', ['name' => 'React', 'icon' => 'react']);
});

test('about me is not found before it is seeded', function () {
    $this->getJson('/api/about-me')->assertNotFound();
});

test('seeding about me twice does not duplicate it', function () {
    $this->seed(AboutMeSeeder::class);
    $this->seed(AboutMeSeeder::class);

    expect(AboutMe::query()->count())->toBe(1);
});

test('about me returns the cv url once it is set', function () {
    AboutMe::factory()->create(['cv_url' => 'https://example.com/cv.pdf']);

    $this->getJson('/api/about-me')
        ->assertOk()
        ->assertJsonPath('cv_url', 'https://example.com/cv.pdf');
});
