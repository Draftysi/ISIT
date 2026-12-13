-- PostgreSQL FTS — дополнительный способ поиска по теме встречи.
CREATE INDEX idx_bookings_subject_fts ON bookings USING GIN (to_tsvector('russian',subject));
