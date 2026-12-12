#!/usr/bin/env python3
"""Batch scraper dispatcher for local_auto_orders.php parallel execution.

Usage:
    python _batch_scraper.py <platform>

Where <platform> is one of: ig, telegram, tiktok, youtube, threads, vk.

Reads a single JSON array from stdin, each element of the form:
    {"sub_id": 123, "username": "x", "min_posts": 50, "feed_type": "videos"}
(feed_type is only used for YouTube; ignored elsewhere.)

Runs each job SEQUENTIALLY within this child process (same AdsPower profile
cannot be driven concurrently). Emits one JSON object per completed job to
stdout, newline-delimited:
    {"sub_id": 123, "result": {"posts": [...], "code": 200, "error": null}}

Errors inside an individual job are caught and reported as code=0 + error.
All debug output goes to stderr so parent PHP can use stdout for JSON only.

Parallelism is achieved by the parent PHP launching one instance of this
script per platform at the same time (proc_open + process polling).
"""
import json
import os
import re
import subprocess
import sys
import tempfile
import time
import traceback

# Make sibling scraper modules importable
HERE = os.path.dirname(os.path.abspath(__file__))
if HERE not in sys.path:
    sys.path.insert(0, HERE)


def _load_dotenv():
    """Load <project>/.env into os.environ (no override) so ADSPOWER_* are set standalone too."""
    path = os.path.join(HERE, "..", "..", ".env")
    try:
        with open(path, encoding="utf-8") as fh:
            for line in fh:
                line = line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                k, v = line.split("=", 1)
                os.environ.setdefault(k.strip(), v.strip().strip("\"'"))
    except OSError:
        pass


_load_dotenv()


def _eprint(msg):
    """Emit diagnostic to stderr (never stdout)."""
    try:
        sys.stderr.write(str(msg) + "\n")
        sys.stderr.flush()
    except Exception:
        pass


def _emit(sub_id, result):
    """Emit one JSON result line to stdout and flush immediately."""
    try:
        sys.stdout.write(json.dumps({"sub_id": sub_id, "result": result}) + "\n")
        sys.stdout.flush()
    except Exception as e:
        _eprint(f"emit failed for sub_id={sub_id}: {e}")


def _run_ig(job):
    from ig_browser_scraper import scrape_instagram
    feed_type = (job.get("feed_type") or "posts").lower()
    if feed_type not in ("posts", "reels"):
        feed_type = "posts"
    return scrape_instagram(
        job["username"],
        None,  # proxy handled by scraper itself via env/config
        min_posts=int(job.get("min_posts", 50)),
        feed_type=feed_type,
    )


# Android/phone scraping is turned off. Keep this False so the adb/Chrome path
# never runs, even if SCRAPER_ANDROID_SERIAL is set in the environment.
ANDROID_SCRAPER_ENABLED = False


