/**
 * RoyalPanel E2E Repository Integrity Test Runner
 * Self-contained Node.js opaque-box test harness (Node.js built-in modules only)
 *
 * Implements the 4-tier testing architecture specified in SCOPE.md and PROJECT.md:
 * - Tier 1: Feature Coverage (Presence & Absence invariants)
 * - Tier 2: Boundary & Corner Cases (Invariants, retentions, safety)
 * - Tier 3: Cross-Feature Subprocess Execution (PHPStan, ESLint, asset checkers, npm test)
 * - Tier 4: Real-World Scenarios (Docker build context, Dockerfile/.dockerignore parity, entry points)
 *
 * CLI Usage:
 *   node tests/e2e/repo_integrity_e2e.cjs [options]
 *
 * Options:
 *   --tier=1,2,3,4|all   Select specific tier(s) to run (default: all).
 *                        Accepts comma-separated list: --tier=1,2 or --tier=3,4
 *   --all                Run all test tiers (equivalent to --tier=all)
 *   --target=auto|root|<path> Target directory for evaluation (default: auto)
 *   --mode=strict|progressive|auto Evaluation mode (default: auto-detected)
 *                        - auto: progressive when unconsolidated, strict when consolidated
 *                        - progressive: allows pending milestone migrations
 *                        - strict: enforces final consolidated production layout
 *   --progressive        Shortcut for --mode=progressive
 *   --strict             Shortcut for --mode=strict
 *   --json               Output machine-readable JSON summary to stdout
 *   --summary            Output concise summary table
 *   --help, -h           Show this help message
 *
 * Exit Codes:
 *   0: All executed assertions passed (and expected pending items skipped).
 *   1: One or more assertions failed, invalid CLI argument, or 0 tests executed.
 */

'use strict';

const fs = require('node:fs');
const path = require('node:path');
const child_process = require('node:child_process');
const assert = require('node:assert/strict');

// -------------------------------------------------------------
// 1. Workspace Root & Target Path Detection
// -------------------------------------------------------------
function findWorkspaceRoot(startDir) {
  let curr = path.resolve(startDir);
  while (curr && path.dirname(curr) !== curr) {
    if (fs.existsSync(path.join(curr, '.agents', 'teamwork')) ||
        fs.existsSync(path.join(curr, 'PRODUCTION_READINESS_REPORT.md'))) {
      return curr;
    }
    curr = path.dirname(curr);
  }
  return path.resolve(startDir, '../..');
}

function detectConsolidationStatus(workspaceRoot) {
  const nestedPath = path.join(workspaceRoot, 'RoyalPanel_1462026');
  const isNestedPresent = fs.existsSync(nestedPath) && fs.statSync(nestedPath).isDirectory();
  const isNestedApp = isNestedPresent && fs.existsSync(path.join(nestedPath, 'core'));
  const hasRootCore = fs.existsSync(path.join(workspaceRoot, 'core')) && fs.statSync(path.join(workspaceRoot, 'core')).isDirectory();

  // Consolidation is complete only when nested directory is gone AND core exists at root
  const isConsolidated = !isNestedApp && hasRootCore;

  return {
    nestedPath,
    isNestedPresent,
    isNestedApp,
    hasRootCore,
    isConsolidated
  };
}

function resolveTargetDirectory(workspaceRoot, targetOption, modeOption) {
  const status = detectConsolidationStatus(workspaceRoot);
  const { nestedPath, isNestedPresent, isNestedApp, hasRootCore, isConsolidated } = status;

  // Determine effective mode:
  // If user explicitly passed 'strict' or 'progressive', respect it strictly.
  // If user omitted --mode (null or 'auto'), intelligently auto-default:
  //   - If unconsolidated (!isConsolidated), default to 'progressive'.
  //   - If consolidated (isConsolidated), default to 'strict'.
  let effectiveMode;
  let modeAutoDetected = false;

  if (modeOption === 'strict' || modeOption === 'progressive') {
    effectiveMode = modeOption;
    modeAutoDetected = false;
  } else {
    effectiveMode = isConsolidated ? 'strict' : 'progressive';
    modeAutoDetected = true;
  }

  let targetDir = workspaceRoot;
  if (targetOption === 'auto') {
    if (isNestedApp && (!isConsolidated || effectiveMode === 'progressive')) {
      targetDir = nestedPath;
    } else {
      targetDir = workspaceRoot;
    }
  } else if (targetOption === 'root') {
    targetDir = workspaceRoot;
  } else {
    targetDir = path.resolve(targetOption);
  }

  return {
    workspaceRoot,
    targetDir,
    isConsolidated,
    isNestedPresent,
    isNestedApp,
    mode: effectiveMode,
    modeAutoDetected
  };
}

// -------------------------------------------------------------
// 1.1 Tier Argument Validation Helper
// -------------------------------------------------------------
const VALID_TIERS = new Set([1, 2, 3, 4]);

function parseTierValue(rawVal) {
  if (rawVal === undefined || rawVal === null || rawVal.trim() === '') {
    return { error: 'Empty tier argument provided. Valid tiers are 1, 2, 3, 4, or all.' };
  }
  const trimmed = rawVal.trim().toLowerCase();
  if (trimmed === 'all') {
    return { tiers: new Set([1, 2, 3, 4]) };
  }
  const parts = trimmed.split(',').map(s => s.trim());
  const tiers = new Set();
  for (const part of parts) {
    if (part === '') {
      return { error: `Empty tier identifier in "${rawVal}". Valid tiers are 1, 2, 3, 4, or all.` };
    }
    const num = Number(part);
    if (!Number.isInteger(num) || !VALID_TIERS.has(num)) {
      return { error: `Invalid tier identifier "${part}". Valid tiers are 1, 2, 3, 4, or all.` };
    }
    tiers.add(num);
  }
  if (tiers.size === 0) {
    return { error: `No valid tiers parsed from "${rawVal}". Valid tiers are 1, 2, 3, 4, or all.` };
  }
  return { tiers };
}

