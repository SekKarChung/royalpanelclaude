// Phone (Android) control is turned off for this app. Remove this guard only
// if phone scraping is wanted again.
console.error('Android phone scraping is disabled for RoyalPanel.');
process.exit(1);

const { _android } = require('playwright');

function feedConfig(platform, account, feed) {
  const configurations = {
    ig: [`https://www.instagram.com/${account}/${feed === 'reels' ? 'reels/' : ''}`,
      feed === 'reels' ? 'a[href*="/reel/"]' : 'a[href*="/p/"]'],
    youtube: [`https://www.youtube.com/${account}/${feed}`, feed === 'shorts'
      ? 'ytd-rich-grid-renderer a[href*="/shorts/"]' : 'ytd-rich-grid-renderer a[href*="/watch?v="]'],
    telegram: [`https://t.me/s/${account}`, '.tgme_widget_message[data-post]'],
    tiktok: [`https://www.tiktok.com/${account}`, 'a[href*="/video/"], a[href*="/photo/"]'],
    threads: [`https://www.threads.com/${account}`, 'a[href*="/post/"]'],
    vk: [`https://vk.com/${account}`, '[data-post-id]'],
  };
  return configurations[platform];
}

function target(platform, account, feed, href) {
  const url = new URL(href);
  const path = url.pathname.replace(/\/$/, '');
  const owner = account.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  if (platform === 'ig' && url.origin === 'https://www.instagram.com') {
    const kind = feed === 'reels' ? 'reel' : 'p';
    const match = new RegExp(`^/(?:${owner}/)?${kind}/([A-Za-z0-9_-]+)$`, 'i').exec(path);
    if (match) return [match[1], `https://www.instagram.com/${kind}/${match[1]}/`];
  }
  if (platform === 'youtube' && url.origin === 'https://www.youtube.com') {
    const id = feed === 'shorts' ? /^\/shorts\/([\w-]{11})$/.exec(path)?.[1]
      : path === '/watch' && url.searchParams.get('v');
    if (id && /^[\w-]{11}$/.test(id)) {
      return [id, feed === 'shorts' ? `https://www.youtube.com/shorts/${id}`
        : `https://www.youtube.com/watch?v=${id}`];
    }
  }
  if (platform === 'tiktok' && url.origin === 'https://www.tiktok.com') {
    const match = new RegExp(`^/${owner}/(?:video|photo)/(\\d+)$`, 'i').exec(path);
    if (match) return [match[1], 'https://www.tiktok.com' + path];
  }
  if (platform === 'threads' && /^https:\/\/(www\.)?threads\.(net|com)$/.test(url.origin)) {
    const match = new RegExp(`^/${owner}/post/([A-Za-z0-9_-]+)$`, 'i').exec(path);
    if (match) return [match[1], 'https://www.threads.net' + path];
  }
  return null;
}

function publicationTime(value) {
  if (!value) return null;
  const numeric = /^\d+$/.test(String(value));
  const ms = numeric ? Number(value) * (Number(value) > 1e12 ? 1 : 1000) : Date.parse(value);
  return Number.isFinite(ms) && ms > 0 && ms <= Date.now() ? Math.floor(ms / 1000) : null;
}

async function readPostTime(page, platform, feed, id) {
  if (platform === 'youtube') {
    return page.evaluate(({ feed, id }) => {
      const player = window.ytInitialPlayerResponse;
      if (player?.videoDetails?.videoId !== id) return null;
      const metadata = player.microformat?.playerMicroformatRenderer;
      return feed === 'streams' ? metadata?.liveBroadcastDetails?.startTimestamp
        : metadata?.liveBroadcastDetails ? null : metadata?.publishDate;
    }, { feed, id });
  }
  if (platform === 'tiktok') {
    return page.evaluate(id => {
      const script = document.getElementById('__UNIVERSAL_DATA_FOR_REHYDRATION__');
      if (!script) return null;
      const item = JSON.parse(script.textContent)?.__DEFAULT_SCOPE__
        ?.['webapp.video-detail']?.itemInfo?.itemStruct;
      return String(item?.id) === id ? item.createTime : null;
    }, id);
  }
  const selector = platform === 'ig' ? 'article time[datetime]' : `a[href*="/post/${id}"] time[datetime]`;
  return page.locator(selector).first().getAttribute('datetime', { timeout: 2500 });
}

