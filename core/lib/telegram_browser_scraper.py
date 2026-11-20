#!/usr/bin/env python3
"""Telegram Browser Scraper using AdsPower + CDP.
Extracts channel posts via DOM extraction.
Usage: python telegram_browser_scraper.py <username> [proxy] [min_posts]
All debug output goes to telegram_scraper.log, ONLY JSON goes to stdout.
"""

import json
import os
import sys
import time
import urllib.parse
import urllib.request

# --- Configuration ---
ADSPOWER_API_URL = os.environ.get("ADSPOWER_API_URL", "http://local.adspower.net:50325").rstrip("/")
ADSPOWER_API_KEY = os.environ.get("ADSPOWER_API_KEY", "").strip()
ADSPOWER_PROFILE_ID = os.environ.get("ADSPOWER_PROFILE_TELEGRAM", "").strip()
RATE_LIMIT_FILE = os.path.join(
    os.environ.get("CRON_RUNTIME_DIR") or os.path.dirname(os.path.abspath(__file__)), ".telegram_rate_limit.json"
)
RATE_LIMIT_MAX = 120
RATE_LIMIT_WINDOW = 60
HARD_DEADLINE = 600
LOG_FILE = os.path.join(
    os.environ.get("SCRAPER_LOG_DIR") or os.path.dirname(os.path.abspath(__file__)), "telegram_scraper.log"
)

_script_start = time.time()


def dlog(msg):
    """Write debug message to log file (never to stdout)."""
    try:
        elapsed = time.time() - _script_start
        with open(LOG_FILE, "a", encoding="utf-8") as f:
            f.write(f"[{elapsed:.1f}s] {msg}\n")
    except Exception:
        pass


def check_deadline():
    """Raise if we've exceeded the hard deadline."""
    if time.time() - _script_start > HARD_DEADLINE:
        raise TimeoutError(f"Hard deadline of {HARD_DEADLINE}s exceeded")


def rate_limiter():
    """Sliding-window rate limiter for AdsPower API."""
    now = time.time()
    timestamps = []
    if os.path.exists(RATE_LIMIT_FILE):
        try:
            with open(RATE_LIMIT_FILE, "r") as f:
                timestamps = json.load(f)
        except Exception:
            timestamps = []
    timestamps = [ts for ts in timestamps if (now - ts) < RATE_LIMIT_WINDOW]
    if len(timestamps) >= RATE_LIMIT_MAX:
        oldest = timestamps[0]
        sleep_time = RATE_LIMIT_WINDOW - (now - oldest) + 0.5
        if sleep_time > 0:
            time.sleep(sleep_time)
            now = time.time()
            timestamps = [ts for ts in timestamps if (now - ts) < RATE_LIMIT_WINDOW]
    timestamps.append(now)
    tmp_file = RATE_LIMIT_FILE + ".tmp"
    with open(tmp_file, "w") as f:
        json.dump(timestamps, f)
    os.replace(tmp_file, RATE_LIMIT_FILE)