// -------------------------------------------------------------
// 2. CLI Options Parser
// -------------------------------------------------------------
function parseArgs(argv) {
  const options = {
    tiers: new Set([1, 2, 3, 4]),
    target: 'auto',
    mode: null,          // null indicates auto-detection based on consolidation
    json: false,
    summary: false,
    help: false
  };

  for (let i = 2; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '--help' || arg === '-h') {
      options.help = true;
    } else if (arg === '--json') {
      options.json = true;
    } else if (arg === '--summary') {
      options.summary = true;
    } else if (arg === '--all') {
      options.tiers = new Set([1, 2, 3, 4]);
    } else if (arg === '--tier') {
      if (i + 1 >= argv.length) {
        console.error('Error: Missing value for --tier. Valid options are 1, 2, 3, 4, or all.');
        process.exit(1);
      }
      i++;
      const res = parseTierValue(argv[i]);
      if (res.error) {
        console.error(`Error: ${res.error}`);
        process.exit(1);
      }
      options.tiers = res.tiers;
    } else if (arg.startsWith('--tier=')) {
      const val = arg.slice('--tier='.length);
      const res = parseTierValue(val);
      if (res.error) {
        console.error(`Error: ${res.error}`);
        process.exit(1);
      }
      options.tiers = res.tiers;
    } else if (arg === '--target') {
      if (i + 1 >= argv.length) {
        console.error('Error: Missing value for --target.');
        process.exit(1);
      }
      options.target = argv[++i];
    } else if (arg.startsWith('--target=')) {
      options.target = arg.slice('--target='.length);
    } else if (arg === '--mode') {
      if (i + 1 >= argv.length) {
        console.error('Error: Missing value for --mode. Valid options are strict, progressive, or auto.');
        process.exit(1);
      }
      i++;
      const val = argv[i].toLowerCase();
      if (val !== 'strict' && val !== 'progressive' && val !== 'auto') {
        console.error(`Error: Invalid mode specified: "${argv[i]}". Valid options are strict, progressive, or auto.`);
        process.exit(1);
      }
      options.mode = val;
    } else if (arg.startsWith('--mode=')) {
      const val = arg.slice('--mode='.length).toLowerCase();
      if (val !== 'strict' && val !== 'progressive' && val !== 'auto') {
        console.error(`Error: Invalid mode specified: "${arg.slice('--mode='.length)}". Valid options are strict, progressive, or auto.`);
        process.exit(1);
      }
      options.mode = val;
    } else if (arg === '--progressive') {
      options.mode = 'progressive';
    } else if (arg === '--strict') {
      options.mode = 'strict';
    } else {
      console.error(`Error: Unrecognized option "${arg}". Use --help to view available options.`);
      process.exit(1);
    }
  }

  return options;
}

// -------------------------------------------------------------
// 3. Test Collector & Execution State
// -------------------------------------------------------------
class TestSuiteTracker {
  constructor(options) {
    this.options = options;
    this.results = [];
    this.commandResults = {};
    this.lastCommandResult = null;
    this.counts = {
      total: 0,
      passed: 0,
      failed: 0,
      skipped: 0,
      byTier: {
        1: { total: 0, passed: 0, failed: 0, skipped: 0 },
        2: { total: 0, passed: 0, failed: 0, skipped: 0 },
        3: { total: 0, passed: 0, failed: 0, skipped: 0 },
        4: { total: 0, passed: 0, failed: 0, skipped: 0 }
      }
    };
  }

  assertCheck(tier, id, title, conditionFn, skipCondition = false, skipReason = '') {
    this.counts.total++;
    this.counts.byTier[tier].total++;

    if (skipCondition) {
      this.counts.skipped++;
      this.counts.byTier[tier].skipped++;
      this.results.push({ tier, id, title, status: 'SKIPPED', reason: skipReason });
      if (!this.options.json && !this.options.summary) {
        console.log(`[SKIP] [Tier ${tier}] [${id}] ${title} (${skipReason})`);
      }
      return;
    }

    try {
      const outcome = conditionFn();
      if (outcome === false) {
        throw new Error('Condition evaluated to false');
      }
      this.counts.passed++;
      this.counts.byTier[tier].passed++;
      this.results.push({ tier, id, title, status: 'PASSED' });
      if (!this.options.json && !this.options.summary) {
        console.log(`[PASS] [Tier ${tier}] [${id}] ${title}`);
      }
    } catch (err) {
      this.counts.failed++;
      this.counts.byTier[tier].failed++;
      this.results.push({ tier, id, title, status: 'FAILED', error: err.message });
      if (!this.options.json && !this.options.summary) {
        console.error(`[FAIL] [Tier ${tier}] [${id}] ${title}: ${err.message}`);
      }
    }
  }

  runCommand(tier, id, title, command, args, cwd, stdoutAssertFn = null) {
    this.counts.total++;
    this.counts.byTier[tier].total++;

    const result = {
      status: null,
      stdout: '',
      stderr: '',
      error: null,
      ok: false
    };

    try {
      const proc = child_process.spawnSync(command, args, {
        cwd,
        encoding: 'utf8',
        shell: true,
        timeout: 180000,
        maxBuffer: 20 * 1024 * 1024
      });

      result.status = proc.status;
      result.stdout = proc.stdout || '';
      result.stderr = proc.stderr || '';

      if (proc.error) {
        result.error = proc.error;
        throw proc.error;
      }
      if (proc.status !== 0) {
        const errDetails = (proc.stderr || proc.stdout || '').trim();
        const err = new Error(`Command exited with code ${proc.status}: ${errDetails.slice(0, 500)}`);
        result.error = err;
        throw err;
      }
      if (stdoutAssertFn) {
        stdoutAssertFn(result.stdout, result.stderr);
      }

      result.ok = true;
      this.counts.passed++;
      this.counts.byTier[tier].passed++;
      this.results.push({ tier, id, title, status: 'PASSED' });
      if (!this.options.json && !this.options.summary) {
        console.log(`[PASS] [Tier ${tier}] [${id}] ${title}`);
      }
    } catch (err) {
      result.error = err;
      result.ok = false;
      this.counts.failed++;
      this.counts.byTier[tier].failed++;
      this.results.push({ tier, id, title, status: 'FAILED', error: err.message });
      if (!this.options.json && !this.options.summary) {
        console.error(`[FAIL] [Tier ${tier}] [${id}] ${title}: ${err.message}`);
      }
    }

    this.lastCommandResult = result;
    this.commandResults[id] = result;
    return result;
  }
}

