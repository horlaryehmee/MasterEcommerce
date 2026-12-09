<?php

use App\Models\AgentConnection;
use App\Models\AgentLog;
use App\Services\Agent\Agent;
use App\Services\Agent\AgentException;
use App\Support\Automations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Visitor statistics: refresh the free geolocation database monthly and keep 25 months of data.
// (Requires the Laravel scheduler cron: * * * * * php /path/to/artisan schedule:run)
// Admin → Automations shows when each task last ran (and tells the owner when the cron job isn't running).
$track = fn ($event, string $key) => $event
    ->onSuccess(fn () => Automations::record($key, true))
    ->onFailure(fn () => Automations::record($key, false, 'The task stopped with an error (see storage/logs).'));

Schedule::call(fn () => Automations::heartbeat())->everyMinute()->name('automations-heartbeat');

$track(Schedule::command('stats:geoip-update')->monthlyOn(3, '03:00')->withoutOverlapping(), 'stats.geoip');
$track(Schedule::command('stats:prune')->dailyAt('03:30'), 'stats.prune');
// Online-payment orders never paid: re-check with Paystack, then cancel (frees held coupon uses).
$track(Schedule::command('orders:cancel-unpaid')->hourly()->withoutOverlapping(), 'orders.cancel_unpaid');

// Sales automations (Admin → Automations): review requests, cart reminders, unpaid-order reminders.
// Each is off until switched on; every email goes out at most once per step.
Artisan::command('automations:sales', function (\App\Services\SalesAutomations $automations) {
    $sent = $automations->run();
    $this->info("Sent {$sent['reviews']} review requests, {$sent['checkouts']} cart reminders and {$sent['payments']} payment reminders.");
})->purpose('Send the review requests and reminders that are due');
Artisan::command('automations:prune', fn (\App\Services\SalesAutomations $automations) => $this->info('Deleted '.$automations->prune().' old abandoned checkouts.'))
    ->purpose('Delete abandoned checkouts older than 60 days');
$track(Schedule::command('automations:sales')->everyTenMinutes()->withoutOverlapping(), 'sales.run');
Schedule::command('automations:prune')->dailyAt('04:20');

// Second currency (USD ↔ NGN) on an automatic rate: refresh it a few times a day (the free sources update daily).
Artisan::command('currency:update-rate {--force : Apply the new rate even if it changed a lot}', function (\App\Services\ExchangeRates $rates) {
    $result = $rates->refresh(force: (bool) $this->option('force'));
    $result['ok'] ? $this->info($result['message']) : $this->warn($result['message']);

    return $result['ok'] ? 0 : 1;
})->purpose('Update the automatic USD exchange rate');
$track(Schedule::command('currency:update-rate')->everySixHours()->withoutOverlapping()
    ->when(function () {
        $s = \App\Models\BusinessSetting::current();

        return $s->multi_currency_enabled && $s->currency_rate_mode === 'auto';
    }), 'currency.update_rate');

/*
| Update agent (Admin → Updates → Update server). Runs every minute but only
| contacts the update server every few minutes (the interval it asks for),
| unless an update is in progress. Does nothing when not connected.
*/
Artisan::command('agent:sync {--force : Contact the update server now} {--no-work : Report in only, do not install}', function (Agent $agent) {
    $result = $agent->sync((bool) $this->option('force'), ! $this->option('no-work'));
    if ($result['status'] !== 'idle' && $result['status'] !== 'not_connected') {
        $this->line("[{$result['status']}] {$result['message']}");
    }

    return in_array($result['status'], ['failed'], true) ? 1 : 0;
})->purpose('Check in with the central update server and carry out any update it sends');

Artisan::command('agent:finish', function (Agent $agent) {
    $result = $agent->finishPending();
    $this->line($result['message']);

    return $result['status'] === 'failed' ? 1 : 0;
})->purpose('Finish an installed update (runs on the new code, in a fresh process)');

Artisan::command('agent:connect {server} {code}', function (Agent $agent) {
    try {
        $c = $agent->connect($this->argument('server'), $this->argument('code'));
    } catch (AgentException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info("Connected as installation {$c->installation_id}.");
    $this->line("Signing key fingerprint: {$c->signing_fingerprint} (compare it with the update server's dashboard)");
})->purpose('Connect this website to a central update server with a one-time code');

$track(Schedule::command('agent:sync')->everyMinute()->withoutOverlapping(120)->when(fn () => AgentConnection::current() !== null), 'agent.sync');
Schedule::call(fn () => AgentLog::query()->where('created_at', '<', now()->subDays(config('agent.log_days')))->delete())->dailyAt('04:10')->name('agent-log-prune');
