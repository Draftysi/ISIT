-- Резюме расписания переговорной, обработка очередью ЛР11.
CREATE TABLE ai_jobs (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 user_id INTEGER REFERENCES users(id) ON DELETE CASCADE NOT NULL,
 room_id INTEGER REFERENCES rooms(id) ON DELETE CASCADE NOT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'queued' CHECK(status IN ('queued','processing','done','failed')),
 result TEXT,
 error TEXT,
 created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
 finished_at TIMESTAMPTZ
);
CREATE INDEX idx_ai_jobs_user ON ai_jobs(user_id, id DESC);