def _run_android(platform, job):
    if not ANDROID_SCRAPER_ENABLED:
        return None
    serial = os.environ.get("SCRAPER_ANDROID_SERIAL", "").strip()
    if not serial or not re.fullmatch(r"[A-Za-z0-9_.:-]+", serial):
        return None
    from self_hosted_scraper import account_path

    feed = job.get("feed_type") or ("posts" if platform == "ig" else "videos")
    try:
        if platform == "ig":
            account = job["username"].strip().strip("/@ ")
            profile = re.match(
                r"^(?:https?://)?(?:www\.)?instagram\.com/([A-Za-z0-9_.]+)(?:[/?#]|$)",
                account, re.IGNORECASE,
            )
            if profile:
                account = profile[1]
        else:
            account = account_path(platform, job["username"])

        # Playwright restarts Chrome on launch. Concurrent jobs on the same
        # phone use the existing Windows scraper while its browser is busy.
        lock_name = "royalpanel-android-" + serial.replace(":", "_") + ".lock"
        with open(os.path.join(tempfile.gettempdir(), lock_name), "a+b") as lock:
            lock.seek(0)
            try:
                if os.name == "nt":
                    import msvcrt
                    msvcrt.locking(lock.fileno(), msvcrt.LK_NBLCK, 1)
                else:
                    import fcntl
                    fcntl.flock(lock.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
            except OSError:
                _eprint(f"[{platform}] Android browser busy, using the local scraper")
                return None

            run = subprocess.run(
                ["node", os.path.join(HERE, "android_subscription_scraper.cjs"), serial,
                 platform, account, feed, str(max(1, int(job.get("min_posts", 10))))],
                capture_output=True, text=True, timeout=40, check=True,
            )
        posts = json.loads(run.stdout)
        if posts:
            return {"posts": posts, "code": 200, "error": None, "source": "android_chrome"}
    except (OSError, subprocess.SubprocessError, ValueError) as error:
        detail = getattr(error, "stderr", None) or str(error)
        if isinstance(detail, bytes):
            detail = detail.decode(errors="replace")
        _eprint(f"[{platform}] Android scrape failed, using the local scraper: {detail.strip()}")
    return None


def _run_self_hosted(platform, job):
    android = _run_android(platform, job)
    if android:
        return android
    if platform == "ig":
        return _run_ig(job)
    from self_hosted_scraper import scrape_public_posts

    return scrape_public_posts(
        platform, job["username"], int(job.get("min_posts", 50)),
        job.get("feed_type", "videos"),
    )


def _run_telegram(job):
    from telegram_browser_scraper import scrape_telegram_channel
    return scrape_telegram_channel(
        job["username"],
        int(job.get("min_posts", 50)),
    )


def _run_tiktok(job):
    from tiktok_browser_scraper import scrape_tiktok_profile
    return scrape_tiktok_profile(
        job["username"],
        int(job.get("min_posts", 50)),
    )


def _run_youtube(job):
    from yt_browser_scraper import scrape_youtube_channel
    feed = job.get("feed_type") or "videos"
    if feed not in ("videos", "shorts"):
        feed = "videos"
    return scrape_youtube_channel(
        job["username"],
        int(job.get("min_posts", 50)),
        feed,
    )


RUNNERS = {
    "ig": _run_ig,
    "telegram": _run_telegram,
    "tiktok": _run_tiktok,
    "youtube": _run_youtube,
    "threads": None,
    "vk": None,
}

PLATFORM_ALIASES = {
    "instagram": "ig", "tg": "telegram", "tt": "tiktok", "yt": "youtube",
}


def main():
    if len(sys.argv) < 2:
        _eprint("Usage: python _batch_scraper.py <platform>")
        sys.exit(2)

    platform = sys.argv[1].strip().lower()
    platform = PLATFORM_ALIASES.get(platform, platform)
    self_hosted = os.environ.get("SCRAPER_MODE") == "self_hosted"
    runner = RUNNERS.get(platform)
    if platform not in RUNNERS or (runner is None and not self_hosted):
        _eprint(f"Unknown platform: {platform}")
        sys.exit(2)

    # Read the whole stdin payload (JSON array of jobs)
    try:
        raw = sys.stdin.read()
    except Exception as e:
        _eprint(f"stdin read failed: {e}")
        sys.exit(2)

    if not raw.strip():
        # Nothing to do; exit cleanly with no output lines
        return

    try:
        jobs = json.loads(raw)
    except Exception as e:
        _eprint(f"stdin JSON parse failed: {e}")
        sys.exit(2)

    if not isinstance(jobs, list):
        _eprint("stdin must be a JSON array of job objects")
        sys.exit(2)

    _eprint(f"[{platform}] received {len(jobs)} jobs")

    for job in jobs:
        if not isinstance(job, dict) or "sub_id" not in job or "username" not in job:
            _eprint(f"[{platform}] invalid job skipped: {job}")
            continue
        sub_id = job["sub_id"]
        started = time.time()
        try:
            result = _run_self_hosted(platform, job) if self_hosted else runner(job)
            if not isinstance(result, dict):
                result = {"posts": [], "code": 0, "error": "runner returned non-dict"}
            elapsed = round(time.time() - started, 2)
            _eprint(f"[{platform}] sub_id={sub_id} done in {elapsed}s posts={len(result.get('posts', []))}")
        except Exception as e:
            elapsed = round(time.time() - started, 2)
            _eprint(f"[{platform}] sub_id={sub_id} crashed in {elapsed}s: {e}")
            _eprint(traceback.format_exc())
            result = {"posts": [], "code": 0, "error": f"runner_exception: {e}"}
        _emit(sub_id, result)


if __name__ == "__main__":
    main()
