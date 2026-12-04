<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Observers\OrderObserver;
use App\Services\Google\GoogleBrowserEventBag;
use App\Services\Meta\MetaBrowserEventBag;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(MetaBrowserEventBag::class, fn (): MetaBrowserEventBag => new MetaBrowserEventBag);
        $this->app->scoped(GoogleBrowserEventBag::class, fn (): GoogleBrowserEventBag => new GoogleBrowserEventBag);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $invalidateCatalogFeed = static function (): void {
            Cache::forget('meta_catalog_xml_feed_v1');
        };

        Product::saved($invalidateCatalogFeed);
        Product::deleted($invalidateCatalogFeed);
        ProductVariant::saved($invalidateCatalogFeed);
        ProductVariant::deleted($invalidateCatalogFeed);

        Order::observe(OrderObserver::class);

        Event::listen(MessageSending::class, function (MessageSending $event): void {
            $alwaysCc = trim((string) config('mail.always_cc', ''));
            if ($alwaysCc === '' || ! filter_var($alwaysCc, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $existingCc = array_map(
                static fn ($address): string => strtolower($address->getAddress()),
                $event->message->getCc()
            );

            if (! in_array(strtolower($alwaysCc), $existingCc, true)) {
                $event->message->addCc($alwaysCc);
            }
        });

        View::composer('layouts.navigation', function ($view): void {
            if (Schema::hasTable('categories')) {
                $navCategories = Category::with('children')
                    ->root()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get();
                $view->with('navCategories', $navCategories);
            }

            if (Schema::hasTable('site_settings')) {
                $view->with('navMembershipFee', (float) SiteSetting::get('membership_fee', 500));
                $view->with('navValidityYears', (int) SiteSetting::get('membership_validity_years', 5));
            }
        });
    }
}