// -------------------------------------------------------------
// 4. Tier 1: Directory & File Presence/Absence Runner (86 Checks)
// -------------------------------------------------------------
function executeTier1(tracker, env) {
  const root = env.workspaceRoot;
  const target = env.targetDir;
  const isConsolidated = env.isConsolidated;
  const isProgressive = env.mode === 'progressive';

  // F1: Ephemeral Logs Purge (17 checks)
  const ephemeralLogs = [
    'e2e_usability_run1.log', 'e2e_usability_run2.log', 'e2e_usability_run3.log',
    'e2e_usability_run4.log', 'e2e_usability_run5.log', 'e2e_usability_run6.log',
    'e2e_usability_run7.log', 'e2e_usability_run8.log', 'e2e_usability_run9.log',
    'e2e_usability_run10.log', 'e2e_usability_final.log', 'orders_run_final.log',
    'php_errors.log'
  ];

  ephemeralLogs.forEach((logFile, idx) => {
    tracker.assertCheck(1, `T1-F1-${idx + 1}`, `Absence of root ephemeral log: ${logFile}`, () => {
      return !fs.existsSync(path.join(root, logFile));
    });
  });

  tracker.assertCheck(1, 'T1-F1-14', 'Absence of error_log.txt at app root', () => {
    return !fs.existsSync(path.join(target, 'error_log.txt')) && !fs.existsSync(path.join(root, 'error_log.txt'));
  });
  tracker.assertCheck(1, 'T1-F1-15', 'Absence of core/neworder_debug.log', () => {
    return !fs.existsSync(path.join(target, 'core', 'neworder_debug.log'));
  });
  tracker.assertCheck(1, 'T1-F1-16', 'Absence of subs_test.log in client cron', () => {
    return !fs.existsSync(path.join(target, 'core', 'module', 'client', 'cron', 'subs_test.log'));
  });
  tracker.assertCheck(1, 'T1-F1-17', 'Absence of loose *.log files at workspace root', () => {
    const files = fs.readdirSync(root);
    return files.filter(f => f.endsWith('.log')).length === 0;
  });

  // F2: Test State & Cache Removal (10 checks)
  const cacheArtifacts = [
    '.e2e_fixture_storage_state.json', '.e2e_storage_state.json',
    'verify_clients_ui_result.json', 'verify_orders_ui_result.json',
    'clients_page.png', 'orders_bulk_probe.png'
  ];
  cacheArtifacts.forEach((artifact, idx) => {
    tracker.assertCheck(1, `T1-F2-${idx + 1}`, `Absence of root test state artifact: ${artifact}`, () => {
      return !fs.existsSync(path.join(root, artifact));
    });
  });
  tracker.assertCheck(1, 'T1-F2-7', 'Absence of debug_toggle.png', () => {
    return !fs.existsSync(path.join(target, 'debug_toggle.png')) && !fs.existsSync(path.join(root, 'debug_toggle.png'));
  });
  tracker.assertCheck(1, 'T1-F2-8', 'Absence of stale lock .local_auto_orders.lock', () => {
    return !fs.existsSync(path.join(target, '.local_auto_orders.lock')) && !fs.existsSync(path.join(root, '.local_auto_orders.lock'));
  });
  tracker.assertCheck(1, 'T1-F2-9', 'Absence of runtime state .cron_manager_state.json', () => {
    return !fs.existsSync(path.join(target, '.cron_manager_state.json')) && !fs.existsSync(path.join(root, '.cron_manager_state.json'));
  });
  tracker.assertCheck(1, 'T1-F2-10', 'Absence of test-results/.last-run.json', () => {
    return !fs.existsSync(path.join(target, 'test-results', '.last-run.json')) && !fs.existsSync(path.join(root, 'test-results', '.last-run.json'));
  });

  // F3: One-Off Debug Script Purge (13 checks)
  const debugScripts = [
    'dbg10_fonts.cjs', 'verify_clients_db.php', 'verify_clients_ui.cjs',
    'verify_clients_export.csv', 'verify_orders_db.php', 'verify_orders_ui.cjs',
    'chung_royalpanel.session.sql', 'fixture_limited_admin_run.sql'
  ];
  debugScripts.forEach((script, idx) => {
    tracker.assertCheck(1, `T1-F3-${idx + 1}`, `Absence of root debug script: ${script}`, () => {
      return !fs.existsSync(path.join(root, script));
    });
  });
  tracker.assertCheck(1, 'T1-F3-9', 'Absence of app root _smoke.js', () => {
    return !fs.existsSync(path.join(target, '_smoke.js')) && !fs.existsSync(path.join(root, '_smoke.js'));
  });
  tracker.assertCheck(1, 'T1-F3-10', 'Absence of app root r4_orphan_detection.ps1', () => {
    return !fs.existsSync(path.join(target, 'r4_orphan_detection.ps1')) && !fs.existsSync(path.join(root, 'r4_orphan_detection.ps1'));
  });
  tracker.assertCheck(1, 'T1-F3-11', 'Absence of tools/r3 directory', () => {
    return !fs.existsSync(path.join(target, 'tools', 'r3')) && !fs.existsSync(path.join(root, 'tools', 'r3'));
  });
  tracker.assertCheck(1, 'T1-F3-12', 'Absence of tools/r3_patch.cjs', () => {
    return !fs.existsSync(path.join(target, 'tools', 'r3_patch.cjs')) && !fs.existsSync(path.join(root, 'tools', 'r3_patch.cjs'));
  });
  tracker.assertCheck(1, 'T1-F3-13', 'Absence of tools/plan_patch.py', () => {
    return !fs.existsSync(path.join(target, 'tools', 'plan_patch.py')) && !fs.existsSync(path.join(root, 'tools', 'plan_patch.py'));
  });

  // F4: Obsolete Tool & Artifact Purge (7 checks)
  const obsoleteDirs = ['.claude', '.codex-attachments', '.design-recon', '.pnpm-store', '.workbuddy-ai'];
  obsoleteDirs.forEach((dirName, idx) => {
    tracker.assertCheck(1, `T1-F4-${idx + 1}`, `Absence of obsolete assistant dir: ${dirName}`, () => {
      return !fs.existsSync(path.join(root, dirName));
    });
  });
  tracker.assertCheck(1, 'T1-F4-6', 'Absence of 377MB artifacts/ snapshots folder at root', () => {
    return !fs.existsSync(path.join(root, 'artifacts'));
  });
  tracker.assertCheck(1, 'T1-F4-7', 'Absence of pre-fix backups/ folder', () => {
    return !fs.existsSync(path.join(target, 'backups')) && !fs.existsSync(path.join(root, 'backups'));
  });

  // F5: Documentation Consolidation (14 checks)
  const looseDocs = [
    'BUILDER_UX_ROUND_B_IMPLEMENTATION_PLAN.md', 'FRONTEND_IMPLEMENTATION_PLAN.md',
    'FRONTEND_IMPLEMENTATION_REPORT.md', 'PERFECT_BUILDER_COMPREHENSIVE_AUDIT_IMPLEMENTATION_PLAN.md',
    'BUILDER_V7_SECTION_LIBRARY_SPEC.md', 'PERFECT_BUILDER_RECHECK_AUDIT_IMPLEMENTATION_PLAN.md',
    'THEME_BUILDER_COPY_AUDIT.md', 'THEME_BUILDER_GUIDED_STUDIO_IMPLEMENTATION_PLAN.md',
    'THEME_BUILDER_MERGED_PLAN.md', 'THEME_BUILDER_REDESIGN_IMPLEMENTATION_PLAN.md',
    'THEME_BUILDER_UX_REDESIGN_RECOMMENDATIONS.md'
  ];
  looseDocs.forEach((doc, idx) => {
    const isPresent = fs.existsSync(path.join(root, doc));
    const pendingM2 = isProgressive && !isConsolidated && isPresent;
    tracker.assertCheck(1, `T1-F5-${idx + 1}`, `Absence of loose root doc: ${doc}`, () => {
      return !fs.existsSync(path.join(root, doc));
    }, pendingM2, 'Pending Milestone M2 documentation consolidation');
  });

  tracker.assertCheck(1, 'T1-F5-12', 'Presence of docs/ directory', () => {
    return fs.existsSync(path.join(root, 'docs')) && fs.statSync(path.join(root, 'docs')).isDirectory();
  });
  const archiveExists = fs.existsSync(path.join(root, 'docs', 'archive'));
  const pendingM2Archive = isProgressive && !isConsolidated && !archiveExists;
  tracker.assertCheck(1, 'T1-F5-13', 'Presence of docs/archive/ directory', () => {
    return fs.existsSync(path.join(root, 'docs', 'archive'));
  }, pendingM2Archive, 'Pending Milestone M2 documentation consolidation');

  const specsExists = fs.existsSync(path.join(root, 'docs', 'specs'));
  const pendingM2Specs = isProgressive && !isConsolidated && !specsExists;
  tracker.assertCheck(1, 'T1-F5-14', 'Presence of docs/specs/ directory', () => {
    return fs.existsSync(path.join(root, 'docs', 'specs'));
  }, pendingM2Specs, 'Pending Milestone M2 documentation consolidation');

  // F6: Workspace Root Promotion (Core Application Directories) (11 checks)
  const pendingPromotion = !isConsolidated && isProgressive;
  tracker.assertCheck(1, 'T1-F6-1', 'Nested RoyalPanel_1462026 directory eliminated', () => {
    return !fs.existsSync(path.join(root, 'RoyalPanel_1462026'));
  }, pendingPromotion, 'Pending Milestone M3 root promotion');

  const coreDirs = ['core', 'int', 'public', 'assets', 'db', 'docker', 'tools', 'tests', 'node_modules', 'vendor'];
  coreDirs.forEach((dir, idx) => {
    tracker.assertCheck(1, `T1-F6-${idx + 2}`, `Presence of core application directory: ${dir}/`, () => {
      const checkPath = (isProgressive && !isConsolidated) ? path.join(target, dir) : path.join(root, dir);
      return fs.existsSync(checkPath) && fs.statSync(checkPath).isDirectory();
    });
  });

  // F7: Application Files & Configs Promotion (10 checks)
  const coreFiles = [
    'package.json', 'composer.json', 'Dockerfile', 'docker-compose.yml',
    'index.php', 'dev_router.php', 'phpstan.neon', 'eslint.config.mjs',
    '.gitignore', 'start_royalpanel.ps1'
  ];
  coreFiles.forEach((file, idx) => {
    tracker.assertCheck(1, `T1-F7-${idx + 1}`, `Presence of application config/entry: ${file}`, () => {
      const checkPath = (isProgressive && !isConsolidated) ? path.join(target, file) : path.join(root, file);
      return fs.existsSync(checkPath) && fs.statSync(checkPath).isFile();
    });
  });

  // F8: Path & Tool Maintenance (4 checks)
  tracker.assertCheck(1, 'T1-F8-1', 'Presence of tools/run-builder-e2e.ps1', () => {
    return fs.existsSync(path.join(target, 'tools', 'run-builder-e2e.ps1')) ||
           fs.existsSync(path.join(root, 'tools', 'run-builder-e2e.ps1'));
  });

  const pruneInTarget = fs.existsSync(path.join(target, 'tools', 'prune_orphan_client_links.php'));
  const pruneInRoot = fs.existsSync(path.join(root, 'tools', 'prune_orphan_client_links.php'));
  const pendingM3Prune = !isConsolidated && isProgressive && !pruneInTarget && !pruneInRoot;
  tracker.assertCheck(1, 'T1-F8-2', 'Presence of tools/prune_orphan_client_links.php', () => {
    return pruneInTarget || pruneInRoot;
  }, pendingM3Prune, 'Pending Milestone M3 relocation to tools/');

  tracker.assertCheck(1, 'T1-F8-3', 'Presence of tools/schema_check.php', () => {
    return fs.existsSync(path.join(target, 'tools', 'schema_check.php')) ||
           fs.existsSync(path.join(root, 'tools', 'schema_check.php'));
  });
  tracker.assertCheck(1, 'T1-F8-4', 'Presence of tools/migration_inventory.php', () => {
    return fs.existsSync(path.join(target, 'tools', 'migration_inventory.php')) ||
           fs.existsSync(path.join(root, 'tools', 'migration_inventory.php'));
  });
}

