<?php

namespace AhgCore\Commands;

use AhgApi\Services\WebhookService;
use Illuminate\Console\Command;

class WebhookRetryCommand extends Command
{
    protected $signature = 'ahg:webhook-retry {--limit=50 : The most deliveries to try again in one run}';

    protected $description = 'Try again the webhook deliveries that failed and are due (five attempts in all)';

    public function handle(WebhookService $webhooks): int
    {
        $this->info($webhooks->processRetries(max(1, (int) $this->option('limit'))).' webhook deliveries tried again.');

        return self::SUCCESS;
    }
}
