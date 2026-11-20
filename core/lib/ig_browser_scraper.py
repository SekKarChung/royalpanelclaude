#!/usr/bin/env python3
"""
Instagram Browser Scraper using AdsPower (raw CDP via websocket-client) + Playwright fallback.
AdsPower browser stays running between calls for reuse.

Usage: python ig_browser_scraper.py <username> [proxy_url] [min_posts] [feed_type]
  feed_type: 'posts' (default) OR 'reels' (for Instagram Auto Reel Views package 12)

Output: JSON array of posts to stdout
"""

import json
import os
import random
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

# ──────────────────────────────────────────────────
# ADSPOWER CONFIGURATION
# ──────────────────────────────────────────────────
ADSPOWER_API_URL = os.environ.get("ADSPOWER_API_URL", "http://local.adspower.net:50325").rstrip("/")
ADSPOWER_API_KEY = os.environ.get("ADSPOWER_API_KEY", "").strip()
ADSPOWER_PROFILE_ID = os.environ.get("ADSPOWER_PROFILE_INSTAGRAM", "").strip()

# ──── ADSPOWER RATE LIMITING (120 requests/minute) ────
ADSPOWER_RATE_LIMIT_FILE = os.path.join(
    os.environ.get("CRON_RUNTIME_DIR") or os.path.dirname(os.path.abspath(__file__)), ".adspower_rate_limit.json"
)
ADSPOWER_MAX_RPM = 120
ADSPOWER_WINDOW_SEC = 60


def _load_rate_limit_timestamps():
    """Load recent AdsPower API request timestamps from shared file."""
    try:
        if os.path.exists(ADSPOWER_RATE_LIMIT_FILE):
            with open(ADSPOWER_RATE_LIMIT_FILE, "r", encoding="utf-8") as f:
                data = json.load(f)
                now = time.time()
                return [
                    ts
                    for ts in data.get("requests", [])
                    if now - ts < ADSPOWER_WINDOW_SEC
                ]
    except Exception:
        pass
    return []


def _save_rate_limit_timestamps(timestamps):
    """Save AdsPower API request timestamps to shared file."""
    try:
        tmp_path = ADSPOWER_RATE_LIMIT_FILE + ".tmp"
        with open(tmp_path, "w", encoding="utf-8") as f:
            json.dump({"requests": timestamps}, f)
        os.replace(tmp_path, ADSPOWER_RATE_LIMIT_FILE)
    except Exception:
        pass


def adspower_rate_limit_wait():
    """
    Lightweight AdsPower API rate limiter (120 req/min sliding window).
    Only sleeps when genuinely near the limit — normal operation has zero overhead.
    """
    now = time.time()
    timestamps = _load_rate_limit_timestamps()
    recent = [ts for ts in timestamps if now - ts < ADSPOWER_WINDOW_SEC]

    if len(recent) >= ADSPOWER_MAX_RPM:
        oldest = min(recent)
        sleep_time = (ADSPOWER_WINDOW_SEC - (now - oldest)) + random.uniform(0.05, 0.2)
        if sleep_time > 0:
            print(
                json.dumps(
                    {
                        "info": f"AdsPower rate limit: sleeping {sleep_time:.2f}s (window {len(recent)}/{ADSPOWER_MAX_RPM})"
                    }
                ),
                file=sys.stderr,
            )
            time.sleep(sleep_time)
            now = time.time()
            recent = [ts for ts in recent if now - ts < ADSPOWER_WINDOW_SEC]

    recent.append(now)
    _save_rate_limit_timestamps(recent)


def start_adspower_browser():
    """Start or get running AdsPower browser.
    Returns (browser_ws_url, debug_port, error_string).
    browser_ws_url and debug_port are None on failure."""
    if not ADSPOWER_API_KEY or not ADSPOWER_PROFILE_ID:
        return None, None, "AdsPower credentials or profile are not configured"
    # Enforce rate limit before making the API call
    adspower_rate_limit_wait()

    try:
        url = (
            f"{ADSPOWER_API_URL}/api/v1/browser/start"
            f"?user_id={urllib.parse.quote(ADSPOWER_PROFILE_ID, safe='')}"
            f"&open_tabs=1"
        )
        request = urllib.request.Request(
            url, headers={"Authorization": f"Bearer {ADSPOWER_API_KEY}"}
        )
        with urllib.request.urlopen(request, timeout=30) as resp:
            result = json.loads(resp.read().decode("utf-8"))

        # Retry once if empty (AdsPower sometimes returns empty on first call)
        if result.get("code") == 0 and not result.get("data", {}).get("ws", {}).get(
            "puppeteer"
        ):
            time.sleep(5)
            with urllib.request.urlopen(request, timeout=30) as resp:
                result = json.loads(resp.read().decode("utf-8"))

        if result.get("code") != 0:
            return None, None, f"AdsPower error: {result.get('msg', 'unknown')}"

        ws_url = result.get("data", {}).get("ws", {}).get("puppeteer")
        if not ws_url:
            return None, None, "AdsPower did not return a CDP websocket URL"

        debug_port = result.get("data", {}).get("debug_port")
        if not debug_port:
            # Infer from WS URL: ws://127.0.0.1:PORT/devtools/...
            import re as _re

            m = _re.search(r":(\d+)/", ws_url)
            debug_port = m.group(1) if m else None

        return ws_url, debug_port, None

    except Exception as e:
        return None, None, f"AdsPower start failed: {e}"


