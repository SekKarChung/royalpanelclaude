<?php
/** Interpret scheduler state without assuming that an old success is current. */
function cronStateHealth(string $stateFile, int $now, int $staleAfter = 600, ?array $schedule = null): array
{
    if (!is_file($stateFile)) return ['Cron State' => ['status' => 'WARN', 'message' => 'State file not yet created']];
    $raw = @file_get_contents($stateFile);
    $state = $raw === false ? null : json_decode($raw, true);
    if (!is_array($state) || !$state || array_is_list($state)) return ['Cron State' => ['status' => 'WARN', 'message' => 'State file is unreadable, empty, or invalid']];
    $schedule = $schedule ?? require __DIR__ . '/cron_schedule.php';
    if (!isset($schedule['jobs'], $schedule['timeout'], $schedule['job_delay'], $schedule['monitor_grace'])
        || !is_array($schedule['jobs']) || !$schedule['jobs'] || !is_int($schedule['timeout']) || $schedule['timeout'] <= 0
        || !is_int($schedule['job_delay']) || $schedule['job_delay'] < 0 || !is_int($schedule['monitor_grace']) || $schedule['monitor_grace'] < 0) {
        return ['Cron State' => ['status' => 'WARN', 'message' => 'Scheduler configuration is invalid']];
    }
    // Each job may consume its full timeout in the single-worker scheduler.
    $grace = count($schedule['jobs']) * ($schedule['timeout'] + $schedule['job_delay']) + $schedule['monitor_grace'];
    $healthy = 0; $failing = []; $latest = 0; $invalid = []; $missing = []; $overdue = []; $seen = []; $childFailing = [];
    foreach ($schedule['jobs'] as $job) {
        if (!is_array($job) || !isset($job['file'], $job['interval']) || !is_string($job['file']) || $job['file'] === '' || !is_int($job['interval']) || $job['interval'] <= 0 || isset($seen[$job['file']])) {
            return ['Cron State' => ['status' => 'WARN', 'message' => 'Scheduler job configuration is invalid']];
        }
        $name = $job['file']; $seen[$name] = true;
        if (!array_key_exists($name, $state)) { $missing[] = $name; continue; }
        $info = $state[$name];
        $finished = is_array($info) ? ($info['last_finished'] ?? $info['last_run'] ?? null) : null;
        if (!is_array($info) || !isset($info['last_run'], $info['last_status'], $info['last_success'])
            || !is_int($info['last_run']) || $info['last_run'] <= 0 || $info['last_run'] > $now + 60
            || !is_int($finished) || $finished < $info['last_run'] || $finished > $now + 60
            || !is_int($info['last_status']) || !is_bool($info['last_success'])) {
            $invalid[] = (string) $name;
            continue;
        }
        foreach ((is_array($info['child_failures'] ?? null) ? $info['child_failures'] : []) as $panelId => $failure) {
            $childFailing[] = $name . ' (child panel #' . $panelId . ')';
        }
        $latest = max($latest, $finished);
        $isOverdue = $now - $finished > $job['interval'] + $grace;
        if ($isOverdue) $overdue[] = $name;
        if (!$info['last_success'] || $info['last_status'] >= 400) $failing[] = (string) $name;
        elseif (!$isOverdue) $healthy++;
    }
    $results = [];
    if ($invalid) $results['Cron State'] = ['status' => 'WARN', 'message' => 'Invalid job state: ' . implode(', ', $invalid)];
    if ($latest === 0 || $now - $latest > $staleAfter) {
        $results['Cron Freshness'] = ['status' => 'WARN', 'message' => $latest ? 'No completed job reported in ' . ($now - $latest) . ' seconds' : 'No valid job run recorded'];
    } else {
        $results['Cron Freshness'] = ['status' => 'PASS', 'message' => 'Most recent job reported ' . max(0, $now - $latest) . ' seconds ago'];
    }
    $results['Cron Health'] = [
        'status' => ($failing || $invalid || $missing || $overdue || $latest === 0 || $now - $latest > $staleAfter) ? 'WARN' : 'PASS',
        'message' => $healthy . ' healthy, ' . count($failing) . ' failing, ' . count($invalid) . ' invalid, ' . count($missing) . ' missing, ' . count($overdue) . ' overdue',
    ];
    if ($failing) $results['Cron Failing Jobs'] = ['status' => 'WARN', 'message' => implode(', ', $failing)];
    if ($missing) $results['Cron Missing Jobs'] = ['status' => 'WARN', 'message' => implode(', ', $missing)];
    if ($overdue) $results['Cron Overdue Jobs'] = ['status' => 'WARN', 'message' => implode(', ', $overdue)];
    if ($childFailing) $results['Cron Child Panel Failures'] = ['status' => 'WARN', 'message' => implode(', ', $childFailing)];
    return $results;
}
