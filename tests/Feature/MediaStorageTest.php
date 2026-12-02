<?php

declare(strict_types=1);

use App\Models\Setting\EducationalSettings\School;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Support\Facades\Storage;

it('resuelve urls y data uris desde el disco configurado', function (): void {
    Storage::fake('public');
    config()->set('filesystems.media_disk', 'public');

    Storage::disk('public')->put('schools/logos/logo.png', base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z1ZkAAAAASUVORK5CYII='
    ));

    expect(MediaStorage::diskName())->toBe('public')
        ->and(MediaStorage::url('schools/logos/logo.png'))->toBe(Storage::disk('public')->url('schools/logos/logo.png'))
        ->and(MediaStorage::dataUri('schools/logos/logo.png'))->toStartWith('data:image/png;base64,');
});

it('usa un disco de medios alternativo', function (): void {
    Storage::fake('media');
    config()->set('filesystems.media_disk', 'media');

    Storage::disk('media')->put('schools/logos/logo.jpg', 'fake-image');

    expect(MediaStorage::diskName())->toBe('media')
        ->and(MediaStorage::url('schools/logos/logo.jpg'))->toBe(Storage::disk('media')->url('schools/logos/logo.jpg'))
        ->and(MediaStorage::dataUri('schools/logos/logo.jpg'))->toStartWith('data:image/jpeg;base64,');
});

it('sirve los logos incluidos en public sin prefijo storage', function (): void {
    $path = 'app-resources/img/logos/ue-vicente-leon.jpg';

    expect(MediaStorage::url($path))->toBe(asset($path))
        ->and(MediaStorage::dataUri($path))->toStartWith('data:image/jpeg;base64,');
});

it('devuelve null cuando el archivo no existe', function (): void {
    Storage::fake('public');
    config()->set('filesystems.media_disk', 'public');

    expect(MediaStorage::url(null))->toBeNull()
        ->and(MediaStorage::dataUri('schools/logos/missing.png'))->toBeNull();
});

it('expone urls de logos y fotos en los modelos', function (): void {
    Storage::fake('public');
    config()->set('filesystems.media_disk', 'public');

    Storage::disk('public')->put('schools/logos/logo.png', 'fake-image');
    Storage::disk('public')->put('users/photo.jpg', 'fake-photo');

    $school = School::factory()->create([
        'logo_path' => 'schools/logos/logo.png',
        'report_logo_path' => 'schools/logos/logo.png',
    ]);
    $user = User::factory()->create(['profile_photo_path' => 'users/photo.jpg']);

    expect($school->logo_url)->toBe(Storage::disk('public')->url('schools/logos/logo.png'))
        ->and($school->report_logo_url)->toBe(Storage::disk('public')->url('schools/logos/logo.png'))
        ->and($user->profile_photo_url)->toBe(Storage::disk('public')->url('users/photo.jpg'))
        ->and($user->defaultUserPhotoUrl())->toBe(Storage::disk('public')->url('users/photo.jpg'));
});
