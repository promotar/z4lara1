# Library vector bridge (pgvector over HTTP)

The platform's PHP image has no `pdo_pgsql`, so the plugin writes and searches
pgvector through this small service.

## Requirements

- Python 3.10+
- `psycopg2` (`apt install python3-psycopg2`)
- A PostgreSQL database with the `vector` extension (pgvector)

## Install

```bash
sudo mkdir -p /opt/library-vector-bridge
sudo cp app.py /opt/library-vector-bridge/app.py
sudo chmod 755 /opt/library-vector-bridge/app.py

sudo tee /etc/library-vector-bridge.env >/dev/null <<'EOF'
PG_DSN=postgresql://embeddings:CHANGE_ME@postgres:5432/embeddings
BRIDGE_TOKEN=CHANGE_ME
BIND=127.0.0.1
PORT=8099
EMBED_DIMS=1024
EOF
sudo chmod 600 /etc/library-vector-bridge.env

sudo cp library-vector-bridge.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now library-vector-bridge
curl -s http://127.0.0.1:8099/health
```

## Plugin settings

Admin → Library → Ingestion:

- Driver: `bridge`
- URL: `http://127.0.0.1:8099`
- Token: the same `BRIDGE_TOKEN`
- Collection: `library`
- Embedding model: `ollama/bge-m3` (1024 dims)

Then press **Test vector store** and **Reindex library**.

## API

```
GET  /health
POST /upsert  {"collection":"library","items":[{"id":"1-0","content":"...","metadata":{},"embedding":[...]}]}
POST /search  {"collection":"library","embedding":[...],"limit":8,"filter":{"book_slug":"art-therapy-1"}}
POST /delete  {"collection":"library","filter":{"lesson_id":123}}
```

All POST endpoints require `Authorization: Bearer <BRIDGE_TOKEN>` when the token
is configured.
