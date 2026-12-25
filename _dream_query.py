import sqlite3
import json
import os

DB_PATH = r"C:\Users\parking\.local\share\mimocode\mimocode.db"
conn = sqlite3.connect(DB_PATH)
conn.row_factory = sqlite3.Row
c = conn.cursor()

# 1. List tables
print("=== TABLES ===")
c.execute("SELECT name FROM sqlite_master WHERE type='table'")
for r in c.fetchall():
    print(r[0])

# 2. List recent sessions (last 7 days)
print("\n=== RECENT SESSIONS (last 7 days) ===")
c.execute("""
    SELECT id, project_id, directory, title, time_created
    FROM session
    ORDER BY time_created DESC
    LIMIT 20
""")
for r in c.fetchall():
    print(f"  {r['id']} | {r['title'][:60] if r['title'] else 'N/A'} | {r['time_created']} | dir={r['directory']}")

# 3. Memory files
print("\n=== MEMORY FILES ===")
mem_root = r"C:\Users\parking\.local\share\mimocode\memory"
for root, dirs, files in os.walk(mem_root):
    for f in files:
        fp = os.path.join(root, f)
        rel = os.path.relpath(fp, mem_root)
        size = os.path.getsize(fp)
        print(f"  {rel} ({size} bytes)")

conn.close()
