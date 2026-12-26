<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Run every scheduled Artisan command now, whatever its frequency.
 */
function runScheduledCommands(): void
{
    foreach (app(Schedule::class)->events() as $event) {
        $command = Str::after(str_replace(['"', "'"], '', (string) $event->command), 'artisan ');

        expect(Artisan::call($command))->toBe(0);
    }
}

it('removes expired password reset tokens and keeps valid ones', function () {
    DB::table('password_reset_tokens')->insert([
        ['email' => 'expired@example.com', 'token' => 'hash', 'created_at' => now()->subHours(2)],
        ['email' => 'valid@example.com', 'token' => 'hash', 'created_at' => now()],
    ]);

    runScheduledCommands();

    expect(DB::table('password_reset_tokens')->pluck('email')->all())->toBe(['valid@example.com']);
});

it('removes failed jobs after a month and keeps recent ones', function () {
    $job = ['connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'Failed'];

    DB::table('failed_jobs')->insert([
        [...$job, 'uuid' => 'old', 'failed_at' => now()->subDays(31)],
        [...$job, 'uuid' => 'recent', 'failed_at' => now()->subDays(29)],
    ]);

    runScheduledCommands();

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toBe(['recent']);
});

it('removes finished and abandoned job batches after a month and keeps recent ones', function () {
    $batch = ['name' => '', 'total_jobs' => 1, 'pending_jobs' => 0, 'failed_jobs' => 0, 'failed_job_ids' => '[]'];
    $old = now()->subDays(31)->getTimestamp();
    $recent = now()->subDays(29)->getTimestamp();

    DB::table('job_batches')->insert([
        [...$batch, 'id' => 'old-finished', 'created_at' => $old, 'finished_at' => $old],
        [...$batch, 'id' => 'old-abandoned', 'created_at' => $old, 'finished_at' => null],
        [...$batch, 'id' => 'recent-finished', 'created_at' => $recent, 'finished_at' => $recent],
        [...$batch, 'id' => 'recent-unfinished', 'created_at' => $recent, 'finished_at' => null],
    ]);

    runScheduledCommands();

    expect(DB::table('job_batches')->orderBy('id')->pluck('id')->all())->toBe(['recent-finished', 'recent-unfinished']);
});