def get_browser_ws_url():
    if not ADSPOWER_API_KEY or not ADSPOWER_PROFILE_ID:
        return None
    """Get CDP WebSocket URL from AdsPower (active->start)."""
    import socket

    try:
        active_url = f"{ADSPOWER_API_URL}/api/v1/browser/active?user_id={urllib.parse.quote(ADSPOWER_PROFILE_ID, safe='')}"
        rate_limiter()
        request = urllib.request.Request(
            active_url, headers={"Authorization": f"Bearer {ADSPOWER_API_KEY}"}
        )
        with urllib.request.urlopen(request, timeout=10) as resp:
            data = json.loads(resp.read().decode("utf-8"))
        ws_url = data.get("data", {}).get("ws", {}).get("puppeteer", "")
        if ws_url:
            port = int(ws_url.replace("ws://", "").split(":")[-1].split("/")[0])
            s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            s.settimeout(2)
            alive = s.connect_ex(("127.0.0.1", port)) == 0
            s.close()
            if alive:
                return ws_url
    except Exception:
        pass

    try:
        start_url = f"{ADSPOWER_API_URL}/api/v1/browser/start?user_id={urllib.parse.quote(ADSPOWER_PROFILE_ID, safe='')}&open_tabs=1"
        rate_limiter()
        request = urllib.request.Request(
            start_url, headers={"Authorization": f"Bearer {ADSPOWER_API_KEY}"}
        )
        with urllib.request.urlopen(request, timeout=30) as resp:
            result = json.loads(resp.read().decode("utf-8"))
        if result.get("code") == 0 and not result.get("data", {}).get("ws", {}).get(
            "puppeteer"
        ):
            time.sleep(8)
            rate_limiter()
            with urllib.request.urlopen(request, timeout=30) as resp:
                result = json.loads(resp.read().decode("utf-8"))
        if result.get("code") != 0:
            return None
        ws_url = result.get("data", {}).get("ws", {}).get("puppeteer", "")
        if ws_url:
            port = int(ws_url.replace("ws://", "").split(":")[-1].split("/")[0])
            for _ in range(10):
                s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
                s.settimeout(2)
                alive = s.connect_ex(("127.0.0.1", port)) == 0
                s.close()
                if alive:
                    return ws_url
                time.sleep(2)
        return ws_url
    except Exception:
        return None


def _parse_posts_from_html(html):
    """Extract list of {id,url,time} dicts from a t.me/s/<channel> HTML page."""
    import datetime
    import re

    posts = []
    # Each post block: <div class="tgme_widget_message ..." data-post="channel/N" ...>
    # followed by a <time datetime="..."> somewhere inside.
    for m in re.finditer(
        r'tgme_widget_message[^>]+data-post="([^"]+)"([\s\S]*?)(?=tgme_widget_message[^>]+data-post=|\Z)',
        html,
    ):
        pid = m.group(1)
        block = m.group(2)
        tm = re.search(r'<time[^>]+datetime="([^"]+)"', block)
        ts = 0
        if tm:
            try:
                dt = datetime.datetime.fromisoformat(tm.group(1).replace("Z", "+00:00"))
                ts = int(dt.timestamp())
            except Exception:
                ts = 0
        posts.append({"id": pid, "url": "https://t.me/" + pid, "time": ts})
    return posts


def _http_fetch(url, timeout=20):
    """Fetch URL via HTTP. Returns (html, status) or (None, status)."""
    req = urllib.request.Request(
        url,
        headers={
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
            "Accept-Language": "en-US,en;q=0.9",
        },
    )
    try:
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            return resp.read().decode("utf-8", errors="replace"), resp.getcode()
    except Exception as e:
        dlog(f"HTTP fetch failed for {url}: {e}")
        return None, 0


def _post_num(pid):
    try:
        parts = (pid or "").split("/")
        if len(parts) == 2 and parts[1].isdigit():
            return int(parts[1])
    except Exception:
        pass
    return None