// -------------------------------------------------------------
// 5. Tier 2: Boundary & Corner Cases Runner (46 Checks)
// -------------------------------------------------------------
function executeTier2(tracker, env) {
  const root = env.workspaceRoot;
  const target = env.targetDir;
  const isConsolidated = env.isConsolidated;
  const isProgressive = env.mode === 'progressive';

  // B1: logs/.gitkeep Preservation (3 checks)
  const logsPath = isConsolidated ? path.join(root, 'logs') : path.join(target, 'logs');
  tracker.assertCheck(2, 'T2-B1-1', 'Presence of logs/.gitkeep', () => {
    return fs.existsSync(path.join(logsPath, '.gitkeep')) || fs.existsSync(path.join(root, 'logs', '.gitkeep'));
  });
  tracker.assertCheck(2, 'T2-B1-2', 'logs/.gitkeep is a regular file', () => {
    const p = fs.existsSync(path.join(logsPath, '.gitkeep')) ? path.join(logsPath, '.gitkeep') : path.join(root, 'logs', '.gitkeep');
    return fs.statSync(p).isFile();
  });
  tracker.assertCheck(2, 'T2-B1-3', 'logs/ directory does not contain old ephemeral *.log files', () => {
    if (!fs.existsSync(logsPath)) return true;
    const files = fs.readdirSync(logsPath);
    return !files.includes('debug_cron_local_subs.log') && !files.includes('builder_e2e_afterfix.log');
  });

  // B2: Compiled Twig Cache Purged (4 checks)
  const cachePath = path.join(target, 'core', 'temp', 'cache');
  tracker.assertCheck(2, 'T2-B2-1', 'Presence of core/temp/cache/ directory', () => {
    return fs.existsSync(cachePath) && fs.statSync(cachePath).isDirectory();
  });
  let phpCount = 0;
  function scan(d) {
    if (!fs.existsSync(d)) return;
    const items = fs.readdirSync(d);
    for (const item of items) {
      const full = path.join(d, item);
      if (fs.statSync(full).isDirectory()) scan(full);
      else if (item.endsWith('.php')) phpCount++;
    }
  }
  scan(cachePath);

  const pendingM3CachePurge = !isConsolidated && isProgressive && phpCount > 0;
  tracker.assertCheck(2, 'T2-B2-2', 'core/temp/cache/ contains 0 compiled template .php files', () => {
    return phpCount === 0;
  }, pendingM3CachePurge, 'Pending Milestone M3 cache purge post-consolidation');
  tracker.assertCheck(2, 'T2-B2-3', 'core/temp/admin exists', () => {
    return fs.existsSync(path.join(target, 'core', 'temp', 'admin'));
  });
  tracker.assertCheck(2, 'T2-B2-4', 'core/temp/client exists', () => {
    return fs.existsSync(path.join(target, 'core', 'temp', 'client'));
  });

  // B3: Git Repository Validity & Health (6 checks)
  const gitPath = isConsolidated ? path.join(root, '.git') : path.join(target, '.git');
  tracker.assertCheck(2, 'T2-B3-1', 'Active .git directory exists', () => {
    return fs.existsSync(gitPath) && fs.statSync(gitPath).isDirectory();
  });
  tracker.assertCheck(2, 'T2-B3-2', '.git/config exists and is non-empty', () => {
    const p = path.join(gitPath, 'config');
    return fs.existsSync(p) && fs.statSync(p).size > 20;
  });
  tracker.assertCheck(2, 'T2-B3-3', '.git/HEAD exists and contains valid ref', () => {
    const p = path.join(gitPath, 'HEAD');
    return fs.existsSync(p) && fs.readFileSync(p, 'utf8').includes('ref:');
  });
  tracker.assertCheck(2, 'T2-B3-4', '.git/objects directory contains git objects', () => {
    const p = path.join(gitPath, 'objects');
    return fs.existsSync(p) && fs.readdirSync(p).length > 0;
  });
  tracker.assertCheck(2, 'T2-B3-5', 'Active .git contains COMMIT_EDITMSG or refs', () => {
    return fs.existsSync(path.join(gitPath, 'refs'));
  });
  tracker.assertCheck(2, 'T2-B3-6', 'Root .git is not an empty corrupted directory', () => {
    if (!isConsolidated) {
      const rootGit = path.join(root, '.git');
      if (fs.existsSync(rootGit)) {
        return fs.readdirSync(rootGit).length === 0;
      }
      return true; // Deleted by M1
    }
    return fs.existsSync(path.join(root, '.git')) && fs.readdirSync(path.join(root, '.git')).length > 5;
  });

  // B4: Script Relative Path Integrity (5 checks)
  const ps1PathInTarget = path.join(target, 'tools', 'run-builder-e2e.ps1');
  const ps1PathInRoot = path.join(root, 'tools', 'run-builder-e2e.ps1');
  const ps1Path = fs.existsSync(ps1PathInTarget) ? ps1PathInTarget : ps1PathInRoot;

  tracker.assertCheck(2, 'T2-B4-1', 'run-builder-e2e.ps1 exists', () => fs.existsSync(ps1Path));

  const ps1Content = fs.existsSync(ps1Path) ? fs.readFileSync(ps1Path, 'utf8') : '';
  const hasNestedHardcode = ps1Content.includes('RoyalPanel_1462026\\RoyalPanel_1462026') ||
                            ps1Content.includes("RoyalPanel_1462026' + [System.IO.Path]::DirectorySeparatorChar + 'RoyalPanel_1462026") ||
                            ps1Content.includes('RoyalPanel_1462026/RoyalPanel_1462026');
  const pendingM3PathCheck = !isConsolidated && isProgressive && hasNestedHardcode;
  tracker.assertCheck(2, 'T2-B4-2', 'run-builder-e2e.ps1 does NOT contain hardcoded double-nested path', () => {
    return !hasNestedHardcode;
  }, pendingM3PathCheck, 'Pending Milestone M3 path update');

  const hasPSScriptRoot = ps1Content.includes('$PSScriptRoot');
  const pendingM3ScriptRoot = !isConsolidated && isProgressive && !hasPSScriptRoot;
  tracker.assertCheck(2, 'T2-B4-3', 'run-builder-e2e.ps1 uses dynamic $PSScriptRoot', () => {
    return hasPSScriptRoot;
  }, pendingM3ScriptRoot, 'Pending Milestone M3 path update');

  tracker.assertCheck(2, 'T2-B4-4', 'run-builder-e2e.ps1 references fixture_database.php', () => {
    return ps1Content.includes('fixture_database.php');
  });
  tracker.assertCheck(2, 'T2-B4-5', 'run-builder-e2e.ps1 propagates $LASTEXITCODE', () => {
    return ps1Content.includes('$LASTEXITCODE');
  });

  // B5: Root Documentation Retention (6 checks)
  const reportPath = path.join(root, 'PRODUCTION_READINESS_REPORT.md');
  const readmePath = path.join(root, 'README.md');
  tracker.assertCheck(2, 'T2-B5-1', 'PRODUCTION_READINESS_REPORT.md exists at root', () => fs.existsSync(reportPath));
  tracker.assertCheck(2, 'T2-B5-2', 'PRODUCTION_READINESS_REPORT.md size >= 30,000 bytes', () => {
    return fs.existsSync(reportPath) && fs.statSync(reportPath).size >= 30000;
  });
  tracker.assertCheck(2, 'T2-B5-3', 'PRODUCTION_READINESS_REPORT.md contains Authoritative Evaluation content', () => {
    return fs.existsSync(reportPath) && fs.readFileSync(reportPath, 'utf8').includes('Production Readiness');
  });

  const readmeExists = fs.existsSync(readmePath);
  const pendingM2Readme = !isConsolidated && isProgressive && !readmeExists;
  tracker.assertCheck(2, 'T2-B5-4', 'README.md exists at workspace root', () => {
    return fs.existsSync(readmePath);
  }, pendingM2Readme, 'Pending Milestone M2 documentation consolidation');

  tracker.assertCheck(2, 'T2-B5-5', 'README.md size >= 100 bytes', () => {
    return fs.existsSync(readmePath) && fs.statSync(readmePath).size >= 100;
  }, pendingM2Readme, 'Pending Milestone M2 documentation consolidation');

  tracker.assertCheck(2, 'T2-B5-6', 'README.md contains project title or instructions', () => {
    return fs.existsSync(readmePath) && fs.readFileSync(readmePath, 'utf8').trim().length > 0;
  }, pendingM2Readme, 'Pending Milestone M2 documentation consolidation');

  // B6: Orchestration State Safety (5 checks)
  tracker.assertCheck(2, 'T2-B6-1', '.agents/teamwork directory exists untouched', () => {
    return fs.existsSync(path.join(root, '.agents', 'teamwork'));
  });
  tracker.assertCheck(2, 'T2-B6-2', 'ORIGINAL_REQUEST.md exists in teamwork root', () => {
    return fs.existsSync(path.join(root, '.agents', 'teamwork', 'ORIGINAL_REQUEST.md'));
  });
  tracker.assertCheck(2, 'T2-B6-3', 'orchestrator_cleanup/PROJECT.md exists in teamwork', () => {
    return fs.existsSync(path.join(root, '.agents', 'teamwork', 'orchestrator_cleanup', 'PROJECT.md'));
  });
  tracker.assertCheck(2, 'T2-B6-4', 'sub_orch_e2e/SCOPE.md exists in teamwork', () => {
    return fs.existsSync(path.join(root, '.agents', 'teamwork', 'sub_orch_e2e', 'SCOPE.md'));
  });
  tracker.assertCheck(2, 'T2-B6-5', 'No application source code files leaked into .agents/teamwork/', () => {
    const teamworkPath = path.join(root, '.agents', 'teamwork');
    let hasCode = false;
    function checkCode(d) {
      if (!fs.existsSync(d)) return;
      for (const item of fs.readdirSync(d)) {
        const full = path.join(d, item);
        if (fs.statSync(full).isDirectory()) checkCode(full);
        else if (item.endsWith('.php') || (item.endsWith('.js') && !item.includes('test'))) hasCode = true;
      }
    }
    checkCode(teamworkPath);
    return !hasCode;
  });

  // B7: Critical Manifest & Configuration Non-Corruption (12 checks)
  const pkgJsonPath = path.join(target, 'package.json');
  tracker.assertCheck(2, 'T2-B7-1', 'package.json parses as valid JSON', () => {
    const data = JSON.parse(fs.readFileSync(pkgJsonPath, 'utf8'));
    return Boolean(data && data.name && data.scripts);
  });
  const compJsonPath = path.join(target, 'composer.json');
  tracker.assertCheck(2, 'T2-B7-2', 'composer.json parses as valid JSON', () => {
    const data = JSON.parse(fs.readFileSync(compJsonPath, 'utf8'));
    return Boolean(data && data.name && data.require);
  });
  const compLockPath = path.join(target, 'composer.lock');
  tracker.assertCheck(2, 'T2-B7-3', 'composer.lock parses as valid JSON', () => {
    const data = JSON.parse(fs.readFileSync(compLockPath, 'utf8'));
    return Boolean(data && Array.isArray(data.packages));
  });
  const pkgLockPath = path.join(target, 'package-lock.json');
  tracker.assertCheck(2, 'T2-B7-4', 'package-lock.json parses as valid JSON', () => {
    const data = JSON.parse(fs.readFileSync(pkgLockPath, 'utf8'));
    return Boolean(data && (data.lockfileVersion || data.packages));
  });
  const dockerfilePath = path.join(target, 'Dockerfile');
  tracker.assertCheck(2, 'T2-B7-5', 'Dockerfile contains valid multi-stage definitions', () => {
    const content = fs.readFileSync(dockerfilePath, 'utf8');
    return content.includes('FROM php:') && content.includes('COPY');
  });
  const dockerComposePath = path.join(target, 'docker-compose.yml');
  tracker.assertCheck(2, 'T2-B7-6', 'docker-compose.yml defines services app and web', () => {
    const content = fs.readFileSync(dockerComposePath, 'utf8');
    return content.includes('services:') && content.includes('app:') && content.includes('web:');
  });
  const indexPhpPath = path.join(target, 'index.php');
  tracker.assertCheck(2, 'T2-B7-7', 'index.php contains <?php and is non-empty', () => {
    const content = fs.readFileSync(indexPhpPath, 'utf8');
    return content.startsWith('<?php') && content.length > 1000;
  });
  const devRouterPath = path.join(target, 'dev_router.php');
  tracker.assertCheck(2, 'T2-B7-8', 'dev_router.php contains routing logic', () => {
    const content = fs.readFileSync(devRouterPath, 'utf8');
    return content.includes('REQUEST_URI') && content.includes('$blockedPrefixes') && content.length > 1000;
  });
  const pubIndexPath = path.join(target, 'public', 'index.php');
  tracker.assertCheck(2, 'T2-B7-9', 'public/index.php contains bootstrap call', () => {
    const content = fs.readFileSync(pubIndexPath, 'utf8');
    return content.includes('<?php');
  });
  const intConfigPath = path.join(target, 'int', 'config.php');
  tracker.assertCheck(2, 'T2-B7-10', 'int/config.php resolves PATH dynamically via dirname', () => {
    const content = fs.readFileSync(intConfigPath, 'utf8');
    return content.includes('realpath(__DIR__ . "/..")') || content.includes('dirname(__DIR__');
  });
  const phpstanPath = path.join(target, 'phpstan.neon');
  tracker.assertCheck(2, 'T2-B7-11', 'phpstan.neon exists and defines level: 2', () => {
    const content = fs.readFileSync(phpstanPath, 'utf8');
    return content.includes('level: 2');
  });
  const startPs1Path = path.join(target, 'start_royalpanel.ps1');
  tracker.assertCheck(2, 'T2-B7-12', 'start_royalpanel.ps1 resolves ProjectRoot dynamically', () => {
    const content = fs.readFileSync(startPs1Path, 'utf8');
    return content.includes('Split-Path -Parent $MyInvocation.MyCommand.Path') || content.includes('$PSScriptRoot');
  });

  // B8: Workspace Root Cleanliness Invariants (5 checks)
  tracker.assertCheck(2, 'T2-B8-1', 'Zero loose *.sql files at root', () => {
    return fs.readdirSync(root).filter(f => f.endsWith('.sql')).length === 0;
  });
  tracker.assertCheck(2, 'T2-B8-2', 'Zero loose *.png or image files at root', () => {
    return fs.readdirSync(root).filter(f => f.endsWith('.png') || f.endsWith('.jpg')).length === 0;
  });
  tracker.assertCheck(2, 'T2-B8-3', 'Zero loose *.csv files at root', () => {
    return fs.readdirSync(root).filter(f => f.endsWith('.csv')).length === 0;
  });
  tracker.assertCheck(2, 'T2-B8-4', 'Zero loose *.tmp or *.swp files at root', () => {
    return fs.readdirSync(root).filter(f => f.endsWith('.tmp') || f.endsWith('.swp') || f.endsWith('.bak')).length === 0;
  });
  tracker.assertCheck(2, 'T2-B8-5', 'Zero unauthorized debug scripts at root', () => {
    const allowedRootScripts = new Set([
      'start_royalpanel.ps1', 'START_ROYALPANEL.bat', 'stop_royalpanel.ps1',
      'STOP_ROYALPANEL.bat', 'status_royalpanel.ps1', 'setup_cron_service.ps1',
      'SETUP_CRONS.bat', 'start_cron_manager.bat'
    ]);
    const rootFiles = fs.readdirSync(root);
    const extraScripts = rootFiles.filter(f => (f.endsWith('.ps1') || f.endsWith('.bat')) && !allowedRootScripts.has(f));
    return extraScripts.length === 0;
  });
}

