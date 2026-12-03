<?php

namespace Wysio\Laravel;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Validator;
use Wysio\Laravel\Rules\WysioContent;
use Wysio\Laravel\View\Components\Editor;
use Wysio\Laravel\View\PageAssets;

class WysioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wysio.php', 'wysio');

        $this->app->singleton(Wysio::class);
        $this->app->alias(Wysio::class, 'wysio');

        $this->app->singleton(Assets::class, fn () => Assets::bundled());

        // Per request (also under Octane): which assets this page already has.
        $this->app->scoped(PageAssets::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'wysio');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'wysio');

        Blade::component('wysio-editor', Editor::class);
        Blade::directive('wysioAssets', fn (string $bundle) => '<?php echo app(\\'.PageAssets::class.'::class)->render('.($bundle !== '' ? $bundle : 'null').'); ?>');
        Blade::directive('wysioProseStyles', fn () => '<?php echo app(\\'.PageAssets::class.'::class)->proseStyles(); ?>');

        $this->callAfterResolving('validator', fn (ValidationFactory $factory) => $this->registerRule($factory));

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/wysio.php' => config_path('wysio.php'),
            ], 'wysio-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/wysio'),
            ], 'wysio-lang');

            // The first publish is explicit (`--tag=wysio-assets`, for the Blade component).
            // After that the files are also under `laravel-assets`, which the default
            // Laravel app republishes on `composer update`, so they follow package
            // updates. Apps that load the editor from npm never get them.
            $this->publishes([
                Assets::bundled()->distPath() => public_path('vendor/wysio'),
            ], is_dir(public_path('vendor/wysio')) ? ['wysio-assets', 'laravel-assets'] : 'wysio-assets');
        }
    }

    /**
     * The `wysio` string rule (`wysio:html,5000,required`), backed by WysioContent.
     * Implicit, so `required` also catches missing values. The replacer turns the
     * generic message into WysioContent's specific one, unless the app has its own
     * message for the rule.
     */
    private function registerRule(ValidationFactory $factory): void
    {
        $factory->extendImplicit('wysio', fn (string $attribute, mixed $value, array $parameters) => WysioContent::fromParameters($parameters)->failure($value) === null);

        $factory->replacer('wysio', function (string $message, string $attribute, string $rule, array $parameters, Validator $validator) {
            if ($message !== 'validation.wysio') {
                return $message;
            }

            $failure = WysioContent::fromParameters($parameters)->failure(Arr::get($validator->getData(), $attribute));

            return $failure === null ? $message : trans($failure[0], [
                ...$failure[1],
                'attribute' => $validator->getDisplayableAttribute($attribute),
            ]);
        });
    }
}
