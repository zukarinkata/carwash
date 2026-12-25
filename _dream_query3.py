import sqlite3
import json

DB_PATH = r"C:\Users\parking\.local\share\mimocode\mimocode.db"
conn = sqlite3.connect(DB_PATH)
conn.row_factory = sqlite3.Row
c = conn.cursor()

# Get the most recent session (xray checkbox) - full text parts
sid = "ses_0b1ea70e5ffeep8ComWf46aDwQ"
print(f"=== SESSION: {sid} ===")

# Get all text and tool parts
c.execute("""
    SELECT m.id as msg_id, m.agent_id,
           json_extract(m.data, '$.role') as role,
           m.time_created
    FROM message m
    WHERE m.session_id = ?
    ORDER BY m.time_created
""", (sid,))
messages = c.fetchall()

for msg in messages:
    role = msg['role']
    agent = msg['agent_id'] or 'main'
    c.execute("""
        SELECT json_extract(data, '$.type') as part_type,
               json_extract(data, '$.tool') as tool,
               json_extract(data, '$.text') as text,
               json_extract(data, '$.state.input') as tool_input,
               json_extract(data, '$.state.output') as tool_output
        FROM part
        WHERE message_id = ?
        ORDER BY time_created
    """, (msg['msg_id'],))
    parts = c.fetchall()
    
    for p in parts:
        pt = p['part_type']
        if pt == 'text' and p['text']:
            text = p['text']
            if text.strip():
                print(f"\n[{role}/{agent}] TEXT: {text[:2000]}")
        elif pt == 'tool' and p['tool']:
            tool_name = p['tool']
            inp = str(p['tool_input'] or '')[:500]
            out = str(p['tool_output'] or '')[:500]
            print(f"\n[{role}/{agent}] TOOL={tool_name}")
            print(f"  INPUT: {inp}")
            print(f"  OUTPUT: {out}")

conn.close()
