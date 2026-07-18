import json, sys, time

# Read JSON from stdin
data = sys.stdin.read()
result = json.loads(data)
posts = result.get('posts', [])
print(f"Total posts returned: {len(posts)}")
if posts:
    for i, p in enumerate(posts[:3]):
        print(f"Post {i+1}: id={p['id']}, time={p['time']}")
        if p['time']:
            print(f"  Date: {time.strftime('%Y-%m-%d %H:%M UTC', time.gmtime(p['time']))}")
    print(f"...")
    print(f"Last post: id={posts[-1]['id']}, time={posts[-1]['time']}")
    if posts[-1]['time']:
        print(f"  Date: {time.strftime('%Y-%m-%d %H:%M UTC', time.gmtime(posts[-1]['time']))}")
else:
    print(f"Error: {result.get('error', 'unknown')}")
