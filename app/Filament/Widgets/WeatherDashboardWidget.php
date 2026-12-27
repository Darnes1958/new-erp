<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use App\Services\WeatherService;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class WeatherDashboardWidget extends Widget
{
    protected static ?int $sort = 100;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    protected ?string $placeholderHeight = '8rem';

    protected string $view = 'filament.widgets.weather-dashboard';

    public static function canView(): bool
    {
        return Auth::user() instanceof User;
    }

    protected function getViewData(): array
    {
        $user = Auth::user();
        $city = $user instanceof User
            ? trim((string) User::query()->whereKey($user->getKey())->value('city'))
            : '';

        if ($city === '') {
            $city = User::DEFAULT_CITY;
        }

        return [
            'city' => $city,
            'weather' => app(WeatherService::class)->forCity($city),
            'profileUrl' => EditProfile::getUrl(),
        ];
    }
}
