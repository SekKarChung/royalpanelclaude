"""Collect dated posts from public platform pages using the local browser."""

import os
import re
import time
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import parse_qs, urlsplit


def account_path(platform, value):
    value = value.strip()
    if "://" in value or "/" in value.strip("/"):
        url = urlsplit(value if "://" in value else "https://" + value.lstrip("/"))
        hosts = {
            "youtube": {"youtube.com", "www.youtube.com", "m.youtube.com"},
            "tiktok": {"tiktok.com", "www.tiktok.com"},
            "threads": {"threads.com", "www.threads.com", "threads.net", "www.threads.net"},
            "vk": {"vk.com", "www.vk.com", "m.vk.com", "vk.ru", "www.vk.ru", "m.vk.ru"},
            "telegram": {"t.me", "telegram.me"},
        }
        if url.hostname not in hosts[platform]:
            raise ValueError("Unexpected profile host")
        parts = url.path.strip("/").split("/")
    else:
        parts = [value.strip("/")]

    if platform == "youtube" and parts[0] in {"channel", "user", "c"} and len(parts) > 1:
        prefix, handle = parts[:2]
    elif platform == "telegram" and parts[0] == "s" and len(parts) > 1:
        prefix, handle = "", parts[1]
    else:
        handle = parts[0].lstrip("@")
        prefix = "channel" if platform == "youtube" and re.fullmatch(r"UC[\w-]{22}", handle) else ""
    if not re.fullmatch(r"[\w.-]{1,100}", handle):
        raise ValueError("Invalid public profile identifier")
    if prefix:
        return f"{prefix}/{handle}"
    return ("@" if platform in {"youtube", "threads", "tiktok"} else "") + handle


def publication_time(value):
    if not value:
        return None
    try:
        if str(value).isdigit():
            stamp = int(value)
            if stamp > 10**12:
                stamp //= 1000
        else:
            date = datetime.fromisoformat(value.replace("Z", "+00:00"))
            if date.tzinfo is None:
                return None
            stamp = int(date.timestamp())
        if 0 < stamp <= datetime.now(timezone.utc).timestamp():
            return stamp
    except (ValueError, OverflowError):
        pass
    return None


def post_target(platform, account, feed, link):
    url = urlsplit(link)
    path = url.path.rstrip("/")
    if platform == "youtube" and url.hostname in {"www.youtube.com", "youtube.com"}:
        if feed == "shorts":
            match = re.fullmatch(r"/shorts/([\w-]{11})", path)
            if match:
                return match[1], "https://www.youtube.com" + path
        elif path == "/watch":
            video = parse_qs(url.query).get("v", [""])[0]
            if re.fullmatch(r"[\w-]{11}", video):
                return video, "https://www.youtube.com/watch?v=" + video
    if platform == "tiktok" and url.hostname in {"tiktok.com", "www.tiktok.com"}:
        match = re.fullmatch(r"/(@[\w.-]+)/(video|photo)/(\d+)", path)
        if match and match[1].lower() == account.lower():
            return match[3], "https://www.tiktok.com" + path
    if platform == "threads" and url.hostname in {
        "threads.com", "www.threads.com", "threads.net", "www.threads.net",
    }:
        match = re.fullmatch(r"/(@[\w.-]+)/post/([\w-]+)", path)
        if match and match[1].lower() == account.lower():
            return match[2], "https://www.threads.net" + path
    return None