def shortcode_to_media_id(shortcode):
    """Convert Instagram shortcode to numeric media_id."""
    alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_"
    media_id = 0
    for char in shortcode:
        media_id = media_id * 64 + alphabet.index(char)
    return media_id


def fetch_post_detail(shortcode, cookies_dict, headers):
    """Fetch post metadata for a given shortcode using multiple methods."""
    import requests as req

    # Method 1: Mobile API media info endpoint
    try:
        media_id = shortcode_to_media_id(shortcode)
        info_url = f"https://i.instagram.com/api/v1/media/{media_id}/info/"
        resp = req.get(info_url, headers=headers, cookies=cookies_dict, timeout=30)
        if resp.status_code == 200:
            data = resp.json()
            items = data.get("items", [])
            if items:
                item = items[0]
                caption = item.get("caption", {})
                caption_text = (
                    caption.get("text", "")
                    if isinstance(caption, dict)
                    else (caption or "")
                )
                return {
                    "id": shortcode,
                    "url": f"https://www.instagram.com/p/{shortcode}/",
                    "time": item.get("taken_at", int(time.time())),
                    "likes": item.get("like_count", 0),
                    "comments": item.get("comment_count", 0),
                    "caption": caption_text,
                }
    except Exception:
        pass

    # Method 2: Web ?__a=1 endpoint
    try:
        resp = req.get(
            f"https://www.instagram.com/p/{shortcode}/?__a=1&__d=dis",
            headers=headers,
            cookies=cookies_dict,
            timeout=30,
        )
        if resp.status_code == 200:
            data = resp.json()
            media = (
                data.get("items", [{}])[0]
                if "items" in data
                else data.get("graphql", {}).get("shortcode_media", {})
            )
            if media:
                taken_at = media.get(
                    "taken_at_timestamp", media.get("taken_at", int(time.time()))
                )
                likes = media.get(
                    "like_count",
                    media.get("edge_media_preview_like", {}).get("count", 0),
                )
                comments = media.get(
                    "comment_count",
                    media.get("edge_media_to_comment", {}).get("count", 0),
                )
                caption_obj = media.get("caption") or media.get(
                    "edge_media_to_caption", {}
                ).get("edges", [{}])[0].get("node", {})
                caption_text = (
                    caption_obj.get("text", "") if isinstance(caption_obj, dict) else ""
                )
                return {
                    "id": shortcode,
                    "url": f"https://www.instagram.com/p/{shortcode}/",
                    "time": taken_at,
                    "likes": likes,
                    "comments": comments,
                    "caption": caption_text,
                }
    except Exception:
        pass

    return None


def fetch_missing_posts(username, existing_posts, cookies_dict, headers):
    """
    Try to find posts that the mobile feed API missed (e.g., Reels, restricted posts).
    Uses ?__a=1 and page HTML scraping as secondary sources.
    """
    import requests as req

    existing_codes = {p["id"] for p in existing_posts}
    missing_posts = []
    found_codes = set()

    # Method 1: Try ?__a=1&__d=dis on profile page
    try:
        resp = req.get(
            f"https://www.instagram.com/{username}/?__a=1&__d=dis",
            headers=headers,
            cookies=cookies_dict,
            timeout=30,
        )
        if resp.status_code == 200:
            data = resp.json()
            edges = (
                data.get("graphql", {})
                .get("user", {})
                .get("edge_owner_to_timeline_media", {})
                .get("edges", [])
            )
            for edge in edges:
                node = edge.get("node", {})
                shortcode = node.get("shortcode")
                if (
                    shortcode
                    and shortcode not in existing_codes
                    and shortcode not in found_codes
                ):
                    detail = fetch_post_detail(shortcode, cookies_dict, headers)
                    if detail:
                        missing_posts.append(detail)
                        found_codes.add(shortcode)
    except Exception:
        pass

    # Method 2: Scrape profile page HTML for shortcodes
    if not missing_posts:
        try:
            resp = req.get(
                f"https://www.instagram.com/{username}/",
                headers=headers,
                cookies=cookies_dict,
                timeout=30,
            )
            html = resp.text
            shortcodes = set(re.findall(r'"shortcode":"([A-Za-z0-9_-]+)"', html))
            shortcodes.update(re.findall(r'href="/p/([A-Za-z0-9_-]+)/"', html))
            shortcodes.update(re.findall(r'href="/reel/([A-Za-z0-9_-]+)/"', html))
            for sc in shortcodes:
                if sc not in existing_codes and sc not in found_codes:
                    detail = fetch_post_detail(sc, cookies_dict, headers)
                    if detail:
                        missing_posts.append(detail)
                        found_codes.add(sc)
        except Exception:
            pass

    return missing_posts