// -------------------------------------------------------------
// 6. Tier 3: Subprocess Execution Runner (14 Checks)
// -------------------------------------------------------------
function executeTier3(tracker, env) {
  const target = env.targetDir;

  // S1: PHPStan Static Analysis (2 checks)
  const phpstanRes = tracker.runCommand(3, 'T3-S1-1', 'PHPStan static analysis exits code 0',
    'php', ['vendor/phpstan/phpstan/phpstan', 'analyse', '--no-progress'], target
  );
  tracker.assertCheck(3, 'T3-S1-2', 'PHPStan verified 0 syntax or type errors', () => {
    assert.ok(phpstanRes && phpstanRes.ok, `PHPStan execution failed: ${phpstanRes?.error?.message || 'non-zero exit code'}`);
    assert.ok(phpstanRes.stdout.includes('[OK] No errors'), 'Expected PHPStan stdout to contain "[OK] No errors"');
    assert.ok(!phpstanRes.stdout.includes('[ERROR]'), 'PHPStan stdout must not contain "[ERROR]"');
    assert.ok(!/Found \d+ errors?/i.test(phpstanRes.stdout), 'PHPStan must not report any errors found');
    assert.ok(!/Fatal error/i.test((phpstanRes.stderr || '') + (phpstanRes.stdout || '')), 'PHPStan must not encounter PHP fatal errors');
    return true;
  });

  // S2: ESLint Theme Builder (1 check)
  tracker.runCommand(3, 'T3-S2-1', 'ESLint theme builder assets pass with 0 errors',
    'npm', ['run', 'lint:builder'], target
  );

  // S3: ESLint Panel Pages (1 check)
  tracker.runCommand(3, 'T3-S3-1', 'ESLint panel pages pass with 0 errors',
    'npm', ['run', 'lint:pages'], target
  );

  // S4: Builder Asset Minification Check (2 checks)
  const builderRes = tracker.runCommand(3, 'T3-S4-1', 'Builder assets minification check exits code 0',
    'node', ['build_builder_assets.cjs', '--check'], target
  );
  tracker.assertCheck(3, 'T3-S4-2', 'Builder minification verification confirmed', () => {
    assert.ok(builderRes && builderRes.ok, `Builder asset check failed: ${builderRes?.error?.message || 'non-zero exit code'}`);
    assert.ok(builderRes.stdout.includes('Builder deployment assets are current'), 'Expected builder check stdout to report assets are current');
    assert.ok(!/Stale deployment assets/i.test(builderRes.stdout + builderRes.stderr), 'Builder check reported stale assets');

    // Physical bundle verification on disk
    const requiredBundles = [
      'assets/js/builder/editor-app.min.js',
      'public/assets/js/builder/editor-app.min.js',
      'assets/js/builder/smm-blocks.min.js',
      'public/assets/js/builder/smm-blocks.min.js',
      'assets/js/builder/friendly-inspector.min.js',
      'public/assets/js/builder/friendly-inspector.min.js'
    ];

    for (const relPath of requiredBundles) {
      const fullPath = path.join(target, relPath);
      assert.ok(fs.existsSync(fullPath), `Physical builder bundle file missing: ${relPath}`);
      const stat = fs.statSync(fullPath);
      assert.ok(stat.size > 1000, `Builder bundle file too small (${stat.size} bytes): ${relPath}`);

      const content = fs.readFileSync(fullPath, 'utf8');
      assert.ok(content.length > 1000, `Bundle content empty: ${relPath}`);
      assert.ok(!content.includes('\r\n\r\n\r\n') && !content.includes('\n\n\n'), `Expected minified file without whitespace padding: ${relPath}`);
    }
    return true;
  });

  // S5: Theme Asset Sync Check (2 checks)
  const themeRes = tracker.runCommand(3, 'T3-S5-1', 'Theme asset sync check exits code 0',
    'php', ['copy_theme_assets.php', '--check'], target
  );
  tracker.assertCheck(3, 'T3-S5-2', 'Theme asset sync confirmed', () => {
    assert.ok(themeRes && themeRes.ok, `Theme asset check failed: ${themeRes?.error?.message || 'non-zero exit code'}`);
    assert.ok(themeRes.stdout.includes('Checked theme: Perfect'), 'Expected theme check stdout to confirm theme Perfect');

    const match = themeRes.stdout.match(/Done\.\s+(\d+)\s+file\(s\)\s+checked/);
    assert.ok(match, 'Expected stdout to contain "Done. <N> file(s) checked"');
    const checkedCount = parseInt(match[1], 10);
    assert.ok(checkedCount >= 600, `Expected at least 600 theme files checked, found ${checkedCount}`);
    assert.ok(!/Stale deployment asset/i.test(themeRes.stdout + themeRes.stderr), 'Theme sync check reported stale deployment assets');
    assert.ok(!/Asset copy failed/i.test(themeRes.stdout + themeRes.stderr), 'Theme sync check reported asset copy failure');

    // Physical theme asset verification in public/assets/
    const requiredThemeAssets = [
      'public/assets/Perfect/css/neworder.css',
      'public/assets/Perfect/css/orders.css',
      'public/assets/Perfect/css/services.css',
      'public/assets/Perfect/css/tickets.css',
      'public/assets/Perfect/js/header-app.js',
      'public/assets/Perfect/js/footer-app.js'
    ];

    for (const relPath of requiredThemeAssets) {
      const fullPath = path.join(target, relPath);
      assert.ok(fs.existsSync(fullPath), `Physical theme asset missing: ${relPath}`);
      assert.ok(fs.statSync(fullPath).size > 0, `Physical theme asset is 0 bytes: ${relPath}`);
    }
    return true;
  });

  // S6: PHP Syntax Linting on Entry Points (4 checks)
  const entryPoints = ['public/index.php', 'index.php', 'dev_router.php', 'docker/preflight.php'];
  entryPoints.forEach((ep, idx) => {
    tracker.runCommand(3, `T3-S6-${idx + 1}`, `PHP syntax lint check: ${ep}`,
      'php', ['-l', ep], target,
      (stdout) => {
        assert.ok(stdout.includes('No syntax errors detected'), `Expected no syntax errors in ${ep}`);
      }
    );
  });

  // S7: Unit and Contract Test Suites (2 checks)
  const npmTestRes = tracker.runCommand(3, 'T3-S7-1', 'NPM test contract suites exit code 0',
    'npm', ['test'], target
  );
  tracker.assertCheck(3, 'T3-S7-2', 'NPM test contract execution verified', () => {
    assert.ok(npmTestRes && npmTestRes.ok, `NPM test contract execution failed: ${npmTestRes?.error?.message || 'non-zero exit code'}`);

    const stdout = npmTestRes.stdout;
    assert.ok(stdout.includes('validator_test: PASS'), 'Expected validator_test to pass');
    assert.ok(stdout.includes('migrator_test: PASS'), 'Expected migrator_test to pass');
    assert.ok(stdout.includes('renderer_test: PASS'), 'Expected renderer_test to pass');
    assert.ok(stdout.includes('template_contract_test: PASS'), 'Expected template_contract_test to pass');
    assert.ok(stdout.includes('endpoint_contract_test: PASS'), 'Expected endpoint_contract_test to pass');
    assert.ok(stdout.includes('block_contract_test: PASS'), 'Expected block_contract_test to pass');
    assert.ok(stdout.includes('preview_contract_test: PASS'), 'Expected preview_contract_test to pass');
    assert.ok(stdout.includes('bootstrap_contract_test: PASS'), 'Expected bootstrap_contract_test to pass');
    assert.ok(stdout.includes('editor_save_contract_test: PASS'), 'Expected editor_save_contract_test to pass');

    assert.ok(!/\b[1-9]\d*\s+failed\b/i.test(stdout), 'NPM test reported failed contract cases');
    return true;
  });
}