async function main() {
  const [serial, platform, account, feed, limit = '10'] = process.argv.slice(2);
  const maxPosts = Number(limit);
  if (!serial || !/^(?:(?:channel|user|c)\/|@)?[\p{L}\p{N}_.-]{1,100}$/u.test(account ?? '') ||
      !/^(posts|reels|videos|shorts|streams)$/.test(feed ?? '') ||
      !Number.isSafeInteger(maxPosts) || maxPosts < 1 ||
      !['ig', 'youtube', 'telegram', 'tiktok', 'threads', 'vk'].includes(platform)) {
    throw new Error('Usage: node core/lib/android_subscription_scraper.cjs <adb-serial> <platform> <account> <feed> [limit]');
  }

  const scrapeUntil = Date.now() + 32000;
  const devices = await _android.devices();
  const phone = devices.find(device => device.serial() === serial);
  let context;
  try {
    if (!phone) throw new Error('The selected phone is unavailable in ADB');
    phone.setDefaultTimeout(15000);
    context = await phone.launchBrowser({
      userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36',
      viewport: { width: 1280, height: 900 },
    });
    const page = await context.newPage();
    const [profile, selector] = feedConfig(platform, account, feed);
    const response = await page.goto(profile, { waitUntil: 'domcontentloaded', timeout: 20000 });
    if (!response?.ok()) throw new Error(`Profile returned HTTP ${response?.status() ?? 'unknown'}`);

    const elements = page.locator(selector);
    try {
      await elements.first().waitFor({ state: 'attached', timeout: platform === 'vk' ? 12000 : 6500 });
    } catch (error) {
      if (error.name !== 'TimeoutError') throw error;
      const text = await page.evaluate(() => document.body?.innerText.slice(0, 4000) ?? '');
      if (/drag the slider|verify to continue|security verification|captcha/i.test(text)) {
        throw new Error('The platform is asking for verification');
      }
      if (/log in to continue|sign in to continue/i.test(text) ||
          /\/login(?:\/|$)/.test(new URL(page.url()).pathname)) {
        throw new Error('The platform requires sign-in on the phone');
      }
      throw new Error('The profile did not expose any posts in Android Chrome');
    }
    const links = new Map();
    const posts = new Map();
    for (let scroll = 0; scroll < 4 && Date.now() < scrapeUntil; scroll++) {
      if (platform === 'vk' || platform === 'telegram') {
        const rows = await elements.evaluateAll((nodes, platform) => nodes.map(node => [
          platform === 'vk' ? node.dataset.postId : node.dataset.post,
          node.dataset.postTime ?? node.querySelector('[data-post-time]')?.dataset.postTime ??
            node.querySelector('.rel_date[time]')?.getAttribute('time') ??
            node.querySelector('time[datetime]')?.dateTime,
        ]), platform);
        for (const [id, stamp] of rows) {
          const time = publicationTime(stamp);
          if (!time || !id) continue;
          if (platform === 'vk' && /^-?\d+_\d+$/.test(id)) {
            posts.set(id, { id, url: 'https://vk.com/wall' + id, time });
          } else if (platform === 'telegram' && /^[\w]+\/\d+$/.test(id) &&
                     id.split('/')[0].toLowerCase() === account.toLowerCase()) {
            posts.set(id, { id, url: 'https://t.me/' + id, time });
          }
        }
      } else {
        for (const href of await elements.evaluateAll(nodes => nodes.map(node => node.href))) {
          const post = target(platform, account, feed, href);
          if (post) links.set(...post);
        }
      }
      if (Math.max(links.size, posts.size) >= maxPosts) break;
      if (platform === 'telegram') {
        const ids = [...posts.keys()].map(id => Number(id.split('/')[1]));
        if (!ids.length) break;
        const before = Math.min(...ids);
        if (new URL(page.url()).searchParams.get('before') === String(before)) break;
        try {
          await page.goto(`${profile}?before=${before}`, { waitUntil: 'domcontentloaded', timeout: 5000 });
        } catch (error) {
          if (error.name !== 'TimeoutError') throw error;
          break;
        }
        continue;
      }
      await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
      await page.waitForTimeout(750);
    }

    for (const [id, url] of links) {
      const remaining = scrapeUntil - Date.now();
      if (remaining < 500 || posts.size >= maxPosts) break;
      try {
        const reelResponse = await page.goto(url, {
          waitUntil: 'domcontentloaded', timeout: Math.min(remaining, 5000),
        });
        if (!reelResponse?.ok()) continue;
        if (platform === 'ig' && target(platform, account, feed, page.url())?.[0] !== id) continue;
        const time = publicationTime(await readPostTime(page, platform, feed, id));
        if (time) posts.set(id, { id, url, time });
      } catch (error) {
        if (error.name !== 'TimeoutError') throw error;
      }
    }
    if (!posts.size) throw new Error('No posts with a usable publication timestamp');
    console.log(JSON.stringify([...posts.values()].sort((a, b) => b.time - a.time).slice(0, maxPosts)));
  } finally {
    try {
      if (context) await context.close();
    } finally {
      await Promise.all(devices.map(device => device.close()));
    }
  }
}

const deadline = setTimeout(() => {
  console.error('Android scraper timed out after 38 seconds.');
  process.exit(1);
}, 38000);
main().catch(error => {
  console.error(error.message);
  process.exitCode = 1;
}).finally(() => clearTimeout(deadline));
