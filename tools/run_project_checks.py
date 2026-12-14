"""Run legacy checks against a disposable snapshot of the organized checkout."""
import argparse
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess
import sys
import tempfile

REPO = Path(__file__).resolve().parent.parent
APP = (REPO / 'RoyalPanel_1462026') if (REPO / 'RoyalPanel_1462026' / 'core' / 'lib' / 'install.php').is_file() else REPO
SKIP_NODE_MODULES = False


def ignore_runtime(directory, entries):
    ignored = {'.git', '.env', 'logs', 'private', 'uploads', 'artifacts', '__pycache__', '.cron_locks', '.cron_manager_state.json', 'bank_payments', '.adspower_rate_limit.json', '.telegram_rate_limit.json', '.tiktok_rate_limit.json', '.youtube_rate_limit.json', 'scraper_output.json'}
    # .claude/ holds local agent state and worktrees (whole other checkouts).
    if Path(directory).resolve() == REPO.resolve(): ignored.add('.claude')
    if Path(directory).resolve() == APP.resolve(): ignored.update(('images', 'img', '.local_auto_orders.lock'))
    if SKIP_NODE_MODULES: ignored.add('node_modules')
    for name in entries:
        candidate = Path(directory) / name
        try:
            info = candidate.lstat()
            is_link = candidate.is_symlink() or bool(getattr(info, 'st_file_attributes', 0) & getattr(stat, 'FILE_ATTRIBUTE_REPARSE_POINT', 0))
            if is_link:
                target = candidate.resolve()
                if not target.is_relative_to(REPO.resolve()) or any(part.lower() in {'private', 'uploads', 'logs', 'bank_payments'} for part in target.parts):
                    ignored.add(name)
        except OSError:
            ignored.add(name)
    return [name for name in entries if name in ignored or name.startswith('.env.') or name.endswith(('.log', '.session', '.session.sql'))]


def copy_project_file(source, destination):
    # npm creates relative symlinks on Unix. Copying the executable itself
    # breaks imports such as ESLint's require('../package.json').
    path = Path(source)
    if os.name != 'nt' and path.parent.name == '.bin' and path.is_symlink():
        modules = path.parent.parent
        target = path.resolve(strict=True)
        if modules.name == 'node_modules' and target.is_relative_to(modules.resolve()):
            Path(destination).symlink_to(os.path.relpath(target, path.parent))
            return destination
    return shutil.copy2(source, destination)


def preserve_evidence(stage):
    artifacts = stage / 'artifacts'
    if not artifacts.exists(): return None
    if not artifacts.is_dir() or artifacts.is_symlink() or artifacts.resolve().parent != stage.resolve():
        raise RuntimeError('Invalid snapshot artifacts directory')
    evidence = Path(tempfile.mkdtemp(prefix='royalpanel-evidence-')).resolve()
    if evidence.parent != Path(tempfile.gettempdir()).resolve() or not evidence.name.startswith('royalpanel-evidence-'):
        raise RuntimeError('Invalid evidence directory')
    def ignore_links(directory, entries):
        blocked = []
        for name in entries:
            candidate = Path(directory) / name
            info = candidate.lstat()
            if candidate.is_symlink() or bool(getattr(info, 'st_file_attributes', 0) & getattr(stat, 'FILE_ATTRIBUTE_REPARSE_POINT', 0)):
                blocked.append(name)
        return blocked
    shutil.copytree(artifacts, evidence / 'artifacts', ignore=ignore_links)
    return evidence / 'artifacts'


def restore_snapshot_test_scripts(stage):
    manifest = stage / 'test-scripts.json'
    package = stage / 'package.json'
    if manifest.is_file() and package.is_file():
        package_data = json.loads(package.read_text(encoding='utf-8'))
        package_data['scripts'].update(json.loads(manifest.read_text(encoding='utf-8')))
        package.write_text(json.dumps(package_data, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', nargs=argparse.REMAINDER, help='Command after --, e.g. -- npm test')
    args = parser.parse_args()
    command = args.command
    if command and command[0] == '--': command = command[1:]
    if not command: parser.error('Provide a check command after --')
    global SKIP_NODE_MODULES
    SKIP_NODE_MODULES = Path(command[0]).stem.lower() == 'php'
    if not (APP / 'core/lib/install.php').is_file(): raise RuntimeError('Application directory is missing')
    stage = Path(tempfile.mkdtemp(prefix='royalpanel-check-')).resolve()
    temp_root = Path(tempfile.gettempdir()).resolve()
    if stage.parent != temp_root or not stage.name.startswith('royalpanel-check-'): raise RuntimeError('Invalid staging directory')
    succeeded = False
    try:
        print('Preparing an isolated source snapshot...', flush=True)
        shutil.copytree(APP, stage, dirs_exist_ok=True, ignore=ignore_runtime, copy_function=copy_project_file)
        for folder in ('tests', 'tools', 'docs'):
            shutil.copytree(REPO / folder, stage / folder, dirs_exist_ok=True, ignore=ignore_runtime)
        # Tests run against a flat snapshot, where their original relative paths work.
        restore_snapshot_test_scripts(stage)
        # PHPStan's source-checkout path points to the sibling tools directory;
        # the snapshot deliberately places tools beside the copied application.
        config = stage / 'phpstan.neon'
        if config.is_file():
            text = config.read_text(encoding='utf-8')
            config.write_text(text.replace('../tools/migration_inventory_lib.php', 'tools/migration_inventory_lib.php'), encoding='utf-8')
        for name in ('README.md', 'PRODUCTION_READINESS_REPORT.md', 'TEST_INFRA.md', 'TEST_READY.md'):
            source = REPO / name
            if source.is_file(): shutil.copy2(source, stage / name)
        for folder in ('logs', 'private', 'uploads', 'images', 'img/files', 'core/temp/cache'):
            (stage / folder).mkdir(parents=True, exist_ok=True)
        executable = shutil.which(command[0])
        if executable is None: raise RuntimeError('Command is not available: ' + command[0])
        print('Running in isolated snapshot:', ' '.join(command), flush=True)
        env = os.environ.copy()
        env['ROYALPANEL_CHECK_SNAPSHOT'] = '1'
        # Nested npm scripts should use the same working Python as this runner.
        env['PATH'] = str(Path(sys.executable).parent) + os.pathsep + env.get('PATH', '')
        result = subprocess.run([executable, *command[1:]], cwd=stage, env=env, check=False)
        if result.returncode == 0:
            evidence = preserve_evidence(stage)
            if evidence is not None: print('Check evidence retained at:', evidence, flush=True)
            succeeded = True
        return result.returncode
    finally:
        if succeeded:
            shutil.rmtree(stage)
        else:
            print('Failed check snapshot retained at:', stage, file=sys.stderr, flush=True)


if __name__ == '__main__':
    try: sys.exit(main())
    except Exception as exc:
        print('Could not run checks:', exc, file=sys.stderr)
        sys.exit(1)