def _is_reel_item(item):
    """Return True if a feed item is a Reel (clips product type or video media_type)."""
    try:
        if (item.get("product_type") or "").lower() == "clips":
            return True
        # media_type 2 = video; combined with clips_metadata presence it's a reel
        if item.get("media_type") == 2 and item.get("clips_metadata"):
            return True
    except Exception:
        pass
    return False


def _build_post(item, feed_type):
    """Normalize a feed item to the common post dict shape."""
    code = item.get("code")
    if not code:
        return None
    caption = item.get("caption", {})
    caption_text = (
        caption.get("text", "") if isinstance(caption, dict) else (caption or "")
    )
    # For reel feed, emit /reel/<code>/ URLs so downstream providers can
    # distinguish them; fall back to /p/<code>/ for regular posts.
    url_path = "reel" if feed_type == "reels" else "p"
    view_count = (
        item.get("play_count")
        or item.get("view_count")
        or item.get("ig_play_count")
        or 0
    )
    return {
        "id": code,
        "url": f"https://www.instagram.com/{url_path}/{code}/",
        "time": item.get("taken_at", int(time.time())),
        "likes": item.get("like_count", 0),
        "comments": item.get("comment_count", 0),
        "views": view_count,
        "caption": caption_text,
    }


def scrape_with_adspower_cdp(
    username, ws_url, min_posts=50, feed_type="posts", debug_port=None
):
    """
    Scrape Instagram posts using AdsPower browser session.
    Extracts cookies via CDP, then uses i.instagram.com mobile API
    to get actual posts with the logged-in session.
    Paginates through feed to collect at least min_posts.
    When feed_type == 'reels', pre-warms the /reels tab and filters the
    feed items to clips only, and emits /reel/<code>/ URLs.

    IMPORTANT: AdsPower's Chrome build does not properly route session-level
    CDP responses through the browser-level WebSocket (flatten mode broken).
    We therefore connect to the **page-level** DevTools WebSocket directly
    via http://127.0.0.1:{debug_port}/json, which works perfectly.
    """
    import uuid

    import requests as req
    import websocket

    def cdp_send(ws_conn, method, params=None):
        msg_id = int(uuid.uuid4().hex[:8], 16)
        ws_conn.send(
            json.dumps({"id": msg_id, "method": method, "params": params or {}})
        )
        while True:
            resp = json.loads(ws_conn.recv())
            if resp.get("id") == msg_id:
                return resp

    try:
        # --- Resolve debug_port if not provided ---
        if not debug_port:
            m = re.search(r":(\d+)/", ws_url)
            debug_port = m.group(1) if m else None
        if not debug_port:
            return {
                "posts": [],
                "code": 0,
                "error": "Cannot resolve debug port from WS URL",
                "source": "adspower_mobile_api",
            }

        # --- G3: use browser-level WS to clean up stale tabs first ---
        browser_ws = None
        try:
            browser_ws = websocket.create_connection(
                ws_url, timeout=10, suppress_origin=True
            )

            existing_targets = []
            try:
                resp = cdp_send(browser_ws, "Target.getTargets")
                existing_targets = resp.get("result", {}).get("targetInfos", []) or []
            except Exception:
                pass

            page_targets = [t for t in existing_targets if t.get("type") == "page"]
            stale_ig_tabs = []
            for t in page_targets:
                tab_url = (t.get("url") or "").lower()
                if "instagram.com" in tab_url:
                    stale_ig_tabs.append(t.get("targetId"))

            # Close stale IG tabs (leave at least 2 alive: AdsPower start + blank)
            remaining_pages = len(page_targets)
            for stale_id in stale_ig_tabs:
                if remaining_pages <= 2:
                    break
                try:
                    cdp_send(browser_ws, "Target.closeTarget", {"targetId": stale_id})
                    remaining_pages -= 1
                except Exception:
                    pass

        except Exception:
            pass
        finally:
            if browser_ws:
                try:
                    browser_ws.close()
                except Exception:
                    pass

        # --- Find a usable page tab via /json endpoint ---
        # Priority: 1) about:blank tab, 2) any non-extension page tab
        # We navigate it to IG anyway, so the current URL doesn't matter.
        json_url = f"http://127.0.0.1:{debug_port}/json"
        pages = json.loads(
            urllib.request.urlopen(json_url, timeout=10).read().decode("utf-8")
        )
        page_ws_url = None
        fallback_ws_url = None
        for p in pages:
            if p.get("type") != "page":
                continue
            purl = (p.get("url") or "").lower()
            ws = p.get("webSocketDebuggerUrl")
            if not ws:
                continue
            # Prefer about:blank
            if purl in ("about:blank", ""):
                page_ws_url = ws
                break
            # Any non-extension page as fallback (AdsPower start, etc.)
            if not purl.startswith("chrome-extension://") and fallback_ws_url is None:
                fallback_ws_url = ws
        if not page_ws_url:
            page_ws_url = fallback_ws_url

        if not page_ws_url:
            # No usable tab — create one via browser-level CDP
            try:
                b_ws = websocket.create_connection(
                    ws_url, timeout=10, suppress_origin=True
                )
                cid = int(uuid.uuid4().hex[:8], 16)
                b_ws.send(
                    json.dumps(
                        {
                            "id": cid,
                            "method": "Target.createTarget",
                            "params": {"url": "about:blank"},
                        }
                    )
                )
                new_tid = None
                while True:
                    r = json.loads(b_ws.recv())
                    if r.get("id") == cid:
                        new_tid = r.get("result", {}).get("targetId")
                        break
                b_ws.close()
                if new_tid:
                    time.sleep(0.5)
                    pages = json.loads(
                        urllib.request.urlopen(json_url, timeout=10)
                        .read()
                        .decode("utf-8")
                    )
                    for p in pages:
                        if p.get("id") == new_tid or (
                            p.get("url", "").lower() == "about:blank"
                        ):
                            page_ws_url = p.get("webSocketDebuggerUrl")
                            if page_ws_url:
                                break
            except Exception:
                pass

        if not page_ws_url:
            return {
                "posts": [],
                "code": 0,
                "error": "No usable tab found and could not create one",
                "source": "adspower_mobile_api",
            }

        # --- Connect to page-level WS (no sessionId needed) ---
        ws = websocket.create_connection(page_ws_url, timeout=30, suppress_origin=True)

        def page_send(method, params=None):
            """Send CDP command to the page-level WS and wait for response."""
            msg_id = int(uuid.uuid4().hex[:8], 16)
            ws.send(
                json.dumps({"id": msg_id, "method": method, "params": params or {}})
            )
            while True:
                resp = json.loads(ws.recv())
                if resp.get("id") == msg_id:
                    return resp

        # Navigate to Instagram to establish session.
        # CRITICAL ordering (F1/F2/F3):
        #   1. ALWAYS warm up on https://www.instagram.com/ first.
        #   2. Poll Network.getCookies until sessionid appears.
        #   3. For reels, navigate to /<user>/reels/ AFTER cookies captured.
        page_send("Page.navigate", {"url": "https://www.instagram.com/"})
        page_send("Network.enable")

        cookies_dict = {}
        deadline = time.time() + 10.0
        poll_sleep = 0.5
        while time.time() < deadline:
            time.sleep(poll_sleep)
            try:
                resp = page_send(
                    "Network.getCookies",
                    {
                        "urls": [
                            "https://www.instagram.com/",
                            "https://i.instagram.com/",
                            "https://www.instagram.com",
                        ]
                    },
                )
                raw_cookies = resp.get("result", {}).get("cookies", []) or []
            except Exception:
                raw_cookies = []
            cookies_dict = {c["name"]: c["value"] for c in raw_cookies if c.get("name")}
            if "sessionid" in cookies_dict and cookies_dict["sessionid"]:
                break
            poll_sleep = min(poll_sleep + 0.3, 1.5)

        # Secondary warmup for reels.
        if feed_type == "reels":
            try:
                page_send(
                    "Page.navigate",
                    {"url": f"https://www.instagram.com/{username}/reels/"},
                )
                time.sleep(random.uniform(1.0, 2.0))
            except Exception:
                pass

        # Navigate tab back to about:blank so browser rests clean.
        try:
            page_send("Page.navigate", {"url": "about:blank"})
            time.sleep(0.3)
        except Exception:
            pass

        try:
            ws.close()
        except Exception:
            pass

        if not cookies_dict:
            return {
                "posts": [],
                "code": 0,
                "error": "No cookies extracted from AdsPower (profile may not be logged into Instagram)",
                "source": "adspower_mobile_api",
            }
        if "sessionid" not in cookies_dict:
            # Cookies present but no sessionid — profile is anonymous.
            # Caller will fall through to the anonymous HTML fallback.
            return {
                "posts": [],
                "code": 0,
                "error": "AdsPower profile is not logged into Instagram (no sessionid cookie)",
                "source": "adspower_mobile_api",
            }

        # Headers for API requests
        headers = {
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; rv:138.0) Gecko/20100101 Firefox/138.0",
            "X-IG-App-ID": "936619743392459",
            "X-Requested-With": "XMLHttpRequest",
        }

        # Step 1: Get user ID + total post count from web_profile_info
        api_url = f"https://www.instagram.com/api/v1/users/web_profile_info/?username={username}"
        resp = req.get(api_url, headers=headers, cookies=cookies_dict, timeout=30)
        user_data = resp.json().get("data", {}).get("user", {})
        user_id = user_data.get("id")
        web_media = user_data.get("edge_owner_to_timeline_media", {})
        total_post_count = web_media.get("count", 0)

        if not user_id:
            # Fallback: try to get user_id from mobile API
            resp2 = req.get(
                f"https://i.instagram.com/api/v1/users/{username}/usernameinfo/",
                headers=headers,
                cookies=cookies_dict,
                timeout=30,
            )
            user_id = resp2.json().get("pk") if resp2.status_code == 200 else None

        if not user_id:
            return {
                "posts": [],
                "code": 0,
                "error": f"Could not find user ID for {username}",
                "source": "adspower_mobile_api",
            }

        # Step 2: Fetch posts via the appropriate API.
        # For reels (feed_type == 'reels'), use the DEDICATED clips/user API
        # which returns ALL reels — including those NOT shared to the profile
        # grid. The generic feed/user API only surfaces grid-visible reels,
        # causing under-counting (e.g. 37/50 when 50+ reels exist).
        all_items = []
        max_id = None
        max_pages = 20
        request_timeout = 45

        if feed_type == "reels":
            # ──── REELS-SPECIFIC: /api/v1/clips/user/ (POST) ────
            for page in range(max_pages):
                clips_url = f"https://i.instagram.com/api/v1/clips/user/"
                payload = {
                    "target_user_id": user_id,
                    "page_size": 50,
                }
                if max_id:
                    payload["max_id"] = max_id

                resp = None
                for attempt in range(3):
                    try:
                        resp = req.post(
                            clips_url,
                            headers=headers,
                            cookies=cookies_dict,
                            data=payload,
                            timeout=request_timeout,
                        )
                        break
                    except (
                        req.exceptions.Timeout,
                        req.exceptions.ConnectionError,
                    ) as e:
                        if attempt < 2:
                            wait = random.uniform(2, 4)
                            print(
                                json.dumps(
                                    {
                                        "info": f"Clips page {page} attempt {attempt + 1} failed ({type(e).__name__}), retrying in {wait:.1f}s"
                                    }
                                ),
                                file=sys.stderr,
                            )
                            time.sleep(wait)
                        else:
                            print(
                                json.dumps(
                                    {
                                        "info": f"Clips page {page} failed after 3 attempts"
                                    }
                                ),
                                file=sys.stderr,
                            )

                if resp is None or resp.status_code != 200:
                    # If clips API fails, fall through to grid feed below.
                    print(
                        json.dumps(
                            {
                                "info": f"Clips API HTTP {resp.status_code if resp else 'None'}, falling back to grid feed"
                            }
                        ),
                        file=sys.stderr,
                    )
                    all_items = []  # reset so grid-feed path runs
                    break

                data = resp.json()
                # clips/user nests items under "items" list, each with a
                # "media" sub-object that matches the feed/user item shape.
                raw_items = data.get("items", [])
                for ri in raw_items:
                    media = ri.get("media") or ri
                    all_items.append(media)

                paging = data.get("paging_info", {})
                if not paging.get("more_available", False):
                    break

                next_max_id = paging.get("max_id") or data.get("max_id")
                if not next_max_id:
                    break
                max_id = next_max_id

                if len(all_items) >= min_posts:
                    break

                time.sleep(random.uniform(0.3, 0.8))

            # If clips API returned results, skip the grid feed path.
            if all_items:
                print(
                    json.dumps(
                        {
                            "info": f"Clips API returned {len(all_items)} reels across {page + 1} pages"
                        }
                    ),
                    file=sys.stderr,
                )

        # ──── GRID FEED: /api/v1/feed/user/ (GET) ────
        # Used for posts feed, OR as fallback if clips API failed/returned 0.
        if not all_items:
            max_id = None
            for page in range(max_pages):
                params = {"count": 50}
                if max_id:
                    params["max_id"] = max_id

                feed_url = f"https://i.instagram.com/api/v1/feed/user/{user_id}/"

                resp = None
                for attempt in range(3):
                    try:
                        resp = req.get(
                            feed_url,
                            headers=headers,
                            cookies=cookies_dict,
                            timeout=request_timeout,
                            params=params,
                        )
                        break
                    except (
                        req.exceptions.Timeout,
                        req.exceptions.ConnectionError,
                    ) as e:
                        if attempt < 2:
                            wait = random.uniform(2, 4)
                            print(
                                json.dumps(
                                    {
                                        "info": f"Page {page} attempt {attempt + 1} failed ({type(e).__name__}), retrying in {wait:.1f}s"
                                    }
                                ),
                                file=sys.stderr,
                            )
                            time.sleep(wait)
                        else:
                            print(
                                json.dumps(
                                    {
                                        "info": f"Page {page} failed after 3 attempts ({type(e).__name__}), stopping pagination"
                                    }
                                ),
                                file=sys.stderr,
                            )

                if resp is None or resp.status_code != 200:
                    break

                data = resp.json()
                items = data.get("items", [])
                all_items.extend(items)

                if not data.get("more_available"):
                    break

                next_max_id = data.get("next_max_id")
                if not next_max_id:
                    if items:
                        last_pk = items[-1].get("pk") or items[-1].get("id")
                        if last_pk:
                            next_max_id = f"{last_pk}_{user_id}"
                    if not next_max_id:
                        break

                max_id = next_max_id

                # G1: for reels feed, count ONLY items that pass the clips filter
                if feed_type == "reels":
                    reels_so_far = sum(1 for it in all_items if _is_reel_item(it))
                    if reels_so_far >= min_posts:
                        break
                else:
                    if len(all_items) >= min_posts:
                        break

                time.sleep(random.uniform(0.3, 0.8))

        posts = []
        for item in all_items:
            # When scraping reels, filter out non-reel items up-front so the
            # parent cron only gets clips.
            if feed_type == "reels" and not _is_reel_item(item):
                continue
            built = _build_post(item, feed_type)
            if built:
                posts.append(built)

        # Step 3: Recover missing posts that mobile API skips. Skip for reels
        # feed because fetch_missing_posts emits /p/ URLs and can't cheaply
        # verify clips-ness per shortcode without another API round-trip.
        if (
            feed_type != "reels"
            and total_post_count > 0
            and len(posts) < total_post_count
        ):
            missing = fetch_missing_posts(username, posts, cookies_dict, headers)
            if missing:
                posts.extend(missing)
                print(
                    json.dumps(
                        {
                            "info": f"Recovered {len(missing)} missing posts (total: {len(posts)}/{total_post_count})"
                        }
                    ),
                    file=sys.stderr,
                )

        return {
            "posts": posts,
            "code": 200 if posts else 0,
            "error": None if posts else "No posts found",
            "source": "adspower_mobile_api",
        }

    except Exception as e:
        return {
            "posts": [],
            "code": 0,
            "error": f"CDP error: {e}",
            "source": "adspower_mobile_api",
        }


