DELETE FROM bookings WHERE subject LIKE 'Нагрузочная встреча №%';
INSERT INTO bookings(room_id, user_id, subject, starts_at, ends_at, participants, status)
SELECT 1 + (n % 5), 1 + (n % 5), 'Нагрузочная встреча №' || n,
    TIMESTAMP '2028-01-01 08:00' + (n / 5) * INTERVAL '1 hour',
    TIMESTAMP '2028-01-01 08:00' + (n / 5) * INTERVAL '1 hour' + INTERVAL '30 minutes',
    1 + (n % 4), (ARRAY['active','done','cancelled'])[1 + (n % 3)]
FROM generate_series(1, 100000) AS g(n);
ANALYZE bookings;
