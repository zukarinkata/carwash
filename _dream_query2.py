import sqlite3
import json

DB_PATH = r"C:\Users\parking\.local\share\mimocode\mimocode.db"
conn = sqlite3.connect(DB_PATH)
conn.row_factory = sqlite3.Row
c = conn.cursor()

# Focus on recent carwash sessions (excluding checkpoint-writer and Auto Dream)
TARGET_SESSIONS = [
    "ses_0b1ea70e5ffeep8ComWf46aDwQ",  # Telegram bot xray tick issue
    "ses_0d6010d7dffeglHp1jKWMtTysv",  # Debugging carwash shift and Telegram bot
    "ses_0d6010d4bffeXzhix4o6x1WSjF",  # Auto Dream (previous)
]

for sid in TARGET_SESSIONS:
    print(f"\n{'='*80}")
    print(f"SESSION: {sid}")
    print(f"{'='*80}")
    
    # Session metadata
    c.execute("SELECT id, title, directory, time_created FROM session WHERE id=?", (sid,))
    s = c.fetchone()
    if s:
        print(f"Title: {s['title']}")
        print(f"Dir: {s['directory']}")
        print(f"Time: {s['time_created']}")
    
    # Messages with parts (focus on assistant tool calls)
    c.execute("""
        SELECT m.id as msg_id, m.agent_id,
               json_extract(m.data, '$.role') as role,
               m.time_created
        FROM message m
        WHERE m.session_id = ?
        ORDER BY m.time_created
    """, (sid,))
    messages = c.fetchall()
    print(f"\nMessages count: {len(messages)}")
    
    for msg in messages:
        role = msg['role']
        agent = msg['agent_id'] or 'main'
        if role not in ('user', 'assistant'):
            continue
        
        # Get parts for this message
        c.execute("""
            SELECT json_extract(data, '$.type') as part_type,
                   json_extract(data, '$.tool') as tool,
                   json_extract(data, '$.text') as text,
                   json_extract(data, '$.state.input') as tool_input,
                   json_extract(data, '$.state.output') as tool_output,
                   data
            FROM part
            WHERE message_id = ?
            ORDER BY time_created
        """, (msg['msg_id'],))
        parts = c.fetchall()
        
        for p in parts:
            pt = p['part_type']
            if pt == 'text' and p['text']:
                text = p['text'][:500]
                if text.strip():
                    print(f"\n  [{role}/{agent}] text: {text[:300]}...")
            elif pt == 'tool' and p['tool']:
                tool_name = p['tool']
                inp = str(p['tool_input'] or '')[:300]
                out = str(p['tool_output'] or '')[:300]
                print(f"\n  [{role}/{agent}] tool={tool_name}")
                print(f"    input: {inp}")
                print(f"    output: {out}")

conn.close()
