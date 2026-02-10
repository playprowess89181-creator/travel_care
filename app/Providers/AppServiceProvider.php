<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Laboratory;
use App\Models\Translator;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'Doctor' => Doctor::class,
            'Patient' => Customer::class,
            'Laboratory' => Laboratory::class,
            'Translator' => Translator::class,
            'Admin' => User::class,
        ]);

        View::composer('partials.navbar', function ($view) {
            $notifications = collect();
            $unreadCount = 0;
            $groups = collect();

            if (Auth::check()) {
                try {
                    [$notifications, $unreadCount] = app(NotificationService::class)->fetchForUser(Auth::user(), 20);

                    $groups = $notifications->groupBy(function ($n) {
                        $createdAt = $n->created_at;

                        if (! $createdAt) {
                            return '';
                        }

                        if ($createdAt->isToday()) {
                            return 'Today';
                        }

                        if ($createdAt->isYesterday()) {
                            return 'Yesterday';
                        }

                        return $createdAt->format('j M, Y');
                    });
                } catch (InvalidArgumentException $e) {
                    $notifications = collect();
                    $unreadCount = 0;
                    $groups = collect();
                }
            }

            $view->with([
                'navbarNotificationGroups' => $groups,
                'navbarNotificationsUnreadCount' => $unreadCount,
            ]);
        });

        // Custom Blade directive for country codes
        Blade::directive('countryCodes', function ($expression) {
            $params = explode(',', str_replace(['(', ')', ' ', "'", '"'], '', $expression));
            $name = $params[0] ?? 'country_code';
            $selected = $params[1] ?? 'null';
            $class = $params[2] ?? 'form-select';
            $showCountryName = $params[3] ?? 'true';

            return "<?php 
            \$countryCodes = config('countries.country_codes');
            \$selectedValue = {$selected};
            \$showNames = {$showCountryName} === 'true';
            echo '<select name=\"{$name}\" class=\"{$class}\">';
            if (\$showNames) {
                echo '<option value=\"\">Select Code</option>';
            }
            foreach (\$countryCodes as \$code => \$country) {
                \$selected = \$selectedValue == \$code ? 'selected' : '';
                if (\$showNames) {
                    echo '<option value=\"' . \$code . '\" ' . \$selected . '>' . \$code . ' (' . \$country . ')</option>';
                } else {
                    echo '<option value=\"' . \$code . '\" ' . \$selected . '>' . \$code . '</option>';
                }
            }
            echo '</select>';
            ?>";
        });
    }
}
