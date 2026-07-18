path = r'c:\Users\karch\Downloads\RoyalPanel_1192025\core\lib\tiktok_browser_scraper.py'
with open(path, 'r', encoding='utf-8') as f:
    content = f.read()

# Move page_navigate definition before the page load check section
# Find the page_navigate function definition
navigate_func = '''        def page_navigate(url, sleep_s=15):
            """Navigate tab to URL and wait. Returns True if navigation was sent."""
            try:
                ws.send(json.dumps({"id": int(uuid.uuid4().hex[:8], 16),
                    "method": "Page.navigate",
                    "params": {"url": url}, "sessionId": session_id}))
                time.sleep(sleep_s)
                check_deadline()
                return True
            except Exception as e:
                dlog(f"  Navigate failed: {e}")
                return False
'''

# Remove page_navigate from its current location
content = content.replace(navigate_func, '')

# Insert it before the page load check section
page_load_start = '''        # --- Page load detection with dead-tab recovery ---'''
content = content.replace(page_load_start, navigate_func + page_load_start)

with open(path, 'w', encoding='utf-8') as f:
    f.write(content)
print("Fixed page_navigate order")
