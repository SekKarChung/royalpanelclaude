<?php
/**
 * Admin Debug Dashboard View
 * Provides a read-only overview of the application's logging,
 * errors, database queries, and system status.
 *
 * Accessible at /admin/debug (must have admin_access).
 */
$admin_access = $user['access']['admin_access'] ?? false;
if (!$admin_access) {
    echo '<div class="alert alert-danger">Access denied. Admin privileges required.</div>';
    return;
}

// Load the admin header
require admin_view('header');
?>

<div class="container-fluid" style="padding: 20px;">
    <div class="row">
        <div class="col-md-12">
            <h2 style="margin-bottom: 5px; color: #2d3748;">Debug Dashboard</h2>
            <p style="color: #718096; margin-bottom: 20px;">
                Real-time application diagnostics and logging overview.
                <span id="last-update" style="color: #a0aec0; font-size: 12px;"></span>
            </p>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row" id="stats-cards" style="margin-bottom: 20px;">
        <div class="col-md-3 col-sm-6" style="margin-bottom: 10px;">
            <div class="card" style="border-left: 4px solid #e53e3e;">
                <div class="card-body">
                    <h5 style="margin:0;color:#e53e3e;">Errors</h5>
                    <h2 id="stat-errors" style="margin:5px 0;">...</h2>
                    <small id="stat-errors-size" style="color:#a0aec0;"></small>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6" style="margin-bottom: 10px;">
            <div class="card" style="border-left: 4px solid #3182ce;">
                <div class="card-body">
                    <h5 style="margin:0;color:#3182ce;">AJAX Calls</h5>
                    <h2 id="stat-ajax" style="margin:5px 0;">...</h2>
                    <small id="stat-ajax-size" style="color:#a0aec0;"></small>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6" style="margin-bottom: 10px;">
            <div class="card" style="border-left: 4px solid #38a169;">
                <div class="card-body">
                    <h5 style="margin:0;color:#38a169;">Cron Runs</h5>
                    <h2 id="stat-cron" style="margin:5px 0;">...</h2>
                    <small id="stat-cron-size" style="color:#a0aec0;"></small>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6" style="margin-bottom: 10px;">
            <div class="card" style="border-left: 4px solid #d69e2e;">
                <div class="card-body">
                    <h5 style="margin:0;color:#d69e2e;">DB Queries</h5>
                    <h2 id="stat-db" style="margin:5px 0;">...</h2>
                    <small id="stat-db-time" style="color:#a0aec0;"></small>
                </div>
            </div>
        </div>
    </div>

    <!-- PHP Stats -->
    <div class="row" style="margin-bottom: 20px;">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header">
                    <h5>PHP Runtime</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3"><strong>PHP Version:</strong> <span id="php-version">...</span></div>
                        <div class="col-md-3"><strong>Memory:</strong> <span id="php-memory">...</span></div>
                        <div class="col-md-3"><strong>Peak Memory:</strong> <span id="php-peak">...</span></div>
                        <div class="col-md-3"><strong>Request Time:</strong> <span id="php-elapsed">...</span> ms</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="row">
        <div class="col-md-12">
            <ul class="nav nav-tabs" id="debugTabs" role="tablist" style="margin-bottom: 15px;">
                <li class="active"><a href="#tab-errors" role="tab" data-toggle="tab">Errors</a></li>
                <li><a href="#tab-ajax" role="tab" data-toggle="tab">AJAX</a></li>
                <li><a href="#tab-cron" role="tab" data-toggle="tab">Cron</a></li>
                <li><a href="#tab-db" role="tab" data-toggle="tab">Database</a></li>
                <li><a href="#tab-app" role="tab" data-toggle="tab">Application</a></li>
            </ul>

            <div class="tab-content">
                <!-- Errors Tab -->
                <div class="tab-pane active" id="tab-errors">
                    <pre id="log-errors" style="max-height: 500px; overflow-y: auto; background: #1a202c; color: #e2e8f0; padding: 15px; border-radius: 4px; font-size: 12px;">Loading...</pre>
                </div>

                <!-- AJAX Tab -->
                <div class="tab-pane" id="tab-ajax">
                    <pre id="log-ajax" style="max-height: 500px; overflow-y: auto; background: #1a202c; color: #e2e8f0; padding: 15px; border-radius: 4px; font-size: 12px;">Loading...</pre>
                </div>

                <!-- Cron Tab -->
                <div class="tab-pane" id="tab-cron">
                    <pre id="log-cron" style="max-height: 500px; overflow-y: auto; background: #1a202c; color: #e2e8f0; padding: 15px; border-radius: 4px; font-size: 12px;">Loading...</pre>
                </div>

                <!-- Database Tab -->
                <div class="tab-pane" id="tab-db">
                    <h4>Slow Queries</h4>
                    <pre id="log-slow" style="max-height: 300px; overflow-y: auto; background: #1a202c; color: #e2e8f0; padding: 15px; border-radius: 4px; font-size: 12px;">Loading...</pre>
                    <h4 style="margin-top: 15px;">Recent Queries</h4>
                    <pre id="log-db" style="max-height: 300px; overflow-y: auto; background: #1a202c; color: #e2e8f0; padding: 15px; border-radius: 4px; font-size: 12px;">Loading...</pre>
                </div>

                <!-- Application Tab -->
                <div class="tab-pane" id="tab-app">
                    <pre id="log-app" style="max-height: 500px; overflow-y: auto; background: #1a202c; color: #e2e8f0; padding: 15px; border-radius: 4px; font-size: 12px;">Loading...</pre>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Debug Dashboard auto-refresh