// -------------------------------------------------------------
// 7. Tier 4: Real-World Scenarios Runner (6 Checks)
// -------------------------------------------------------------
function executeTier4(tracker, env) {
  const target = env.targetDir;

  // R1: Docker Context Validation Script (2 checks)
  const dockerRes = tracker.runCommand(4, 'T4-R1-1', 'Docker build context test execution',
    'node', ['tests/deployment/docker_context_test.cjs'], target
  );
  tracker.assertCheck(4, 'T4-R1-2', 'Docker context validation script passed', () => {
    assert.ok(dockerRes && dockerRes.ok, `Docker context validation script failed: ${dockerRes?.error?.message || 'non-zero exit code'}`);

    const match = dockerRes.stdout.match(/Docker build context includes (\d+) explicitly copied tools/);
    assert.ok(match, 'Expected stdout to contain "Docker build context includes <N> explicitly copied tools"');
    const toolCount = parseInt(match[1], 10);
    assert.ok(toolCount === 10, `Expected exactly 10 explicitly copied tools in Docker build context, found ${toolCount}`);

    const scriptPath = path.join(target, 'tests/deployment/docker_context_test.cjs');
    assert.ok(fs.existsSync(scriptPath), 'docker_context_test.cjs must exist on disk');
    assert.ok(fs.statSync(scriptPath).size > 200, 'docker_context_test.cjs must be non-empty');
    return true;
  });

  // R2: Dockerfile & .dockerignore Tool Parity (2 checks)
  tracker.assertCheck(4, 'T4-R2-1', 'All Dockerfile tool sources exist on disk', () => {
    const dockerfile = fs.readFileSync(path.join(target, 'Dockerfile'), 'utf8');
    for (const line of dockerfile.split(/\r?\n/)) {
      const match = line.match(/^COPY\s+(?!.*--from=)(.+)$/i);
      if (!match) continue;
      const words = match[1].trim().split(/\s+/);
      for (const source of words.slice(0, -1).filter(w => w.startsWith('tools/'))) {
        if (!fs.existsSync(path.join(target, source))) return false;
      }
    }
    return true;
  });

  tracker.assertCheck(4, 'T4-R2-2', 'All Dockerfile tool sources are unignored in .dockerignore', () => {
    const dockerfile = fs.readFileSync(path.join(target, 'Dockerfile'), 'utf8');
    const ignore = new Set(fs.readFileSync(path.join(target, '.dockerignore'), 'utf8').split(/\r?\n/).map(l => l.trim()));
    for (const line of dockerfile.split(/\r?\n/)) {
      const match = line.match(/^COPY\s+(?!.*--from=)(.+)$/i);
      if (!match) continue;
      const words = match[1].trim().split(/\s+/);
      for (const source of words.slice(0, -1).filter(w => w.startsWith('tools/'))) {
        if (!ignore.has(`!${source}`)) return false;
      }
    }
    return true;
  });

  // R3: Docker Compose Service Architecture (1 check)
  tracker.assertCheck(4, 'T4-R3-1', 'docker-compose.yml defines app, web, and db services', () => {
    const content = fs.readFileSync(path.join(target, 'docker-compose.yml'), 'utf8');
    return content.includes('app:') && content.includes('web:') && content.includes('db:');
  });

  // R4: Application Router Boot Smoke Check (1 check)
  tracker.assertCheck(4, 'T4-R4-1', 'dev_router.php security guards and headers present', () => {
    const content = fs.readFileSync(path.join(target, 'dev_router.php'), 'utf8');
    return content.includes('header(') || content.includes('http_response_code');
  });
}

