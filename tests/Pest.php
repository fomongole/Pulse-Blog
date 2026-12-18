<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Http\UploadedFile;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Every test in tests/Feature extends our Laravel TestCase (HTTP helpers,
| the container, etc.) and starts with a fresh database.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function postImages(int $count): array
{
    return collect(range(1, $count))->map(fn (int $i) => [
        'file' => UploadedFile::fake()->image("photo{$i}.jpg", 200, 200),
        'caption' => "Photo {$i}",
    ])->all();
}