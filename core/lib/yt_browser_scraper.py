#!/usr/bin/env python3
"""YouTube Browser Scraper using AdsPower + CDP (Chrome-based profile).
Extracts video posts from https://www.youtube.com/@<username>/videos via scroll + DOM extraction.
Usage: python yt_browser_scraper.py <username> [proxy] [min_posts]
All debug output goes to youtube_scraper.log, ONLY JSON goes to stdout.
"""

import json
import os
import re
import sys
import time
import urllib.parse
import urllib.request

# --- Configuration ---
ADSPOWER_API_URL = os.environ.get("ADSPOWER_API_URL", "http://local.adspower.net:50325").rstrip("/")
ADSPOWER_API_KEY = os.environ.get("ADSPOWER_API_KEY", "").strip()
ADSPOWER_PROFILE_ID = os.environ.get("ADSPOWER_PROFILE_YOUTUBE", "").strip()
RATE_LIMIT_FILE = os.path.join(
    os.environ.get("CRON_RUNTIME_DIR") or os.path.dirname(os.path.abspath(__file__)), ".youtube_rate_limit.json"
)
RATE_LIMIT_MAX = 120
RATE_LIMIT_WINDOW = 60
HARD_DEADLINE = 420  # Absolute max seconds for the entire scrape
LOG_FILE = os.path.join(
    os.environ.get("SCRAPER_LOG_DIR") or os.path.dirname(os.path.abspath(__file__)), "youtube_scraper.log"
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


def parse_relative_time(rel_text, now_ts=None):
    """Convert YouTube 'relative_time' string to Unix timestamp.

    Accepts strings like:
      '1 year ago', '2 years ago', '3 months ago', '2 weeks ago',
      '5 days ago', '7 hours ago', '30 minutes ago', '45 seconds ago',
      'Streamed 1 year ago', 'Premiered 2 days ago', 'Uploaded 3 hours ago'

    Returns:
      int Unix timestamp (now - delta). If the string is missing/unparseable,
      returns 0 (caller treats this as a VERY OLD post so it gets classified
      as 'old', never falsely as 'new').
    """
    if not rel_text or not isinstance(rel_text, str):
        return 0
    if now_ts is None:
        now_ts = int(time.time())
    txt = rel_text.strip().lower()
    # Strip common prefixes
    for prefix in ("streamed ", "premiered ", "uploaded ", "posted ", "live streamed "):
        if txt.startswith(prefix):
            txt = txt[len(prefix) :].strip()
    m = re.search(r"(\d+)\s*(second|minute|hour|day|week|month|year)s?\s*ago", txt)
    if not m:
        return 0
    n = int(m.group(1))
    unit = m.group(2)
    unit_seconds = {
        "second": 1,
        "minute": 60,
        "hour": 3600,
        "day": 86400,
        "week": 7 * 86400,
        "month": 30 * 86400,  # approximate
        "year": 365 * 86400,  # approximate
    }
    delta = n * unit_seconds.get(unit, 0)
    if delta <= 0:
        return 0
    return max(0, now_ts - delta)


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


def scrape_youtube_channel(username, min_posts=50, feed_type="videos"):
    """Scrape YouTube channel /videos (default) or /shorts page.

    Args:
        username: YouTube @handle (e.g. 'nihaoma8194')
        min_posts: soft target for scrolling to load at least N posts
        feed_type: 'videos' (default) or 'shorts'
    Returns dict with 'posts', 'code', 'error'."""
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

    def cleanup_scrape_tab(ws_ref, tid, sid):
        """Close scrape tab if other page tabs exist, else navigate to about:blank.
        Always safe to call. Never raises."""
        if not tid:
            return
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
                ws_ref.send(
                    json.dumps(
                        {
                            "id": 888,
                            "method": "Target.closeTarget",
                            "params": {"targetId": tid},
                        }
                    )
                )
                # Give CDP a moment to process the close before the WS is torn down.
                time.sleep(0.8)
                dlog("Closed scrape tab (other tabs remain)")
            elif sid:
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

    # Pre-declare so the `finally` block can always reference these safely,
    # even if an exception is raised before the tab/session are set up.
    _target_id = None
    session_id = None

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

        # Look for an existing about:blank tab to reuse
        blank_tab = None
        extra_blank_tabs = []
        stale_youtube_tabs = []
        for t in page_targets:
            url = (t.get("url") or "").lower()
            if url == "about:blank":
                if blank_tab is None:
                    blank_tab = t
                else:
                    extra_blank_tabs.append(t.get("targetId"))
            elif "youtube.com" in url:
                # Defensive: close leftover youtube tabs from previous crashed runs
                # so they don't accumulate continuously.
                stale_youtube_tabs.append(t.get("targetId"))

        # Close stale YouTube tabs from prior runs
        for stale_id in stale_youtube_tabs:
            try:
                ws.send(
                    json.dumps(
                        {
                            "id": int(time.time() * 1000) % 9000 + 2000,
                            "method": "Target.closeTarget",
                            "params": {"targetId": stale_id},
                        }
                    )
                )
                dlog(f"Closed stale YouTube tab: {stale_id}")
            except Exception:
                pass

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
            while True:
                check_deadline()
                r = json.loads(ws.recv())
                if r.get("id") == 2:
                    session_id = r.get("result", {}).get("sessionId")
                    break
            dlog(f"Created fresh tab, session: {session_id}")

        # Clean up extra blank tabs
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
            """Evaluate JS with short timeout. Returns value on success, None on timeout/error.
            Handles CDP event congestion by skipping non-matching messages."""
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
            skipped = 0
            while time.time() - start < timeout:
                try:
                    remaining = timeout - (time.time() - start)
                    if remaining <= 0:
                        break
                    ws.settimeout(min(5, max(0.5, remaining)))
                    r = json.loads(ws.recv())
                except Exception:
                    # Timeout on individual recv - keep looping
                    continue
                if r.get("id") == msg_id:
                    if "error" in r:
                        dlog(f"Runtime.evaluate error at id={msg_id}: {r['error']}")
                        return None
                    result = r.get("result", {})
                    if "exceptionDetails" in result:
                        exc = result["exceptionDetails"]
                        dlog(
                            f"JS exception: {exc.get('text', '')} at line {exc.get('lineNumber', '?')}"
                        )
                    return result.get("result", {}).get("value", None)
                # Otherwise it's a CDP event (Page.*, Network.*, etc.) - skip it
                skipped += 1
            dlog(f"quick_eval timeout after {timeout}s, skipped {skipped} events")
            return None

        # ---- Navigate to /videos or /shorts page based on feed_type ----
        feed_type_norm = (feed_type or "videos").strip().lower()
        if feed_type_norm not in ("videos", "shorts"):
            feed_type_norm = "videos"
        channel_url = (
            f"https://www.youtube.com/@{urllib.parse.quote(username)}/{feed_type_norm}"
        )
        dlog(f"Navigating to {channel_url} (feed_type={feed_type_norm})")
        try:
            ws.send(
                json.dumps(
                    {
                        "id": int(uuid.uuid4().hex[:8], 16),
                        "method": "Page.navigate",
                        "params": {"url": channel_url},
                        "sessionId": session_id,
                    }
                )
            )
        except Exception as e:
            dlog(f"Navigate send failed: {e}")
            return {"posts": [], "code": 0, "error": f"Navigate failed: {e}"}

        # Wait for page to load (YouTube is heavy, needs more time)
        time.sleep(15)
        check_deadline()

        # Drain buffered CDP events before we start querying
        quick_eval("1", timeout=8)

        # Check if page loaded successfully
        # For /shorts the DOM uses ytd-rich-item-renderer too, but also
        # ytm-shorts-lockup-view-model / ytd-reel-item-renderer in newer layouts.
        load_check_selector = (
            "document.querySelector('ytd-rich-item-renderer') !== null || "
            "document.querySelector('ytm-shorts-lockup-view-model') !== null || "
            "document.querySelector('ytd-reel-item-renderer') !== null || "
            "document.querySelector('a[href*=\"/shorts/\"]') !== null || "
            "document.querySelector('#video-title') !== null"
        )
        for attempt in range(1, 11):
            check_deadline()
            ready = quick_eval("document.readyState", timeout=8)
            has_videos = quick_eval(load_check_selector, timeout=8)
            dlog(
                f"  Load check {attempt}/10: ready='{ready}', has_content={has_videos}"
            )
            if has_videos:
                if ready == "complete":
                    time.sleep(3)
                break
            time.sleep(5)
        else:
            # Check if channel doesn't exist
            not_found = quick_eval(
                "document.querySelector('ytd-channel-error-message-renderer') !== null || document.querySelector('#error-page') !== null",
                timeout=8,
            )
            if not_found:
                dlog("Channel not found or unavailable")
                return {"posts": [], "code": 200, "error": "channel_not_found"}
            dlog("Page load timeout, attempting extraction anyway")

        # ---- Extract JS function ----
        # Multi-strategy extraction for YouTube video AND Shorts links.
        # YouTube uses Shadow DOM for custom elements, but video IDs are embedded in:
        #   - window.ytInitialData (global JS variable)
        #   - <script> tags containing "var ytInitialData = {...}"
        #   - <a> link hrefs (light DOM children projected into slots)
        # Shorts appear as shortsLockupViewModel / reelItemRenderer in ytInitialData
        # and as /shorts/<id> link hrefs in the light DOM.
        is_shorts = feed_type_norm == "shorts"
        extract_js = """
(function() {
    var IS_SHORTS = __IS_SHORTS__;
    var videos = [];
    var seen = {};

    function addVideo(vid, relativeTime, kind) {
        if (!vid || seen[vid]) return;
        seen[vid] = true;
        // When IS_SHORTS=true we are navigating to /@<user>/shorts, which only
        // contains shorts content (even when YouTube wraps them as
        // videoRenderer for older channels). Trust the feed type and always
        // emit a /shorts/<id> URL so the provider receives a Shorts link.
        var isShort = (kind === 'short') || IS_SHORTS;
        var url = isShort
            ? ('https://www.youtube.com/shorts/' + vid)
            : ('https://www.youtube.com/watch?v=' + vid);
        videos.push({id: vid, url: url, relative_time: relativeTime || '', kind: isShort ? 'short' : 'video'});
    }

    // Extract video id from any shortsLockupViewModel / reelItemRenderer.
    function pickShortsId(obj) {
        if (!obj) return null;
        // shortsLockupViewModel: onTap.innertubeCommand.reelWatchEndpoint.videoId
        try {
            var onTap = obj.onTap && obj.onTap.innertubeCommand;
            var rwe = onTap && (onTap.reelWatchEndpoint || (onTap.commandMetadata && onTap.commandMetadata.webCommandMetadata));
            if (rwe && rwe.videoId) return rwe.videoId;
            // Sometimes url is '/shorts/<id>'
            if (rwe && rwe.url) {
                var mu = String(rwe.url).match(/\\/shorts\\/([a-zA-Z0-9_-]{11})/);
                if (mu) return mu[1];
            }
        } catch(_) {}
        // reelItemRenderer uses videoId directly
        if (obj.videoId) return obj.videoId;
        // entityId in newer model: 'shorts-shelf-item-<id>'
        if (obj.entityId) {
            var me = String(obj.entityId).match(/([a-zA-Z0-9_-]{11})$/);
            if (me) return me[1];
        }
        return null;
    }

    function pickShortsRelTime(obj) {
        if (!obj) return '';
        // Newer shortsLockupViewModel has overlayMetadata/secondaryText
        try {
            var om = obj.overlayMetadata;
            if (om && om.secondaryText && om.secondaryText.content) return om.secondaryText.content;
        } catch(_) {}
        // Older reelItemRenderer: publishedTimeText
        if (obj.publishedTimeText && obj.publishedTimeText.simpleText) return obj.publishedTimeText.simpleText;
        return '';
    }

    // ── Strategy 1: window.ytInitialData (fastest, most reliable) ──
    try {
        var ytData = window.ytInitialData;
        if (ytData) {
            var tabs = ytData.contents && ytData.contents.twoColumnBrowseResultsRenderer &&
                       ytData.contents.twoColumnBrowseResultsRenderer.tabs;
            if (tabs) {
                var allItems = [];
                for (var t = 0; t < tabs.length; t++) {
                    var tab = tabs[t];
                    var content = (tab.tabRenderer && tab.tabRenderer.content) || tab;
                    // Only use selected tab for shorts (otherwise may grab /videos tab)
                    if (IS_SHORTS && tab.tabRenderer && !tab.tabRenderer.selected) continue;
                    var richGrid = content && content.richGridRenderer;
                    if (richGrid) { allItems = richGrid.contents || []; break; }
                    var sections = content && content.sectionListRenderer;
                    if (sections) { allItems = sections.contents || []; break; }
                }
                function walk(items) {
                    if (!items) return;
                    for (var i = 0; i < items.length; i++) {
                        var item = items[i];
                        // Regular video
                        var video = (item.richItemRenderer && item.richItemRenderer.content && item.richItemRenderer.content.videoRenderer) ||
                                    item.videoRenderer || item.gridVideoRenderer;
                        if (video && video.videoId) {
                            var rt = (video.publishedTimeText && video.publishedTimeText.simpleText) || '';
                            addVideo(video.videoId, rt, 'video');
                        }
                        // Shorts renderers
                        var shortsRen = (item.richItemRenderer && item.richItemRenderer.content &&
                                         (item.richItemRenderer.content.shortsLockupViewModel ||
                                          item.richItemRenderer.content.reelItemRenderer)) ||
                                        item.shortsLockupViewModel || item.reelItemRenderer;
                        if (shortsRen) {
                            var sid = pickShortsId(shortsRen);
                            var srt = pickShortsRelTime(shortsRen);
                            if (sid) addVideo(sid, srt, 'short');
                        }
                        if (item.richSectionRenderer && item.richSectionRenderer.content) walk([item.richSectionRenderer.content]);
                        if (item.itemSectionRenderer && item.itemSectionRenderer.contents) walk(item.itemSectionRenderer.contents);
                        if (item.reelShelfRenderer && item.reelShelfRenderer.items) walk(item.reelShelfRenderer.items);
                        if (item.shelfRenderer && item.shelfRenderer.content) walk([item.shelfRenderer.content]);
                        if (item.continuationItemRenderer) continue;
                    }
                }
                walk(allItems);
                if (videos.length > 0) return videos;
            }
        }
    } catch(e) {}

    // ── Strategy 2: Parse ytInitialData from <script> tags ──
    try {
        var scripts = document.querySelectorAll('script');
        var ytData2 = null;
        for (var i = 0; i < scripts.length; i++) {
            var text = scripts[i].textContent || '';
            var idx = text.indexOf('var ytInitialData');
            if (idx < 0) idx = text.indexOf('window.ytInitialData');
            if (idx >= 0) {
                var start = text.indexOf('{', idx);
                if (start < 0) continue;
                var depth = 0, end = start;
                for (var j = start; j < text.length && j < 500000; j++) {
                    if (text[j] === '{') depth++;
                    else if (text[j] === '}') { depth--; if (depth === 0) { end = j + 1; break; } }
                }
                try { ytData2 = JSON.parse(text.substring(start, end)); break; } catch(e) {}
            }
        }
        if (ytData2) {
            var tabs2 = ytData2.contents && ytData2.contents.twoColumnBrowseResultsRenderer &&
                        ytData2.contents.twoColumnBrowseResultsRenderer.tabs;
            if (tabs2) {
                var allItems2 = [];
                for (var t2 = 0; t2 < tabs2.length; t2++) {
                    var tab2 = tabs2[t2];
                    var content2 = (tab2.tabRenderer && tab2.tabRenderer.content) || tab2;
                    if (IS_SHORTS && tab2.tabRenderer && !tab2.tabRenderer.selected) continue;
                    var richGrid2 = content2 && content2.richGridRenderer;
                    if (richGrid2) { allItems2 = richGrid2.contents || []; break; }
                    var sections2 = content2 && content2.sectionListRenderer;
                    if (sections2) { allItems2 = sections2.contents || []; break; }
                }
                function walk2(items) {
                    if (!items) return;
                    for (var i2 = 0; i2 < items.length; i2++) {
                        var item2 = items[i2];
                        var video2 = (item2.richItemRenderer && item2.richItemRenderer.content && item2.richItemRenderer.content.videoRenderer) ||
                                     item2.videoRenderer || item2.gridVideoRenderer;
                        if (video2 && video2.videoId) {
                            var rt2 = (video2.publishedTimeText && video2.publishedTimeText.simpleText) || '';
                            addVideo(video2.videoId, rt2, 'video');
                        }
                        var shortsRen2 = (item2.richItemRenderer && item2.richItemRenderer.content &&
                                          (item2.richItemRenderer.content.shortsLockupViewModel ||
                                           item2.richItemRenderer.content.reelItemRenderer)) ||
                                         item2.shortsLockupViewModel || item2.reelItemRenderer;
                        if (shortsRen2) {
                            var sid2 = pickShortsId(shortsRen2);
                            var srt2 = pickShortsRelTime(shortsRen2);
                            if (sid2) addVideo(sid2, srt2, 'short');
                        }
                        if (item2.richSectionRenderer && item2.richSectionRenderer.content) walk2([item2.richSectionRenderer.content]);
                        if (item2.itemSectionRenderer && item2.itemSectionRenderer.contents) walk2(item2.itemSectionRenderer.contents);
                        if (item2.reelShelfRenderer && item2.reelShelfRenderer.items) walk2(item2.reelShelfRenderer.items);
                        if (item2.shelfRenderer && item2.shelfRenderer.content) walk2([item2.shelfRenderer.content]);
                    }
                }
                walk2(allItems2);
                if (videos.length > 0) return videos;
            }
        }
    } catch(e) {}

    // ── Strategy 3: DOM link extraction (light DOM anchors) ──
    try {
        var linkSelectors = IS_SHORTS ? [
            'a[href*="/shorts/"]',
            'a.ytd-rich-grid-slim-media',
            'ytm-shorts-lockup-view-model a'
        ] : [
            'a#video-title-link',
            'a#video-title',
            'a[href*="/watch?v="]',
            'a.ytd-rich-grid-video-renderer'
        ];
        for (var s = 0; s < linkSelectors.length; s++) {
            var links = document.querySelectorAll(linkSelectors[s]);
            for (var l = 0; l < links.length; l++) {
                var href = links[l].getAttribute('href') || '';
                var mS = href.match(/\\/shorts\\/([a-zA-Z0-9_-]{11})/);
                if (mS) { addVideo(mS[1], '', 'short'); continue; }
                var m = href.match(/\\/watch\\?v=([a-zA-Z0-9_-]{11})/);
                if (m) addVideo(m[1], '', 'video');
            }
            if (videos.length > 0) break;
        }
    } catch(e) {}

    // ── Strategy 4: Try shadow DOM penetration (open shadow roots only) ──
    if (videos.length === 0) {
        try {
            var containers = document.querySelectorAll(
                'ytd-rich-item-renderer, ytd-grid-video-renderer, ytd-video-renderer, ' +
                'ytm-shorts-lockup-view-model, ytd-reel-item-renderer'
            );
            for (var c = 0; c < containers.length; c++) {
                var root = containers[c].shadowRoot;
                if (root) {
                    var anchors = root.querySelectorAll('a[href*="/watch?v="], a[href*="/shorts/"]');
                    for (var a = 0; a < anchors.length; a++) {
                        var shref = anchors[a].getAttribute('href') || '';
                        var sS = shref.match(/\\/shorts\\/([a-zA-Z0-9_-]{11})/);
                        if (sS) { addVideo(sS[1], '', 'short'); continue; }
                        var sm = shref.match(/\\/watch\\?v=([a-zA-Z0-9_-]{11})/);
                        if (sm) addVideo(sm[1], '', 'video');
                    }
                }
            }
        } catch(e) {}
    }

    return videos;
})()
        """.replace("__IS_SHORTS__", "true" if is_shorts else "false")

        # ---- Initial extraction (before any scrolling) ----
        # YouTube /videos page loads many videos by default; try extracting first.
        all_posts = {}  # vid_id -> post dict
        dlog("Attempting initial extraction (no scroll)...")
        initial_batch = quick_eval(extract_js, timeout=25)
        if initial_batch is not None:
            for p in initial_batch:
                vid = p.get("id")
                if vid and vid not in all_posts:
                    all_posts[vid] = p
            dlog(
                f"  Initial extraction: {len(initial_batch)} found, {len(all_posts)} unique"
            )
        else:
            dlog("  Initial extraction failed, will try after scrolling")

        # ---- Scroll to load more videos ----
        MAX_SCROLLS = 60
        no_new_count = 0

        for scroll_round in range(1, MAX_SCROLLS + 1):
            if len(all_posts) >= min_posts:
                dlog(
                    f"Target min_posts={min_posts} reached after {scroll_round - 1} scrolls"
                )
                break
            check_deadline()

            # Scroll down
            quick_eval("window.scrollBy(0, 2000)", timeout=5)
            time.sleep(3)

            # Extract current batch
            batch = quick_eval(extract_js, timeout=25)
            if batch is None:
                dlog(f"  Extract failed at scroll {scroll_round}")
                no_new_count += 1
                if no_new_count >= 5:
                    dlog("  Too many extract failures; stopping scroll")
                    break
                continue

            new_count = 0
            for p in batch:
                vid = p.get("id")
                if vid and vid not in all_posts:
                    all_posts[vid] = p
                    new_count += 1

            dlog(f"  Scroll {scroll_round}: +{new_count} new => {len(all_posts)} total")
            if new_count == 0:
                no_new_count += 1
                if no_new_count >= 4:
                    dlog("  No new videos after multiple scrolls; end of list")
                    break
            else:
                no_new_count = 0

        # ---- Build final post list (parse relative_time -> Unix ts) ----
        now_ts = int(time.time())
        posts = []
        parsed_count = 0
        unparsed_count = 0
        for p in all_posts.values():
            rel = p.get("relative_time", "") or ""
            post_ts = parse_relative_time(rel, now_ts)
            if post_ts > 0:
                parsed_count += 1
            else:
                unparsed_count += 1
            posts.append(
                {
                    "id": p.get("id", ""),
                    "url": p.get("url", ""),
                    # Unix epoch seconds. 0 means "unknown" (treated as OLD by PHP).
                    "time": post_ts,
                    "relative_time": rel,
                    "kind": p.get(
                        "kind", "short" if feed_type_norm == "shorts" else "video"
                    ),
                }
            )

        dlog(
            f"DONE: extracted {len(posts)} posts (feed={feed_type_norm}, time parsed: {parsed_count}, unknown: {unparsed_count})"
        )

        return {"posts": posts, "code": 200, "error": None}

    except Exception as e:
        dlog(f"Scrape error: {e}")
        return {"posts": [], "code": 0, "error": str(e)}
    finally:
        # ALWAYS clean up the scrape tab and close the WebSocket, regardless
        # of success, channel-not-found, navigation failure, or exception.
        try:
            if _target_id and session_id:
                cleanup_scrape_tab(ws, _target_id, session_id)
        except Exception as ce:
            dlog(f"Final cleanup error (suppressed): {ce}")
        close_ws()


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(
            json.dumps(
                {
                    "posts": [],
                    "code": 0,
                    "error": "Usage: python yt_browser_scraper.py <username> [proxy] [min_posts] [feed_type]",
                }
            )
        )
        sys.exit(1)

    username = sys.argv[1]
    proxy = sys.argv[2] if len(sys.argv) > 2 and sys.argv[2] != "none" else ""
    min_posts = int(sys.argv[3]) if len(sys.argv) > 3 else 50
    feed_type = sys.argv[4] if len(sys.argv) > 4 else "videos"

    if proxy:
        os.environ["HTTP_PROXY"] = proxy
        os.environ["HTTPS_PROXY"] = proxy

    result = scrape_youtube_channel(username, min_posts, feed_type)
    print(json.dumps(result))