(function() {
    'use strict';

    function formatBytes(bytes) {
        if (bytes === 0) return '0 B';
        var k = 1024,
            sizes = ['B', 'KB', 'MB', 'GB'],
            i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    function formatTime(ts) {
        return new Date(ts).toLocaleTimeString();
    }

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function renderLogs(containerId, logs) {
        var el = document.getElementById(containerId);
        if (!logs || logs.length === 0) {
            el.textContent = 'No log entries found.';
            return;
        }
        var html = logs.map(function(entry) {
            var line = '[' + (entry.timestamp || '') + '] [' + (entry.level || '') + '] ' +
                       escapeHtml(entry.message || '');
            if (entry.caller && entry.caller.file) {
                line += '\n  → ' + escapeHtml(entry.caller.file) + ':' + (entry.caller.line || '');
            }
            if (entry.context) {
                try {
                    line += '\n  Context: ' + escapeHtml(JSON.stringify(entry.context, null, 2));
                } catch(e) {}
            }
            return line;
        }).join('\n\n');
        el.textContent = html;
    }

    function csrfParam() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return 'csrf_token=' + encodeURIComponent(meta ? (meta.getAttribute('content') || '') : '');
    }

    function loadStats() {
        fetch('ajax_data', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: csrfParam() + '&action=debug_fetch&sub_action=get_stats'
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status === 'ok') {
                var d = data.data;
                document.getElementById('stat-errors').textContent = d.counts.error.toLocaleString();
                document.getElementById('stat-ajax').textContent = d.counts.ajax.toLocaleString();
                document.getElementById('stat-cron').textContent = d.counts.cron.toLocaleString();
                document.getElementById('stat-db').textContent = d.counts.db.toLocaleString();

                if (d.fileSizes) {
                    for (var cat in d.fileSizes) {
                        var el = document.getElementById('stat-' + cat + '-size');
                        if (el) el.textContent = formatBytes(d.fileSizes[cat]);
                    }
                    document.getElementById('stat-db-time').textContent = 'DB Queries';
                }

                document.getElementById('php-version').textContent = d.php.version || 'unknown';
                document.getElementById('php-memory').textContent = formatBytes(d.php.memory || 0);
                document.getElementById('php-peak').textContent = formatBytes(d.php.peak_memory || 0);
                document.getElementById('php-elapsed').textContent = (d.php.elapsed_ms || 0).toFixed(2);
            }
        })
        .catch(function(err) {
            console.warn('[DebugDashboard] Stats fetch failed:', err);
        });
    }

    function loadLogs(tab, containerId, subAction) {
        fetch('ajax_data', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: csrfParam() + '&action=debug_fetch&sub_action=' + subAction + '&lines=100'
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status === 'ok') {
                renderLogs(containerId, data.data);
            } else {
                document.getElementById(containerId).textContent = 'Error: ' + (data.message || 'Unknown');
            }
        })
        .catch(function(err) {
            document.getElementById(containerId).textContent = 'Failed to load: ' + err.message;
        });
    }

    function loadQueryStats() {
        fetch('ajax_data', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: csrfParam() + '&action=debug_fetch&sub_action=get_query_stats'
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status === 'ok') {
                var d = data.data;
                document.getElementById('stat-db').textContent = (d.query_count || 0).toLocaleString();

                // Slow queries
                var slowEl = document.getElementById('log-slow');
                if (d.slow_queries && d.slow_queries.length > 0) {
                    var html = d.slow_queries.map(function(q) {
                        return '[' + (q.at || '') + '] ' + (q.time || 0).toFixed(3) + 's\n  ' + escapeHtml(q.sql || '');
                    }).join('\n\n');
                    slowEl.textContent = html;
                } else {
                    slowEl.textContent = 'No slow queries detected (>500ms).';
                }
            }
        })
        .catch(function(err) {
            console.warn('[DebugDashboard] Query stats failed:', err);
        });
    }

    function refreshAll() {
        document.getElementById('last-update').textContent = 'Last updated: ' + new Date().toLocaleTimeString();
        loadStats();
        loadLogs('errors', 'log-errors', 'get_error_logs');
        loadLogs('ajax', 'log-ajax', 'get_ajax_logs');
        loadLogs('cron', 'log-cron', 'get_cron_logs');
        loadLogs('db', 'log-db', 'get_db_logs');
        loadLogs('app', 'log-app', 'get_app_logs');
        loadQueryStats();
    }

    // Initial load
    refreshAll();

    // Auto-refresh every 15 seconds
    setInterval(refreshAll, 15000);
})();
</script>

<?php
require admin_view('footer');
