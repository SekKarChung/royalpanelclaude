#!/usr/bin/env python3
"""Batch scraper dispatcher for local_auto_orders.php parallel execution.

Usage:
    python _batch_scraper.py <platform>

Where <platform> is one of: ig, telegram, tiktok, youtube.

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
script per platform at the same time (proc_open + stream_select).
"""
import json
import os
import sys
import time
import traceback

# Make sibling scraper modules importable
HERE = os.path.dirname(os.path.abspath(__file__))
if HERE not in sys.path:
    sys.path.insert(0, HERE)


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
    "instagram": _run_ig,
    "tg": _run_telegram,
    "telegram": _run_telegram,
    "tt": _run_tiktok,
    "tiktok": _run_tiktok,
    "yt": _run_youtube,
    "youtube": _run_youtube,
}


def main():
    if len(sys.argv) < 2:
        _eprint("Usage: python _batch_scraper.py <platform>")
        sys.exit(2)

    platform = sys.argv[1].strip().lower()
    runner = RUNNERS.get(platform)
    if runner is None:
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
            result = runner(job)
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
