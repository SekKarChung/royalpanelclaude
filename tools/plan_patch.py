#!/usr/bin/env python3
"""Apply FIND/REPLACE blocks to one file. Usage: python tools/plan_patch.py FILE < blocks.txt

Block format (each FIND must match exactly once; an empty REPLACE needs one blank line):
<<<<<<< FIND
old text
=======
new text
>>>>>>> REPLACE
"""
import re
import sys

if len(sys.argv) != 2:
    sys.exit("usage: plan_patch.py FILE")
path = sys.argv[1]
spec = sys.stdin.read().replace("\r\n", "\n")
raw = open(path, "rb").read().decode("utf-8")
crlf = "\r\n" in raw
text = raw.replace("\r\n", "\n")
blocks = re.findall(r"<<<<<<< FIND\n(.*?)\n=======\n(.*?)\n>>>>>>> REPLACE", spec, re.S)
if not blocks:
    sys.exit("no FIND/REPLACE blocks found on stdin")
for number, (find, repl) in enumerate(blocks, 1):
    count = text.count(find)
    if count != 1:
        sys.exit("block %d: expected exactly 1 match in %s, found %d. STOP." % (number, path, count))
    text = text.replace(find, repl)
if crlf:
    text = text.replace("\n", "\r\n")
open(path, "wb").write(text.encode("utf-8"))
print("%s: %d block(s) applied" % (path, len(blocks)))
