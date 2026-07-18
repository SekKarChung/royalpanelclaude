import re
path = r'c:\Users\karch\Downloads\RoyalPanel_1192025\core\lib\tiktok_browser_scraper.py'
with open(path, 'r', encoding='utf-8') as f:
    content = f.read()

# 1. Change hard deadline from 240 to 360
content = content.replace('HARD_DEADLINE = 240', 'HARD_DEADLINE = 360  # bumped for batch scrolls')

# 2. Replace the page state check with dead-tab recovery
old = '        dlog("Checking page state...")\n        title_val = quick_eval("document.title", timeout=8)\n        dlog(f"Page title: {title_val}")'

new = '''        # --- Page load detection with dead-tab recovery ---
        page_ok = False
        for page_check in (1, 2):
            check_deadline()
            dlog(f"Page load check {page_check}/2...")
            title_val = quick_eval("document.title", timeout=10)
            dlog(f"  Page title: {title_val}")
            has_body = quick_eval("!!(document.body && document.body.innerText && document.body.innerText.length > 50)", timeout=8)
            dlog(f"  Has body content: {has_body}")
            if title_val and title_val != "None" and "tiktok" in str(title_val).lower():
                page_ok = True; break
            if has_body:
                page_ok = True; break
            # Page dead - create fresh tab
            dlog("  Page blank/dead. Creating fresh target...")
            try:
                import uuid as _uuid
                cid = int(_uuid.uuid4().hex[:8], 16)
                ws.send(json.dumps({"id": cid, "method": "Target.createTarget", "params": {"url": "about:blank"}}))
                new_target_id = None; st = time.time()
                while time.time() - st < 15:
                    check_deadline()
                    try:
                        ws.settimeout(5); r = json.loads(ws.recv())
                        if r.get("id") == cid: new_target_id = r.get("result", {}).get("targetId"); break
                    except: pass
                if not new_target_id: dlog("  Failed to create target"); break
                ws.send(json.dumps({"id": cid+1, "method": "Target.attachToTarget", "params": {"targetId": new_target_id, "flatten": True}}))
                st = time.time()
                while time.time() - st < 15:
                    check_deadline()
                    try:
                        ws.settimeout(5); r = json.loads(ws.recv())
                        if r.get("id") == cid+1:
                            ns = r.get("result", {}).get("sessionId")
                            if ns: session_id = ns; dlog(f"  New session: {session_id}")
                            break
                    except: pass
                page_navigate("https://www.tiktok.com/", 10)
                page_navigate(profile_url, 22)
            except Exception as e:
                dlog(f"  Fresh target setup failed: {e}"); break
        if not page_ok:
            dlog("Page never loaded. Giving up.")
            close_ws()
            return {"posts": [], "code": 0, "error": "TikTok page failed to load (blank page)"}'''

content = content.replace(old, new)

with open(path, 'w', encoding='utf-8') as f:
    f.write(content)
print("Replaced OK")
