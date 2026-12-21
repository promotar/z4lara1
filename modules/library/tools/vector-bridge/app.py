#!/usr/bin/env python3
"""pgvector bridge for the Library plugin.

The platform's PHP image does not ship pdo_pgsql, so the plugin talks to
PostgreSQL through this tiny HTTP service instead.

Endpoints (Bearer token required when BRIDGE_TOKEN is set):
  GET  /health
  POST /upsert  {collection, items:[{id, content, metadata, embedding}]}
  POST /search  {collection, embedding, limit, filter}
  POST /delete  {collection, filter}
"""
import json
import os
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import psycopg2
from psycopg2.extras import Json, execute_values

DSN = os.environ.get("PG_DSN", "")
TOKEN = os.environ.get("BRIDGE_TOKEN", "")
BIND = os.environ.get("BIND", "0.0.0.0")
PORT = int(os.environ.get("PORT", "8099"))
DIMS = int(os.environ.get("EMBED_DIMS", "1024"))


def connect():
    return psycopg2.connect(DSN, connect_timeout=10)


def ensure_schema():
    try:
        conn = connect()
        conn.autocommit = True
        with conn.cursor() as cur:
            cur.execute("CREATE EXTENSION IF NOT EXISTS vector")
        conn.close()
    except Exception:  # noqa: BLE001 - extension may already exist without privileges
        pass

    with connect() as conn, conn.cursor() as cur:
        cur.execute(
            """
            CREATE TABLE IF NOT EXISTS documents (
                id bigserial PRIMARY KEY,
                collection text NOT NULL,
                chunk_id text NOT NULL,
                content text NOT NULL,
                metadata jsonb DEFAULT '{}'::jsonb,
                embedding vector(%d) NOT NULL,
                updated_at timestamptz DEFAULT now(),
                UNIQUE (collection, chunk_id)
            )
            """ % DIMS
        )
        cur.execute(
            "CREATE INDEX IF NOT EXISTS documents_embedding_hnsw "
            "ON documents USING hnsw (embedding vector_cosine_ops)"
        )
        cur.execute(
            "CREATE INDEX IF NOT EXISTS documents_meta_gin "
            "ON documents USING gin (metadata jsonb_path_ops)"
        )
        cur.execute(
            "CREATE INDEX IF NOT EXISTS documents_collection_idx ON documents (collection)"
        )
    conn.close()


def upsert(collection, items):
    rows = []
    for item in items:
        embedding = item.get("embedding") or []
        if len(embedding) != DIMS:
            raise ValueError("embedding must have %d dimensions" % DIMS)
        rows.append(
            (
                collection,
                str(item.get("id", "")),
                str(item.get("content", "")),
                Json(item.get("metadata") or {}),
                "[" + ",".join("%.8f" % float(v) for v in embedding) + "]",
            )
        )

    if not rows:
        return 0

    with connect() as conn, conn.cursor() as cur:
        execute_values(
            cur,
            """
            INSERT INTO documents (collection, chunk_id, content, metadata, embedding)
            VALUES %s
            ON CONFLICT (collection, chunk_id) DO UPDATE SET
                content = EXCLUDED.content,
                metadata = EXCLUDED.metadata,
                embedding = EXCLUDED.embedding,
                updated_at = now()
            """,
            rows,
            template="(%s, %s, %s, %s, %s::vector)",
            page_size=200,
        )
    conn.close()
    return len(rows)


def search(collection, embedding, limit, filter_obj):
    if len(embedding) != DIMS:
        raise ValueError("embedding must have %d dimensions" % DIMS)

    vector = "[" + ",".join("%.8f" % float(v) for v in embedding) + "]"
    limit = max(1, min(int(limit or 8), 50))

    params = [vector, collection]
    where = "collection = %s"

    if filter_obj:
        where += " AND metadata @> %s::jsonb"
        params.append(json.dumps(filter_obj, ensure_ascii=False))

    params.extend([vector, limit])

    sql = (
        "SELECT chunk_id, content, metadata, "
        "1 - (embedding <=> %s::vector) AS similarity "
        "FROM documents WHERE " + where + " "
        "ORDER BY embedding <=> %s::vector LIMIT %s"
    )

    with connect() as conn, conn.cursor() as cur:
        cur.execute(sql, params)
        rows = cur.fetchall()
    conn.close()

    return [
        {
            "chunk_id": row[0],
            "content": row[1],
            "metadata": row[2],
            "similarity": float(row[3]),
        }
        for row in rows
    ]


def delete(collection, filter_obj):
    if not filter_obj:
        raise ValueError("delete requires a filter")

    with connect() as conn, conn.cursor() as cur:
        cur.execute(
            "DELETE FROM documents WHERE collection = %s AND metadata @> %s::jsonb",
            (collection, json.dumps(filter_obj, ensure_ascii=False)),
        )
        deleted = cur.rowcount
    conn.close()

    return deleted


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, *args):
        pass

    def _json(self, obj, code=200):
        body = json.dumps(obj, ensure_ascii=False).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _authorized(self):
        if not TOKEN:
            return True
        return self.headers.get("Authorization", "") == "Bearer " + TOKEN

    def _body(self):
        length = int(self.headers.get("Content-Length") or 0)
        if not length:
            return {}
        return json.loads(self.rfile.read(length) or b"{}")

    def do_GET(self):
        if not self.path.startswith("/health"):
            return self._json({"error": "not_found"}, 404)
        try:
            with connect() as conn, conn.cursor() as cur:
                cur.execute("SELECT count(*) FROM documents")
                total = cur.fetchone()[0]
            conn.close()
            return self._json({"ok": True, "message": "pgvector bridge is ready (%d chunks)." % total})
        except Exception as exc:  # noqa: BLE001
            return self._json({"ok": False, "error": str(exc)}, 502)

    def do_POST(self):
        if not self._authorized():
            return self._json({"error": "unauthorized"}, 401)

        try:
            payload = self._body()

            if self.path.startswith("/upsert"):
                count = upsert(str(payload.get("collection") or "library"), payload.get("items") or [])
                return self._json({"ok": True, "upserted": count})

            if self.path.startswith("/search"):
                results = search(
                    str(payload.get("collection") or "library"),
                    payload.get("embedding") or [],
                    payload.get("limit") or 8,
                    payload.get("filter") or {},
                )
                return self._json({"ok": True, "results": results})

            if self.path.startswith("/delete"):
                deleted = delete(
                    str(payload.get("collection") or "library"),
                    payload.get("filter") or {},
                )
                return self._json({"ok": True, "deleted": deleted})

            return self._json({"error": "not_found"}, 404)
        except Exception as exc:  # noqa: BLE001
            return self._json({"ok": False, "error": str(exc)}, 400)


if __name__ == "__main__":
    ensure_schema()
    ThreadingHTTPServer((BIND, PORT), Handler).serve_forever()
