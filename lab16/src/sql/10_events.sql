-- История сохраняет идентификаторы даже после удаления объекта или пользователя.
CREATE TABLE events (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    occurred_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    type VARCHAR(40) NOT NULL,
    category VARCHAR(10) NOT NULL CHECK (category IN ('auth','data','system','search','ai')),
    user_id INTEGER,
    entity_type VARCHAR(30),
    entity_id BIGINT,
    description TEXT NOT NULL,
    details JSONB NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(details)='object'),
    ip INET,
    request_id VARCHAR(32) NOT NULL CHECK (request_id ~ '^[0-9a-f]{16,32}$')
);
CREATE INDEX idx_events_time ON events (occurred_at DESC,id DESC);
CREATE INDEX idx_events_type_time ON events (type,occurred_at DESC,id DESC);
CREATE INDEX idx_events_user_time ON events (user_id,occurred_at DESC,id DESC);
CREATE INDEX idx_events_request ON events (request_id);
-- Нет API для изменения/удаления событий. Защита от случайного изменения записей.
CREATE FUNCTION forbid_event_update() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN RAISE EXCEPTION 'Events are append-only'; END; $$;
CREATE TRIGGER events_no_update BEFORE UPDATE ON events FOR EACH ROW EXECUTE FUNCTION forbid_event_update();
CREATE FUNCTION forbid_event_delete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF OLD.details @> '{"synthetic":true}'::jsonb AND current_setting('app.seed_cleanup',true)='on' THEN RETURN OLD; END IF;
 RAISE EXCEPTION 'Events are append-only';
END; $$;
CREATE TRIGGER events_no_delete BEFORE DELETE ON events FOR EACH ROW EXECUTE FUNCTION forbid_event_delete();