def scrape_telegram_via_http(username, min_posts):
    """Scrape via plain HTTP with backward pagination (?before=<oldest_num>).
    Telegram t.me/s/<channel> returns static HTML; messages flow old (top) to new (bottom).
    Returns dict or None if HTTP is unusable."""
    base = f"https://t.me/s/{urllib.parse.quote(username)}"
    dlog(f"HTTP: fetching {base}")
    html, status = _http_fetch(base)
    if not html:
        return None
    if status != 200:
        dlog(f"HTTP: bad status {status} for initial page")
        return None

    all_posts = {}
    for p in _parse_posts_from_html(html):
        if p["id"] and p["id"] not in all_posts:
            all_posts[p["id"]] = p
    dlog(f"HTTP: initial batch {len(all_posts)} posts")
    if not all_posts:
        # Channel page exists but no messages found in HTML — likely private/invalid channel.
        return {
            "posts": [],
            "code": 200,
            "error": "no_messages_found",
            "reached_start": True,
        }

    reached_start = False
    MAX_ROUNDS = 60
    for round_num in range(1, MAX_ROUNDS + 1):
        if len(all_posts) >= min_posts:
            dlog(f"HTTP: reached min_posts={min_posts} after {round_num - 1} rounds")
            break
        oldest_num = None
        for pid in all_posts:
            n = _post_num(pid)
            if n is not None and (oldest_num is None or n < oldest_num):
                oldest_num = n
        if oldest_num is None or oldest_num <= 1:
            reached_start = True
            break
        older_url = f"{base}?before={oldest_num}"
        dlog(
            f"HTTP: pagination round {round_num}, before={oldest_num}, total={len(all_posts)}/{min_posts}"
        )
        html2, status2 = _http_fetch(older_url)
        if not html2 or status2 != 200:
            dlog(f"HTTP: pagination request failed status={status2}")
            break
        batch = _parse_posts_from_html(html2)
        new_count = 0
        for p in batch:
            pid = p["id"]
            if pid and pid not in all_posts:
                all_posts[pid] = p
                new_count += 1
        dlog(f"HTTP: round {round_num}: +{new_count} new => {len(all_posts)} total")
        if new_count == 0:
            dlog("HTTP: no new messages returned; reached start of channel")
            reached_start = True
            break
        # Tiny pause to be polite
        time.sleep(0.3)

    posts = sorted(all_posts.values(), key=lambda x: x.get("time", 0), reverse=True)
    dlog(f"HTTP: DONE {len(posts)} posts (reached_start={reached_start})")
    return {"posts": posts, "code": 200, "error": None, "reached_start": reached_start}


