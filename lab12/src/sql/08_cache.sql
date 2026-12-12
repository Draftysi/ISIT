CREATE TABLE cache_revisions (
    name VARCHAR(20) PRIMARY KEY,
    revision BIGINT NOT NULL DEFAULT 0,
    epoch TEXT NOT NULL DEFAULT md5(random()::text || clock_timestamp()::text)
);
INSERT INTO cache_revisions(name) VALUES ('bookings'), ('rooms');

CREATE FUNCTION advance_cache_revision() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    UPDATE cache_revisions SET revision = revision + 1 WHERE name = TG_ARGV[0];
    RETURN NULL;
END;
$$;
CREATE TRIGGER bookings_cache_revision AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON bookings
    FOR EACH STATEMENT EXECUTE FUNCTION advance_cache_revision('bookings');
CREATE TRIGGER rooms_cache_revision AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON rooms
    FOR EACH STATEMENT EXECUTE FUNCTION advance_cache_revision('rooms');
CREATE TRIGGER equipment_cache_revision AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON equipment
    FOR EACH STATEMENT EXECUTE FUNCTION advance_cache_revision('rooms');
CREATE TRIGGER room_equipment_cache_revision AFTER INSERT OR UPDATE OR DELETE OR TRUNCATE ON room_equipment
    FOR EACH STATEMENT EXECUTE FUNCTION advance_cache_revision('rooms');
-- Удаление пользователя меняет user_id бронирований через ON DELETE SET NULL.
CREATE TRIGGER users_cache_revision AFTER DELETE ON users
    FOR EACH STATEMENT EXECUTE FUNCTION advance_cache_revision('bookings');
CREATE INDEX idx_bookings_room_status_date ON bookings(room_id, status, starts_at);
