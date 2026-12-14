<?php

namespace AhgCore\Providers;

use AhgCore\Contracts\AgentRepository;
use AhgCore\Contracts\DescriptionRepository;
use AhgCore\Contracts\FunctionRepository;
use AhgCore\Contracts\PlaceRepository;
use AhgCore\Contracts\RelationRepository;
use AhgCore\Repositories\MysqlAgentRepository;
use AhgCore\Repositories\MysqlDescriptionRepository;
use AhgCore\Repositories\MysqlFunctionRepository;
use AhgCore\Repositories\MysqlPlaceRepository;
use AhgCore\Repositories\MysqlRelationRepository;
use AhgCore\Services\CronSchedulerService;
use AhgCore\Services\SettingHelper;
use Illuminate\Support\ServiceProvider;

class AhgCoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CronSchedulerService::class);

        // Repository contracts → MySQL implementations
        $this->app->bind(DescriptionRepository::class, MysqlDescriptionRepository::class);
        $this->app->bind(AgentRepository::class, MysqlAgentRepository::class);
        $this->app->bind(RelationRepository::class, MysqlRelationRepository::class);
        $this->app->bind(FunctionRepository::class, MysqlFunctionRepository::class);
        $this->app->bind(PlaceRepository::class, MysqlPlaceRepository::class);
    }

    public function boot(): void
    {
        // Hydrate UI labels from the AtoM setting table so that
        // config('app.ui_label_*') returns admin-customised values.
        $this->app->booted(function () {
            $labels = [
                'ui_label_repository',
                'ui_label_actor',
                'ui_label_informationobject',
                'ui_label_physicalobject',
                'ui_label_accession',
            ];

            foreach ($labels as $key) {
                $dbValue = SettingHelper::get($key);
                if ($dbValue !== '') {
                    config(["app.{$key}" => $dbValue]);
                }
            }

            // Load element visibility settings into config('atom.element_visibility.*')
            SettingHelper::loadElementVisibility(app()->getLocale());
        });

        // Load routes
        \Illuminate\Support\Facades\Route::middleware('web')
            ->group(__DIR__ . '/../../routes/web.php');

        // Load views
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'ahg-core');

        // Register artisan commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                \AhgCore\Commands\SearchPopulateCommand::class,
                \AhgCore\Commands\WebhookRetryCommand::class,

                // Integrity Assurance
                \AhgCore\Commands\IntegrityScheduleCommand::class,
                \AhgCore\Commands\IntegrityVerifyCommand::class,
                \AhgCore\Commands\IntegrityRetentionCommand::class,

                // Cron Scheduler
                \AhgCore\Commands\CronRunCommand::class,
                \AhgCore\Commands\CronSeedCommand::class,
                \AhgCore\Commands\CronStatusCommand::class,
            ]);
        }
    }
}