def scrape_telegram_channel(username, min_posts=50):
    """Scrape Telegram channel. Returns dict with 'posts', 'code', 'error'.

    Strategy: try plain HTTP first (fast, supports ?before=N pagination reliably).
    Fall back to AdsPower CDP browser only if HTTP is blocked/unusable.
    """
    import uuid

    import websocket

    dlog(f"Starting scrape for @{username}, min_posts={min_posts}")

    # === Attempt 1: HTTP with backward pagination ===
    http_result = scrape_telegram_via_http(username, min_posts)
    if http_result is not None and http_result.get("posts"):
        return http_result
    if http_result is not None and http_result.get("error") == "no_messages_found":
        # Channel is empty/private according to HTTP — still worth trying browser
        # (some channels are only visible to logged-in accounts), but keep flag.
        dlog("HTTP returned no messages; trying browser as fallback")

    # === Attempt 2: AdsPower CDP browser (fallback) ===
    ws_url = get_browser_ws_url()
    if not ws_url:
        dlog("AdsPower browser not available")
        return {"posts": [], "code": 0, "error": "AdsPower browser not available"}

    dlog(f"CDP URL: {ws_url[:60]}...")

    try:
        ws = websocket.create_connection(ws_url, timeout=30, suppress_origin=True)
    except Exception as e:
        dlog(f"CDP connect failed: {e}")
        return {"posts": [], "code": 0, "error": f"CDP connect failed: {e}"}

    def close_ws():
        try:
            ws.close()
        except Exception:
            pass

    try:
        check_deadline()

        # Get existing targets
        ws.send(json.dumps({"id": 1, "method": "Target.getTargets"}))
        targets = None
        while True:
            check_deadline()
            r = json.loads(ws.recv())
            if r.get("id") == 1:
                targets = r.get("result", {}).get("targetInfos", [])
                break

        dlog(f"Found {len(targets)} targets")

        page_targets = [t for t in targets if t.get("type") == "page"]

        # Look for an existing about:blank tab to reuse (prevents accumulation)
        blank_tab = None
        extra_blank_tabs = []
        for t in page_targets:
            if t.get("url") == "about:blank":
                if blank_tab is None:
                    blank_tab = t
                else:
                    extra_blank_tabs.append(t.get("targetId"))

        _target_id = None
        if blank_tab:
            target_id = blank_tab["targetId"]
            _target_id = target_id
            ws.send(
                json.dumps(
                    {
                        "id": 2,
                        "method": "Target.attachToTarget",
                        "params": {"targetId": target_id, "flatten": True},
                    }
                )
            )
            session_id = None
            while True:
                check_deadline()
                r = json.loads(ws.recv())
                if r.get("id") == 2:
                    session_id = r.get("result", {}).get("sessionId")
                    break
            dlog(f"Reused blank tab, session: {session_id}")
        else:
            ws.send(
                json.dumps(
                    {
                        "id": 1,
                        "method": "Target.createTarget",
                        "params": {"url": "about:blank"},
                    }
                )
            )
            target_id = None
            while True:
                check_deadline()
                r = json.loads(ws.recv())
                if r.get("id") == 1:
                    target_id = r.get("result", {}).get("targetId")
                    break
            _target_id = target_id
            ws.send(
                json.dumps(
                    {
                        "id": 2,
                        "method": "Target.attachToTarget",
                        "params": {"targetId": target_id, "flatten": True},
                    }
                )
            )
            session_id = None
            while True:
                check_deadline()
                r = json.loads(ws.recv())
                if r.get("id") == 2:
                    session_id = r.get("result", {}).get("sessionId")
                    break
            dlog(f"Created fresh tab, session: {session_id}")

        # Clean up extra blank tabs to prevent accumulation
        for extra_id in extra_blank_tabs:
            if extra_id == target_id:
                continue
            try:
                ws.send(
                    json.dumps(
                        {
                            "id": int(time.time() * 1000) % 9000 + 1000,
                            "method": "Target.closeTarget",
                            "params": {"targetId": extra_id},
                        }
                    )
                )
                dlog(f"Closed extra blank tab: {extra_id}")
            except Exception:
                pass

        def cdp(method, params=None):
            msg_id = int(uuid.uuid4().hex[:8], 16)
            ws.send(
                json.dumps(
                    {
                        "id": msg_id,
                        "method": method,
                        "params": params or {},
                        "sessionId": session_id,
                    }
                )
            )
            start = time.time()
            while True:
                check_deadline()
                elapsed = time.time() - start
                if elapsed > 30:
                    raise Exception(f"CDP '{method}' timeout")
                ws.settimeout(max(1, 30 - elapsed))
                try:
                    r = json.loads(ws.recv())
                except Exception:
                    raise Exception(f"CDP '{method}' recv timeout")
                if r.get("id") == msg_id:
                    if "error" in r:
                        raise Exception(f"CDP '{method}' error: {r['error']}")
                    return r

        def quick_eval(expression, timeout=8):
            """Evaluate JS with short timeout. Returns value on success, None on timeout/error."""
            msg_id = int(uuid.uuid4().hex[:8], 16)
            ws.send(
                json.dumps(
                    {
                        "id": msg_id,
                        "method": "Runtime.evaluate",
                        "params": {"expression": expression, "returnByValue": True},
                        "sessionId": session_id,
                    }
                )
            )
            start = time.time()
            while time.time() - start < timeout:
                try:
                    ws.settimeout(max(1, timeout - (time.time() - start)))
                    r = json.loads(ws.recv())
                except Exception:
                    return None
                if r.get("id") == msg_id:
                    if "error" in r:
                        return None
                    return r.get("result", {}).get("result", {}).get("value", None)
            return None

        def cleanup_scrape_tab(ws_ref, tid, sid):
            """Close scrape tab if other page tabs exist, else navigate to about:blank to keep window alive."""
            try:
                ws_ref.send(json.dumps({"id": 777, "method": "Target.getTargets"}))
                st = time.time()
                all_targets = []
                while time.time() - st < 8:
                    try:
                        ws_ref.settimeout(3)
                        r = json.loads(ws_ref.recv())
                        if r.get("id") == 777:
                            all_targets = r.get("result", {}).get("targetInfos", [])
                            break
                    except Exception:
                        pass
                other_pages = [
                    t
                    for t in all_targets
                    if t.get("type") == "page" and t.get("targetId") != tid
                ]
                if other_pages:
                    # Other tabs exist — safe to close this one
                    ws_ref.send(
                        json.dumps(
                            {
                                "id": 888,
                                "method": "Target.closeTarget",
                                "params": {"targetId": tid},
                            }
                        )
                    )
                    dlog("Closed scrape tab (other tabs remain)")
                else:
                    # This is the only tab — navigate to about:blank to keep window alive
                    ws_ref.send(
                        json.dumps(
                            {
                                "id": 888,
                                "method": "Page.navigate",
                                "params": {"url": "about:blank"},
                                "sessionId": sid,
                            }
                        )
                    )
                    dlog("Last tab: navigated to about:blank to keep window alive")
                    time.sleep(2)
            except Exception as e:
                dlog(f"Cleanup error (tab may persist): {e}")

        # ---- Helpers for extraction ----
        extract_js = """
            (function() {
                var messages = document.querySelectorAll('.tgme_widget_message');
                var posts = [];
                messages.forEach(function(msg) {
                    var postId = msg.getAttribute('data-post');
                    var timeEl = msg.querySelector('time');
                    var datetime = timeEl ? timeEl.getAttribute('datetime') : null;
                    if (postId) {
                        posts.push({
                            id: postId,
                            url: 'https://t.me/' + postId,
                            datetime: datetime
                        });
                    }
                });
                return posts;
            })()
        """

        def navigate_and_wait(url, settle_secs=3, max_wait_cycles=8):
            """Navigate tab to URL, wait for message widgets or readyState=complete.
            Returns True on success (content present), False on timeout."""
            dlog(f"Navigating to {url}")
            try:
                ws.send(
                    json.dumps(
                        {
                            "id": int(uuid.uuid4().hex[:8], 16),
                            "method": "Page.navigate",
                            "params": {"url": url},
                            "sessionId": session_id,
                        }
                    )
                )
            except Exception as e:
                dlog(f"  Navigate send failed: {e}")
                return False
            # Initial wait for page to start loading
            time.sleep(10)
            check_deadline()
            for attempt in range(1, max_wait_cycles + 1):
                check_deadline()
                ready = quick_eval("document.readyState", timeout=5)
                has_content = quick_eval(
                    "document.querySelector('.tgme_widget_message') !== null", timeout=5
                )
                dlog(
                    f"  Load check {attempt}/{max_wait_cycles}: ready='{ready}', has_content={has_content}"
                )
                if has_content and ready == "complete":
                    time.sleep(settle_secs)
                    return True
                time.sleep(4)
            return False

        def extract_once():
            """Run extract_js with retry. Returns list of raw post dicts or None."""
            for retry in range(3):
                r = quick_eval(extract_js, timeout=25)
                if r is not None:
                    return r
                dlog(f"  Extract retry {retry + 1}/3...")
                time.sleep(3)
            return None

        def post_num(pid):
            """Extract numeric message number from data-post 'channel/N'. Returns None if invalid."""
            try:
                parts = (pid or "").split("/")
                if len(parts) == 2 and parts[1].isdigit():
                    return int(parts[1])
            except Exception:
                pass
            return None

        # === Initial navigation to latest messages ===
        channel_url = f"https://t.me/s/{urllib.parse.quote(username)}"
        if not navigate_and_wait(channel_url):
            dlog("No message widgets found on initial page")
            if _target_id and session_id:
                cleanup_scrape_tab(ws, _target_id, session_id)
            close_ws()
            return {"posts": [], "code": 200, "error": "no_messages_found"}

        # Extract initial batch
        all_posts = {}  # id -> raw post dict (deduplicated)
        initial = extract_once()
        if initial is None:
            dlog("Initial extract failed")
            if _target_id and session_id:
                cleanup_scrape_tab(ws, _target_id, session_id)
            close_ws()
            return {"posts": [], "code": 200, "error": "extract_failed"}
        for p in initial:
            pid = p.get("id")
            if pid and pid not in all_posts:
                all_posts[pid] = p
        dlog(f"Initial batch: {len(all_posts)} posts")

        # === Backward pagination via ?before=<msg_id> to collect older messages ===
        # Telegram preview (t.me/s/channel) does NOT auto-load older on scroll.
        # We navigate to ?before=<oldest_msg_number> to fetch the previous window.
        reached_start = False
        MAX_PAGINATION_ROUNDS = 30
        for round_num in range(1, MAX_PAGINATION_ROUNDS + 1):
            if len(all_posts) >= min_posts:
                dlog(
                    f"Target min_posts={min_posts} reached after {round_num - 1} pagination rounds"
                )
                break
            check_deadline()

            # Find oldest message number seen so far
            oldest_num = None
            for pid in all_posts:
                n = post_num(pid)
                if n is not None and (oldest_num is None or n < oldest_num):
                    oldest_num = n
            if oldest_num is None:
                dlog("Cannot determine oldest message number; stopping pagination")
                break

            older_url = (
                f"https://t.me/s/{urllib.parse.quote(username)}?before={oldest_num}"
            )
            dlog(
                f"Pagination round {round_num}/{MAX_PAGINATION_ROUNDS}: oldest={oldest_num}, total={len(all_posts)}/{min_posts}"
            )
            if not navigate_and_wait(older_url, settle_secs=2, max_wait_cycles=6):
                dlog("  Older page did not load; assuming start of channel")
                reached_start = True
                break

            batch = extract_once()
            if batch is None:
                dlog("  Older batch extract failed; stopping pagination")
                break

            new_count = 0
            for p in batch:
                pid = p.get("id")
                if pid and pid not in all_posts:
                    all_posts[pid] = p
                    new_count += 1
            dlog(f"  Round {round_num}: +{new_count} new => {len(all_posts)} total")

            if new_count == 0:
                dlog("  No new messages returned; reached start of channel")
                reached_start = True
                break

        # === Build final post list with timestamps ===
        posts = []
        for p in all_posts.values():
            dt_str = p.get("datetime", "")
            ts = 0
            if dt_str:
                try:
                    import datetime

                    dt = datetime.datetime.fromisoformat(dt_str.replace("Z", "+00:00"))
                    ts = int(dt.timestamp())
                except Exception:
                    ts = 0
            posts.append({"id": p.get("id", ""), "url": p.get("url", ""), "time": ts})

        # Sort newest-first (descending by timestamp) for consistent downstream handling
        posts.sort(key=lambda x: x.get("time", 0), reverse=True)

        dlog(f"DONE: extracted {len(posts)} posts (reached_start={reached_start})")

        # Cleanup: close scrape tab if other tabs exist, else navigate to about:blank to keep window alive
        if _target_id and session_id:
            cleanup_scrape_tab(ws, _target_id, session_id)

        close_ws()
        return {
            "posts": posts,
            "code": 200,
            "error": None,
            "reached_start": reached_start,
        }

    except Exception as e:
        dlog(f"Scrape error: {e}")
        # On error, also clean up tab safely
        if _target_id and session_id:
            try:
                cleanup_scrape_tab(ws, _target_id, session_id)
            except Exception:
                pass
        close_ws()
        return {"posts": [], "code": 0, "error": str(e)}


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(
            json.dumps(
                {
                    "posts": [],
                    "code": 0,
                    "error": "Usage: python telegram_browser_scraper.py <username> [proxy] [min_posts]",
                }
            )
        )
        sys.exit(1)

    username = sys.argv[1]
    proxy = sys.argv[2] if len(sys.argv) > 2 and sys.argv[2] != "none" else ""
    min_posts = int(sys.argv[3]) if len(sys.argv) > 3 else 50

    if proxy:
        os.environ["HTTP_PROXY"] = proxy
        os.environ["HTTPS_PROXY"] = proxy

    result = scrape_telegram_channel(username, min_posts)
    print(json.dumps(result))
