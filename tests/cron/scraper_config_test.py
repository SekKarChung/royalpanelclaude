import ast
import importlib.util
import os
from pathlib import Path
import sys
import tempfile
from unittest.mock import patch
from urllib.parse import parse_qs, urlsplit

sys.dont_write_bytecode = True
root = Path(__file__).resolve().parents[2]
scripts = {
    'ig_browser_scraper.py': ('INSTAGRAM', 'start_adspower_browser', 'ADSPOWER_RATE_LIMIT_FILE'),
    'tiktok_browser_scraper.py': ('TIKTOK', 'get_browser_ws_url', 'RATE_LIMIT_FILE'),
    'yt_browser_scraper.py': ('YOUTUBE', 'get_browser_ws_url', 'RATE_LIMIT_FILE'),
    'telegram_browser_scraper.py': ('TELEGRAM', 'get_browser_ws_url', 'RATE_LIMIT_FILE'),
}

with tempfile.TemporaryDirectory(prefix='rp_scraper_config_') as runtime:
    env = {'CRON_RUNTIME_DIR': runtime, 'SCRAPER_LOG_DIR': runtime, 'ADSPOWER_API_URL': 'http://127.0.0.1:50325'}
    profiles = {platform: f'{platform.lower()}?fixture' for platform, _, _ in scripts.values()}
    env.update({f'ADSPOWER_PROFILE_{platform}': profile for platform, profile in profiles.items()})
    with patch.dict(os.environ, env, clear=True):
        for filename, (platform, function, state_variable) in scripts.items():
            spec = importlib.util.spec_from_file_location('fixture_' + platform, root / 'core/lib' / filename)
            module = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(module)
            assert module.ADSPOWER_PROFILE_ID == profiles[platform]
            assert Path(getattr(module, state_variable)).parent == Path(runtime)
            if hasattr(module, 'LOG_FILE'):
                assert Path(module.LOG_FILE).parent == Path(runtime)
            with patch('urllib.request.urlopen', side_effect=AssertionError('network should not be called')):
                module.ADSPOWER_PROFILE_ID = ''
                result = getattr(module, function)()
                assert result is None or result[0] is None
                module.ADSPOWER_API_KEY = 'fixture'
                result = getattr(module, function)()
                assert result is None or result[0] is None
                module.ADSPOWER_API_KEY = ''
                module.ADSPOWER_PROFILE_ID = 'fixture'
                result = getattr(module, function)()
                assert result is None or result[0] is None
            module.ADSPOWER_API_KEY = 'key&value'
            module.ADSPOWER_PROFILE_ID = profiles[platform]
            if hasattr(module, 'rate_limiter'):
                module.rate_limiter = lambda: None
            if hasattr(module, 'adspower_rate_limit_wait'):
                module.adspower_rate_limit_wait = lambda: None
            seen = []
            def reject(request, *args, **kwargs):
                seen.append(request)
                raise RuntimeError('fixture transport error')
            with patch('urllib.request.urlopen', side_effect=reject):
                getattr(module, function)()
            assert seen, filename
            for request in seen:
                params = parse_qs(urlsplit(request.full_url).query)
                assert params['user_id'] == [profiles[platform]]
                assert 'apikey' not in params
                assert request.get_header('Authorization') == 'Bearer key&value'

for filename in [*scripts, 'yt_debug.py']:
    tree = ast.parse((root / 'core/lib' / filename).read_text(encoding='utf-8'))
    for statement in tree.body:
        if isinstance(statement, ast.Assign) and any(isinstance(target, ast.Name) and target.id in ('ADSPOWER_API_KEY', 'ADSPOWER_PROFILE_ID') for target in statement.targets):
            assert not isinstance(statement.value, ast.Constant), filename

dockerignore = set((root / '.dockerignore').read_text(encoding='utf-8').splitlines())
for artifact in (
    '**/.env', '**/.env.*', '**/*.session', '**/*.pem', '**/*.key',
    'core/lib/.adspower_rate_limit.json', 'core/lib/.telegram_rate_limit.json',
    'core/lib/.tiktok_rate_limit.json', 'core/lib/.youtube_rate_limit.json',
    'core/lib/scraper_output.json', 'assets/images/bank_payments/',
    'public/assets/images/bank_payments/',
):
    assert artifact in dockerignore, f'Runtime artifact is not excluded from the container context: {artifact}'

print('Scraper configuration and secret guards passed')
