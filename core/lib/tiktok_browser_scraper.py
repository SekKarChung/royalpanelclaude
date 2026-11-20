#!/usr/bin/env python3
"""TikTok Browser Scraper using AdsPower + CDP (Chrome-based profile).
Extracts video posts via DOM scroll extraction.
Usage: python tiktok_browser_scraper.py <username> [proxy] [min_posts]
All debug output goes to tiktok_scraper.log, ONLY JSON goes to stdout.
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
ADSPOWER_PROFILE_ID = os.environ.get("ADSPOWER_PROFILE_TIKTOK", "").strip()
RATE_LIMIT_FILE = os.path.join(
    os.environ.get("CRON_RUNTIME_DIR") or os.path.dirname(os.path.abspath(__file__)), ".tiktok_rate_limit.json"
)
RATE_LIMIT_MAX = 120
RATE_LIMIT_WINDOW = 60
HARD_DEADLINE = (
    360  # bumped for batch scrolls  # Absolute max seconds for the entire scrape
)
LOG_FILE = os.path.join(
    os.environ.get("SCRAPER_LOG_DIR") or os.path.dirname(os.path.abspath(__file__)), "tiktok_scraper.log"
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

    # Active endpoint first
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

    # Start endpoint (single attempt to conserve daily limit)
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


def scrape_tiktok_profile(username, min_posts=50):
    """Scrape TikTok profile. Returns dict with 'posts', 'code', 'error'."""
    import uuid

    import websocket

    dlog(f"Starting scrape for @{username}, min_posts={min_posts}")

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

        # Get existing targets and find TikTok page
        ws.send(json.dumps({"id": 1, "method": "Target.getTargets"}))
        targets = None
        while True:
            check_deadline()
            r = json.loads(ws.recv())
            if r.get("id") == 1:
                targets = r.get("result", {}).get("targetInfos", [])
                break

        dlog(f"Found {len(targets)} targets")

        # Find existing TikTok page tab (type='page')
        tiktok_target = None
        blank_tabs = []
        for t in targets:
            if t.get("type") == "page":
                url = t.get("url", "") or ""
                if "tiktok.com" in url:
                    if tiktok_target is None:
                        tiktok_target = t
                elif url == "about:blank" or url == "":
                    blank_tabs.append(t)

        # Clean up stale about:blank tabs from previous interrupted runs.
        # Keep one for reuse if we have no TikTok tab; close all others.
        reusable_blank = None
        extra_blank_ids = []
        if tiktok_target:
            # Have a live TikTok tab → close ALL stale blank tabs
            extra_blank_ids = [
                b.get("targetId") for b in blank_tabs if b.get("targetId")
            ]
        elif blank_tabs:
            # No TikTok tab → reuse the first blank, close the rest
            reusable_blank = blank_tabs[0]
            extra_blank_ids = [
                b.get("targetId") for b in blank_tabs[1:] if b.get("targetId")
            ]
        for bid in extra_blank_ids:
            try:
                ws.send(
                    json.dumps(
                        {
                            "id": 99,
                            "method": "Target.closeTarget",
                            "params": {"targetId": bid},
                        }
                    )
                )
                dlog(f"Cleaned up stale about:blank tab: {bid[:12]}...")
            except Exception as _e:
                dlog(f"Failed to close stale blank tab {bid[:12]}: {_e}")

        _reused_tab = False
        if tiktok_target:
            dlog(f"Using existing TikTok tab: {tiktok_target['targetId'][:12]}...")
            target_id = tiktok_target["targetId"]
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
            dlog(f"Attached to existing tab, session: {session_id}")
            _reused_tab = True
        elif reusable_blank:
            # Reuse an existing about:blank tab (avoids creating yet another blank)
            dlog(
                f"Reusing existing about:blank tab: {reusable_blank['targetId'][:12]}..."
            )
            target_id = reusable_blank["targetId"]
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
            dlog(f"Attached to blank tab, session: {session_id}")
            _reused_tab = True
        else:
            # Fallback: create new target
            dlog("No existing TikTok or blank tab found, creating new target")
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
            dlog(f"Target created: {target_id}")

            # Attach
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
            dlog(f"Session: {session_id}")
            _reused_tab = False

        def cdp(method, params=None):
            """Send CDP command, return result dict. Raises on timeout/error."""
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
            dlog(f"CDP send: {method}")
            start = time.time()
            while True:
                check_deadline()
                elapsed = time.time() - start
                if elapsed > 30:
                    raise Exception(f"CDP '{method}' timeout after {elapsed:.0f}s")
                ws.settimeout(max(1, 30 - elapsed))
                try:
                    r = json.loads(ws.recv())
                except Exception:
                    raise Exception(f"CDP '{method}' recv timeout after {elapsed:.0f}s")
                if r.get("id") == msg_id:
                    if "error" in r:
                        raise Exception(f"CDP '{method}' error: {r['error']}")
                    dlog(f"CDP recv: {method} OK")
                    return r

        def quick_eval(expression, timeout=8):
            """Evaluate JS with short timeout (doesn't block for 30s like cdp).
            Returns the value on success, None on timeout/error."""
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

        # Navigate (skip if already on profile page - preserves TikTok JS state)
        profile_url = f"https://www.tiktok.com/@{urllib.parse.quote(username)}"

        # Check current URL before navigating
        check_deadline()
        ws.send(
            json.dumps(
                {
                    "id": 750,
                    "method": "Runtime.evaluate",
                    "params": {
                        "expression": "window.location.href",
                        "returnByValue": True,
                    },
                    "sessionId": session_id,
                }
            )
        )
        current_url = ""
        try:
            start_check = time.time()
            while time.time() - start_check < 10:
                ws.settimeout(max(1, 10 - (time.time() - start_check)))
                r = json.loads(ws.recv())
                if r.get("id") == 750:
                    current_url = (
                        r.get("result", {}).get("result", {}).get("value", "") or ""
                    )
                    break
        except Exception:
            pass

        already_on_profile = username.lower() in str(
            current_url
        ).lower() and "/video/" not in str(current_url)

        # Session must be active for DOM scraping to work.
        # To activate TikTok cookies, we must navigate to the homepage first so TikTok
        # recognizes the saved session. This is critical: without it, the profile page
        # loads in logged-out state even though cookies exist.
        need_session_restore = not already_on_profile or "/@" in str(current_url)

        if need_session_restore:
            dlog("Navigating to tiktok.com to activate session...")
            ws.send(
                json.dumps(
                    {
                        "id": 888,
                        "method": "Page.navigate",
                        "params": {"url": "https://www.tiktok.com/"},
                        "sessionId": session_id,
                    }
                )
            )
            time.sleep(12)
            check_deadline()

        # After session restore (or if we weren't on profile), navigate to the profile URL
        if not already_on_profile or need_session_restore:
            dlog(f"Navigating to {profile_url}")
            ws.send(
                json.dumps(
                    {
                        "id": 889,
                        "method": "Page.navigate",
                        "params": {"url": profile_url},
                        "sessionId": session_id,
                    }
                )
            )
            dlog("Navigation sent, waiting for page render...")
            time.sleep(30)
            check_deadline()
        else:
            dlog(f"Already on profile with active session: {current_url[:80]}")

        # === SNOWFLAKE ID DOM SCRAPING (batch-based) ===
        # New videos are always at the top (TikTok sorts by "Latest").
        # Strategy: fast top-grab for new videos, then deeper scroll for old videos.
        # Uses small batch CDP calls instead of one giant JS that times out.
        def page_navigate(url, sleep_s=15):
            """Navigate tab to URL and wait. Returns True if navigation was sent."""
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
                time.sleep(sleep_s)
                check_deadline()
                return True
            except Exception as e:
                dlog(f"  Navigate failed: {e}")
                return False

        # --- Page load detection with dead-tab recovery ---
        page_ok = False
        for page_check in (1, 2):
            check_deadline()
            dlog(f"Page load check {page_check}/2...")
            title_val = quick_eval("document.title", timeout=10)
            dlog(f"  Page title: {title_val}")
            has_body = quick_eval(
                "!!(document.body && document.body.innerText && document.body.innerText.length > 50)",
                timeout=8,
            )
            dlog(f"  Has body content: {has_body}")
            if title_val and title_val != "None" and "tiktok" in str(title_val).lower():
                page_ok = True
                break
            if has_body:
                page_ok = True
                break
            # Page dead - create fresh tab
            dlog("  Page blank/dead. Creating fresh target...")
            try:
                import uuid as _uuid

                cid = int(_uuid.uuid4().hex[:8], 16)
                ws.send(
                    json.dumps(
                        {
                            "id": cid,
                            "method": "Target.createTarget",
                            "params": {"url": "about:blank"},
                        }
                    )
                )
                new_target_id = None
                st = time.time()
                while time.time() - st < 15:
                    check_deadline()
                    try:
                        ws.settimeout(5)
                        r = json.loads(ws.recv())
                        if r.get("id") == cid:
                            new_target_id = r.get("result", {}).get("targetId")
                            break
                    except:
                        pass
                if not new_target_id:
                    dlog("  Failed to create target")
                    break
                # Close the OLD dead tab so it doesn't linger in the window
                old_target_id = target_id
                try:
                    ws.send(
                        json.dumps(
                            {
                                "id": cid + 2,
                                "method": "Target.closeTarget",
                                "params": {"targetId": old_target_id},
                            }
                        )
                    )
                    dlog(f"  Closed old dead tab: {old_target_id[:12]}...")
                except Exception as _e:
                    dlog(f"  Could not close old dead tab: {_e}")
                # Track the new tab as our active scrape tab (critical: final cleanup will close THIS)
                target_id = new_target_id
                ws.send(
                    json.dumps(
                        {
                            "id": cid + 1,
                            "method": "Target.attachToTarget",
                            "params": {"targetId": new_target_id, "flatten": True},
                        }
                    )
                )
                st = time.time()
                while time.time() - st < 15:
                    check_deadline()
                    try:
                        ws.settimeout(5)
                        r = json.loads(ws.recv())
                        if r.get("id") == cid + 1:
                            ns = r.get("result", {}).get("sessionId")
                            if ns:
                                session_id = ns
                                dlog(f"  New session: {session_id}")
                            break
                    except:
                        pass
                page_navigate("https://www.tiktok.com/", 10)
                page_navigate(profile_url, 22)
            except Exception as e:
                dlog(f"  Fresh target setup failed: {e}")
                break
        if not page_ok:
            dlog("Page never loaded. Giving up.")
            if target_id and session_id:
                cleanup_scrape_tab(ws, target_id, session_id)
            close_ws()
            return {
                "posts": [],
                "code": 0,
                "error": "TikTok page failed to load (blank page)",
            }

        # ── Error detection: checks if "Something went wrong" is visible ──
        error_check_js = """(function() {
            try {
                var body = (document.body || document.documentElement);
                if (!body) return 'NO_BODY';
                var text = body.innerText || body.textContent || '';
                if (text.indexOf('Something went wrong') >= 0) return 'ERROR_VISIBLE';
                return 'OK';
            } catch(e) { return 'OK'; }
        })()"""

        # ── Single batch scroll + extract (short CDP call, ~10-15s max) ──
        def scroll_batch(num_scrolls=8):
            """Scroll a few times and return current video ID list.
            Small batch to avoid CDP timeout."""
            js = """(async function() {
            try {
                // Fix 'Something went wrong' if visible
                var bodyText = (document.body || document.documentElement).innerText || '';
                if (bodyText.indexOf('Something went wrong') >= 0) {
                    var btns = document.querySelectorAll('button, [role="button"]');
                    for (var b = 0; b < btns.length; b++) {
                        if ((btns[b].innerText||'').trim().toLowerCase()==='refresh') { btns[b].click(); break; }
                    }
                    await new Promise(r => setTimeout(r, 5000));
                }

                // Find the scroll container TikTok uses for the video grid
                var sc = null;
                var selectors = ['[data-e2e="user-post-list"]', '[data-e2e="scroll-list"]',
                                 'div[class*="DivBrowserMode"]', 'div[class*="DivMainContainer"]',
                                 '#main-content-iphone', '#main-content'];
                for (var s = 0; s < selectors.length; s++) {
                    var el = document.querySelector(selectors[s]);
                    if (el && el.scrollHeight > window.innerHeight) { sc = el; break; }
                }

                // Scroll N times
                for (var i = 0; i < @NUM@; i++) {
                    if (sc) sc.scrollBy(0, 900);
                    window.scrollBy(0, 900);
                    await new Promise(r => setTimeout(r, 1000));
                }
                // Brief pause for lazy-loaded content to render
                await new Promise(r => setTimeout(r, 1200));

                // Extract all video IDs from DOM
                var ids = new Set(), extras = [];
                document.querySelectorAll('a[href*="/video/"]').forEach(function(a) {
                    var m = a.href.match(/\\/video\\/(\\d+)/);
                    if (m && !ids.has(m[1])) { ids.add(m[1]); extras.push(m[1]); }
                });

                // Fallback: regex search the full page HTML
                if (extras.length === 0) {
                    var html = document.documentElement.outerHTML || '';
                    var re = /\\/video\\/(\\d+)/g, rm;
                    while ((rm = re.exec(html)) !== null) {
                        if (!ids.has(rm[1])) { ids.add(rm[1]); extras.push(rm[1]); }
                    }
                }

                return JSON.stringify({count: ids.size, ids: extras});
            } catch(e) { return JSON.stringify({error: e.message}); }
        })()""".replace("@NUM@", str(num_scrolls))
            mid = int(uuid.uuid4().hex[:8], 16)
            ws.send(
                json.dumps(
                    {
                        "id": mid,
                        "method": "Runtime.evaluate",
                        "params": {
                            "expression": js,
                            "returnByValue": True,
                            "awaitPromise": True,
                        },
                        "sessionId": session_id,
                    }
                )
            )
            start_t = time.time()
            timeout_s = 30
            while time.time() - start_t < timeout_s:
                check_deadline()
                try:
                    ws.settimeout(max(1, timeout_s - (time.time() - start_t)))
                    r = json.loads(ws.recv())
                except Exception:
                    return None
                if r.get("id") == mid:
                    val = r.get("result", {}).get("result", {}).get("value", None)
                    if not val:
                        return None
                    try:
                        return json.loads(val) if isinstance(val, str) else val
                    except Exception:
                        return None
            return None

        def jump_to_bottom():
            """One big scroll-to-bottom to force-load all lazy content."""
            js = """(async function() {
            try {
                var sc = null;
                var selectors = ['[data-e2e="user-post-list"]', '[data-e2e="scroll-list"]',
                                 'div[class*="DivBrowserMode"]', 'div[class*="DivMainContainer"]',
                                 '#main-content-iphone', '#main-content'];
                for (var s = 0; s < selectors.length; s++) {
                    var el = document.querySelector(selectors[s]);
                    if (el && el.scrollHeight > window.innerHeight) { sc = el; break; }
                }
                if (sc) sc.scrollTo(0, sc.scrollHeight);
                window.scrollTo(0, Math.max(document.body.scrollHeight, sc ? sc.scrollHeight : 0));
                await new Promise(r => setTimeout(r, 3000));
                var ids = new Set(), extras = [];
                document.querySelectorAll('a[href*="/video/"]').forEach(function(a) {
                    var m = a.href.match(/\\/video\\/(\\d+)/);
                    if (m && !ids.has(m[1])) { ids.add(m[1]); extras.push(m[1]); }
                });
                if (extras.length === 0) {
                    var html = document.documentElement.outerHTML || '';
                    var re = /\\/video\\/(\\d+)/g, rm;
                    while ((rm = re.exec(html)) !== null) {
                        if (!ids.has(rm[1])) { ids.add(rm[1]); extras.push(rm[1]); }
                    }
                }
                return JSON.stringify({count: ids.size, ids: extras});
            } catch(e) { return JSON.stringify({error: e.message}); }
        })()"""
            mid = int(uuid.uuid4().hex[:8], 16)
            ws.send(
                json.dumps(
                    {
                        "id": mid,
                        "method": "Runtime.evaluate",
                        "params": {
                            "expression": js,
                            "returnByValue": True,
                            "awaitPromise": True,
                        },
                        "sessionId": session_id,
                    }
                )
            )
            start_t = time.time()
            timeout_s = 20
            while time.time() - start_t < timeout_s:
                check_deadline()
                try:
                    ws.settimeout(max(1, timeout_s - (time.time() - start_t)))
                    r = json.loads(ws.recv())
                except Exception:
                    return None
                if r.get("id") == mid:
                    val = r.get("result", {}).get("result", {}).get("value", None)
                    if not val:
                        return None
                    try:
                        return json.loads(val) if isinstance(val, str) else val
                    except Exception:
                        return None
            return None

        # ── Batch-based deep scroll ──
        # Multiple small CDP calls, each scrolling a bit.
        # This is MUCH more reliable than one giant JS blob.
        def batch_scroll_to_target(target_count, max_batches=20):
            all_ids = set()
            all_extras = []
            stale_batches = 0
            bottom_jumps = 0

            for batch_num in range(1, max_batches + 1):
                check_deadline()

                # First few batches: light scroll to grab top (new) videos fast
                # Then deeper scroll to get all remaining (old) videos
                if batch_num <= 3:
                    result = scroll_batch(5)
                else:
                    result = scroll_batch(10)

                if not result or "error" in result:
                    stale_batches += 1
                    if stale_batches >= 3:
                        break
                    continue

                new_count = 0
                for vid in result.get("ids", []):
                    if vid not in all_ids:
                        all_ids.add(vid)
                        all_extras.append(vid)
                        new_count += 1

                current_total = len(all_ids)
                dlog(f"  Batch {batch_num}: +{new_count} new => {current_total} total")

                if current_total >= target_count:
                    dlog(f"  Target ({target_count}) reached!")
                    break

                if new_count == 0:
                    stale_batches += 1
                    # After 2 stale batches, try a big bottom-jump
                    if stale_batches >= 2 and bottom_jumps < 4:
                        dlog(
                            f"  Stale -> jumping to bottom (attempt {bottom_jumps + 1})"
                        )
                        jump_result = jump_to_bottom()
                        if jump_result and "error" not in jump_result:
                            for vid in jump_result.get("ids", []):
                                if vid not in all_ids:
                                    all_ids.add(vid)
                                    all_extras.append(vid)
                            after_jump = len(all_ids)
                            if after_jump > current_total:
                                dlog(
                                    f"  Jump found {after_jump - current_total} more videos!"
                                )
                                stale_batches = 0
                        bottom_jumps += 1
                        if bottom_jumps >= 4:
                            dlog(f"  Bottom reached after {bottom_jumps} jumps")
                            break
                    elif stale_batches >= 4:
                        dlog(f"  No new videos after {stale_batches} batches - done")
                        break
                else:
                    stale_batches = 0
                    bottom_jumps = 0

            return {"count": len(all_ids), "ids": all_extras}

        # ── Main scrape loop (with retries for error recovery) ──
        all_scroll_data = None

        for attempt in (1, 2, 3):
            dlog(f"=== Scrape attempt {attempt}/3 ===")

            if attempt == 1:
                # Lightweight: check for error, click refresh if needed
                err_state = quick_eval(error_check_js, timeout=6)
                dlog(f"  Error check: {err_state}")
                if err_state == "ERROR_VISIBLE":
                    dlog("  'Something went wrong' - clicking Refresh...")
                    quick_eval(
                        """(function(){
                        var all=document.querySelectorAll('button,[role="button"],div[class*="button"],span[class*="button"]');
                        for(var i=0;i<all.length;i++){
                            var t=(all[i].innerText||all[i].textContent||'').trim().toLowerCase();
                            if(t==='refresh'){all[i].click();return'CLICKED';}
                        } return'NOT_FOUND';
                    })()""",
                        timeout=5,
                    )
                    time.sleep(8)
                all_scroll_data = batch_scroll_to_target(min_posts, max_batches=20)

            elif attempt == 2:
                # Medium: re-navigate to profile
                dlog("  Re-navigating to profile...")
                page_navigate(profile_url, 18)
                all_scroll_data = batch_scroll_to_target(min_posts, max_batches=15)

            else:  # attempt == 3
                # Heavy: full session restore
                dlog("  Full session restore: tiktok.com -> profile...")
                page_navigate("https://www.tiktok.com/", 10)
                page_navigate(profile_url, 18)
                all_scroll_data = batch_scroll_to_target(min_posts, max_batches=12)

            if all_scroll_data and "error" not in all_scroll_data:
                vid_count = all_scroll_data.get("count", 0)
                dlog(f"  -> Found {vid_count} video IDs")
                if vid_count > 0:
                    dlog(f"  SUCCESS on attempt {attempt}!")
                    break
            else:
                err = (
                    all_scroll_data.get("error", "none")
                    if all_scroll_data
                    else "timeout"
                )
                dlog(f"  -> Failed: {err}")

            check_deadline()

        # ── Process results ──
        if not all_scroll_data or "error" in all_scroll_data:
            err = (
                all_scroll_data.get("error", "no data")
                if all_scroll_data
                else "no data after 3 attempts"
            )
            dlog(f"All attempts exhausted: {err}")
            if target_id and session_id:
                cleanup_scrape_tab(ws, target_id, session_id)
            close_ws()
            return {"posts": [], "code": 0, "error": f"Scraping failed: {err}"}

        video_ids = all_scroll_data.get("ids", [])
        dlog(f"Total unique video IDs: {len(video_ids)}")

        if not video_ids:
            dlog("No video IDs found")
            if target_id and session_id:
                cleanup_scrape_tab(ws, target_id, session_id)
            close_ws()
            return {"posts": [], "code": 0, "error": "No videos found on profile"}

        # Convert video IDs to posts with Snowflake timestamps
        all_posts = []
        seen_ids = set()

        for vid in video_ids:
            if vid in seen_ids:
                continue
            seen_ids.add(vid)
            try:
                ts = int(vid) >> 32
                if ts < 1000000000:
                    ts = 0
            except (ValueError, TypeError):
                ts = 0
            all_posts.append(
                {
                    "id": vid,
                    "url": f"https://www.tiktok.com/@{username}/video/{vid}",
                    "time": ts,
                    "likes": 0,
                    "comments": 0,
                    "shares": 0,
                    "caption": "",
                }
            )

        unique_posts = all_posts[:min_posts]
        dlog(f"DONE: {len(unique_posts)} posts (from {len(all_posts)} total)")

        # Cleanup - close scrape tab if other tabs exist, else navigate to about:blank to keep window alive
        if target_id and session_id:
            cleanup_scrape_tab(ws, target_id, session_id)
        close_ws()

        return {
            "posts": unique_posts,
            "code": 200 if unique_posts else 0,
            "error": None,
        }

    except Exception as e:
        dlog(f"ERROR: {e}")
        # On error, also clean up tab safely
        if target_id and session_id:
            try:
                cleanup_scrape_tab(ws, target_id, session_id)
            except Exception:
                pass
        close_ws()
        return {"posts": [], "code": 0, "error": f"Scraping error: {e}"}


# --- Main ---
if __name__ == "__main__":
    try:
        username = sys.argv[1] if len(sys.argv) > 1 else ""
        proxy = (
            sys.argv[2]
            if len(sys.argv) > 2 and sys.argv[2] and sys.argv[2].lower() != "none"
            else None
        )
        min_posts = int(sys.argv[3]) if len(sys.argv) > 3 else 50

        if not username:
            result = {"posts": [], "code": 0, "error": "No username provided"}
        else:
            result = scrape_tiktok_profile(username, min_posts)

        # CRITICAL: Only JSON on stdout
        print(json.dumps(result))
    except Exception as e:
        print(json.dumps({"posts": [], "code": 0, "error": f"Fatal: {e}"}))