def scrape_with_playwright(username, proxy=None, min_posts=50, feed_type="posts"):
    """Fallback: Scrape using Playwright + built-in Chromium.
    Honors feed_type the same way as scrape_with_adspower_cdp.
    """
    import requests as req
    from playwright.sync_api import sync_playwright

    proxy_config = {"server": proxy} if proxy else None
    user_agents = [
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/135.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/134.0.0.0 Safari/537.36",
    ]
    user_agent = random.choice(user_agents)

    posts = []
    error = None

    with sync_playwright() as p:
        browser = p.chromium.launch(
            headless=True,
            proxy=proxy_config,
            args=[
                "--disable-blink-features=AutomationControlled",
                "--disable-web-security",
                "--no-first-run",
                "--no-default-browser-check",
                "--disable-background-networking",
                "--disable-sync",
                "--disable-domain-reliability",
                "--disable-component-update",
                "--password-store=basic",
                "--use-mock-keychain",
            ],
        )
        context = browser.new_context(
            user_agent=user_agent,
            viewport={"width": 1920, "height": 1080},
            locale="en-US",
            timezone_id="America/New_York",
            storage_state=None,
        )
        page = context.new_page()

        # Extract cookies after navigating to Instagram. For reels feed, warm
        # up directly on the /<user>/reels tab to match scrape intent.
        warmup_url = (
            f"https://www.instagram.com/{username}/reels/"
            if feed_type == "reels"
            else "https://www.instagram.com/"
        )
        page.goto(warmup_url, wait_until="domcontentloaded", timeout=30000)
        time.sleep(random.uniform(1.5, 3.0))
        cookies = context.cookies()
        cookies_dict = {c["name"]: c["value"] for c in cookies if c.get("name")}

        headers = {
            "User-Agent": user_agent,
            "X-IG-App-ID": "936619743392459",
            "X-Requested-With": "XMLHttpRequest",
        }

        # Get user ID from web_profile_info
        api_url = f"https://www.instagram.com/api/v1/users/web_profile_info/?username={username}"
        try:
            resp = req.get(api_url, headers=headers, cookies=cookies_dict, timeout=30)
            user_data = resp.json().get("data", {}).get("user", {})
            user_id = user_data.get("id")
        except Exception as e:
            user_id = None
            error = f"web_profile_info failed: {e}"

        if user_id:
            # Fetch posts from mobile feed API with pagination
            all_items = []
            max_id = None
            max_pages = 15  # Safety limit

            for page in range(max_pages):
                params = {"count": 50}
                if max_id:
                    params["max_id"] = max_id

                feed_url = f"https://i.instagram.com/api/v1/feed/user/{user_id}/"
                try:
                    resp = req.get(
                        feed_url,
                        headers=headers,
                        cookies=cookies_dict,
                        timeout=30,
                        params=params,
                    )
                    if resp.status_code == 200:
                        data = resp.json()
                        items = data.get("items", [])
                        all_items.extend(items)

                        if not data.get("more_available"):
                            break

                        next_max_id = data.get("next_max_id")
                        if not next_max_id:
                            if items:
                                next_max_id = items[-1].get("pk") or items[-1].get("id")
                            if not next_max_id:
                                break

                        max_id = next_max_id

                        if len(all_items) >= min_posts:
                            break

                        time.sleep(random.uniform(0.5, 1.5))  # Be polite between pages
                    else:
                        error = f"Feed API returned {resp.status_code}"
                        break
                except Exception as e:
                    error = f"Feed API failed: {e}"
                    break

            for item in all_items:
                if feed_type == "reels" and not _is_reel_item(item):
                    continue
                built = _build_post(item, feed_type)
                if built:
                    posts.append(built)

        browser.close()

    return {
        "posts": posts,
        "code": 200 if posts else 0,
        "error": error if not posts else None,
        "source": "chromium",
    }


