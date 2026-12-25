CREATE TABLE notifications (
    id BIGSERIAL PRIMARY KEY,
    job_id CHAR(16) NOT NULL,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    message TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (job_id, user_id)
);
CREATE TABLE report_requests (
    id SERIAL PRIMARY KEY,
    user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    status TEXT NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','processing','done','failed')),
    rows_count INTEGER CHECK (rows_count >= 0),
    error TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    finished_at TIMESTAMPTZ
);
CREATE TABLE demo_results (
    job_id CHAR(16) PRIMARY KEY,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
