<?php

use App\Support\Allergies;

it('formats allergy selections and custom notes', function () {
    expect(Allergies::format(['Gluten', 'Nüsse'], 'Kiwi'))
        ->toBe('Gluten, Nüsse, Kiwi');
});

it('ignores unknown allergy selections', function () {
    expect(Allergies::format(['Unbekannt', 'Gluten'], null))
        ->toBe('Gluten');
});

it('returns null when no allergies are provided', function () {
    expect(Allergies::format([], ''))->toBeNull()
        ->and(Allergies::format(null, null))->toBeNull();
});

it('exposes configured allergy options', function () {
    expect(Allergies::options())->toContain('Gluten', 'Laktose', 'Nüsse');
});

it('normalizes empty and encrypted allergy values to null', function () {
    expect(Allergies::normalize(null))->toBeNull()
        ->and(Allergies::normalize(''))->toBeNull()
        ->and(Allergies::normalize('   '))->toBeNull()
        ->and(Allergies::normalize(', ,'))->toBeNull()
        ->and(Allergies::normalize('eyJpdiI6InUrUHhWMWZ5Y1U0VW4vc3Mza0dmZUE9PSIsInZhbHVlIjoiOGY5WkpmNjV0T0VQdTdZb2tONmVvQT09IiwibWFjIjoiYjk5ZGM0NjMxOTVhNTI1MWFlOGZkNGFlNmExMjg2MTg4ZDY0Y2M5ZTc5NzM3NGMzYzI0ZmU4NzJiZTYwN2RmOSIsInRhZyI6IiJ9'))->toBeNull();
});

it('normalizes meaningful allergy strings', function () {
    expect(Allergies::normalize('Gluten, Nüsse'))->toBe('Gluten, Nüsse');
});
