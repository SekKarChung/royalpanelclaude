#!/usr/bin/env python3
"""Quick debug: check what YouTube page actually contains."""

import json
import os
import sys
import time
import urllib.parse
import urllib.request

import websocket

ADSPOWER_API_URL = os.environ.get("ADSPOWER_API_URL", "http://local.adspower.net:50325").rstrip("/")
ADSPOWER_API_KEY = os.environ.get("ADSPOWER_API_KEY", "").strip()
ADSPOWER_PROFILE_ID = os.environ.get("ADSPOWER_PROFILE_YOUTUBE", "").strip()
LOG_FILE = os.path.join(
    os.environ.get("SCRAPER_LOG_DIR") or os.path.dirname(os.path.abspath(__file__)), "youtube_scraper.log"
)


def dlog(msg):
    try:
        with open(LOG_FILE, "a", encoding="utf-8") as f:
            f.write(f"[DEBUG] {msg}\n")
    except:
        pass


def get_ws():
    if not ADSPOWER_API_KEY or not ADSPOWER_PROFILE_ID:
        return None
    import socket

    try:
        active = f"{ADSPOWER_API_URL}/api/v1/browser/active?user_id={urllib.parse.quote(ADSPOWER_PROFILE_ID, safe='')}"
        request = urllib.request.Request(
            active, headers={"Authorization": f"Bearer {ADSPOWER_API_KEY}"}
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
    except:
        pass
    try:
        start = f"{ADSPOWER_API_URL}/api/v1/browser/start?user_id={urllib.parse.quote(ADSPOWER_PROFILE_ID, safe='')}&open_tabs=1"
        request = urllib.request.Request(
            start, headers={"Authorization": f"Bearer {ADSPOWER_API_KEY}"}
        )
        with urllib.request.urlopen(request, timeout=30) as resp:
            result = json.loads(resp.read().decode("utf-8"))
        if result.get("code") == 0 and not result.get("data", {}).get("ws", {}).get(
            "puppeteer"
        ):
            time.sleep(8)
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
                if s.connect_ex(("127.0.0.1", port)) == 0:
                    s.close()
                    return ws_url
                s.close()
                time.sleep(2)
        return ws_url
    except:
        return None


ws_url = get_ws()
if not ws_url:
    print("NO WS")
    sys.exit(1)

ws = websocket.create_connection(ws_url, timeout=30, suppress_origin=True)

# Create tab
msg_id = 1
import uuid

ws.send(
    json.dumps(
        {
            "id": msg_id,
            "method": "Target.createTarget",
            "params": {"url": "about:blank"},
        }
    )
)
while True:
    r = json.loads(ws.recv())
    if r.get("id") == msg_id:
        target_id = r.get("result", {}).get("targetId")
        break

msg_id = 2
ws.send(
    json.dumps(
        {
            "id": msg_id,
            "method": "Target.attachToTarget",
            "params": {"targetId": target_id, "flatten": True},
        }
    )
)
while True:
    r = json.loads(ws.recv())
    if r.get("id") == msg_id:
        session_id = r.get("result", {}).get("sessionId")
        break

# Enable Page domain
msg_id = 3
ws.send(json.dumps({"id": msg_id, "method": "Page.enable", "sessionId": session_id}))

# Navigate
msg_id = 4
ws.send(
    json.dumps(
        {
            "id": msg_id,
            "method": "Page.navigate",
            "params": {"url": "https://www.youtube.com/@nihaoma8194/videos"},
            "sessionId": session_id,
        }
    )
)
while True:
    r = json.loads(ws.recv())
    if r.get("id") == msg_id:
        dlog(f"Navigate result: {json.dumps(r)}")
        break

time.sleep(15)

# Check page
import uuid as _uuid


def qeval(expr, timeout=10):
    mid = int(_uuid.uuid4().hex[:8], 16)
    ws.send(
        json.dumps(
            {
                "id": mid,
                "method": "Runtime.evaluate",
                "params": {"expression": expr, "returnByValue": True},
                "sessionId": session_id,
            }
        )
    )
    st = time.time()
    while time.time() - st < timeout:
        ws.settimeout(5)
        try:
            r = json.loads(ws.recv())
            if r.get("id") == mid:
                return r.get("result", {}).get("result", {}).get("value", None)
        except:
            return None
    return None


title = qeval("document.title")
dlog(f"Title: {title}")

body_len = qeval("document.body ? document.body.innerText.length : 0")
dlog(f"Body text length: {body_len}")

body_preview = qeval("document.body ? document.body.innerText.substring(0, 500) : ''")
dlog(f"Body preview: {body_preview}")

# Check for ytInitialData
has_yt = qeval(
    "document.body.innerText.indexOf('ytInitialData') >= 0 || document.body.innerHTML.indexOf('ytInitialData') >= 0"
)
dlog(f"Has ytInitialData: {has_yt}")

# Try the extract
scripts_len = qeval("document.querySelectorAll('script').length")
dlog(f"Script tags: {scripts_len}")

# Check for consent screen
has_consent = qeval(
    "document.querySelector('form[action*=\"consent\"]') !== null || document.querySelector('ytd-consent-bump-v2-lightbox') !== null"
)
dlog(f"Has consent form: {has_consent}")

# Check URL
url = qeval("window.location.href")
dlog(f"Current URL: {url}")

# Try to get ytInitialData content length
yt_content = qeval(
    """
(function() {
    var scripts = document.querySelectorAll('script');
    for (var i = 0; i < scripts.length; i++) {
        var t = scripts[i].textContent || '';
        var idx = t.indexOf('var ytInitialData');
        if (idx >= 0) return t.substring(idx, idx + 100);
    }
    return 'NOT FOUND';
})()
""",
    timeout=10,
)
dlog(f"ytInitialData snippet: {yt_content}")

ws.close()
dlog("DEBUG DONE")