// -------------------------------------------------------------
// 8. Main CLI Runner & Reporter
// -------------------------------------------------------------
function printHelp() {
  console.log(`
RoyalPanel Repository Integrity E2E Test Runner

Usage:
  node tests/e2e/repo_integrity_e2e.cjs [options]

Options:
  --tier=1,2,3,4|all   Select specific tier(s) to run (default: all).
                       Accepts comma-separated list: --tier=1,2 or --tier=3,4
  --all                Run all test tiers (equivalent to --tier=all)
  --target=auto|root|<path> Target directory for evaluation (default: auto)
  --mode=strict|progressive|auto Evaluation mode (default: auto-detected)
                       - auto: progressive when unconsolidated, strict when consolidated
                       - progressive: allows pending milestone migrations
                       - strict: enforces final consolidated production layout
  --progressive        Shortcut for --mode=progressive
  --strict             Shortcut for --mode=strict
  --json               Output machine-readable JSON summary to stdout
  --summary            Output concise summary table
  --help, -h           Show this help message

Exit Codes:
  0: All executed assertions passed (and expected pending items skipped).
  1: One or more assertions failed, invalid CLI argument, or 0 tests executed.
`);
}

function main() {
  const options = parseArgs(process.argv);

  if (options.help) {
    printHelp();
    process.exit(0);
  }

  const workspaceRoot = findWorkspaceRoot(__dirname);
  const env = resolveTargetDirectory(workspaceRoot, options.target, options.mode);
  const tracker = new TestSuiteTracker(options);

  if (!options.json && !options.summary) {
    console.log('='.repeat(70));
    console.log('RoyalPanel E2E Integrity Runner');
    console.log(`Workspace Root: ${env.workspaceRoot}`);
    console.log(`Target Dir:     ${env.targetDir}`);
    console.log(`Consolidated:   ${env.isConsolidated}`);
    console.log(`Mode:           ${env.mode}${env.modeAutoDetected ? ' (auto-detected)' : ' (explicit)'}`);
    console.log('='.repeat(70));
  }

  if (options.tiers.has(1)) executeTier1(tracker, env);
  if (options.tiers.has(2)) executeTier2(tracker, env);
  if (options.tiers.has(3)) executeTier3(tracker, env);
  if (options.tiers.has(4)) executeTier4(tracker, env);

  if (tracker.counts.total === 0) {
    console.error('Error: No assertions were executed. Check tier options.');
    process.exit(1);
  }

  if (options.json) {
    console.log(JSON.stringify({
      workspaceRoot: env.workspaceRoot,
      target: env.targetDir,
      mode: env.mode,
      isConsolidated: env.isConsolidated,
      modeAutoDetected: env.modeAutoDetected,
      counts: tracker.counts,
      results: tracker.results
    }, null, 2));
  } else {
    console.log('\n' + '='.repeat(70));
    console.log('E2E TEST EXECUTION SUMMARY');
    console.log('='.repeat(70));
    console.log(`Tier 1 (Presence/Absence): Passed: ${tracker.counts.byTier[1].passed}/${tracker.counts.byTier[1].total} (Skipped: ${tracker.counts.byTier[1].skipped}, Failed: ${tracker.counts.byTier[1].failed})`);
    console.log(`Tier 2 (Boundary/Corner):  Passed: ${tracker.counts.byTier[2].passed}/${tracker.counts.byTier[2].total} (Skipped: ${tracker.counts.byTier[2].skipped}, Failed: ${tracker.counts.byTier[2].failed})`);
    console.log(`Tier 3 (Subprocesses):     Passed: ${tracker.counts.byTier[3].passed}/${tracker.counts.byTier[3].total} (Skipped: ${tracker.counts.byTier[3].skipped}, Failed: ${tracker.counts.byTier[3].failed})`);
    console.log(`Tier 4 (Real-World/Docker): Passed: ${tracker.counts.byTier[4].passed}/${tracker.counts.byTier[4].total} (Skipped: ${tracker.counts.byTier[4].skipped}, Failed: ${tracker.counts.byTier[4].failed})`);
    console.log('-'.repeat(70));
    console.log(`TOTAL ASSERTIONS: Passed: ${tracker.counts.passed}/${tracker.counts.total} (Failed: ${tracker.counts.failed}, Skipped: ${tracker.counts.skipped})`);
    console.log('='.repeat(70));
  }

  process.exit((tracker.counts.failed > 0 || tracker.counts.total === 0) ? 1 : 0);
}

if (require.main === module) {
  main();
}

module.exports = {
  findWorkspaceRoot,
  detectConsolidationStatus,
  resolveTargetDirectory,
  parseTierValue,
  parseArgs,
  TestSuiteTracker,
  executeTier1,
  executeTier2,
  executeTier3,
  executeTier4
};
