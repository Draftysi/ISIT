-- Дополнение: запись в outbox выполняется в той же транзакции, что и INSERT события.
CREATE TABLE events_outbox(event_id bigint PRIMARY KEY REFERENCES events(id) ON DELETE CASCADE);
CREATE FUNCTION enqueue_event_outbox() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN INSERT INTO events_outbox(event_id) VALUES (NEW.id); RETURN NEW; END; $$;
CREATE TRIGGER events_outbox_insert AFTER INSERT ON events FOR EACH ROW EXECUTE FUNCTION enqueue_event_outbox();