def _scrape_reels_html_anonymous(username, min_posts=50):
    """Anonymous HTML fallback for reel feed (package 12).

    When AdsPower cookies are unavailable, the mobile Feed API and Playwright
    fallback both 401. This function uses *unauthenticated* public endpoints
    to extract reel shortcodes from the profile page(s) — no login required.

    Strategy:
      1. GET https://www.instagram.com/<user>/reels/ — reels-only server render.
      2. GET https://www.instagram.com/<user>/           — recent content (mix).
      3. Regex-scan HTML for `/reel/<code>/` and `"shortcode":"<code>"` where
         the surrounding context indicates a clip/reel.

    post["time"] is set to 0 (unknown → treated as "old" by the cron), which is
    correct for most reels and safely satisfies the old-posts budget first.

    Returns dict in the standard scraper shape.
    """
    import requests as req

    headers = {
        "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
        "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36",
        "Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8",
        "Accept-Language": "en-US,en;q=0.9",
    }

    shortcodes = []
    seen = set()

    def _add(codes):
        for c in codes:
            if c and c not in seen and re.match(r"^[A-Za-z0-9_-]{5,20}$", c):
                seen.add(c)
                shortcodes.append(c)

    urls = [
        f"https://www.instagram.com/{username}/reels/",
        f"https://www.instagram.com/{username}/",
    ]

    last_error = None
    for url in urls:
        try:
            resp = req.get(url, headers=headers, timeout=25, allow_redirects=True)
            if resp.status_code != 200 or not resp.text:
                last_error = f"HTTP {resp.status_code} on {url}"
                continue
            html = resp.text
            # Primary: href="/reel/<code>/"
            _add(re.findall(r'href="/reel/([A-Za-z0-9_-]+)/', html))
            # Secondary: JSON-embedded shortcodes near product_type="clips"
            for m in re.finditer(
                r'"shortcode":"([A-Za-z0-9_-]+)"[^{}]{0,300}?"product_type":"clips"',
                html,
            ):
                _add([m.group(1)])
            # Tertiary: product_type first, shortcode after (other serialization order)
            for m in re.finditer(
                r'"product_type":"clips"[^{}]{0,300}?"shortcode":"([A-Za-z0-9_-]+)"',
                html,
            ):
                _add([m.group(1)])
            if len(shortcodes) >= min_posts:
                break
        except Exception as e:
            last_error = f"{type(e).__name__}: {e}"

    posts = []
    for code in shortcodes[: max(min_posts, 50)]:
        posts.append(
            {
                "id": code,
                "url": f"https://www.instagram.com/reel/{code}/",
                "time": 0,  # unknown → cron classifies as OLD (correct default)
                "likes": 0,
                "comments": 0,
                "views": 0,
                "caption": "",
            }
        )

    return {
        "posts": posts,
        "code": 200 if posts else 0,
        "error": None if posts else (last_error or "No reel shortcodes found in HTML"),
        "source": "anonymous_html_reels",
    }


