"""Run supplementary release checks inside an isolated project snapshot."""
import subprocess
import sys

commands = [
    ['php', 'tests/backend/migration_inventory_test.php'],
    ['php', 'tests/backend/logger_count_test.php'],
    ['php', 'tests/backend/senangpay_return_test.php'],
    ['php', 'tests/payment_handlers/handler_audit_test.php'],
    ['php', 'tests/backend/managed_sdk_test.php'],
    ['php', 'tests/backend/provider_transport_test.php'],
    ['node', 'tests/load_testing/helpers_test.cjs'],
    [sys.executable, 'tests/cron/scraper_config_test.py'],
    ['node', 'tests/frontend/upload_routing_test.cjs'],
    ['php', 'tests/frontend/broadcast_form_test.php'],
    ['php', 'tests/frontend/broadcast_helpers_test.php'],
    ['php', 'tests/frontend/admin_tools_helpers_test.php'],
    ['php', 'tests/infrastructure_test.php'],
    ['php', 'tests/deployment_rollback_test.php'],
    ['php', 'tests/backend/transfer_precision_test.php'],
    ['php', 'tests/backend/financial_race_fixture.php'],
    ['node', 'tests/services/detail_race_test.cjs'],
    ['node', 'tests/frontend/admin_vendor_offline_test.cjs'],
    ['node', 'tests/frontend/broadcast_preview_test.cjs'],
    ['node', 'tests/frontend/order_handler_ownership_test.cjs'],
]
for command in commands:
    print('Running:', ' '.join(command), flush=True)
    if subprocess.run(command, check=False).returncode != 0:
        sys.exit(1)