def scrape_public_posts(platform, username, min_posts, feed="videos"):
    account = account_path(platform, username)
    if platform == "youtube" and feed not in {"videos", "shorts", "streams"}:
        raise ValueError("Invalid YouTube feed")
    if platform == "telegram":
        from telegram_browser_scraper import scrape_telegram_via_http

        result = scrape_telegram_via_http(account, min_posts) or {}
        posts = [
            post for post in result.get("posts", [])
            if post["id"].lower().startswith(account.lower() + "/") and publication_time(post["time"])
        ]
        return scrape_result(posts[:min_posts], result.get("error"))

    from playwright.sync_api import TimeoutError as BrowserTimeout
    from playwright.sync_api import sync_playwright

    profile_url, selector = {
        "youtube": (f"https://www.youtube.com/{account}/{feed}",
                    'ytd-rich-grid-renderer a[href*="/shorts/"]' if feed == "shorts"
                    else 'ytd-rich-grid-renderer a[href*="/watch?v="]'),
        "tiktok": (f"https://www.tiktok.com/{account}", 'a[href*="/video/"], a[href*="/photo/"]'),
        "threads": (f"https://www.threads.com/{account}", 'a[href*="/post/"]'),
        "vk": (f"https://vk.com/{account}", "[data-post-id]"),
    }[platform]
    deadline = time.monotonic() + 55
    state_path = os.environ.get(f"SCRAPER_{platform.upper()}_STATE")
    if state_path and not Path(state_path).is_file():
        state_path = None
    posts = {}
    targets = {}
    with sync_playwright() as playwright:
        proxy = os.environ.get("SCRAPER_PROXY", "").strip()
        browser = playwright.chromium.launch(headless=True, proxy={"server": proxy} if proxy else None)
        try:
            page = browser.new_page(storage_state=state_path or None)
            response = page.goto(profile_url, wait_until="domcontentloaded", timeout=18000)
            if response and response.status >= 400:
                return scrape_result([], f"Profile returned HTTP {response.status}")
            # VK renders its wall several seconds after domcontentloaded.
            try:
                page.locator(selector).first.wait_for(
                    state="attached", timeout=16000 if platform == "vk" else 6000
                )
            except BrowserTimeout:
                return scrape_result([], blocked_reason(page, platform)
                                     or "No posts visible in the browser session")

            for _ in range(6):
                if platform == "vk":
                    for code, stamp in page.locator(selector).evaluate_all(
                        """nodes => nodes.map(node =>
                        [node.dataset.postId, node.dataset.postTime ??
                         node.querySelector('[data-post-time]')?.dataset.postTime ??
                         node.querySelector('.rel_date[time]')?.getAttribute('time') ??
                         node.querySelector('time[datetime]')?.dateTime])"""
                    ):
                        published = publication_time(stamp)
                        if published and re.fullmatch(r"-?\d+_\d+", code or ""):
                            posts[code] = {"id": code, "url": "https://vk.com/wall" + code, "time": published}
                else:
                    for link in page.locator(selector).evaluate_all("nodes => nodes.map(node => node.href)"):
                        target = post_target(platform, account, feed, link)
                        if target:
                            code, url = target
                            targets.setdefault(code, url)
                if max(len(posts), len(targets)) >= min_posts or time.monotonic() >= deadline:
                    break
                page.evaluate("window.scrollTo(0, document.body.scrollHeight)")
                page.wait_for_timeout(900)

            for code, url in targets.items():
                if time.monotonic() >= deadline or len(posts) >= min_posts:
                    break
                try:
                    page.goto(url, wait_until="domcontentloaded", timeout=8500)
                    stamp = post_timestamp(page, platform, code, feed)
                except BrowserTimeout:
                    continue
                if stamp:
                    posts[code] = {"id": code, "url": url, "time": stamp}
        finally:
            browser.close()
    return scrape_result(list(posts.values())[:min_posts])


def blocked_reason(page, platform):
    """Explain why a page showed no posts when it is an anti-bot or login wall."""
    try:
        url = page.url.lower()
        text = page.inner_text("body", timeout=2000).lower()[:4000]
    except Exception:
        return None
    if "challenge" in url or "captcha" in url or "checkpoint" in url:
        return f"{platform} bot challenge ({urlsplit(page.url).path}); retry later or use a saved session"
    if platform == "tiktok" and ("drag the slider" in text or "verify to continue" in text):
        return "TikTok CAPTCHA; save a signed-in session with SCRAPER_TIKTOK_STATE"
    if "log in" in text and "to continue" in text:
        return f"{platform} requires login; save a signed-in session"
    return None


def post_timestamp(page, platform, code, feed):
    if platform == "youtube":
        value = page.evaluate(
            """([id, feed]) => {
                const player = window.ytInitialPlayerResponse;
                if (player?.videoDetails?.videoId !== id) return null;
                const metadata = player.microformat?.playerMicroformatRenderer;
                if (feed === 'streams') return metadata?.liveBroadcastDetails?.startTimestamp;
                if (metadata?.liveBroadcastDetails) return null;
                return metadata?.publishDate;
            }""", [code, feed]
        )
        return publication_time(value)
    if platform == "tiktok":
        value = page.evaluate(
            """id => {
                const data = document.getElementById('__UNIVERSAL_DATA_FOR_REHYDRATION__');
                if (!data) return null;
                const item = JSON.parse(data.textContent)?.__DEFAULT_SCOPE__
                    ?.['webapp.video-detail']?.itemInfo?.itemStruct;
                return String(item?.id) === id ? item.createTime : null;
            }""", code
        )
        return publication_time(value)
    locator = page.locator(f'a[href*="/post/{code}"] time[datetime]').first
    return publication_time(locator.get_attribute("datetime", timeout=3000))


def scrape_result(posts, error=None):
    # Newest first: grids list pinned posts first, which would otherwise be delivered as "old".
    posts = sorted(posts, key=lambda post: post["time"], reverse=True)
    return {
        "posts": posts,
        "code": 200 if posts else 0,
        "error": None if posts else (error or "No posts with verified publication times"),
        "source": "self_hosted",
    }


if __name__ == "__main__":
    import argparse
    from playwright.sync_api import sync_playwright

    parser = argparse.ArgumentParser(description="Save a browser session after signing in manually.")
    parser.add_argument("platform", choices=["instagram", "tiktok", "vk", "threads", "youtube"])
    parser.add_argument("state_file", type=Path)
    args = parser.parse_args()
    args.state_file.parent.mkdir(parents=True, exist_ok=True)
    url = {
        "instagram": "https://www.instagram.com/accounts/login/",
        "tiktok": "https://www.tiktok.com/login",
        "vk": "https://vk.com/",
        "threads": "https://www.threads.com/login",
        "youtube": "https://accounts.google.com/ServiceLogin?service=youtube",
    }[args.platform]
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(headless=False)
        try:
            context = browser.new_context()
            context.new_page().goto(url, wait_until="domcontentloaded")
            input("Sign in in the browser, then press Enter here to save the session. ")
            context.storage_state(path=args.state_file)
        finally:
            browser.close()
