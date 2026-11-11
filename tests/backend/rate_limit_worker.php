<?php
require __DIR__.'/../../core/lib/request_rate_limit.php';
echo royalpanelDatabaseRateLimit('fixture','shared-host-budget',5,.0001)?'allowed':'denied';