def scrape_instagram_browser(username, proxy=None, min_posts=50, feed_type="posts"):
    """Read public profile links and their publication dates with Chromium."""
    from playwright.sync_api import TimeoutError as BrowserTimeout
    from playwright.sync_api import sync_playwright
    from self_hosted_scraper import publication_time
    from urllib.parse import urlsplit

    if not re.fullmatch(r"[A-Za-z0-9_.]{1,30}", username):
        return {"posts": [], "code": 0, "error": "Invalid Instagram profile identifier"}

    posts = {}
    errors = []
    deadline = time.monotonic() + 60
    with sync_playwright() as playwright:
        proxy = proxy or os.environ.get("SCRAPER_PROXY", "").strip() or None
        browser = playwright.chromium.launch(
            headless=True, proxy={"server": proxy} if proxy else None
        )
        try:
            state_path = os.environ.get("SCRAPER_INSTAGRAM_STATE", "")
            page = browser.new_page(
                storage_state=state_path if state_path and os.path.isfile(state_path) else None
            )
            page.goto(
                f"https://www.instagram.com/{username}/" + ("reels/" if feed_type == "reels" else ""),
                wait_until="domcontentloaded", timeout=25000,
            )
            page.wait_for_timeout(4000)
            selector = 'a[href*="/reel/"]' if feed_type == "reels" else 'a[href*="/p/"]'
            links = page.locator(selector).evaluate_all(
                "elements => [...new Set(elements.map(element => element.href))]"
            )
            for _ in range(3):
                if len(links) >= min_posts or time.monotonic() >= deadline:
                    break
                page.mouse.wheel(0, 2500)
                page.wait_for_timeout(1000)
                updated = page.locator(selector).evaluate_all(
                    "elements => [...new Set(elements.map(element => element.href))]"
                )
                if len(updated) == len(links):
                    break
                links = updated
            kind = "reel" if feed_type == "reels" else "p"
            for link in links:
                if time.monotonic() >= deadline or len(posts) >= min_posts:
                    break
                target = urlsplit(link)
                match = re.fullmatch(rf"/(?:{re.escape(username)}/)?{kind}/([A-Za-z0-9_-]+)/?", target.path, re.I)
                if target.hostname not in {"instagram.com", "www.instagram.com"} or not match:
                    continue
                code = match[1]
                if code in posts:
                    continue
                try:
                    url = f"https://www.instagram.com/{kind}/{code}/"
                    page.goto(url, wait_until="domcontentloaded", timeout=12000)
                    timestamp = page.locator("time[datetime]").first.get_attribute("datetime", timeout=5000)
                    published = publication_time(timestamp)
                    if published:
                        posts[code] = {"id": code, "url": url, "time": published}
                except BrowserTimeout as exc:
                    errors.append(type(exc).__name__)
            if not links:
                errors.append("No public post links found")
        finally:
            browser.close()

    ordered = sorted(posts.values(), key=lambda post: post["time"], reverse=True)
    return {"posts": ordered, "code": 200 if posts else 0,
            "error": None if posts else ", ".join(errors) or "No dated posts found",
            "source": "self_hosted_chromium"}


