<?php
/** Core modules are tied to these settings by the admin controller. */
function coreModuleDefinitions(): array
{
    return [
        1 => ['Referral system', 'Rewards customer referrals.', 'module_ref', 'referral'],
        2 => ['Child panels', 'Allows customers to purchase child panels.', 'module_child', 'panel_selling'],
        3 => ['Free balance', 'Controls introductory customer balance.', 'module_balance', 'free_balance'],
        4 => ['Ticket system', 'Allows customer support tickets.', '', 'ticket_system'],
        5 => ['Guard system', 'Controls the account guard system.', '', 'guard_system_status'],
        6 => ['Cache', 'Controls panel caching.', 'module_cache', 'cache'],
    ];
}
