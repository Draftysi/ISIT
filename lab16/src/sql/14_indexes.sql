-- ЛР16: индексы по фактическим запросам системы бронирования.
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE INDEX IF NOT EXISTS idx_bookings_subject_trgm ON bookings USING gin(subject gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_bookings_starts_id ON bookings(starts_at,id);
CREATE INDEX IF NOT EXISTS idx_bookings_room_id ON bookings(room_id,id);
CREATE INDEX IF NOT EXISTS idx_auth_tokens_expires ON auth_tokens(expires_at);
CREATE INDEX IF NOT EXISTS idx_auth_tokens_user ON auth_tokens(user_id);
CREATE INDEX IF NOT EXISTS idx_report_requests_user ON report_requests(user_id);
-- ai_jobs(user_id,id DESC) уже создан в 13_ai.sql (не дублируем).