def scrape_instagram(username, proxy=None, min_posts=50, feed_type="posts"):
    # Accept full profile URLs (https://www.instagram.com/name/) as well as bare handles.
    import re as _re
    username = (username or "").strip()
    _m = _re.search(r"instagram\.com/([^/?#\s]+)", username, _re.I)
    username = (_m.group(1) if _m else username).strip("/@ ")
    # Normalize feed_type defensively (PHP may pass arbitrary string)
    if (feed_type or "posts").lower() not in ("posts", "reels"):
        feed_type = "posts"
    else:
        feed_type = (feed_type or "posts").lower()

    if "self_hosted" in (os.environ.get("SCRAPER_MODE"), os.environ.get("SCRAPER_INSTAGRAM_MODE")):
        return scrape_instagram_browser(username, proxy, min_posts, feed_type)

    # ──── TRY ADSPOWER + RAW CDP FIRST ────
    ws_url, debug_port, adspower_err = start_adspower_browser()
    if ws_url:
        result = scrape_with_adspower_cdp(
            username,
            ws_url,
            min_posts=min_posts,
            feed_type=feed_type,
            debug_port=debug_port,
        )
        if result.get("posts"):
            return result
        # If AdsPower returned empty posts but no hard error, still log and fallback
        print(
            json.dumps(
                {
                    "info": f"AdsPower returned no posts ({result.get('error')}), trying fallback"
                }
            ),
            file=sys.stderr,
        )
    else:
        print(
            json.dumps(
                {
                    "info": f"AdsPower unavailable ({adspower_err}), using built-in Chromium"
                }
            ),
            file=sys.stderr,
        )

    # ──── FALLBACK PATH SELECTION (F4) ────
    # For reels feed, the private Feed API requires auth — Playwright with a
    # fresh, logged-out Chromium will 401 every time. Use an anonymous HTML
    # scraper instead to extract /reel/<code>/ shortcodes.
    if feed_type == "reels":
        print(
            json.dumps({"info": "Using anonymous HTML fallback for reels feed"}),
            file=sys.stderr,
        )
        return _scrape_reels_html_anonymous(username, min_posts=min_posts)

    # ──── FALLBACK: Playwright + Chromium (posts only) ────
    return scrape_with_playwright(
        username, proxy, min_posts=min_posts, feed_type=feed_type
    )


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"posts": [], "code": 0, "error": "missing_username"}))
        sys.exit(1)

    username = sys.argv[1]
    proxy = (
        sys.argv[2]
        if len(sys.argv) > 2 and sys.argv[2] and sys.argv[2].lower() != "none"
        else None
    )
    min_posts = int(sys.argv[3]) if len(sys.argv) > 3 else 50
    feed_type = sys.argv[4] if len(sys.argv) > 4 and sys.argv[4] else "posts"

    result = scrape_instagram(username, proxy, min_posts=min_posts, feed_type=feed_type)
    print(json.dumps(result))
